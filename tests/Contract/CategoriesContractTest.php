<?php

use Illuminate\Support\Str;
use Tests\Contract\BenchData;
use Tests\Contract\ParityClient;

/*
| Spec 004 categories on both editions (spec 008 T063): GET and POST
| api/v1/workspaces/{workspace}/categories.
| Run with `php artisan test --group=contract --filter=CategoriesContract`.
*/

function categoriesPath(string $workspace): string
{
    return "/api/v1/workspaces/{$workspace}/categories";
}

it('lists the categories like the PHP edition', function (array $query) {
    $login = BenchData::owner();
    $path = categoriesPath($login['workspace']).($query === [] ? '' : '?'.http_build_query($query));

    (new ParityClient)->withToken($login['token'])->assertParity('GET', $path, [], 200);
})->with([
    'all' => [[]],
    'expense' => [['kind' => 'expense']],
    'income with archived' => [['kind' => 'income', 'archived' => '1']],
]);

it('creates a sub-category and refuses its twin', function () {
    $login = BenchData::owner();
    $client = (new ParityClient)->withToken($login['token']);
    $parent = BenchData::workspace($login['workspace'])['expense_category'];
    $body = ['kind' => 'expense', 'parent' => $parent, 'name_ar' => 'عقد '.Str::random(6), 'name_en' => 'Contract '.Str::random(6), 'icon' => 'bag'];

    $client->assertParity('POST', categoriesPath($login['workspace']), $body, 201);
    $client->assertParity('POST', categoriesPath($login['workspace']), $body, 422);
});

it('creates a top-level income category', function () {
    $login = BenchData::owner();

    (new ParityClient)->withToken($login['token'])->assertParity('POST', categoriesPath($login['workspace']), [
        'kind' => 'income',
        'name_ar' => 'دخل '.Str::random(6),
        'name_en' => 'Income '.Str::random(6),
    ], 201);
});

it('refuses invalid categories in both languages', function (string $locale, array $body) {
    $login = BenchData::owner();

    (new ParityClient)->withToken($login['token'])->withLocale($locale)
        ->assertParity('POST', categoriesPath($login['workspace']), $body, 422);
})->with(['ar', 'en'])->with([
    'empty' => [[]],
    'bad values' => [['kind' => 'asset', 'name_ar' => str_repeat('x', 81), 'icon' => 'rocket', 'parent' => 'missing']],
    'bad cost behavior' => [['kind' => 'expense', 'name_ar' => 'x', 'cost_behavior' => 'sometimes']],
]);

it('refuses a parent of another kind', function () {
    $login = BenchData::owner();
    $parent = BenchData::workspace($login['workspace'])['expense_category'];

    (new ParityClient)->withToken($login['token'])->assertParity('POST', categoriesPath($login['workspace']), [
        'kind' => 'income', 'name_ar' => 'x', 'parent' => $parent,
    ], 422);
});

it('applies the category permissions and hides other workspaces', function () {
    $login = BenchData::owner();
    $readOnly = BenchData::login('read_only');
    $outsider = BenchData::outsiderOf($login['workspace']);

    (new ParityClient)->withToken($readOnly['token'])->assertParity('GET', categoriesPath($readOnly['workspace']), [], 200);
    (new ParityClient)->withToken($readOnly['token'])->assertParity('POST', categoriesPath($readOnly['workspace']), ['kind' => 'expense', 'name_ar' => 'x'], 403);
    (new ParityClient)->withToken($outsider['token'])->assertParity('GET', categoriesPath($login['workspace']), [], 404);
    (new ParityClient)->withToken($login['token'])->assertParity('GET', categoriesPath($login['workspace']).'?kind=asset', [], 422);
});
