<div class="flex flex-col gap-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="flex flex-col gap-1">
            <h1 class="text-[30px] font-light">{{ __('nav.parties') }}</h1>
            <span class="text-[15px] text-ink-secondary">{{ __('parties.subtitle') }}</span>
        </div>
        @can('create', \App\Models\Party::class)
            <x-button wire:click="create">+ {{ __('parties.add') }}</x-button>
        @endcan
    </div>

    <x-card padding="p-4" class="flex flex-wrap items-center gap-2.5">
        <div class="flex h-11 min-w-[240px] flex-1 items-center gap-2 rounded-full border border-line bg-raised px-4">
            <svg class="size-[18px] text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
            <label for="party-search" class="sr-only">{{ __('parties.search') }}</label>
            <input id="party-search" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('parties.search') }}" class="min-w-0 flex-1 border-0 bg-transparent text-sm outline-none">
        </div>
        <label for="party-role" class="sr-only">{{ __('parties.role') }}</label>
        <x-select id="party-role" wire:model.live="role" size="md">
            <option value="">{{ __('parties.all_roles') }}</option>
            @foreach ($partyRoles as $partyRole)
                <option value="{{ $partyRole->value }}">{{ $partyRole->label() }}</option>
            @endforeach
        </x-select>
        <label class="flex h-11 items-center gap-2 rounded-full border border-line bg-raised px-4 text-sm">
            <input type="checkbox" wire:model.live="showArchived" class="accent-brand"> {{ __('parties.show_archived') }}
        </label>
    </x-card>

    <x-card padding="p-0" class="overflow-hidden">
        @if ($this->parties->isEmpty())
            <x-empty-state :title="$search !== '' ? __('parties.no_results', ['term' => $search]) : __('parties.empty_title')" icon="M12 4a4 4 0 1 0 0 8a4 4 0 1 0 0-8zM4 21a8 8 0 0 1 16 0">
                {{ $search !== '' ? __('parties.no_results_text') : __('parties.empty_text') }}
                @if ($search === '' && auth()->user()->can('create', \App\Models\Party::class))
                    <x-slot:action><x-button wire:click="create">{{ __('parties.add') }}</x-button></x-slot:action>
                @endif
            </x-empty-state>
        @else
            <x-table stacked>
                <thead class="max-sm:hidden">
                    <tr class="text-xs font-bold text-ink-muted">
                        <th class="border-b border-line px-5 py-2.5 text-start">{{ __('parties.name') }}</th>
                        <th class="border-b border-line px-3 py-2.5 text-start">{{ __('parties.roles') }}</th>
                        <th class="border-b border-line px-3 py-2.5 text-start">{{ __('parties.contact') }}</th>
                        <th class="border-b border-line px-5 py-2.5"><span class="sr-only">{{ __('members.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody class="block sm:table-row-group">
                    @foreach ($this->parties as $party)
                        <tr wire:key="party-{{ $party->id }}" class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2 border-b border-subtle px-4 py-3.5 last:border-b-0 sm:table-row sm:p-0">
                            <td class="col-start-1 row-start-1 min-w-0 sm:px-5 sm:py-3">
                                <span class="flex flex-col"><span class="font-bold">{{ $party->name }}</span><span class="text-xs text-ink-muted">{{ $party->kind->label() }}</span></span>
                            </td>
                            <td @class(['col-span-2 row-start-2 sm:px-3 sm:py-3', 'max-sm:hidden' => blank($party->roles)])>
                                <span class="flex flex-wrap gap-1">
                                    @foreach ($party->roles as $partyRole)
                                        <x-pill>{{ $partyRole->label() }}</x-pill>
                                    @endforeach
                                </span>
                            </td>
                            <td @class(['col-span-2 row-start-3 text-xs text-ink-secondary sm:px-3 sm:py-3 sm:text-sm', 'max-sm:hidden' => blank($party->phone) && blank($party->email)])><span class="flex flex-wrap gap-x-3 sm:flex-col"><span dir="ltr">{{ $party->phone }}</span><span dir="ltr">{{ $party->email }}</span></span></td>
                            <td class="col-start-2 row-start-1 text-end sm:px-5 sm:py-3">
                                <span class="inline-flex gap-2">
                                    @can('update', $party)
                                        <x-button variant="secondary" size="sm" wire:click="edit({{ $party->id }})">{{ __('parties.edit') }}</x-button>
                                    @endcan
                                    @can('archive', $party)
                                        @if ($party->isArchived())
                                            <x-button variant="ghost" size="sm" wire:click="restore({{ $party->id }})">{{ __('parties.restore') }}</x-button>
                                        @else
                                            <x-button variant="ghost" size="sm" wire:click="archive({{ $party->id }})">{{ __('parties.archive') }}</x-button>
                                        @endif
                                    @endcan
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-table>
            <div class="px-5 py-3">{{ $this->parties->links() }}</div>
        @endif
    </x-card>

    <x-dialog name="party" :title="$editingId ? __('parties.edit') : __('parties.add')">
        <form wire:submit="save" class="flex flex-col gap-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-select :label="__('parties.kind')" name="form.kind" wire:model="form.kind">
                    @foreach (\App\Enums\PartyKind::cases() as $kind)
                        <option value="{{ $kind->value }}">{{ $kind->label() }}</option>
                    @endforeach
                </x-select>
                <x-input :label="__('parties.name')" name="form.name" wire:model="form.name" />
                <x-input :label="__('parties.phone')" name="form.phone" wire:model="form.phone" type="tel" dir="ltr" />
                <x-input :label="__('parties.email')" name="form.email" wire:model="form.email" type="email" dir="ltr" />
            </div>
            <fieldset class="flex flex-col gap-2">
                <legend class="pb-2 text-sm font-bold">{{ __('parties.roles') }}</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ($partyRoles as $partyRole)
                        <label class="flex items-center gap-2 rounded-lg border border-line px-3 py-2 text-sm">
                            <input type="checkbox" wire:model="form.roles" value="{{ $partyRole->value }}" class="accent-brand"> {{ $partyRole->label() }}
                        </label>
                    @endforeach
                </div>
                @error('form.roles') <p class="text-sm text-danger">{{ $message }}</p> @enderror
            </fieldset>

            @if ($duplicates !== [])
                <x-alert tone="warning" :title="__('parties.duplicate_title')">
                    {{ __('parties.duplicate_text', ['names' => implode('، ', $duplicates)]) }}
                </x-alert>
            @endif

            <div class="flex justify-end gap-2">
                <x-button variant="secondary" x-on:click="$dispatch('close-dialog')">{{ __('members.cancel') }}</x-button>
                @if ($duplicates !== [])
                    <x-button wire:click="save(true)">{{ __('parties.save_anyway') }}</x-button>
                @else
                    <x-button type="submit">{{ __('settings.save') }}</x-button>
                @endif
            </div>
        </form>
    </x-dialog>
</div>
