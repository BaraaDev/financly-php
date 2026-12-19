<?php

namespace App\Actions\Transactions;

use App\Models\Attachment;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AddAttachment
{
    public const MAX_PER_TRANSACTION = 5;

    /**
     * The environment's default disk: local in development, the private Cloud bucket in production.
     */
    public static function disk(): string
    {
        return config('filesystems.default');
    }

    /**
     * Store a receipt on the private disk under the workspace's folder (FR-012).
     */
    public function handle(Transaction $transaction, UploadedFile $file, ?User $actor = null): Attachment
    {
        return DB::transaction(function () use ($transaction, $file, $actor): Attachment {
            // Lock the transaction row so two uploads cannot both pass the limit; PostgreSQL refuses FOR UPDATE on a count.
            Transaction::query()->withoutGlobalScope('workspace')->whereKey($transaction->id)->lockForUpdate()->first();

            $count = Attachment::query()
                ->withoutGlobalScope('workspace')
                ->where('attachable_type', $transaction->getMorphClass())
                ->where('attachable_id', $transaction->id)
                ->count();

            if ($count >= self::MAX_PER_TRANSACTION) {
                throw ValidationException::withMessages(['attachments' => __('transactions.errors.too_many_attachments')]);
            }

            $ulid = Str::lower((string) Str::ulid());
            $extension = strtolower($file->extension() ?: $file->getClientOriginalExtension() ?: 'bin');
            $path = $file->storeAs('attachments/'.$transaction->workspace->ulid, "{$ulid}.{$extension}", self::disk());

            $attachment = Attachment::query()->forceCreate([
                'ulid' => $ulid,
                'workspace_id' => $transaction->workspace_id,
                'attachable_type' => $transaction->getMorphClass(),
                'attachable_id' => $transaction->id,
                'disk' => self::disk(),
                'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                'size_bytes' => $file->getSize(),
                'uploaded_by' => $actor?->id,
            ]);

            $transaction->forceFill(['attachments_count' => $count + 1])->saveQuietly();

            return $attachment;
        });
    }
}
