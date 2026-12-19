<?php

namespace App\Support\Search;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Turns text into vectors of its meaning (config financly.semantic_search): with the built-in finance dictionary,
 * or through an OpenAI-compatible embeddings endpoint when one is configured.
 */
class Embeddings
{
    private const QUERY_TIMEOUT = 5;

    private const BATCH_TIMEOUT = 60;

    private const UNAVAILABLE_KEY = 'embeddings:unavailable';

    public function __construct(private ConceptEmbedder $concepts) {}

    public function enabled(): bool
    {
        return (bool) config('financly.semantic_search.enabled');
    }

    /**
     * Names what makes the vectors, so embeddings made by anything else can be told apart as stale.
     */
    public function model(): string
    {
        return $this->usesEndpoint() ? config('financly.semantic_search.model') : $this->concepts->model();
    }

    /**
     * One vector per text, in the same order; null for a text the built-in dictionary finds no meaning in.
     *
     * @param  list<string>  $texts
     * @return list<list<float>|null>
     */
    public function embed(array $texts, int $timeout = self::BATCH_TIMEOUT): array
    {
        if (! $this->usesEndpoint()) {
            return array_map($this->concepts->embed(...), $texts);
        }

        $response = Http::baseUrl(config('financly.semantic_search.url'))
            ->when(filled(config('financly.semantic_search.key')), fn (PendingRequest $request) => $request->withToken(config('financly.semantic_search.key')))
            ->timeout($timeout)
            ->acceptJson()
            ->post('embeddings', ['model' => config('financly.semantic_search.model'), 'input' => $texts])
            ->throw();

        $vectors = collect($response->json('data'))->sortBy('index')->pluck('embedding')->values()->all();

        if (count($vectors) !== count($texts)) {
            throw new RuntimeException('Embeddings endpoint returned '.count($vectors).' vectors for '.count($texts).' texts.');
        }

        return $vectors;
    }

    /**
     * The vector of a search term, or null when it has no meaning to search by: search by meaning is off,
     * the dictionary does not know the term, or the endpoint is unavailable. An endpoint failure is reported once
     * and the endpoint is left alone for a minute, so search keeps answering by keyword.
     *
     * @return list<float>|null
     */
    public function forQuery(string $term): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        if (! $this->usesEndpoint()) {
            return $this->concepts->embed($term);
        }

        if (Cache::has(self::UNAVAILABLE_KEY)) {
            return null;
        }

        $key = 'embeddings:query:'.hash('sha256', config('financly.semantic_search.model')."\n".mb_strtolower($term));

        try {
            return Cache::remember($key, now()->addDay(), fn (): array => $this->embed([$term], self::QUERY_TIMEOUT)[0]);
        } catch (Throwable $exception) {
            report($exception);
            Cache::put(self::UNAVAILABLE_KEY, true, now()->addMinute());

            return null;
        }
    }

    /**
     * Whether meanings come from an endpoint, which is slow enough to need a queue, or from the built-in dictionary.
     */
    public function usesEndpoint(): bool
    {
        return filled(config('financly.semantic_search.url'));
    }
}
