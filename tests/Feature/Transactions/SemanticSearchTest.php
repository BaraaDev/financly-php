<?php

use App\Enums\TransactionKind;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use App\Support\Finance\TransactionFilters;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;

/*
| Search by meaning compares vectors inside PostgreSQL (pgvector), which the default SQLite test database cannot do.
| Run this file against a scratch PostgreSQL database:
| DB_CONNECTION=pgsql DB_DATABASE=<scratch database> php artisan test tests/Feature/Transactions/SemanticSearchTest.php
*/

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Search by meaning needs PostgreSQL with pgvector.');
    }

    fakeEmbeddings(fn (string $text): array => match (true) {
        str_contains($text, 'مطعم'), $text === 'أكل' => meaning(food: 1.0),
        str_contains($text, 'سوبر ماركت') => meaning(food: 0.8, other: 0.6),
        str_contains($text, 'راتب') => meaning(food: 0.4, other: 0.9165),
        default => meaning(other: 1.0),
    });

    $this->workspace = Workspace::factory()->personal()->create();
    enterAs($this->workspace, $this->workspace->owner);
    $this->nbe = MoneyAccount::factory()->for($this->workspace)->bank()->withOpeningBalance('50000')->create(['name' => 'NBE']);

    record($this->nbe, TransactionKind::Expense, '1240', category($this->workspace, 'groceries'), '2026-10-30', description: 'سوبر ماركت');
    record($this->nbe, TransactionKind::Expense, '860', category($this->workspace, 'restaurants'), '2026-10-30', description: 'مطعم · غداء عمل');
    record($this->nbe, TransactionKind::Income, '32000', category($this->workspace, 'salary'), '2026-10-28', description: 'راتب أكتوبر');
    record($this->nbe, TransactionKind::Expense, '300', category($this->workspace, 'transport'), '2026-10-12', description: 'بنزين');
});

/**
 * A 1024-dimension vector whose cosine similarity to meaning(food: 1.0) is its food part.
 *
 * @return list<float>
 */
function meaning(float $food = 0.0, float $other = 0.0): array
{
    return array_replace(array_fill(0, 1024, 0.0), [$food, $other]);
}

/**
 * @return list<string>
 */
function searched(string $term): array
{
    return TransactionFilters::fromArray(['q' => $term])->query()->orderBy('id')->pluck('description')->all();
}

it('finds transactions whose meaning is close to the search term', function () {
    expect(searched('أكل'))->toBe(['سوبر ماركت', 'مطعم · غداء عمل']);
});

it('leaves out matches below the configured minimum similarity', function () {
    config(['financly.semantic_search.min_similarity' => 0.9]);

    expect(searched('أكل'))->toBe(['مطعم · غداء عمل']);
});

it('does not find another workspace\'s transactions by meaning', function () {
    $other = Workspace::factory()->personal()->create();
    enterAs($other, $other->owner);
    $account = MoneyAccount::factory()->for($other)->bank()->withOpeningBalance('50000')->create();
    record($account, TransactionKind::Expense, '450', category($other, 'restaurants'), '2026-10-30', description: 'مطعم الجيران');
    enterAs($this->workspace, $this->workspace->owner);

    expect(searched('أكل'))->toBe(['سوبر ماركت', 'مطعم · غداء عمل']);
});

it('keeps the keyword matches and reports the failure when the embeddings endpoint is down', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['embeddings.test/*' => Http::response(status: 503)]);
    Exceptions::fake();

    expect(searched('مطعم'))->toBe(['مطعم · غداء عمل']);

    Exceptions::assertReported(RequestException::class);
});

it('finds transactions by meaning with the built-in dictionary alone', function (string $term, array $found) {
    config(['financly.semantic_search.url' => null]);
    $this->artisan('financly:embed-transactions')->assertSuccessful();

    expect(searched($term))->toBe($found);
})->with([
    'a family of things' => ['أكل', ['سوبر ماركت', 'مطعم · غداء عمل']],
    'another word for the same thing' => ['وقود', ['بنزين']],
    'another language' => ['income', ['راتب أكتوبر']],
    'a sibling of what was bought' => ['بقالة', ['سوبر ماركت']],
    'a word the dictionary does not know' => ['زعبولة', []],
]);

it('asks for no embedding of a term that cannot carry a meaning', function (string $term) {
    searched($term);

    Http::assertNotSent(fn (Request $request): bool => $request['input'] === [$term]);
})->with([
    'an amount' => '1240',
    'shorter than three letters' => 'مط',
]);
