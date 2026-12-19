<?php

namespace Tests\Contract;

use Illuminate\Http\Client\Response;

/**
 * One request sent to both editions, with both responses before and after normalization.
 */
final readonly class ParityExchange
{
    public function __construct(
        public string $method,
        public string $path,
        public Response $php,
        public Response $rust,
        public mixed $normalizedPhp,
        public mixed $normalizedRust,
    ) {}

    /**
     * The decoded PHP body, for building the next request of a chain (its IDs are mapped automatically).
     */
    public function json(?string $key = null): mixed
    {
        return $this->php->json($key);
    }
}
