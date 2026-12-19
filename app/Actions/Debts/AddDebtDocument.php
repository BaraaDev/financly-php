<?php

namespace App\Actions\Debts;

use App\Actions\Transactions\AddAttachment;
use App\Models\Attachment;
use App\Models\Debt;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AddDebtDocument
{
    public const MAX_PER_DEBT = 5;

    /**
     * Store a document (a receipt, a contract) on the private disk under the workspace's folder (FR-002).
     */
    public function handle(Debt $debt, UploadedFile $file, ?User $actor = null): Attachment
    {
        return DB::transaction(function () use ($debt, $file, $actor): Attachment {
            Debt::query()->withoutGlobalScope('workspace')->whereKey($debt->id)->lockForUpdate()->first();

            $count = Attachment::query()
                ->withoutGlobalScope('workspace')
                ->where('attachable_type', $debt->getMorphClass())
                ->where('attachable_id', $debt->id)
                ->count();

            if ($count >= self::MAX_PER_DEBT) {
                throw ValidationException::withMessages(['documents' => __('debts.errors.too_many_documents')]);
            }

            $ulid = Str::lower((string) Str::ulid());
            $extension = strtolower($file->extension() ?: $file->getClientOriginalExtension() ?: 'bin');
            $path = $file->storeAs('attachments/'.$debt->workspace->ulid, "{$ulid}.{$extension}", AddAttachment::disk());

            return Attachment::query()->forceCreate([
                'ulid' => $ulid,
                'workspace_id' => $debt->workspace_id,
                'attachable_type' => $debt->getMorphClass(),
                'attachable_id' => $debt->id,
                'disk' => AddAttachment::disk(),
                'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                'size_bytes' => $file->getSize(),
                'uploaded_by' => $actor?->id,
            ]);
        });
    }
}
