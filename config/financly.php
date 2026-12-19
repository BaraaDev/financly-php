<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Financial Day Timezone
    |--------------------------------------------------------------------------
    |
    | The timezone that decides "today" for account balances, scheduled (future-dated) transactions
    | and the daily recurring process (specs/004 research R8). Dates are stored without a time, so
    | only this setting decides when a new financial day starts.
    |
    */

    'timezone' => env('FINANCLY_TIMEZONE', 'Africa/Cairo'),

    /*
    |--------------------------------------------------------------------------
    | Search by Meaning
    |--------------------------------------------------------------------------
    |
    | Transaction search also matches by meaning ("أكل" finds "مطعم"). Meanings come from the built-in
    | finance dictionary (resources/search/concepts.json), which needs no model and no service.
    | Set a URL to use an OpenAI-compatible /embeddings endpoint instead; its model must return 1024
    | dimensions, the size of transaction_embeddings.embedding. A match needs at least the minimum
    | cosine similarity (0–1). When disabled, search stays keyword-only.
    |
    */

    'semantic_search' => [
        'enabled' => (bool) env('SEMANTIC_SEARCH_ENABLED', true),
        'url' => env('SEMANTIC_SEARCH_URL'),
        'key' => env('SEMANTIC_SEARCH_KEY'),
        'model' => env('SEMANTIC_SEARCH_MODEL', 'bge-m3'),
        'min_similarity' => (float) env('SEMANTIC_SEARCH_MIN_SIMILARITY', 0.5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Benchmark Dataset (spec 008)
    |--------------------------------------------------------------------------
    |
    | Used only by Database\Seeders\BenchmarkSeeder and the financly:benchmark command. The scale
    | multiplies the seed counts, the anchor is the "today" the dataset is built around (default:
    | the current financial day), the tokens file receives one API token per bench user, and each
    | run writes its report to a timestamped folder under the output path.
    |
    */

    'benchmark' => [
        'scale' => (float) env('BENCH_SCALE', 1),
        'anchor' => env('BENCH_ANCHOR'),
        'tokens_path' => env('BENCH_TOKENS_PATH', storage_path('benchmarks/tokens.json')),
        'output_path' => env('BENCH_OUTPUT_PATH', storage_path('benchmarks')),
    ],

];
