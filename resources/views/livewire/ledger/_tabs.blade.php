<nav class="flex gap-1.5 overflow-x-auto" aria-label="{{ __('nav.accounting') }}">
    @foreach ([
        'entries' => ['ledger.entries', __('nav.ledger_entries'), 'ledger.view'],
        'trial' => ['ledger.trial-balance', __('nav.trial_balance'), 'ledger.view'],
        'accounts' => ['ledger.accounts', __('nav.chart_of_accounts'), 'ledger.view'],
        'periods' => ['ledger.periods', __('nav.periods'), 'periods.view'],
    ] as $key => [$route, $label, $permission])
        @can($permission)
            <a href="{{ route($route, $workspace) }}" wire:navigate.hover @if ($active === $key) aria-current="page" @endif @class([
                'flex h-10 items-center whitespace-nowrap rounded-full px-4 text-sm transition-colors',
                'bg-raised font-bold text-ink shadow-soft' => $active === $key,
                'bg-surface/70 text-ink-secondary hover:bg-raised hover:text-ink' => $active !== $key,
            ])>{{ $label }}</a>
        @endcan
    @endforeach
</nav>
