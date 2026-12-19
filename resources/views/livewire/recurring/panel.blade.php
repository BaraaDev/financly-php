@php
    use App\Support\Money\MoneyFormatter;

    $locale = app()->getLocale();
    $canRecord = auth()->user()->can('create', \App\Models\Transaction::class);
@endphp

{{-- display: contents, so an empty panel leaves no gap in the page's column. --}}
<div class="contents">
    @if ($this->waiting->isNotEmpty() || $this->rules->isNotEmpty())
        <x-card class="flex flex-col gap-4">
            <h2 class="text-lg">{{ $waitingOnly ? __('recurring.waiting_title') : __('recurring.panel_title') }}</h2>

            @error('recurring')
                <x-alert tone="danger">{{ $message }}</x-alert>
            @enderror

            @foreach ($this->waiting as $occurrence)
                @php($template = $occurrence->rule->template)
                <div wire:key="occurrence-{{ $occurrence->id }}" class="flex flex-wrap items-center gap-3 rounded-xl border border-warning/40 bg-warning-bg/50 px-4 py-3">
                    <span class="flex min-w-0 flex-1 flex-col">
                        <span class="truncate font-bold text-ink">{{ $template['description'] ?? '' }}</span>
                        <span class="text-sm text-ink-secondary">{{ __('recurring.due_on', ['date' => $occurrence->due_on->locale($locale)->translatedFormat('j F')]) }} · {{ $occurrence->rule->frequency->label() }}</span>
                    </span>
                    <span @class(['tabular font-bold', 'text-positive' => $template['kind'] === 'income']) dir="ltr">{{ $template['kind'] === 'income' ? '+' : '−' }}{{ $template['amount'] }}</span>
                    @if ($canRecord)
                        <span class="flex flex-wrap gap-2">
                            <x-button size="sm" wire:click="approve({{ $occurrence->id }})">{{ __('recurring.approve') }}</x-button>
                            <x-button size="sm" variant="secondary" wire:click="editThenApprove({{ $occurrence->id }})">{{ __('recurring.edit_approve') }}</x-button>
                            <x-button size="sm" variant="ghost" wire:click="skip({{ $occurrence->id }})">{{ __('recurring.skip') }}</x-button>
                        </span>
                    @endif
                </div>
            @endforeach

            @if ($this->rules->isNotEmpty())
                <h3 class="pt-2 text-sm font-bold text-ink-secondary">{{ __('recurring.rules_title') }}</h3>
                <ul class="flex flex-col">
                    @foreach ($this->rules as $rule)
                        <li wire:key="rule-{{ $rule->ulid }}" class="flex flex-wrap items-center gap-3 border-b border-subtle py-3 last:border-b-0">
                            <span class="flex min-w-0 flex-1 flex-col">
                                <span class="truncate font-bold text-ink">{{ $rule->template['description'] ?? '' }}</span>
                                <span class="text-sm text-ink-secondary">
                                    {{ $rule->interval > 1 ? __('recurring.every_n', ['n' => $rule->interval, 'frequency' => $rule->frequency->label()]) : $rule->frequency->label() }}
                                    · {{ $rule->mode->label() }}
                                    @if ($rule->next_due_on && ! $rule->isPaused())
                                        · {{ __('recurring.next_on', ['date' => $rule->next_due_on->locale($locale)->translatedFormat('j F')]) }}
                                    @endif
                                </span>
                                @if ($rule->isPaused())
                                    <span class="text-sm text-warning">{{ __('recurring.paused') }} · {{ __('recurring.pause_reasons.'.$rule->pause_reason) }}</span>
                                @endif
                            </span>
                            @can('update', $rule)
                                <span class="flex gap-2">
                                    @if ($rule->isPaused())
                                        <x-button size="sm" variant="secondary" wire:click="resume('{{ $rule->ulid }}')">{{ __('recurring.resume') }}</x-button>
                                    @else
                                        <x-button size="sm" variant="secondary" wire:click="pause('{{ $rule->ulid }}')">{{ __('recurring.pause') }}</x-button>
                                    @endif
                                    <x-button size="sm" variant="ghost" wire:click="stop('{{ $rule->ulid }}')">{{ __('recurring.stop') }}</x-button>
                                </span>
                            @endcan
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    @endif
</div>
