<?php

use App\Actions\Transactions\CorrectTransaction;
use App\Actions\Transactions\TransactionData;
use App\Enums\TransactionKind;
use App\Jobs\EmbedTransaction;
use App\Models\Category;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Transaction;
use App\Models\TransactionEmbedding;
use App\Models\Workspace;
use App\Support\Search\ConceptEmbedder;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->workspace = Workspace::factory()->personal()->create();
    enterAs($this->workspace, $this->workspace->owner);
    $this->nbe = MoneyAccount::factory()->for($this->workspace)->bank()->withOpeningBalance('50000')->create(['name' => 'NBE']);
    $this->fuel = Category::factory()->subOf(category($this->workspace, 'transport'))->create(['name_ar' => 'وقود', 'name_en' => 'Fuel']);
});

function correctPetrol(Transaction $transaction, string $amount, string $description): Transaction
{
    return app(CorrectTransaction::class)->handle($transaction, new TransactionData(
        kind: TransactionKind::Expense,
        occurredOn: CarbonImmutable::parse('2026-10-12'),
        amount: Money::of($amount, 'EGP'),
        moneyAccount: $transaction->moneyAccount,
        category: $transaction->category,
        description: $description,
    ), $transaction->version, $transaction->workspace->owner);
}

it('stores the meaning of a recorded transaction from its description, category and person', function () {
    fakeEmbeddings();
    $ahmed = Party::factory()->for($this->workspace)->create(['name' => 'أحمد سامي']);

    $petrol = Transaction::factory()->from($this->nbe)->in($this->fuel)->withParty($ahmed)->amount('300')->on('2026-10-12')->create(['description' => 'بنزين']);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://embeddings.test/v1/embeddings'
        && $request['model'] === 'bge-m3'
        && str($request['input'][0])->containsAll(['بنزين', 'وقود', 'Fuel', 'أحمد سامي']));
    expect($petrol->embedding->embedding)->toBe(array_fill(0, 1024, 0.5));
});

it('reads the meaning at once with the built-in dictionary, without an endpoint or a queue worker', function () {
    config(['financly.semantic_search.enabled' => true, 'queue.default' => 'database']);

    $petrol = record($this->nbe, TransactionKind::Expense, '300', $this->fuel, '2026-10-12', description: 'بنزين');

    Http::assertNothingSent();
    expect($petrol->embedding->embedding)->toEqual(app(ConceptEmbedder::class)->embed('بنزين Fuel Transport'));
});

it('keeps no embedding once a transaction says nothing the dictionary knows', function () {
    config(['financly.semantic_search.enabled' => true]);
    $sundries = Category::factory()->for($this->workspace)->create(['name_ar' => 'زعبولة', 'name_en' => 'Zaabola']);
    $petrol = Transaction::factory()->from($this->nbe)->in($sundries)->amount('300')->on('2026-10-12')->create(['description' => 'بنزين']);
    $this->assertDatabaseCount('transaction_embeddings', 1);

    $petrol->update(['description' => 'زعبولة']);

    $this->assertDatabaseCount('transaction_embeddings', 0);
});

it('queues no embedding while search by meaning is off', function () {
    Queue::fake([EmbedTransaction::class]);

    record($this->nbe, TransactionKind::Expense, '300', $this->fuel, '2026-10-12', description: 'بنزين');

    Queue::assertNotPushed(EmbedTransaction::class);
});

it('queues a new embedding when the description is corrected', function () {
    fakeEmbeddings();
    $petrol = record($this->nbe, TransactionKind::Expense, '300', $this->fuel, '2026-10-12', description: 'بنزين');
    Queue::fake([EmbedTransaction::class]);

    correctPetrol($petrol, '300', 'بنزين 95');

    Queue::assertPushed(EmbedTransaction::class, fn (EmbedTransaction $job): bool => $job->transactionId === $petrol->id);
});

it('queues no embedding when only the amount is corrected', function () {
    fakeEmbeddings();
    $petrol = record($this->nbe, TransactionKind::Expense, '300', $this->fuel, '2026-10-12', description: 'بنزين');
    Queue::fake([EmbedTransaction::class]);

    correctPetrol($petrol, '350', 'بنزين');

    Queue::assertNotPushed(EmbedTransaction::class);
});

it('embeds the transactions that have no embedding yet and skips them the next time', function () {
    record($this->nbe, TransactionKind::Expense, '300', $this->fuel, '2026-10-12', description: 'بنزين');
    record($this->nbe, TransactionKind::Expense, '1240', category($this->workspace, 'groceries'), '2026-10-30', description: 'سوبر ماركت');
    fakeEmbeddings();

    $this->artisan('financly:embed-transactions')->expectsOutputToContain('Embedded 2 transactions.')->assertSuccessful();
    $this->artisan('financly:embed-transactions')->expectsOutputToContain('Embedded 0 transactions.')->assertSuccessful();

    Http::assertSentCount(1);
    $this->assertDatabaseCount('transaction_embeddings', 2);
});

it('embeds the existing transactions with the built-in dictionary, leaving out the ones it finds no meaning in', function () {
    record($this->nbe, TransactionKind::Expense, '300', $this->fuel, '2026-10-12', description: 'بنزين');
    $sundries = Category::factory()->for($this->workspace)->create(['name_ar' => 'زعبولة', 'name_en' => 'Zaabola']);
    Transaction::factory()->from($this->nbe)->in($sundries)->amount('90')->on('2026-10-13')->create(['description' => 'زعبولة']);
    config(['financly.semantic_search.enabled' => true]);

    $this->artisan('financly:embed-transactions')->expectsOutputToContain('Embedded 1 transactions.')->assertSuccessful();

    Http::assertNothingSent();
    $this->assertDatabaseCount('transaction_embeddings', 1);
});

it('embeds a transaction again after its category is renamed', function () {
    fakeEmbeddings();
    $petrol = record($this->nbe, TransactionKind::Expense, '300', $this->fuel, '2026-10-12', description: 'بنزين');
    $this->fuel->update(['name_ar' => 'محروقات']);

    $this->artisan('financly:embed-transactions')->expectsOutputToContain('Embedded 1 transactions.')->assertSuccessful();

    Http::assertSent(fn (Request $request): bool => str_contains($request['input'][0], 'محروقات'));
    expect(TransactionEmbedding::query()->where('transaction_id', $petrol->id)->count())->toBe(1);
});

it('embeds nothing when the command runs while search by meaning is off', function () {
    record($this->nbe, TransactionKind::Expense, '300', $this->fuel, '2026-10-12', description: 'بنزين');

    $this->artisan('financly:embed-transactions')->expectsOutputToContain('Search by meaning is off')->assertSuccessful();

    $this->assertDatabaseCount('transaction_embeddings', 0);
});

it('fails the command when the embeddings endpoint is down', function () {
    record($this->nbe, TransactionKind::Expense, '300', $this->fuel, '2026-10-12', description: 'بنزين');
    config(['financly.semantic_search.enabled' => true, 'financly.semantic_search.url' => 'http://embeddings.test/v1']);
    Http::fake(['embeddings.test/*' => Http::response(status: 503)]);

    $this->artisan('financly:embed-transactions')->expectsOutputToContain('Embedding stopped after 0 transactions')->assertFailed();

    $this->assertDatabaseCount('transaction_embeddings', 0);
});
