<?php

namespace App\Models;

use Database\Factories\ExchangeRateFetchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One run of the automatic exchange rate fetch (specs/005). Shared by all workspaces.
 */
#[Fillable(['status', 'source_updated_at', 'rates_saved', 'error'])]
class ExchangeRateFetch extends Model
{
    /** @use HasFactory<ExchangeRateFetchFactory> */
    use HasFactory;

    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_updated_at' => 'immutable_datetime',
            'rates_saved' => 'integer',
        ];
    }

    public static function latestSuccessful(): ?self
    {
        return self::query()->where('status', self::SUCCEEDED)->latest('id')->first();
    }
}
