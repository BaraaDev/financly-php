@php
    use App\Support\Money\MoneyFormatter;

    $transaction = $this->transaction;
    $sign = match ($transaction->kind->value) {
        'income' => '+',
        'expense' => '−',
        default => '',
    };
@endphp

<div class="flex flex-col gap-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="flex min-w-0 flex-col gap-1">
            @if (Route::has('transactions.index'))
                <a href="{{ route('transactions.index', $workspace) }}" wire:navigate.hover class="text-sm font-bold text-positive">{{ __('transactions.back') }}</a>
            @endif
            <h1 class="break-words text-[30px] font-light">{{ $transaction->description }}</h1>
            <span class="text-[15px] text-ink-secondary">{{ $transaction->occurred_on->locale(app()->getLocale())->translatedFormat('l j F Y') }}</span>
        </div>
        <div class="flex gap-2">
            @can('update', $transaction)
                <x-button variant="secondary" wire:click="edit">{{ __('transactions.edit') }}</x-button>
            @endcan
            @can('delete', $transaction)
                <x-button variant="danger-soft" wire:click="confirmDelete">{{ __('transactions.delete') }}</x-button>
            @endcan
        </div>
    </div>

    @error('transaction')
        <x-alert tone="danger">{{ $message }}</x-alert>
    @enderror

    <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <x-card class="flex flex-col gap-4">
            <h2 class="text-lg">{{ __('transactions.details') }}</h2>
            <span @class(['tabular dot-matrix text-[34px]', 'text-positive' => $transaction->kind->value === 'income']) dir="ltr">
                {{ $sign }}{{ $transaction->currency !== $workspace->base_currency ? MoneyFormatter::currencyLabel($transaction->currency).' ' : '' }}{{ MoneyFormatter::number($transaction->amount) }}
            </span>
            <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-3 text-sm">
                <dt class="text-ink-secondary">{{ __('transactions.kind') }}</dt>
                <dd class="flex flex-wrap gap-2">
                    {{ $transaction->kind->label() }}
                    @if ($transaction->isTransfer()) <x-pill>{{ __('transactions.transfer_pill') }}</x-pill> @endif
                    @if ($transaction->isScheduled()) <x-pill tone="info" icon="clock">{{ __('transactions.scheduled', ['date' => $transaction->occurred_on->toDateString()]) }}</x-pill> @endif
                </dd>
                @if ($transaction->category)
                    <dt class="text-ink-secondary">{{ __('transactions.category') }}</dt>
                    <dd>{{ $transaction->category->parent ? $transaction->category->parent->name().' › ' : '' }}{{ $transaction->category->name() }}</dd>
                @endif
                <dt class="text-ink-secondary">{{ $transaction->isTransfer() ? __('transactions.from_account') : __('transactions.account') }}</dt>
                <dd>{{ $transaction->moneyAccount->name }}</dd>
                @if ($transaction->isTransfer())
                    <dt class="text-ink-secondary">{{ __('transactions.to_account') }}</dt>
                    <dd>{{ $transaction->toMoneyAccount->name }} · <span dir="ltr">{{ MoneyFormatter::number($transaction->to_amount) }} {{ $transaction->to_currency }}</span></dd>
                    @if ($transaction->impliedRate())
                        <dt class="text-ink-secondary">{{ __('transactions.implied_rate_label') }}</dt>
                        <dd dir="ltr">{{ MoneyFormatter::rate($transaction->impliedRate()) }}</dd>
                    @endif
                @endif
                @if ($transaction->currency !== $workspace->base_currency && ! $transaction->isTransfer())
                    <dt class="text-ink-secondary">{{ __('transactions.rate_label') }}</dt>
                    <dd>{{ __('transactions.rate_note', ['rate' => MoneyFormatter::rate(\Brick\Math\BigDecimal::of($transaction->rate)), 'amount' => MoneyFormatter::number($transaction->base_amount).' '.MoneyFormatter::currencyLabel($transaction->base_currency)]) }}</dd>
                @endif
                @if ($transaction->party)
                    <dt class="text-ink-secondary">{{ __('transactions.party') }}</dt>
                    <dd>{{ $transaction->party->name }}</dd>
                @endif
                @if ($transaction->note)
                    <dt class="text-ink-secondary">{{ __('transactions.note') }}</dt>
                    <dd class="whitespace-pre-line break-words">{{ $transaction->note }}</dd>
                @endif
                @if ($transaction->creator)
                    <dt class="text-ink-secondary">{{ __('transactions.created_by_label') }}</dt>
                    <dd>{{ $transaction->creator->name }}</dd>
                @endif
            </dl>
        </x-card>

        <div class="flex flex-col gap-5">
            <x-card class="flex flex-col gap-3">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-lg">{{ __('transactions.attachments') }}</h2>
                    @can('update', $transaction)
                        @if ($transaction->attachments->count() < \App\Actions\Transactions\AddAttachment::MAX_PER_TRANSACTION)
                            <label class="cursor-pointer text-sm font-bold text-positive">
                                + {{ __('transactions.add_attachment') }}
                                <input type="file" wire:model="upload" accept="image/*,application/pdf" class="sr-only">
                            </label>
                        @endif
                    @endcan
                </div>
                @error('upload') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                @forelse ($transaction->attachments as $attachment)
                    <div wire:key="attachment-{{ $attachment->ulid }}" class="flex items-center gap-3 rounded-xl border border-line p-2.5">
                        @if ($attachment->isImage())
                            <img src="{{ route('attachments.show', [$workspace, $attachment]) }}" alt="{{ $attachment->original_name }}" class="size-14 rounded-lg object-cover">
                        @else
                            <span class="flex size-14 items-center justify-center rounded-lg bg-raised text-xs font-bold text-ink-secondary">PDF</span>
                        @endif
                        <span class="min-w-0 flex-1 truncate text-sm">{{ $attachment->original_name }}</span>
                        <a href="{{ route('attachments.show', [$workspace, $attachment]) }}" target="_blank" class="text-sm font-bold text-positive">{{ __('transactions.open_attachment') }}</a>
                        @can('delete', $attachment)
                            <button type="button" wire:click="removeAttachment('{{ $attachment->ulid }}')" class="text-sm text-danger">{{ __('transactions.remove_attachment') }}</button>
                        @endcan
                    </div>
                @empty
                    <p class="text-sm text-ink-muted">—</p>
                @endforelse
            </x-card>

            <x-card class="flex flex-col gap-3">
                <h2 class="text-lg">{{ __('transactions.history') }}</h2>
                <ol class="flex flex-col">
                    @foreach ($transaction->entries as $entry)
                        <li wire:key="entry-{{ $entry->id }}" class="flex items-center justify-between gap-3 border-b border-subtle py-2.5 text-sm last:border-b-0">
                            <span class="flex flex-col">
                                <span class="font-bold" dir="ltr">{{ $entry->displayNumber() }}</span>
                                <span class="text-xs text-ink-muted">{{ $entry->reverses ? __('transactions.history_reverses', ['number' => $entry->reverses->displayNumber()]) : $entry->kind->label() }}</span>
                            </span>
                            <span class="text-ink-secondary" dir="ltr">{{ $entry->posted_on->toDateString() }}</span>
                        </li>
                    @endforeach
                </ol>
            </x-card>
        </div>
    </div>

    @can('delete', $transaction)
        <x-dialog name="delete-transaction" :title="__('transactions.delete_title', ['name' => $transaction->description])">
            <p class="text-sm leading-relaxed text-ink-body">
                {{ __($transaction->kind->value === 'income' ? 'transactions.delete_text_income' : 'transactions.delete_text', [
                    'amount' => MoneyFormatter::number($transaction->amount).' '.MoneyFormatter::currencyLabel($transaction->currency),
                    'account' => $transaction->moneyAccount->name,
                ]) }}
            </p>
            <div class="flex gap-2">
                <x-button variant="danger" wire:click="delete">{{ __('transactions.delete') }}</x-button>
                <x-button variant="secondary" x-on:click="$dispatch('close-dialog')">{{ __('transactions.cancel') }}</x-button>
            </div>
        </x-dialog>
    @endcan
</div>
