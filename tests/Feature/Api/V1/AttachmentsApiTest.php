<?php

use App\Actions\Transactions\AddAttachment;
use App\Enums\TransactionKind;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

it('uploads, downloads and removes receipts within the limits', function () {
    Storage::fake('local');
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $expense = record($nbe, TransactionKind::Expense, '100', category($workspace, 'groceries'));
    Sanctum::actingAs($workspace->owner);
    $base = "/api/v1/workspaces/{$workspace->ulid}";

    $url = $this->post("{$base}/transactions/{$expense->ulid}/attachments", ['file' => UploadedFile::fake()->image('receipt.jpg')], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('name', 'receipt.jpg')
        ->json('url');

    $this->get($url)->assertOk();

    $this->post("{$base}/transactions/{$expense->ulid}/attachments", ['file' => UploadedFile::fake()->create('big.pdf', 11 * 1024, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    $this->deleteJson($url)->assertNoContent();
    expect($expense->refresh()->attachments_count)->toBe(0);
});

it('returns 422 without storing a receipt when the file type is unsupported', function () {
    Storage::fake('local');
    $workspace = Workspace::factory()->personal()->create();
    $account = MoneyAccount::factory()->for($workspace)->bank()->create();
    $expense = record($account, TransactionKind::Expense, '100', category($workspace, 'groceries'));
    Sanctum::actingAs($workspace->owner);

    $this->post("/api/v1/workspaces/{$workspace->ulid}/transactions/{$expense->ulid}/attachments", [
        'file' => UploadedFile::fake()->create('notes.zip', 10, 'application/zip'),
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    Storage::disk('local')->assertEmpty();
    $this->assertDatabaseCount('attachments', 0);
    expect($expense->refresh()->attachments_count)->toBe(0);
});

it('never serves a receipt to another workspace', function () {
    Storage::fake('local');
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $expense = record($nbe, TransactionKind::Expense, '100', category($workspace, 'groceries'));
    $attachment = app(AddAttachment::class)->handle($expense, UploadedFile::fake()->image('r.jpg'));
    $outsider = Workspace::factory()->personal()->create();
    Sanctum::actingAs($outsider->owner);

    $this->getJson("/api/v1/workspaces/{$workspace->ulid}/attachments/{$attachment->ulid}")->assertNotFound();
    $this->getJson("/api/v1/workspaces/{$outsider->ulid}/attachments/{$attachment->ulid}")->assertNotFound();
});
