<?php

namespace App\Support\Search;

use App\Support\NameNormalizer;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

/**
 * Turns text into a vector of its meaning without any model or service.
 *
 * A hand-written dictionary (resources/search/concepts.json) lists the words and phrases of each finance concept,
 * in formal Arabic, Egyptian Arabic and English. A text means the concepts whose words it uses: each concept is one
 * dimension, and a concept also lights up its parent, which is what puts "groceries" near "food" and far from "fuel".
 *
 * Editing the dictionary changes model(), so every stored embedding is stale until financly:embed-transactions runs.
 * The Rust edition reads a byte-identical copy of the dictionary and must weigh every text the same way.
 */
class ConceptEmbedder
{
    /**
     * The width of transaction_embeddings.embedding.
     */
    public const DIMENSIONS = 1024;

    private const OWN_WEIGHT = 10;

    private const PARENT_WEIGHT = 8;

    private const LONGEST_PHRASE = 3;

    private const SHORTEST_STEM = 3;

    /**
     * The article, alone and behind a one-letter preposition, and "and".
     */
    private const ARABIC_PREFIXES = ['وال', 'بال', 'كال', 'فال', 'لل', 'ال', 'و'];

    /**
     * Letters Egyptians borrow for sounds Arabic lacks, and the letter each one stands in for.
     */
    private const BORROWED_LETTERS = ['چ' => 'ج', 'ڤ' => 'ف', 'پ' => 'ب', 'گ' => 'ج'];

    private string $model;

    /** @var array<string, int> */
    private array $dimensions = [];

    /** @var array<string, ?string> */
    private array $parents = [];

    /** @var array<string, string> the concept each word or phrase belongs to */
    private array $terms = [];

    public function __construct()
    {
        $dictionary = File::get(resource_path('search/concepts.json'));

        $this->model = 'concepts-'.substr(hash('sha256', $dictionary), 0, 12);

        foreach (json_decode($dictionary, true, flags: JSON_THROW_ON_ERROR)['concepts'] as $concept) {
            $this->dimensions[$concept['name']] = count($this->dimensions);
            $this->parents[$concept['name']] = $concept['parent'];

            foreach ($concept['terms'] as $term) {
                $this->terms[implode(' ', $this->wordsOf($term))] = $concept['name'];
            }
        }
    }

    /**
     * Names this dictionary, the way a model name names a model.
     */
    public function model(): string
    {
        return $this->model;
    }

    /**
     * @return list<float>|null null when the text speaks of nothing the dictionary knows
     */
    public function embed(string $text): ?array
    {
        $weights = $this->conceptsIn($text);

        if ($weights === []) {
            return null;
        }

        $vector = array_fill(0, self::DIMENSIONS, 0.0);

        foreach ($weights as $concept => $weight) {
            $vector[$this->dimensions[$concept]] = (float) $weight;
        }

        return $vector;
    }

    /**
     * The concepts a text speaks of and how strongly, reading the longest phrase the dictionary knows at each word.
     *
     * @return array<string, int>
     */
    public function conceptsIn(string $text): array
    {
        $words = $this->wordsOf($text);
        $weights = [];
        $position = 0;

        while ($position < count($words)) {
            $concept = null;

            for ($length = min(self::LONGEST_PHRASE, count($words) - $position); $length > 0; $length--) {
                $concept = $this->terms[implode(' ', array_slice($words, $position, $length))] ?? null;

                if ($concept !== null) {
                    break;
                }
            }

            if ($concept === null) {
                $position++;

                continue;
            }

            $weights[$concept] = self::OWN_WEIGHT;
            $parent = $this->parents[$concept];

            if ($parent !== null) {
                $weights[$parent] = max($weights[$parent] ?? 0, self::PARENT_WEIGHT);
            }

            $position += $length;
        }

        return $weights;
    }

    /**
     * @return list<string>
     */
    private function wordsOf(string $text): array
    {
        $letters = strtr(NameNormalizer::normalize($text), self::BORROWED_LETTERS);
        $words = preg_split('/[^a-z0-9\x{0621}-\x{064A}]+/u', $letters, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_map($this->stemOf(...), $words);
    }

    /**
     * A Latin word loses its plural "s"; an Arabic word loses its article and "and", for as long as a word is left.
     */
    private function stemOf(string $word): string
    {
        if (ord($word[0]) < 0x80) {
            return strlen($word) > 3 && str_ends_with($word, 's') ? substr($word, 0, -1) : $word;
        }

        do {
            $prefix = Arr::first(
                self::ARABIC_PREFIXES,
                fn (string $prefix): bool => str_starts_with($word, $prefix) && mb_strlen($word) - mb_strlen($prefix) >= self::SHORTEST_STEM,
            );

            $word = $prefix === null ? $word : mb_substr($word, mb_strlen($prefix));
        } while ($prefix !== null);

        return $word;
    }
}
