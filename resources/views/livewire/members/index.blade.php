<div class="flex flex-col gap-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="flex flex-col gap-1">
            <h1 class="text-[30px] font-light">{{ __('nav.members') }}</h1>
            <span class="text-[15px] text-ink-secondary">{{ trans_choice('members.summary', $this->members->count(), ['count' => $this->members->count(), 'pending' => $this->invitations->count()]) }}</span>
        </div>
        @can('invite', [\App\Models\Membership::class, $workspace])
            <x-button x-on:click="$dispatch('open-dialog', 'invite')">+ {{ __('members.invite') }}</x-button>
        @endcan
    </div>

    <x-card padding="p-0" class="overflow-hidden">
        <x-table stacked>
            <thead class="max-sm:hidden">
                <tr class="text-start text-xs font-bold text-ink-muted">
                    <th class="border-b border-line px-5 py-2.5 text-start">{{ __('members.member') }}</th>
                    <th class="border-b border-line px-3 py-2.5 text-start">{{ __('members.role') }}</th>
                    <th class="border-b border-line px-3 py-2.5 text-start">{{ __('members.status') }}</th>
                    <th class="border-b border-line px-5 py-2.5"><span class="sr-only">{{ __('members.actions') }}</span></th>
                </tr>
            </thead>
            <tbody class="block sm:table-row-group">
                @foreach ($this->members as $member)
                    @php($isOwner = $member->user_id === $workspace->owner_id)
                    <tr wire:key="member-{{ $member->id }}" class="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-subtle px-4 py-3.5 last:border-b-0 max-sm:before:order-2 max-sm:before:basis-full max-sm:before:content-[''] sm:table-row sm:p-0">
                        <td class="order-1 min-w-0 flex-1 sm:px-5 sm:py-3">
                            <span class="flex items-center gap-2.5">
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-info-bg font-bold text-info">{{ mb_substr($member->user->name, 0, 1) }}</span>
                                <span class="flex min-w-0 flex-col"><span class="truncate font-bold">{{ $member->user->name }}</span><span class="truncate text-xs text-ink-muted" dir="ltr">{{ $member->user->email }}</span></span>
                            </span>
                        </td>
                        <td class="order-3 flex-1 max-sm:min-w-32 sm:px-3 sm:py-3">
                            @if ($isOwner || ! auth()->user()->can('update', $member))
                                <x-pill :tone="$isOwner ? 'info' : 'neutral'">{{ __('enums.role.'.$member->role) }}</x-pill>
                            @else
                                <label class="sr-only" for="role-{{ $member->id }}">{{ __('members.role') }}</label>
                                <x-select id="role-{{ $member->id }}" wire:change="changeRole({{ $member->id }}, $event.target.value)" size="sm" class="w-full max-w-44 sm:w-44">
                                    @foreach ($this->roles as $role)
                                        <option value="{{ $role }}" @selected($member->role === $role)>{{ __('enums.role.'.$role) }}</option>
                                    @endforeach
                                </x-select>
                            @endif
                        </td>
                        <td class="order-1 sm:px-3 sm:py-3"><x-pill tone="positive">{{ $member->status->label() }}</x-pill></td>
                        <td class="order-3 ms-auto text-end sm:px-5 sm:py-3">
                            @if ($isOwner)
                                <span class="text-xs text-ink-muted">{{ __('members.owner_note') }}</span>
                            @else
                                <span class="inline-flex gap-2">
                                    @can('update', $member)
                                        <x-button variant="secondary" size="sm" wire:click="editPermissions({{ $member->id }})">{{ __('members.permissions') }}</x-button>
                                    @endcan
                                    @can('delete', $member)
                                        <x-button variant="danger-soft" size="sm" wire:click="remove({{ $member->id }})" wire:confirm="{{ __('members.remove_confirm', ['name' => $member->user->name]) }}">{{ __('members.remove') }}</x-button>
                                    @endcan
                                </span>
                            @endif
                        </td>
                    </tr>
                @endforeach

                @foreach ($this->invitations as $invitation)
                    <tr wire:key="invitation-{{ $invitation->id }}" class="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-subtle px-4 py-3.5 last:border-b-0 max-sm:before:order-2 max-sm:before:basis-full max-sm:before:content-[''] sm:table-row sm:p-0">
                        <td class="order-1 min-w-0 flex-1 sm:px-5 sm:py-3"><span class="block truncate font-bold rtl:text-right" dir="ltr">{{ $invitation->invited_email }}</span></td>
                        <td class="order-3 flex-1 sm:px-3 sm:py-3"><x-pill>{{ __('enums.role.'.$invitation->role) }}</x-pill></td>
                        <td class="order-1 sm:px-3 sm:py-3">
                            <x-pill :tone="$invitation->invitationHasExpired() ? 'danger' : 'warning'">{{ $invitation->invitationHasExpired() ? __('members.expired') : $invitation->status->label() }}</x-pill>
                        </td>
                        <td class="order-3 ms-auto text-end sm:px-5 sm:py-3">
                            @can('invite', [\App\Models\Membership::class, $workspace])
                                <span class="inline-flex gap-2">
                                    <x-button variant="secondary" size="sm" wire:click="resend({{ $invitation->id }})">{{ __('members.resend') }}</x-button>
                                    <x-button variant="ghost" size="sm" wire:click="cancel({{ $invitation->id }})">{{ __('members.cancel') }}</x-button>
                                </span>
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-table>
    </x-card>

    @if ($editingId)
        @php($editing = $this->members->firstWhere('id', $editingId))
        <x-card padding="p-0" class="overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 pt-5 pb-3">
                <div class="flex flex-col gap-1">
                    <h2 class="text-lg">{{ __('members.permissions_for', ['name' => $editing?->user->name]) }}</h2>
                    <span class="text-sm text-ink-muted">{{ __('members.permissions_hint', ['role' => __('enums.role.'.$editing?->role)]) }}</span>
                </div>
                <div class="flex gap-2">
                    <x-button variant="secondary" wire:click="$set('editingId', null)">{{ __('members.cancel') }}</x-button>
                    <x-button wire:click="savePermissions">{{ __('settings.save') }}</x-button>
                </div>
            </div>
            <x-table stacked>
                <thead class="max-sm:hidden">
                    <tr class="text-xs font-bold text-ink-muted">
                        <th class="border-b border-line px-5 py-2.5 text-start">{{ __('members.area') }}</th>
                        @foreach ($actions as $action)
                            <th class="border-b border-line px-3 py-2.5 text-center">{{ __('members.action.'.$action) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="block sm:table-row-group">
                    @foreach ($areas as $area)
                        <tr wire:key="area-{{ $area }}" class="grid grid-cols-3 gap-x-3 gap-y-2.5 border-b border-subtle px-4 py-3.5 last:border-b-0 sm:table-row sm:p-0">
                            <td class="col-span-3 font-bold sm:px-5 sm:py-3">{{ __('members.area_name.'.$area) }}</td>
                            @foreach ($actions as $action)
                                <td class="sm:px-3 sm:py-3 sm:text-center">
                                    <label class="inline-flex items-center gap-1.5">
                                        <input type="checkbox" wire:model="checked.{{ $area }}.{{ $action }}" class="size-5 accent-brand" aria-label="{{ __('members.area_name.'.$area) }}: {{ __('members.action.'.$action) }}">
                                        <span class="text-xs text-ink-secondary sm:hidden" aria-hidden="true">{{ __('members.action.'.$action) }}</span>
                                    </label>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </x-table>
            <p class="border-t border-line bg-canvas px-5 py-3 text-sm text-ink-secondary">{{ __('members.audit_note') }}</p>
        </x-card>
    @endif

    <x-dialog name="invite" :title="__('members.invite')">
        <form wire:submit="invite" class="flex flex-col gap-4">
            <x-input :label="__('auth_ui.email')" name="inviteEmail" type="email" wire:model="inviteEmail" dir="ltr" />
            <x-select :label="__('members.role')" name="inviteRole" wire:model="inviteRole">
                @foreach ($this->roles as $role)
                    <option value="{{ $role }}">{{ __('enums.role.'.$role) }}</option>
                @endforeach
            </x-select>
            <div class="flex justify-end gap-2">
                <x-button variant="secondary" x-on:click="$dispatch('close-dialog')">{{ __('members.cancel') }}</x-button>
                <x-button type="submit">{{ __('members.send_invitation') }}</x-button>
            </div>
        </form>
    </x-dialog>
</div>
