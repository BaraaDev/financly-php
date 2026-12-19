<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PartyRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\PartyResource;
use App\Models\Party;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PartyController extends Controller
{
    /**
     * People and organizations of the workspace, cursor-paginated.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Party::class);

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:160'],
            'role' => ['nullable', Rule::enum(PartyRole::class)],
            'archived' => ['nullable', 'boolean'],
        ]);

        $parties = Party::query()
            ->when($request->boolean('archived'), fn ($query) => $query->archived(), fn ($query) => $query->active())
            ->when(isset($validated['role']), fn ($query) => $query->withRole(PartyRole::from($validated['role'])))
            ->search($validated['q'] ?? null)
            ->orderBy('id')
            ->cursorPaginate(25);

        return PartyResource::collection($parties);
    }
}
