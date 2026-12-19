<?php

use App\Actions\Transactions\AddAttachment;
use App\Actions\Transactions\RemoveAttachment;
use App\Enums\TransactionKind;
use App\Livewire\Transactions\Show;
use App\Models\Attachment;
use App\Models\AuditRecord;
use App\Models\Membership;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake('local'));

it('stores receipts privately and shows them only to members who may see the transaction', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $expense = record($nbe, TransactionKind::Expense, '1240', category($workspace, 'groceries'));

    $image = app(AddAttachment::class)->handle($expense, UploadedFile::fake()->image('receipt.jpg'), $workspace->owner);
    $pdf = app(AddAttachment::class)->handle($expense, UploadedFile::fake()->create('invoice.pdf', 200, 'application/pdf'), $workspace->owner);

    Storage::disk('local')->assertExists($image->path);
    expect($image->path)->toBe('attachments/'.$workspace->ulid.'/'.$image->refresh()->ulid.'.jpg')
        ->and($pdf->mime_type)->toBe('application/pdf')
        ->and($expense->refresh()->attachments_count)->toBe(2);

    $this->actingAs($workspace->owner)->get(route('attachments.show', [$workspace, $image]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

    $outsider = Workspace::factory()->personal()->create()->owner;
    $this->actingAs($outsider)->get(route('attachments.show', [$workspace, $image]))->assertNotFound();
    $this->actingAs($outsider)->get(route('attachments.show', [Workspace::query()->where('owner_id', $outsider->id)->first(), $image]))->assertNotFound();

    auth()->logout();
    $this->get(route('attachments.show', [$workspace, $image]))->assertRedirect(route('login'));
});

it('refuses large files, wrong types and a sixth file, with the limits stated', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $expense = record($nbe, TransactionKind::Expense, '100', category($workspace, 'groceries'));
    enterAs($workspace, $workspace->owner);

    $page = Livewire::actingAs($workspace->owner)->test(Show::class, ['workspace' => $workspace, 'transaction' => $expense]);
    $page->set('upload', UploadedFile::fake()->create('big.jpg', 11 * 1024, 'image/jpeg'))->assertHasErrors('upload');
    $page->set('upload', UploadedFile::fake()->create('notes.zip', 10, 'application/zip'))->assertHasErrors('upload');

    foreach (range(1, 5) as $index) {
        app(AddAttachment::class)->handle($expense, UploadedFile::fake()->image("r{$index}.jpg"));
    }

    expect(fn () => app(AddAttachment::class)->handle($expense, UploadedFile::fake()->image('r6.jpg')))
        ->toThrow(ValidationException::class, 'يمكن إرفاق 5 ملفات على الأكثر بالمعاملة.');
});

it('removes an attachment and its file, and records it in the audit history', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $expense = record($nbe, TransactionKind::Expense, '100', category($workspace, 'groceries'));
    $attachment = app(AddAttachment::class)->handle($expense, UploadedFile::fake()->image('receipt.jpg'));

    app(RemoveAttachment::class)->handle($attachment);

    Storage::disk('local')->assertMissing($attachment->path);
    expect(Attachment::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and($expense->refresh()->attachments_count)->toBe(0)
        ->and(AuditRecord::query()->where('auditable_type', $attachment->getMorphClass())->where('event', 'deleted')->exists())->toBeTrue();
});

it('hides receipts from members without the view permission', function () {
    $workspace = Workspace::factory()->business()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $expense = record($nbe, TransactionKind::Expense, '100', category($workspace, 'operating_expenses'));
    $attachment = Attachment::factory()->create(['attachable_id' => $expense->id]);
    $officer = Membership::factory()->inWorkspace($workspace)->role('inventory_officer')->create()->user;

    $this->actingAs($officer)->get(route('attachments.show', [$workspace, $attachment]))->assertForbidden();
});

it('stores receipts on the default disk so production keeps them in the Cloud bucket', function () {
    config(['filesystems.default' => 'bucket']);
    Storage::fake('bucket');
    $workspace = Workspace::factory()->personal()->create();
    $expense = record(MoneyAccount::factory()->for($workspace)->bank()->create(), TransactionKind::Expense, '50', category($workspace, 'groceries'));

    $attachment = app(AddAttachment::class)->handle($expense, UploadedFile::fake()->image('receipt.jpg'), $workspace->owner);

    expect($attachment->disk)->toBe('bucket');
    Storage::disk('bucket')->assertExists($attachment->path);
    Storage::disk('local')->assertMissing($attachment->path);
});
