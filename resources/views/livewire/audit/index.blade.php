<div class="flex flex-col gap-5">
    <div class="flex flex-col gap-1">
        <h1 class="text-[30px] font-light">{{ __('nav.audit') }}</h1>
        <span class="text-[15px] text-ink-secondary">{{ __('audit.subtitle') }}</span>
    </div>

    <x-card padding="p-4" class="flex flex-wrap gap-2.5">
        <label for="audit-event" class="sr-only">{{ __('audit.event') }}</label>
        <x-select id="audit-event" wire:model.live="event" size="md">
            <option value="">{{ __('audit.all_events') }}</option>
            @foreach ($events as $eventName)
                <option value="{{ $eventName }}">{{ __('audit.events.'.$eventName) }}</option>
            @endforeach
        </x-select>
        <label for="audit-type" class="sr-only">{{ __('audit.record') }}</label>
        <x-select id="audit-type" wire:model.live="type" size="md">
            <option value="">{{ __('audit.all_records') }}</option>
            @foreach (array_keys(\App\Livewire\Audit\Index::TYPES) as $typeKey)
                <option value="{{ $typeKey }}">{{ __('audit.type.'.$typeKey) }}</option>
            @endforeach
        </x-select>
        <label for="audit-user" class="sr-only">{{ __('audit.user') }}</label>
        <x-select id="audit-user" wire:model.live="userId" size="md">
            <option value="">{{ __('audit.all_users') }}</option>
            @foreach ($this->users as $auditUser)
                <option value="{{ $auditUser->id }}">{{ $auditUser->name }}</option>
            @endforeach
        </x-select>
    </x-card>

    <x-card padding="p-0" class="overflow-hidden">
        @if ($this->records->isEmpty())
            <x-empty-state :title="__('audit.empty')" icon="M12 8v4l3 2M12 3a9 9 0 1 0 0 18a9 9 0 1 0 0-18z" />
        @else
            <x-table stacked>
                <thead class="max-sm:hidden">
                    <tr class="text-xs font-bold text-ink-muted">
                        <th class="border-b border-line px-5 py-2.5 text-start">{{ __('audit.when') }}</th>
                        <th class="border-b border-line px-3 py-2.5 text-start">{{ __('audit.user') }}</th>
                        <th class="border-b border-line px-3 py-2.5 text-start">{{ __('audit.event') }}</th>
                        <th class="border-b border-line px-5 py-2.5 text-start">{{ __('audit.changes') }}</th>
                    </tr>
                </thead>
                <tbody class="block sm:table-row-group">
                    @foreach ($this->records as $record)
                        <tr wire:key="audit-{{ $record->id }}" class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2 border-b border-subtle px-4 py-3.5 align-top last:border-b-0 sm:table-row sm:p-0">
                            <td class="col-start-2 row-start-1 text-xs text-ink-secondary sm:px-5 sm:py-3 sm:text-sm">{{ $record->created_at->diffForHumans() }}</td>
                            <td class="col-start-1 row-start-1 min-w-0 truncate font-bold sm:px-3 sm:py-3">{{ $record->user?->name ?? __('audit.system') }}</td>
                            <td class="col-span-2 row-start-2 sm:px-3 sm:py-3">
                                <span class="flex flex-col gap-1 max-sm:flex-row max-sm:flex-wrap max-sm:items-center max-sm:gap-2">
                                    <x-pill>{{ __('audit.events.'.$record->event) }}</x-pill>
                                    <span class="text-xs text-ink-muted">{{ $this->typeLabel($record->auditable_type) }} #{{ $record->auditable_id }}</span>
                                </span>
                            </td>
                            <td class="col-span-2 row-start-3 min-w-0 text-xs [overflow-wrap:anywhere] max-sm:[&:not(:has([dir]))]:hidden sm:px-5 sm:py-3">
                                <span class="flex flex-col gap-1">
                                    @foreach (($record->new_values ?? $record->old_values ?? []) as $attribute => $value)
                                        @continue(in_array($attribute, ['id', 'workspace_id', 'ulid'], true))
                                        <span dir="auto">
                                            <span class="font-bold text-ink-secondary">{{ $attribute }}:</span>
                                            @if ($record->old_values !== null && $record->new_values !== null)
                                                <span class="text-ink-muted line-through">{{ is_array($record->old_values[$attribute] ?? null) ? json_encode($record->old_values[$attribute], JSON_UNESCAPED_UNICODE) : ($record->old_values[$attribute] ?? '—') }}</span> →
                                            @endif
                                            <span>{{ is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value }}</span>
                                        </span>
                                    @endforeach
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-table>
            <div class="px-5 py-3">{{ $this->records->links() }}</div>
        @endif
    </x-card>
</div>
