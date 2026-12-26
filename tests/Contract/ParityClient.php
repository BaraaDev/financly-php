<?php

namespace Tests\Contract;

use App\Support\Benchmark\ParityNormalizer;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Assert;

/**
 * Sends the same request to the PHP edition (the reference) and the Rust edition, and compares the
 * normalized responses (spec 008, contracts/parity.md). Both editions must serve copies of the same
 * bench data: PHP_BASE_URL against financly_bench_php, RUST_BASE_URL against financly_bench_rust.
 *
 * Paths and bodies are written with PHP-side values. IDs created during a test are mapped to the Rust
 * IDs of the same records, so a create → show → update chain is compared step by step.
 */
final class ParityClient
{
    public const DEFAULT_PHP_BASE_URL = 'http://127.0.0.1:8200';

    public const DEFAULT_RUST_BASE_URL = 'http://127.0.0.1:8100';

    public readonly ParityNormalizer $normalizer;

    public readonly string $phpBaseUrl;

    public readonly string $rustBaseUrl;

    /**
     * @var array<string, string>
     */
    private array $headers = ['Accept' => 'application/json', 'Accept-Language' => 'en'];

    private ?string $phpToken = null;

    private ?string $rustToken = null;

    public function __construct(?string $phpBaseUrl = null, ?string $rustBaseUrl = null)
    {
        $this->phpBaseUrl = rtrim($phpBaseUrl ?? (getenv('PHP_BASE_URL') ?: self::DEFAULT_PHP_BASE_URL), '/');
        $this->rustBaseUrl = rtrim($rustBaseUrl ?? (getenv('RUST_BASE_URL') ?: self::DEFAULT_RUST_BASE_URL), '/');
        $this->normalizer = new ParityNormalizer($this->phpBaseUrl, $this->rustBaseUrl);
    }

    /**
     * Use the same bearer token on both editions (tokens are shared through the copied data, research R6),
     * or a separate one for the Rust edition.
     */
    public function withToken(?string $token, ?string $rustToken = null): self
    {
        $this->phpToken = $token;
        $this->rustToken = $rustToken ?? $token;

        return $this;
    }

    public function withLocale(string $locale): self
    {
        $this->headers['Accept-Language'] = $locale;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    public function send(string $method, string $path, array $body = [], array $headers = []): ParityExchange
    {
        $method = strtoupper($method);
        $php = $this->request($this->phpBaseUrl, $this->phpToken, $headers)->send($method, $path, $this->options($method, $body));
        $rust = $this->request($this->rustBaseUrl, $this->rustToken, $headers)->send($method, (string) $this->normalizer->toRust($path), $this->options($method, $this->normalizer->toRust($body)));

        [$normalizedPhp, $normalizedRust] = $this->normalizer->normalizePair(self::comparable($php), self::comparable($rust));

        return new ParityExchange($method, $path, $php, $rust, $normalizedPhp, $normalizedRust);
    }

    /**
     * Assert equal status codes, Content-Type, Location and normalized bodies.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    public function assertParity(string $method, string $path, array $body = [], ?int $expectedStatus = null, array $headers = []): ParityExchange
    {
        $exchange = $this->send($method, $path, $body, $headers);

        if ($expectedStatus !== null) {
            Assert::assertSame($expectedStatus, $exchange->php->status(), "PHP edition: unexpected status for {$method} {$path}.\n".$exchange->php->body());
        }

        Assert::assertSame($exchange->normalizedPhp, $exchange->normalizedRust, "{$method} {$path}: the Rust edition differs from the PHP edition after normalization.");

        return $exchange;
    }

    /**
     * Assert that both editions refuse the request with the same 4xx status (and, when given, that status).
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    public function assertBothRefuse(string $method, string $path, array $body = [], ?int $status = null, array $headers = []): ParityExchange
    {
        $exchange = $this->send($method, $path, $body, $headers);

        Assert::assertTrue($exchange->php->clientError(), "PHP edition accepted {$method} {$path} with {$exchange->php->status()}.");
        Assert::assertTrue($exchange->rust->clientError(), "Rust edition accepted {$method} {$path} with {$exchange->rust->status()}.");
        Assert::assertSame($exchange->php->status(), $exchange->rust->status(), "{$method} {$path}: the editions refuse with different statuses.");

        if ($status !== null) {
            Assert::assertSame($status, $exchange->php->status());
        }

        return $exchange;
    }

    /**
     * The parts of a response that the contract compares (contracts/parity.md "API endpoints").
     *
     * @param  list<string>  $headers
     * @return array{status: int, content_type: string, location: ?string, headers: array<string, string>, body: mixed}
     */
    public static function comparable(Response $response, array $headers = ['Idempotent-Replayed']): array
    {
        if ($response->successful() && ! str_contains(strtolower($response->header('Content-Type')), 'json') && $response->status() !== 204) {
            $headers[] = 'Cache-Control';
        }

        $selected = [];
        foreach ($headers as $name) {
            $selected[$name] = $response->header($name);
        }

        return [
            'status' => $response->status(),
            'content_type' => strtolower(trim(explode(';', $response->header('Content-Type'))[0])),
            'location' => $response->header('Location') ?: null,
            'headers' => $selected,
            'body' => str_contains(strtolower($response->header('Content-Type')), 'json') ? $response->json() : $response->body(),
        ];
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function request(string $baseUrl, ?string $token, array $headers): PendingRequest
    {
        $request = Http::baseUrl($baseUrl)
            ->withHeaders([...$this->headers, ...$headers])
            ->withoutVerifying()
            ->withoutRedirecting()
            ->timeout(30);

        return $token !== null ? $request->withToken($token) : $request;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function options(string $method, array $body): array
    {
        if ($body === []) {
            return [];
        }

        return $method === 'GET' ? ['query' => $body] : ['json' => $body];
    }
}
