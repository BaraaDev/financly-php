<?php

namespace App\Support\Money;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The latest USD-based rates from ExchangeRate-API's open access endpoint (specs/005 contracts/source-response.md).
 */
class ExchangeRateSource
{
    /**
     * @return array{updated_at: ?CarbonImmutable, rates: array<string, BigDecimal>}
     *
     * @throws RuntimeException with the reason when the source cannot be used
     */
    public function fetch(): array
    {
        try {
            $response = Http::timeout(config('services.exchange_rates.timeout'))
                ->retry(2, 500)
                ->acceptJson()
                ->get(config('services.exchange_rates.url'));
        } catch (ConnectionException|RequestException $exception) {
            throw new RuntimeException('Source request failed: '.$exception->getMessage(), previous: $exception);
        }

        $body = $response->json();

        if (! is_array($body) || ! is_array($body['rates'] ?? null) || $body['rates'] === []) {
            throw new RuntimeException('Source returned no usable rates.');
        }

        if (($body['result'] ?? null) !== 'success') {
            throw new RuntimeException('Source result was "'.($body['result'] ?? 'missing').'".');
        }

        if (($body['base_code'] ?? null) !== 'USD') {
            throw new RuntimeException('Source base was "'.($body['base_code'] ?? 'missing').'", expected USD.');
        }

        $rates = [];

        foreach ($body['rates'] as $currency => $value) {
            if (! is_string($currency) || ! is_numeric($value) || $value <= 0) {
                throw new RuntimeException("Source returned invalid rates for {$currency}.");
            }

            $rates[$currency] = BigDecimal::of((string) $value);
        }

        return [
            'updated_at' => isset($body['time_last_update_unix']) ? CarbonImmutable::createFromTimestamp((int) $body['time_last_update_unix']) : null,
            'rates' => $rates,
        ];
    }
}
