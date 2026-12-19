<?php

namespace App\Policies;

use App\Models\Attachment;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Attachments follow the record they belong to (FR-012).
 */
class AttachmentPolicy
{
    public function view(User $user, Attachment $attachment): bool
    {
        return $attachment->attachable !== null && Gate::forUser($user)->allows('view', $attachment->attachable);
    }

    public function delete(User $user, Attachment $attachment): bool
    {
        return $attachment->attachable !== null && Gate::forUser($user)->allows('delete', $attachment->attachable);
    }
}
