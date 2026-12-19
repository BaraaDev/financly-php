<?php

beforeEach(function () {
    config(['app.blocked_ips' => ['146.19.172.91']]);
});

it('refuses a blocked address before starting a session', function () {
    $this->get('/login', ['CF-Connecting-IP' => '146.19.172.91'])
        ->assertForbidden()
        ->assertCookieMissing(config('session.cookie'));
});

it('lets every other address through', function () {
    $this->get('/login', ['CF-Connecting-IP' => '203.0.113.7'])->assertOk();
    $this->get('/login')->assertOk();
});
