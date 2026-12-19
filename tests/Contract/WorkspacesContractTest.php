<?php

use Tests\Contract\BenchData;
use Tests\Contract\ParityClient;

/*
| Spec 003 workspaces on both editions (T042): GET api/v1/workspaces/{workspace}.
*/

it('shows the workspace to every role like the PHP edition', function () {
    foreach (collect(BenchData::users())->unique('role') as $login) {
        (new ParityClient)->withToken($login['token'])->assertParity('GET', "/api/v1/workspaces/{$login['workspace']}", [], 200);
    }
});

it('hides a workspace from a non-member', function () {
    $login = BenchData::owner();
    $outsider = BenchData::outsiderOf($login['workspace']);

    (new ParityClient)->withToken($outsider['token'])->assertParity('GET', "/api/v1/workspaces/{$login['workspace']}", [], 404);
    (new ParityClient)->withToken($login['token'])->assertParity('GET', '/api/v1/workspaces/01JZZZZZZZZZZZZZZZZZZZZZZZ', [], 404);
});

it('needs a token', function () {
    $login = BenchData::owner();

    (new ParityClient)->assertParity('GET', "/api/v1/workspaces/{$login['workspace']}", [], 401);
});
