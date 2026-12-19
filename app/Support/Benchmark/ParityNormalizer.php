<?php

namespace App\Support\Benchmark;

/**
 * Makes a PHP response and a Rust response comparable (spec 008, contracts/parity.md "Normalization").
 *
 * Generated IDs, UUIDs, timestamps, tokens, signed URLs, base URLs and temporary file names become
 * placeholders that keep their presence and type. IDs seen in a response are remembered, so the
 * PHP ID in a later request can be replaced with the Rust ID of the same record (create → show → update).
 */
final class ParityNormalizer
{
    /**
     * Keys whose values are generated per edition and compared by presence and type only.
     *
     * @var list<string>
     */
    public const TIMESTAMP_KEYS = ['created_at', 'updated_at', 'last_used_at'];

    /**
     * @var list<string>
     */
    public const TOKEN_KEYS = ['token', 'plain_text_token', 'access_token'];

    private const UUID_PATTERN = '/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b/i';

    private const TEMPORARY_FILE_PATTERN = '#(/tmp/|livewire-tmp/)[A-Za-z0-9._-]+#';

    private const SIGNATURE_PATTERN = '/([?&](?:signature|expires)=)[^&"\s]+/';

    /**
     * PHP ID => Rust ID, in the order they were first seen.
     *
     * @var array<string, string>
     */
    private array $phpToRust = [];

    /**
     * @var array<string, string>
     */
    private array $rustToPhp = [];

    /**
     * PHP ID => placeholder number.
     *
     * @var array<string, int>
     */
    private array $placeholders = [];

    public function __construct(
        private string $phpBaseUrl = '',
        private string $rustBaseUrl = '',
    ) {
        $this->phpBaseUrl = rtrim($this->phpBaseUrl, '/');
        $this->rustBaseUrl = rtrim($this->rustBaseUrl, '/');
    }

    /**
     * Normalize both decoded bodies (or header values) together, learning the ID pairs they contain.
     *
     * @return array{0: mixed, 1: mixed}
     */
    public function normalizePair(mixed $php, mixed $rust, string $key = ''): array
    {
        $this->learn($php, $rust, $key);

        return [$this->normalize($php, 'php', $key), $this->normalize($rust, 'rust', $key)];
    }

    /**
     * Replace the PHP IDs in a request path or body with the Rust IDs of the same records.
     */
    public function toRust(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->toRust($item), $value);
        }

        if (is_string($value) || is_int($value)) {
            $string = (string) $value;

            if (isset($this->phpToRust[$string])) {
                return is_int($value) && is_numeric($this->phpToRust[$string]) ? (int) $this->phpToRust[$string] : $this->phpToRust[$string];
            }

            return is_string($value) && $this->phpToRust !== [] ? strtr($value, $this->sortedForReplacement($this->phpToRust)) : $value;
        }

        return $value;
    }

    /**
     * Record that a PHP ID and a Rust ID name the same record.
     */
    public function map(string|int $phpId, string|int $rustId): void
    {
        $php = (string) $phpId;
        $rust = (string) $rustId;

        if (isset($this->phpToRust[$php])) {
            return;
        }

        $this->phpToRust[$php] = $rust;
        $this->rustToPhp[$rust] ??= $php;
        $this->placeholders[$php] ??= count($this->placeholders) + 1;
    }

    /**
     * @return array<string, string>
     */
    public function mappings(): array
    {
        return $this->phpToRust;
    }

    /**
     * Walk both values in step and pair up the scalars found under ID keys.
     */
    private function learn(mixed $php, mixed $rust, string $key): void
    {
        if (is_array($php) && is_array($rust)) {
            foreach ($php as $childKey => $child) {
                if (array_key_exists($childKey, $rust)) {
                    $this->learn($child, $rust[$childKey], is_string($childKey) ? $childKey : $key);
                }
            }

            return;
        }

        if (self::isIdKey($key) && (is_string($php) || is_int($php)) && (is_string($rust) || is_int($rust)) && (string) $php !== (string) $rust) {
            $this->map($php, $rust);
        }
    }

    private function normalize(mixed $value, string $edition, string $key): mixed
    {
        if (is_array($value)) {
            $normalized = [];

            foreach ($value as $childKey => $child) {
                $normalized[$childKey] = $this->normalize($child, $edition, is_string($childKey) ? $childKey : $key);
            }

            return $normalized;
        }

        if ($value === null || is_bool($value) || is_float($value)) {
            return $value;
        }

        if (in_array($key, self::TIMESTAMP_KEYS, true)) {
            return '<timestamp:'.get_debug_type($value).'>';
        }

        if (in_array($key, self::TOKEN_KEYS, true)) {
            return '<token:'.get_debug_type($value).'>';
        }

        $phpId = $edition === 'php' ? (string) $value : ($this->rustToPhp[(string) $value] ?? null);

        if ($phpId !== null && isset($this->placeholders[$phpId]) && (self::isIdKey($key) || strlen((string) $value) >= 8)) {
            return '<id:'.get_debug_type($value).':'.$this->placeholders[$phpId].'>';
        }

        return is_string($value) ? $this->normalizeString($value, $edition) : $value;
    }

    private function normalizeString(string $value, string $edition): string
    {
        $baseUrl = $edition === 'php' ? $this->phpBaseUrl : $this->rustBaseUrl;

        if ($baseUrl !== '') {
            $value = str_replace($baseUrl, '<base-url>', $value);
        }

        $known = $edition === 'php'
            ? array_map(fn (int $number): string => "<id:{$number}>", $this->placeholders)
            : array_filter(array_map(fn (string $phpId): ?string => isset($this->placeholders[$phpId]) ? "<id:{$this->placeholders[$phpId]}>" : null, $this->rustToPhp));

        if ($known !== []) {
            $value = strtr($value, $this->sortedForReplacement(array_map('strval', $known)));
        }

        $value = (string) preg_replace(self::SIGNATURE_PATTERN, '$1<signature>', $value);
        $value = (string) preg_replace(self::UUID_PATTERN, '<uuid>', $value);

        return (string) preg_replace(self::TEMPORARY_FILE_PATTERN, '$1<temporary-file>', $value);
    }

    /**
     * Longest keys first, so an ID is never replaced inside a longer one; numeric IDs are only replaced as path segments.
     *
     * @param  array<string|int, string>  $replacements
     * @return array<string, string>
     */
    private function sortedForReplacement(array $replacements): array
    {
        $result = [];

        foreach ($replacements as $from => $to) {
            $from = (string) $from;

            if (ctype_digit($from)) {
                $result["/{$from}/"] = "/{$to}/";
                $result["/{$from}"] = "/{$to}";

                continue;
            }

            if (strlen($from) >= 8) {
                $result[$from] = $to;
            }
        }

        uksort($result, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $result;
    }

    public static function isIdKey(string $key): bool
    {
        return in_array($key, ['id', 'ulid', 'uuid'], true) || str_ends_with($key, '_id');
    }
}
