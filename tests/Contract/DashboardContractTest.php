<?php

use Tests\Contract\BenchData;
use Tests\Contract\ParityClient;

/*
| Spec 004 dashboard figures on both editions (spec 008 T066): GET api/v1/workspaces/{workspace}/dashboard.
| Run with `php artisan test --group=contract --filter=DashboardContract`.
*/

it('reports the month like the PHP edition', function (string $role, ?string $month) {
    $login = BenchData::login($role);
    $path = "/api/v1/workspaces/{$login['workspace']}/dashboard".($month === null ? '' : "?month={$month}");

    (new ParityClient)->withToken($login['token'])->assertParity('GET', $path, [], 200);
})->with([
    'owner, this month' => ['business_owner', null],
    'owner, last month' => ['business_owner', now()->subMonthNoOverflow()->format('Y-m')],
    'owner, an empty month' => ['business_owner', '2001-01'],
    'accountant' => ['accountant', null],
    'read only' => ['read_only', null],
    'family manager' => ['family_manager', null],
    'family member' => ['family_member', null],
]);

it('refuses a bad month in both languages', function (string $locale) {
    $login = BenchData::owner();

    (new ParityClient)->withToken($login['token'])->withLocale($locale)
        ->assertParity('GET', "/api/v1/workspaces/{$login['workspace']}/dashboard?month=2026-9", [], 422);
})->with(['ar', 'en']);

it('hides another workspace\'s dashboard', function () {
    $login = BenchData::owner();
    $outsider = BenchData::outsiderOf($login['workspace']);

    (new ParityClient)->withToken($outsider['token'])->assertParity('GET', "/api/v1/workspaces/{$login['workspace']}/dashboard", [], 404);
});
