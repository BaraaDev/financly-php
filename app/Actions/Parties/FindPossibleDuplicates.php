<?php

namespace App\Actions\Parties;

use App\Models\Party;
use App\Models\Workspace;
use App\Support\NameNormalizer;
use Illuminate\Support\Collection;

class FindPossibleDuplicates
{
    /**
     * Parties with the same normalized name or the same phone (FR-027). A warning only; it never blocks saving.
     *
     * @return Collection<int, Party>
     */
    public function handle(Workspace $workspace, string $name, ?string $phone, ?int $exceptId = null): Collection
    {
        $normalizedPhone = NameNormalizer::phone($phone);

        return Party::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->where(function ($query) use ($name, $normalizedPhone): void {
                $query->where('normalized_name', NameNormalizer::normalize($name));

                if ($normalizedPhone !== null) {
                    $query->orWhere('phone', $normalizedPhone);
                }
            })
            ->limit(5)
            ->get();
    }
}
