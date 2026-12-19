<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Transactions\AddAttachment;
use App\Actions\Transactions\RemoveAttachment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transactions\StoreAttachmentRequest;
use App\Http\Resources\AttachmentResource;
use App\Models\Attachment;
use App\Models\Transaction;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function store(StoreAttachmentRequest $request, Workspace $workspace, Transaction $transaction, AddAttachment $addAttachment): JsonResponse
    {
        $attachment = $addAttachment->handle($transaction, $request->file('file'), $request->user());

        return AttachmentResource::make($attachment)->response()->setStatusCode(201);
    }

    public function show(Workspace $workspace, Attachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $attachment);

        return Storage::disk($attachment->disk)->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
            'Cache-Control' => 'private, max-age=0, no-store',
        ]);
    }

    public function destroy(Workspace $workspace, Attachment $attachment, RemoveAttachment $removeAttachment): Response
    {
        Gate::authorize('delete', $attachment);

        $removeAttachment->handle($attachment);

        return response()->noContent();
    }
}
