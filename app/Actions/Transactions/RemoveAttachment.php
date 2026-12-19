<?php

namespace App\Actions\Transactions;

use App\Models\Attachment;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class RemoveAttachment
{
    public function handle(Attachment $attachment): void
    {
        DB::transaction(function () use ($attachment): void {
            $attachable = $attachment->attachable;
            $attachment->delete();

            if ($attachable instanceof Transaction) {
                $attachable->forceFill(['attachments_count' => max(0, $attachable->attachments_count - 1)])->saveQuietly();
            }
        });

        Storage::disk($attachment->disk)->delete($attachment->path);
    }
}
