<?php

namespace App\Support\Benchmark;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The benchmark scenarios of tests/Benchmark/scenarios.php: filtering by key globs, placeholder
 * rendering (the same rules as tests/Benchmark/k6/lib/checks.js) and the JSON export for k6.
 */
final class Scenarios
{
    /**
     * Every defined scenario, so the parts of a mixed scenario resolve even when they were filtered out.
     *
     * @var array<string, array<string, mixed>>
     */
    public readonly array $all;

    /**
     * @param  array<string, array<string, mixed>>  $definitions
     * @param  array<string, array<string, mixed>>|null  $all
     */
    public function __construct(public readonly array $definitions, ?array $all = null)
    {
        $this->all = $all ?? $definitions;
    }

    public static function load(?string $path = null): self
    {
        $path ??= base_path('tests/Benchmark/scenarios.php');

        return new self(require $path);
    }

    /**
     * Keep the scenarios whose key matches one of the comma-separated globs, such as "api.*,web.dashboard".
     */
    public function matching(?string $patterns): self
    {
        $globs = array_filter(array_map('trim', explode(',', $patterns ?: '*')));

        return new self(array_filter(
            $this->definitions,
            fn (string $key): bool => collect($globs)->contains(fn (string $glob): bool => Str::is($glob, $key)),
            ARRAY_FILTER_USE_KEY,
        ), $this->all);
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->definitions);
    }

    /**
     * @return array<string, mixed>
     */
    public function get(string $key): array
    {
        return $this->definitions[$key] ?? throw new InvalidArgumentException("Unknown benchmark scenario [{$key}].");
    }

    /**
     * Read-only scenarios first, then writes, and the token-revoking one last, so one database state serves the whole pass.
     *
     * @return list<string>
     */
    public function correctnessOrder(): array
    {
        $keys = $this->keys();

        usort($keys, fn (string $a, string $b): int => [$this->rank($a), $a] <=> [$this->rank($b), $b]);

        return $keys;
    }

    /**
     * Requests of a scenario; a mixed scenario returns the requests of its weighted parts in order.
     *
     * @return list<array<string, mixed>>
     */
    public function requestsOf(string $key): array
    {
        $scenario = $this->get($key);

        if (($scenario['kind'] ?? null) !== 'mixed') {
            return $scenario['requests'];
        }

        return array_merge(...array_map(fn (array $part): array => $this->all[$part['scenario']]['requests'], $scenario['mix']));
    }

    /**
     * The selected scenarios as k6 reads them: mixed scenarios carry the requests of their parts.
     *
     * @return array<string, array<string, mixed>>
     */
    public function forK6(): array
    {
        $all = $this->all;

        return array_map(function (array $scenario) use ($all): array {
            if (($scenario['kind'] ?? null) === 'mixed') {
                $scenario['mix'] = array_map(fn (array $part): array => [
                    ...$part,
                    'auth' => $all[$part['scenario']]['auth'],
                    'requests' => $all[$part['scenario']]['requests'],
                ], $scenario['mix']);
            }

            return $scenario;
        }, $this->definitions);
    }

    /**
     * The placeholder values of one bench user: its record keys from tokens.json plus generated values.
     *
     * @param  array<string, mixed>  $tokens  the decoded tokens.json
     * @return array<string, mixed>
     */
    public static function variablesFor(array $tokens, int $userIndex = 0): array
    {
        $owners = array_values(array_filter($tokens['users'] ?? [], fn (array $user): bool => (bool) ($user['owner'] ?? false)));
        $user = $owners[$userIndex % max(1, count($owners))] ?? throw new InvalidArgumentException('tokens.json has no workspace owners.');
        $fixtures = collect($tokens['workspaces'] ?? [])->firstWhere('workspace', $user['workspace']) ?? [];
        $anchor = (string) ($tokens['anchor'] ?? now()->toDateString());

        return [
            ...$fixtures,
            'email' => $user['email'],
            'password' => $user['password'],
            'token' => $user['token'],
            'today' => $anchor,
            'rate_day' => substr($anchor, 0, 8).'01',
        ];
    }

    /**
     * Replace {placeholders}: a string that is exactly one placeholder keeps the value's type.
     *
     * @param  array<string, mixed>  $variables
     */
    public static function render(mixed $template, array $variables): mixed
    {
        if (is_array($template)) {
            return array_map(fn (mixed $value): mixed => self::render($value, $variables), $template);
        }

        if (! is_string($template)) {
            return $template;
        }

        if (preg_match('/^\{(\w+)\}$/', $template, $match) === 1) {
            return self::value($match[1], $variables) ?? $template;
        }

        return (string) preg_replace_callback('/\{(\w+)\}/', fn (array $match): string => (string) (self::value($match[1], $variables) ?? $match[0]), $template);
    }

    /**
     * @param  array<string, mixed>  $variables
     */
    private static function value(string $name, array $variables): mixed
    {
        return match ($name) {
            'uuid' => (string) Str::uuid(),
            'unique' => Str::lower(Str::random(10)),
            default => $variables[$name] ?? null,
        };
    }

    private function rank(string $key): int
    {
        $scenario = $this->definitions[$key];

        return match (true) {
            $key === 'api.auth.token.destroy' => 3,
            (bool) ($scenario['writes'] ?? false) => 2,
            ($scenario['kind'] ?? null) === 'mixed' => 2,
            default => 1,
        };
    }
}
