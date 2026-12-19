<?php

namespace App\Ledger;

use App\Enums\EntryKind;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Everything LedgerPoster needs to post one entry (contracts/ledger-poster.md).
 */
final readonly class PostingRequest
{
    /**
     * @param  list<PostingLine>  $lines
     */
    public function __construct(
        public Workspace $workspace,
        public CarbonImmutable $postedOn,
        public string $description,
        public array $lines,
        public ?User $actor = null,
        public EntryKind $kind = EntryKind::Manual,
        public ?Model $source = null,
    ) {}
}
