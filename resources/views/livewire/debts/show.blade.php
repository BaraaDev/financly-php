@php
    use App\Enums\DebtPaymentKind;
    use App\Enums\InstallmentStatus;
    use App\Support\Money\MoneyFormatter;

    $debt = $this->debt;
    $today = \App\Support\Finance\Clock::today();
    $owedToMe = $debt->direction->isOwedToMe();
    $currency = $debt->currency;
    $foreign = $currency !== $workspace->base_currency ? MoneyFormatter::currencyLabel($currency).' ' : '';
    $money = fn (int $minor): string => MoneyFormatter::whole(\Brick\Money\Money::ofMinor($minor, $currency));
    $date = fn ($value, string $format = 'j F'): string => $value->locale(app()->getLocale())->translatedFormat($format);
    $installments = $debt->installments;
    $replaced = $debt->allInstallments->whereNotNull('rescheduled_at');
    $next = $debt->nextInstallment();
    $paid = $debt->paid();
    $remaining = $debt->remaining();
    $hasInterest = $installments->sum('interest_minor') > 0;
    $payments = $debt->payments;
    $paidOnByInstallment = [];

    foreach ($payments->where('kind', DebtPaymentKind::Payment) as $payment) {
        foreach ($payment->allocations as $allocation) {
            $paidOnByInstallment[$allocation->debt_installment_id] = $payment->paid_on;
        }
    }

    $openInstallments = $installments->filter(fn ($installment) => $installment->remainingMinor() > 0)->count();
    $timeline = $debt->followUps->toBase()->map(fn ($followUp) => ['type' => $followUp->channel->value, 'at' => $followUp->created_at, 'item' => $followUp])
        ->merge($payments->toBase()->map(fn ($payment) => ['type' => 'payment', 'at' => $payment->created_at, 'item' => $payment]))
        ->sortByDesc('at')
        ->values();
    $dot = fn (string $type): string => match ($type) {
        'payment' => 'bg-positive',
        'call' => 'bg-info',
        'reminder' => 'bg-warning',
        default => 'bg-ink-muted',
    };
@endphp

<div class="flex flex-col gap-5">
    <nav class="flex items-center gap-2 text-sm" aria-label="breadcrumb">
        <a href="{{ route('debts.index', $workspace) }}" wire:navigate.hover class="font-bold text-positive">{{ __('debts.show.breadcrumb') }}</a>
        <span class="text-ink-muted" aria-hidden="true">›</span>
        <span class="truncate text-ink-body">{{ $debt->party->name }} · {{ $debt->title }}</span>
    </nav>

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="flex min-w-0 items-center gap-4">
            @include('livewire.debts.partials.avatar', ['debt' => $debt, 'size' => 'size-16 text-2xl'])
            <div class="flex min-w-0 flex-col gap-2">
                <h1 class="break-words text-[30px] font-light leading-tight">{{ $debt->party->name }} · {{ $debt->title }}</h1>
                <div class="flex flex-wrap gap-2">
                    <x-pill :tone="$owedToMe ? 'positive' : 'warning'">{{ ($owedToMe ? '↓ ' : '↑ ').$debt->direction->label() }}</x-pill>
                    @include('livewire.debts.partials.status-pill', ['debt' => $debt])
                    @if ($debt->hasInterest())
                        <x-pill tone="gold">@include('livewire.debts.partials.interest', ['debt' => $debt])</x-pill>
                    @else
                        <x-pill>{{ __('debts.show.no_interest') }}</x-pill>
                    @endif
                    <x-pill>{{ $debt->attachments->isEmpty() ? __('debts.show.no_documents_pill') : __('debts.show.documents_pill', ['count' => $debt->attachments->count()]) }}</x-pill>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            @can('pay', $debt)
                <x-button variant="secondary" wire:click="sendReminder">{{ __('debts.show.send_reminder') }}</x-button>
                <x-button variant="secondary" x-on:click="$dispatch('open-debt-reschedule')">{{ __('debts.show.reschedule') }}</x-button>
            @endcan
            @if (auth()->user()->can('pay', $debt) || auth()->user()->can('writeOff', $debt) || auth()->user()->can('delete', $debt))
                <x-dropdown>
                    <x-slot:trigger>
                        <x-button variant="secondary" aria-haspopup="menu" x-bind:aria-expanded="open">{{ __('debts.show.more') }}</x-button>
                    </x-slot:trigger>
                    @can('pay', $debt)
                        <x-dropdown-item wire:click="confirm('forgive')">{{ __('debts.show.forgive') }}</x-dropdown-item>
                        <x-dropdown-item wire:click="confirm('settle')">{{ __('debts.show.settle') }}</x-dropdown-item>
                    @endcan
                    @if ($owedToMe)
                        @can('writeOff', $debt)
                            <x-dropdown-item tone="danger" wire:click="confirm('write-off')">{{ __('debts.show.write_off') }}</x-dropdown-item>
                        @endcan
                    @endif
                    @can('delete', $debt)
                        <x-dropdown-item tone="danger" wire:click="confirm('delete')">{{ __('debts.show.delete') }}</x-dropdown-item>
                    @endcan
                </x-dropdown>
            @endif
            @can('pay', $debt)
                <x-button wire:click="recordPayment">+ {{ $owedToMe ? __('debts.show.record_collection') : __('debts.show.record_payment') }}</x-button>
            @endcan
        </div>
    </div>

    @error('debt')
        <x-alert tone="danger">{{ $message }}</x-alert>
    @enderror

    @if ($debt->isClosed())
        <x-alert tone="info">{{ __('debts.show.closed_banner.'.$debt->closed_reason, ['date' => $date($debt->closed_at, 'j F Y')]) }}</x-alert>
    @endif

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="flex min-w-0 flex-col gap-1.5 rounded-card border border-line bg-surface px-6 py-5">
            <span class="text-sm text-ink-secondary">{{ __('debts.show.principal') }}</span>
            <span class="tabular dot-matrix text-[28px] text-ink" dir="ltr">{{ $foreign }}{{ MoneyFormatter::whole($debt->principal) }}</span>
            <span class="text-sm text-ink-secondary">
                {{ $installments->count() > 1 ? trans_choice('debts.installments_count', $installments->count()).' · '.$debt->frequency?->label() : __('debts.single_payment') }}
            </span>
        </div>
        <div class="flex min-w-0 flex-col gap-1.5 rounded-card border border-line bg-surface px-6 py-5">
            <span class="text-sm text-ink-secondary">{{ $owedToMe ? __('debts.show.collected') : __('debts.show.paid_out') }}</span>
            <span class="tabular dot-matrix text-[28px] text-positive" dir="ltr" data-tile="paid">{{ $foreign }}{{ MoneyFormatter::whole($paid) }}</span>
            <div class="mt-1 flex h-1.5 overflow-hidden rounded-full bg-subtle" role="progressbar" aria-valuenow="{{ $debt->progressPercent() }}" aria-valuemin="0" aria-valuemax="100">
                <div class="rounded-full bg-brand" style="width: {{ $debt->progressPercent() }}%"></div>
            </div>
        </div>
        <div class="flex min-w-0 flex-col gap-1.5 rounded-card border border-line bg-surface px-6 py-5">
            <span class="text-sm text-ink-secondary">{{ __('debts.show.remaining') }}</span>
            <span class="tabular dot-matrix text-[28px] text-ink" dir="ltr" data-tile="remaining">{{ $foreign }}{{ MoneyFormatter::whole($debt->remainingPrincipal()) }}</span>
            <span class="text-sm text-ink-secondary">
                {{ $openInstallments > 0 ? trans_choice('debts.installments_count', $openInstallments) : '—' }}
                @if ($remaining->isGreaterThan($debt->remainingPrincipal()))
                    · {{ __('debts.show.plus_interest', ['amount' => MoneyFormatter::whole($remaining->minus($debt->remainingPrincipal()))]) }}
                @endif
            </span>
        </div>
        <div @class(['flex min-w-0 flex-col gap-1.5 rounded-card border px-6 py-5', 'border-warning/25 bg-warning-bg' => $next, 'border-line bg-surface' => ! $next])>
            <span class="text-sm text-ink-secondary">{{ __('debts.show.next_installment') }}</span>
            <span class="tabular dot-matrix text-[28px] text-ink" dir="ltr">{{ $next ? $foreign.MoneyFormatter::whole($next->remaining($currency)) : '—' }}</span>
            @if ($next)
                @php
    $days = \App\Support\Finance\Clock::daysBetween($today, $next->due_on);
@endphp
                <span @class(['text-sm font-bold', 'text-danger' => $days < 0, 'text-warning' => $days >= 0])>
                    {{ $date($next->due_on) }} ·
                    {{ $days < 0 ? trans_choice('debts.late_days', -$days, ['days' => -$days]) : ($days === 0 ? __('debts.due_today') : trans_choice('debts.due_in_days', $days, ['days' => $days])) }}
                </span>
            @endif
        </div>
    </div>

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <x-card padding="p-0" class="overflow-hidden">
            <div class="flex gap-6 border-b border-line px-5" role="tablist">
                @foreach (['schedule', 'statement', 'documents'] as $name)
                    <button type="button" role="tab" wire:click="$set('tab', '{{ $name }}')" aria-selected="{{ $tab === $name ? 'true' : 'false' }}"
                        @class(['-mb-px border-b-[3px] py-4 text-base', 'border-brand font-bold text-ink' => $tab === $name, 'border-transparent text-ink-secondary hover:text-ink' => $tab !== $name])>
                        {{ __('debts.show.tabs.'.$name) }}
                    </button>
                @endforeach
            </div>

            @if ($tab === 'schedule')
                <x-table stacked>
                    <thead class="max-sm:hidden">
                        <tr class="text-xs font-bold text-ink-muted">
                            <th class="border-b border-line px-5 py-3 text-start">{{ __('debts.show.schedule_columns.number') }}</th>
                            <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.show.schedule_columns.due_on') }}</th>
                            <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.show.schedule_columns.amount') }}</th>
                            @if ($hasInterest)
                                <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.show.schedule_columns.principal') }}</th>
                                <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.show.schedule_columns.interest') }}</th>
                            @endif
                            <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.show.schedule_columns.paid') }}</th>
                            <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.show.schedule_columns.remaining') }}</th>
                            <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.show.schedule_columns.status') }}</th>
                            <th class="border-b border-line px-5 py-3 text-start">{{ __('debts.show.schedule_columns.paid_on') }}</th>
                        </tr>
                    </thead>
                    <tbody class="block sm:table-row-group">
                        @foreach ($installments as $installment)
                            @php
                                $status = $installment->status($today);
                                $paidOn = $paidOnByInstallment[$installment->id] ?? null;
                                $late = $paidOn && $status === InstallmentStatus::Paid && $paidOn->gt($installment->due_on) ? \App\Support\Finance\Clock::daysBetween($installment->due_on, $paidOn) : 0;
                                $isNext = $next && $next->id === $installment->id;
                            @endphp
                            <tr wire:key="installment-{{ $installment->id }}" @class(['grid grid-cols-6 items-center gap-x-3 gap-y-2.5 border-b border-subtle px-4 py-3.5 sm:table-row sm:p-0', 'bg-warning-bg/50' => $isNext && $status !== InstallmentStatus::Overdue, 'bg-danger-bg/50' => $status === InstallmentStatus::Overdue])>
                                <td class="tabular col-start-1 row-start-1 text-ink-muted max-sm:before:content-['#'] max-sm:rtl:text-right sm:px-5 sm:py-4 sm:text-ink" dir="ltr">{{ $installment->sequence }}</td>
                                <td @class(['col-span-3 col-start-2 row-start-1 max-sm:font-bold sm:px-3 sm:py-4', 'font-bold' => $isNext])>{{ $date($installment->due_on, $installment->due_on->year === $today->year ? 'j F' : 'j F Y') }}</td>
                                <td @class(['tabular col-span-2 col-start-1 row-start-2 max-sm:rtl:text-right sm:px-3 sm:py-4', 'font-bold' => $isNext]) dir="ltr"><span class="block text-[11px] font-normal text-ink-muted sm:hidden" dir="auto">{{ __('debts.show.schedule_columns.amount') }}</span>{{ $money($installment->principal_minor + $installment->interest_minor) }}</td>
                                @if ($hasInterest)
                                    <td class="tabular col-span-3 col-start-1 row-start-3 text-ink-secondary max-sm:rtl:text-right sm:px-3 sm:py-4" dir="ltr"><span class="block text-[11px] font-normal text-ink-muted sm:hidden" dir="auto">{{ __('debts.show.schedule_columns.principal') }}</span>{{ $money($installment->principal_minor) }}</td>
                                    <td class="tabular col-span-3 col-start-4 row-start-3 text-ink-secondary max-sm:rtl:text-right sm:px-3 sm:py-4" dir="ltr"><span class="block text-[11px] font-normal text-ink-muted sm:hidden" dir="auto">{{ __('debts.show.schedule_columns.interest') }}</span>{{ $money($installment->interest_minor) }}</td>
                                @endif
                                <td @class(['tabular col-span-2 col-start-3 row-start-2 max-sm:rtl:text-right sm:px-3 sm:py-4', 'font-bold text-positive' => $installment->paidMinor() > 0]) dir="ltr"><span class="block text-[11px] font-normal text-ink-muted sm:hidden" dir="auto">{{ __('debts.show.schedule_columns.paid') }}</span>{{ $money($installment->paidMinor()) }}</td>
                                <td @class(['tabular col-span-2 col-start-5 row-start-2 max-sm:rtl:text-right sm:px-3 sm:py-4', 'font-bold' => $installment->remainingMinor() > 0]) dir="ltr"><span class="block text-[11px] font-normal text-ink-muted sm:hidden" dir="auto">{{ __('debts.show.schedule_columns.remaining') }}</span>{{ $money($installment->remainingMinor()) }}</td>
                                <td class="col-span-2 col-start-5 row-start-1 justify-self-end sm:px-3 sm:py-4">
                                    @if ($status === InstallmentStatus::Paid)
                                        <x-pill tone="positive">{{ $late > 0 ? __('debts.show.paid_late') : $status->label() }}</x-pill>
                                    @elseif ($status === InstallmentStatus::Overdue)
                                        <x-pill tone="danger" icon="alert">{{ $status->label() }}</x-pill>
                                    @elseif ($status === InstallmentStatus::DueSoon)
                                        <x-pill tone="warning">{{ $status->label() }}</x-pill>
                                    @elseif ($status === InstallmentStatus::PartiallyPaid)
                                        <x-pill tone="info">{{ $status->label() }}</x-pill>
                                    @else
                                        <x-pill>{{ $status->label() }}</x-pill>
                                    @endif
                                </td>
                                <td @class(['col-span-6 text-xs text-ink-body sm:px-5 sm:py-4 sm:text-sm', 'max-sm:hidden' => ! $paidOn])>
                                    <span class="text-ink-muted sm:hidden">{{ __('debts.show.schedule_columns.paid_on') }}:</span>
                                    @if ($paidOn)
                                        {{ $date($paidOn) }}
                                        @if ($late > 0)
                                            <span class="text-sm text-ink-secondary">{{ __('debts.show.late_by', ['days' => $late]) }}</span>
                                        @endif
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="block sm:table-footer-group">
                        <tr class="grid grid-cols-6 items-center gap-x-3 gap-y-2.5 border-t-2 border-line px-4 py-3.5 font-bold sm:table-row sm:p-0">
                            <td class="col-span-6 row-start-1 sm:px-5 sm:py-4" colspan="2">{{ __('debts.show.totals') }}</td>
                            <td class="tabular col-span-2 col-start-1 row-start-2 max-sm:rtl:text-right sm:px-3 sm:py-4" dir="ltr"><span class="block text-[11px] font-normal text-ink-muted sm:hidden" dir="auto">{{ __('debts.show.schedule_columns.amount') }}</span>{{ $money($installments->sum(fn ($row) => $row->principal_minor + $row->interest_minor)) }}</td>
                            @if ($hasInterest)
                                <td class="tabular col-span-3 col-start-1 row-start-3 max-sm:rtl:text-right sm:px-3 sm:py-4" dir="ltr"><span class="block text-[11px] font-normal text-ink-muted sm:hidden" dir="auto">{{ __('debts.show.schedule_columns.principal') }}</span>{{ $money($installments->sum('principal_minor')) }}</td>
                                <td class="tabular col-span-3 col-start-4 row-start-3 max-sm:rtl:text-right sm:px-3 sm:py-4" dir="ltr"><span class="block text-[11px] font-normal text-ink-muted sm:hidden" dir="auto">{{ __('debts.show.schedule_columns.interest') }}</span>{{ $money($installments->sum('interest_minor')) }}</td>
                            @endif
                            <td class="tabular col-span-2 col-start-3 row-start-2 text-positive max-sm:rtl:text-right sm:px-3 sm:py-4" dir="ltr"><span class="block text-[11px] font-normal text-ink-muted sm:hidden" dir="auto">{{ __('debts.show.schedule_columns.paid') }}</span>{{ $money($installments->sum(fn ($row) => $row->paidMinor())) }}</td>
                            <td class="tabular col-span-2 col-start-5 row-start-2 max-sm:rtl:text-right sm:px-3 sm:py-4" dir="ltr"><span class="block text-[11px] font-normal text-ink-muted sm:hidden" dir="auto">{{ __('debts.show.schedule_columns.remaining') }}</span>{{ $money($remaining->getMinorAmount()->toInt()) }}</td>
                            <td class="max-sm:hidden" colspan="2"></td>
                        </tr>
                    </tfoot>
                </x-table>

                @if ($replaced->isNotEmpty())
                    <details class="border-t border-line px-5 py-4 text-sm">
                        <summary class="cursor-pointer font-bold text-ink-secondary">{{ __('debts.show.rescheduled_rows', ['count' => $replaced->count()]) }}</summary>
                        <ul class="mt-3 flex flex-col gap-2">
                            @foreach ($replaced as $installment)
                                <li wire:key="replaced-{{ $installment->id }}" class="flex flex-wrap justify-between gap-2 text-ink-secondary">
                                    <span>{{ $date($installment->due_on, 'j F Y') }}</span>
                                    <span class="tabular" dir="ltr">{{ $money($installment->principal_minor + $installment->interest_minor) }} · {{ $money($installment->paidMinor()) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            @elseif ($tab === 'statement')
                @forelse ($this->statement as $table)
                    <x-table stacked wire:key="statement-{{ $table['currency'] }}">
                        <thead class="max-sm:hidden">
                            <tr class="text-xs font-bold text-ink-muted">
                                <th class="border-b border-line px-5 py-3 text-start">{{ __('debts.show.statement_columns.date') }}</th>
                                <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.show.statement_columns.description') }}</th>
                                <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.show.statement_columns.debit') }}</th>
                                <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.show.statement_columns.credit') }}</th>
                                <th class="border-b border-line px-5 py-3 text-start">{{ __('debts.show.statement_columns.balance') }}</th>
                            </tr>
                        </thead>
                        <tbody class="block sm:table-row-group">
                            @foreach ($table['rows'] as $row)
                                <tr wire:key="statement-row-{{ $loop->index }}" class="grid grid-cols-[minmax(0,1fr)_auto] items-baseline gap-x-3 gap-y-1 border-b border-subtle px-4 py-3 sm:table-row sm:p-0">
                                    <td class="col-start-1 row-start-2 text-xs text-ink-muted sm:px-5 sm:py-3 sm:text-sm sm:text-ink">{{ $date($row['date'], 'j F Y') }}</td>
                                    <td class="col-start-1 row-start-1 min-w-0 max-sm:font-bold sm:px-3 sm:py-3">{{ $row['description'] }}</td>
                                    <td @class(['col-start-2 row-start-1 max-sm:text-end sm:px-3 sm:py-3 sm:rtl:text-left', 'max-sm:hidden' => ! $row['debit']])><span class="me-1.5 text-xs text-ink-muted sm:hidden">{{ __('debts.show.statement_columns.debit') }}</span><span class="tabular" dir="ltr">{{ $row['debit'] ? MoneyFormatter::number($row['debit']) : '' }}</span></td>
                                    <td @class(['col-start-2 row-start-1 max-sm:text-end sm:px-3 sm:py-3 sm:rtl:text-left', 'max-sm:hidden' => ! $row['credit']])><span class="me-1.5 text-xs text-ink-muted sm:hidden">{{ __('debts.show.statement_columns.credit') }}</span><span class="tabular" dir="ltr">{{ $row['credit'] ? MoneyFormatter::number($row['credit']) : '' }}</span></td>
                                    <td class="tabular col-start-2 row-start-2 font-bold max-sm:justify-self-end sm:px-5 sm:py-3" dir="ltr">{{ MoneyFormatter::number($row['balance']->abs()) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </x-table>
                @empty
                    <p class="px-5 py-6 text-sm text-ink-muted">{{ __('debts.show.no_movements') }}</p>
                @endforelse

                @if ($payments->isNotEmpty())
                    <div class="border-t border-line px-5 py-4">
                        <h3 class="mb-2 text-sm font-bold text-ink">{{ __('debts.show.payments') }}</h3>
                        <ul class="flex flex-col">
                            @foreach ($payments as $payment)
                                <li wire:key="payment-{{ $payment->ulid }}" class="flex flex-wrap items-center justify-between gap-3 border-b border-subtle py-2.5 text-sm last:border-b-0">
                                    <span class="flex flex-col">
                                        <span class="font-bold">{{ $payment->kind === DebtPaymentKind::Payment ? __('debts.show.payment_entry.payment_'.$debt->direction->value) : __('debts.show.payment_entry.'.$payment->kind->value) }} · <span class="tabular" dir="ltr">{{ MoneyFormatter::number($payment->amount) }}</span></span>
                                        <span class="text-xs text-ink-muted">{{ collect([$date($payment->paid_on, 'j F Y'), $payment->moneyAccount?->name, $payment->note])->filter()->implode(' · ') }}</span>
                                    </span>
                                    @can('pay', $debt)
                                        <button type="button" wire:click="deletePayment('{{ $payment->ulid }}')" wire:confirm="{{ __('debts.show.delete_payment_confirm') }}" class="text-sm text-danger">{{ __('debts.show.delete_payment') }}</button>
                                    @endcan
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @else
                <div class="flex flex-col gap-3 p-5">
                    @can('update', $debt)
                        @if ($debt->attachments->count() < \App\Actions\Debts\AddDebtDocument::MAX_PER_DEBT)
                            <label class="cursor-pointer self-start text-sm font-bold text-positive">
                                + {{ __('debts.show.add_document') }}
                                <input type="file" wire:model="upload" accept="image/*,application/pdf" class="sr-only">
                            </label>
                        @endif
                    @endcan
                    @error('upload') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                    @forelse ($debt->attachments as $attachment)
                        <div wire:key="document-{{ $attachment->ulid }}" class="flex items-center gap-3 rounded-xl border border-line p-2.5">
                            @if ($attachment->isImage())
                                <img src="{{ route('attachments.show', [$workspace, $attachment]) }}" alt="{{ $attachment->original_name }}" class="size-14 rounded-lg object-cover">
                            @else
                                <span class="flex size-14 items-center justify-center rounded-lg bg-raised text-xs font-bold text-ink-secondary">PDF</span>
                            @endif
                            <span class="min-w-0 flex-1 truncate text-sm">{{ $attachment->original_name }}</span>
                            <a href="{{ route('attachments.show', [$workspace, $attachment]) }}" target="_blank" class="text-sm font-bold text-positive">{{ __('transactions.open_attachment') }}</a>
                            @can('update', $debt)
                                <button type="button" wire:click="removeDocument('{{ $attachment->ulid }}')" class="text-sm text-danger">{{ __('transactions.remove_attachment') }}</button>
                            @endcan
                        </div>
                    @empty
                        <p class="text-sm text-ink-muted">{{ __('debts.show.no_documents') }}</p>
                    @endforelse
                </div>
            @endif
        </x-card>

        <div class="flex flex-col gap-5">
            <x-card class="flex flex-col gap-3">
                <h2 class="text-lg">{{ __('debts.show.details') }}</h2>
                <dl class="flex flex-col text-[15px]">
                    @foreach (array_filter([
                        'started_on' => $date($debt->started_on, 'j F Y'),
                        'due_on' => $debt->due_on ? $date($debt->due_on, 'j F Y') : null,
                        'origin' => $debt->origin->label(),
                        'account' => $debt->moneyAccount?->name,
                        'reason' => $debt->reason,
                        'repayment_method' => $debt->repayment_method,
                        'currency' => MoneyFormatter::currencyLabel($currency),
                        'created_by' => $debt->creator?->name,
                        'notes' => $debt->notes,
                    ], fn ($value) => filled($value)) as $key => $value)
                        <div class="flex justify-between gap-4 border-b border-subtle py-2.5 last:border-b-0">
                            <dt class="text-ink-secondary">{{ __('debts.show.details_rows.'.$key) }}</dt>
                            <dd class="whitespace-pre-line break-words text-end text-ink">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </x-card>

            <x-card class="flex flex-col gap-4">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-lg">{{ __('debts.show.follow_up_log') }}</h2>
                    @can('pay', $debt)
                        <button type="button" x-on:click="$dispatch('open-debt-follow-up')" class="text-sm font-bold text-positive">{{ __('debts.show.add_follow_up') }}</button>
                    @endcan
                </div>
                @if ($debt->nextFollowUpOn())
                    <div class="flex items-center gap-2 rounded-xl bg-info-bg px-4 py-3 text-sm text-info">
                        <svg class="size-[18px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16v14H4zM4 10h16M8 3v4M16 3v4"/></svg>
                        <span>{{ __('debts.show.next_follow_up', ['date' => '']) }}<strong>{{ $date($debt->nextFollowUpOn()) }}</strong>{{ $debt->followUps->first()?->note ? ' · '.\Illuminate\Support\Str::limit($debt->followUps->first()->note, 40) : '' }}</span>
                    </div>
                @endif
                @if ($timeline->isEmpty())
                    <p class="text-sm text-ink-muted">{{ __('debts.show.no_follow_ups') }}</p>
                @else
                    <ol class="flex flex-col">
                        @foreach ($timeline as $event)
                            <li wire:key="timeline-{{ $event['type'] }}-{{ $event['item']->id }}" class="relative flex gap-3 pb-5 last:pb-0">
                                <span class="relative flex flex-col items-center">
                                    <span class="mt-1.5 size-3 rounded-full {{ $dot($event['type']) }}"></span>
                                    @unless ($loop->last)
                                        <span class="mt-1 w-0.5 flex-1 bg-line"></span>
                                    @endunless
                                </span>
                                <div class="flex min-w-0 flex-col gap-0.5">
                                    @if ($event['type'] === 'payment')
                                        @php
    $payment = $event['item'];
@endphp
                                        <span class="font-bold text-ink">
                                            {{ $payment->kind === DebtPaymentKind::Payment ? __('debts.show.payment_entry.payment_'.$debt->direction->value) : __('debts.show.payment_entry.'.$payment->kind->value) }}
                                            · <span class="tabular" dir="ltr">{{ MoneyFormatter::number($payment->amount) }}</span>
                                        </span>
                                        <span class="text-sm text-ink-secondary">{{ collect([$date($payment->paid_on), $payment->moneyAccount?->name])->filter()->implode(' · ') }}</span>
                                    @else
                                        @php
    $followUp = $event['item'];
@endphp
                                        <span class="font-bold text-ink">{{ $followUp->channel->label() }}</span>
                                        @if ($followUp->note)
                                            <span class="line-clamp-3 whitespace-pre-line break-words text-sm text-ink-body">{{ $followUp->note }}</span>
                                        @endif
                                        <span class="text-sm text-ink-secondary">{{ collect([$date($followUp->created_at), $followUp->creator?->name])->filter()->implode(' · ') }}</span>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </x-card>
        </div>
    </div>

    @can('pay', $debt)
        <livewire:debts.payment-form :workspace="$workspace" :debt="$debt" wire:key="payment-form-{{ $debt->ulid }}" />
        <livewire:debts.reschedule-form :workspace="$workspace" :debt="$debt" wire:key="reschedule-form-{{ $debt->ulid }}" />
        <livewire:debts.follow-up-form :workspace="$workspace" :debt="$debt" wire:key="follow-up-form-{{ $debt->ulid }}" />

        <x-dialog name="debt-reminder" :title="__('debts.follow_up.reminder_title')">
            <p class="text-sm text-ink-secondary">{{ __('debts.follow_up.reminder_hint') }}</p>
            <textarea readonly rows="6" class="w-full rounded-2xl border border-line bg-raised p-3.5 text-[15px] leading-relaxed" x-ref="reminder">{{ $reminderText }}</textarea>
            <div class="flex flex-wrap gap-2" x-data="{ copied: false }">
                <x-button x-on:click="navigator.clipboard.writeText($refs.reminder.value); copied = true; setTimeout(() => copied = false, 2000)">
                    <span x-show="! copied">{{ __('debts.follow_up.copy') }}</span>
                    <span x-show="copied" x-cloak>{{ __('debts.follow_up.copied') }}</span>
                </x-button>
                @if ($reminderUrl)
                    <x-button variant="secondary" :href="$reminderUrl" target="_blank" rel="noopener">{{ __('debts.follow_up.share') }}</x-button>
                @endif
                <x-button variant="secondary" x-on:click="$dispatch('close-dialog')">{{ __('debts.close.cancel') }}</x-button>
            </div>
        </x-dialog>

        <x-dialog name="debt-forgive" :title="__('debts.close.forgive_title')">
            <p class="text-sm leading-relaxed text-ink-body">{{ __('debts.close.forgive_text_'.$debt->direction->value, ['party' => $debt->party->name]) }}</p>
            <x-input name="closeAmount" :label="__('debts.close.forgive_amount', ['amount' => MoneyFormatter::number($debt->remainingPrincipal())])" wire:model="closeAmount" inputmode="decimal" dir="ltr" />
            <x-input name="closeDate" type="date" :label="__('debts.close.date')" wire:model="closeDate" />
            <x-input name="closeNote" :label="__('debts.close.note')" wire:model="closeNote" />
            <div class="flex gap-2">
                <x-button wire:click="forgive">{{ __('debts.close.forgive_save') }}</x-button>
                <x-button variant="secondary" x-on:click="$dispatch('close-dialog')">{{ __('debts.close.cancel') }}</x-button>
            </div>
        </x-dialog>

        <x-dialog name="debt-settle" :title="__('debts.close.settle_title')">
            <p class="text-sm leading-relaxed text-ink-body">{{ __('debts.close.settle_text', ['remaining' => MoneyFormatter::number($remaining).' '.MoneyFormatter::currencyLabel($currency)]) }}</p>
            <x-input name="closeAmount" :label="__('debts.close.settle_amount')" wire:model.live.debounce.300ms="closeAmount" inputmode="decimal" dir="ltr" />
            <x-select name="closeAccount" :label="__('debts.payment.account_'.$debt->direction->value)" wire:model.live="closeAccount">
                @foreach ($this->accounts as $account)
                    <option wire:key="settle-account-{{ $account->ulid }}" value="{{ $account->ulid }}">{{ $account->name }} · {{ MoneyFormatter::currencyLabel($account->currency) }}</option>
                @endforeach
            </x-select>
            @if ($this->accounts->firstWhere('ulid', $closeAccount)?->currency && $this->accounts->firstWhere('ulid', $closeAccount)->currency !== $currency)
                <x-input name="closeAccountAmount" :label="__('debts.payment.account_amount')" wire:model="closeAccountAmount" inputmode="decimal" dir="ltr" />
            @endif
            <x-input name="closeDate" type="date" :label="__('debts.close.date')" wire:model="closeDate" />
            <div class="flex gap-2">
                <x-button wire:click="settle">{{ __('debts.close.settle_save') }}</x-button>
                <x-button variant="secondary" x-on:click="$dispatch('close-dialog')">{{ __('debts.close.cancel') }}</x-button>
            </div>
        </x-dialog>
    @endcan

    @can('writeOff', $debt)
        <x-dialog name="debt-write-off" :title="__('debts.close.write_off_title', ['title' => $debt->title])">
            <p class="text-sm leading-relaxed text-ink-body">{{ __('debts.close.write_off_text', ['amount' => MoneyFormatter::number($debt->remainingPrincipal()).' '.MoneyFormatter::currencyLabel($currency)]) }}</p>
            <x-input name="closeDate" type="date" :label="__('debts.close.date')" wire:model="closeDate" />
            <x-input name="closeNote" :label="__('debts.close.note')" wire:model="closeNote" />
            <div class="flex gap-2">
                <x-button variant="danger" wire:click="writeOff">{{ __('debts.close.write_off_save') }}</x-button>
                <x-button variant="secondary" x-on:click="$dispatch('close-dialog')">{{ __('debts.close.cancel') }}</x-button>
            </div>
        </x-dialog>
    @endcan

    @can('delete', $debt)
        <x-dialog name="debt-delete" :title="__('debts.close.delete_title', ['title' => $debt->title])">
            <p class="text-sm leading-relaxed text-ink-body">{{ __('debts.close.delete_text') }}</p>
            <div class="flex gap-2">
                <x-button variant="danger" wire:click="delete">{{ __('debts.show.delete') }}</x-button>
                <x-button variant="secondary" x-on:click="$dispatch('close-dialog')">{{ __('debts.close.cancel') }}</x-button>
            </div>
        </x-dialog>
    @endcan
</div>
