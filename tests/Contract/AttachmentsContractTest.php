<?php

use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use Tests\Contract\BenchData;
use Tests\Contract\ParityClient;

/*
| Spec 004 transaction attachments on both editions (spec 008 T065): upload, download and remove.
| ParityClient sends JSON bodies, so uploads go to each edition here and are compared through its
| normalizer. Run with `php artisan test --group=contract --filter=AttachmentsContract`.
*/

/**
 * Upload the same file to the same transaction on both editions and compare the answers.
 *
 * @return array{0: Response, 1: Response}
 */
function uploadToBothEditions(ParityClient $client, string $token, string $path, UploadedFile $file): array
{
    $send = fn (string $baseUrl, string $path): Response => Http::baseUrl($baseUrl)
        ->withHeaders(['Accept' => 'application/json', 'Accept-Language' => 'en'])
        ->withToken($token)
        ->attach('file', (string) file_get_contents($file->getPathname()), $file->getClientOriginalName())
        ->post($path);

    $php = $send($client->phpBaseUrl, $path);
    $rust = $send($client->rustBaseUrl, (string) $client->normalizer->toRust($path));

    [$normalizedPhp, $normalizedRust] = $client->normalizer->normalizePair(ParityClient::comparable($php), ParityClient::comparable($rust));
    Assert::assertSame($normalizedPhp, $normalizedRust, "POST {$path}: the Rust edition differs from the PHP edition after normalization.");

    return [$php, $rust];
}

it('uploads, serves and removes a receipt', function () {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);
    $client = (new ParityClient)->withToken($login['token']);
    $workspacePath = "/api/v1/workspaces/{$login['workspace']}";

    $transaction = $client->assertParity('POST', "{$workspacePath}/transactions", [
        'kind' => 'expense',
        'occurred_on' => now()->toDateString(),
        'amount' => '42',
        'money_account' => $bench['bank_account'],
        'category' => $bench['expense_category'],
        'client_request_id' => (string) Str::uuid(),
    ], 201)->php->json('id');

    [$php, $rust] = uploadToBothEditions($client, $login['token'], "{$workspacePath}/transactions/{$transaction}/attachments", UploadedFile::fake()->image('receipt.png', 20, 20));
    expect($php->status())->toBe(201);

    $attachment = $php->json('id');
    $download = $client->assertParity('GET', "{$workspacePath}/attachments/{$attachment}", [], 200);
    expect($download->rust->header('Cache-Control'))->toBe($download->php->header('Cache-Control'));

    $client->assertParity('GET', "{$workspacePath}/transactions/{$transaction}", [], 200);

    $client->withToken(BenchData::login('read_only')['token'])->assertParity('GET', "{$workspacePath}/attachments/{$attachment}", [], 200);

    $client->withToken($login['token'])->assertParity('DELETE', "{$workspacePath}/attachments/{$attachment}", [], 204);
    $client->assertParity('GET', "{$workspacePath}/attachments/{$attachment}", [], 404);
});

it('refuses files that are not images or PDFs, or are over 10 MB', function (string $case) {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);
    $client = (new ParityClient)->withToken($login['token']);
    $file = match ($case) {
        'text' => UploadedFile::fake()->createWithContent('notes.txt', 'plain text'),
        'too large' => UploadedFile::fake()->createWithContent('scan.pdf', '%PDF-1.4'.str_repeat('0', 10241 * 1024)),
    };

    [$php] = uploadToBothEditions($client, $login['token'], "/api/v1/workspaces/{$login['workspace']}/transactions/{$bench['transaction']}/attachments", $file);

    expect($php->status())->toBe(422);
})->with(['text', 'too large']);

it('hides another workspace\'s attachments', function () {
    $login = BenchData::owner();
    $outsider = BenchData::outsiderOf($login['workspace']);

    (new ParityClient)->withToken($outsider['token'])
        ->assertParity('GET', "/api/v1/workspaces/{$outsider['workspace']}/attachments/01".strtoupper(Str::random(24)), [], 404);
});
