<?php

use App\Support\Search\ConceptEmbedder;

/**
 * How close two texts are in meaning, from 0 (nothing in common) to 1 (the same meaning).
 */
function closeness(string $one, string $other): float
{
    $embedder = app(ConceptEmbedder::class);
    [$a, $b] = [$embedder->embed($one), $embedder->embed($other)];
    $dot = array_sum(array_map(fn (float $x, float $y): float => $x * $y, $a, $b));
    $length = fn (array $vector): float => sqrt(array_sum(array_map(fn (float $x): float => $x * $x, $vector)));

    return $dot / ($length($a) * $length($b));
}

it('gives different words for the same thing the same meaning', function (string $one, string $other) {
    expect(closeness($one, $other))->toEqualWithDelta(1.0, 0.0001);
})->with([
    'a taxi and an Uber ride' => ['تاكسي', 'أوبر'],
    'Egyptian and formal Arabic' => ['عربية', 'سيارة'],
    'Arabic and English' => ['راتب', 'salary'],
]);

it('puts a kind of thing near its family and away from everything else', function () {
    expect(closeness('أكل', 'مطعم'))->toBeGreaterThan(0.5)
        ->and(closeness('بقالة', 'مطعم'))->toBeLessThan(0.5)
        ->and(closeness('أكل', 'بنزين'))->toBe(0.0);
});

it('reads words the way people write them', function (string $text, array $concepts) {
    expect(app(ConceptEmbedder::class)->conceptsIn($text))->toBe($concepts);
})->with([
    'the article and "and"' => ['والمواصلات', ['transport' => 10]],
    'a preposition with the article' => ['بالتقسيط', ['installments' => 10, 'debt' => 8]],
    'the article before a word that starts with one' => ['الألعاب', ['outings' => 10, 'entertainment' => 8]],
    'vowel marks and hamza' => ['إِيجَار', ['rent' => 10, 'housing' => 8]],
    'a borrowed letter' => ['چيم', ['fitness' => 10, 'health' => 8]],
    'an English plural in capitals' => ['RESTAURANTS', ['restaurants' => 10, 'food' => 8]],
    'punctuation between words' => ['مطعم · غداء عمل', ['restaurants' => 10, 'food' => 10]],
]);

it('reads a phrase as one meaning, not as its words', function (string $phrase, array $concepts) {
    expect(app(ConceptEmbedder::class)->conceptsIn($phrase))->toBe($concepts);
})->with([
    'cat food is for the pet' => ['أكل القطط', ['pets' => 10]],
    'a mobile wallet is not a phone bill' => ['فودافون كاش', ['transfers' => 10, 'banking' => 8]],
    'a gym membership is not a subscription' => ['اشتراك الجيم', ['fitness' => 10, 'health' => 8]],
]);

it('finds no meaning in text the dictionary does not know', function () {
    expect(app(ConceptEmbedder::class)->embed('زعبولة 4821 xyz'))->toBeNull();
});

it('gives each concept its own dimension, in dictionary order', function () {
    $vector = app(ConceptEmbedder::class)->embed('سوبر ماركت');

    expect($vector)->toHaveCount(ConceptEmbedder::DIMENSIONS)
        ->and(array_filter($vector))->toBe([0 => 8.0, 1 => 10.0]);
});

it('understands every term of the dictionary as its own concept', function () {
    $embedder = app(ConceptEmbedder::class);
    $misread = [];

    foreach (json_decode(file_get_contents(resource_path('search/concepts.json')), true)['concepts'] as $concept) {
        foreach ($concept['terms'] as $term) {
            if (($embedder->conceptsIn($term)[$concept['name']] ?? null) !== 10) {
                $misread[] = "{$concept['name']}: {$term}";
            }
        }
    }

    expect($misread)->toBe([]);
});
