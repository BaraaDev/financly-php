{{--
    The phone's bottom bar: the main pages as tabs, "Menu" for every other page, and a button for a new transaction.
    The lime pill belongs to the current tab. On a tap, "tabBar" in app.js stretches a copy of it from the tab it leaves
    to the tab it reaches, and carries that motion on when the next page arrives in the middle of it.
--}}
@php
    $canAddTransaction = auth()->user()?->can('create', \App\Models\Transaction::class);
    $tab = 'group relative z-10 flex h-12 min-w-8 flex-1 items-center justify-center gap-1.5 rounded-full text-white/60 transition-[color,scale] duration-300 hover:text-white active:scale-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent data-active:flex-initial data-active:px-3 data-active:text-on-accent';
    $pill = 'rounded-full bg-linear-to-br from-[#E6F87A] to-[#BFE63A] shadow-[0_0_22px_rgb(214_242_75/0.45),inset_0_1px_0_rgb(255_255_255/0.55)]';
    $ownPill = 'absolute inset-0 -z-10 hidden group-data-active:block group-data-moving/tabs:opacity-0 '.$pill;
    $label = 'hidden min-w-0 truncate text-[13px] font-bold group-data-active:block motion-safe:animate-fade';
    $bar = 'bg-hero shadow-[0_14px_34px_-10px_rgb(0_0_0/0.55)] ring-1 ring-white/10';
@endphp

@if ($tabs !== [])
    <div class="pointer-events-none fixed inset-x-0 bottom-0 z-30 bg-linear-to-t from-canvas from-35% to-transparent pt-10 lg:hidden">
        <div class="pointer-events-auto mx-auto flex max-w-md items-center gap-2 px-2.5 pb-[calc(env(safe-area-inset-bottom)+0.75rem)]">
            <nav x-data="tabBar" data-tab-bar aria-label="{{ __('nav.tabs') }}" class="group/tabs relative isolate flex h-14 min-w-0 flex-1 items-center gap-0.5 rounded-full p-1 {{ $bar }}">
                <span data-part="traveller" class="pointer-events-none absolute inset-y-1 hidden group-data-moving/tabs:block {{ $pill }}" aria-hidden="true"></span>

                @foreach ($tabs as $item)
                    <a href="{{ $item['url'] }}" wire:navigate.hover data-tab x-on:click="go($event)" @if ($item['active']) aria-current="page" data-active @endif class="{{ $tab }}">
                        <span class="{{ $ownPill }}" aria-hidden="true"></span>
                        <svg data-icon class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $item['icon'] }}"/></svg>
                        <span class="{{ $label }}">{{ $item['label'] }}</span>
                    </a>
                @endforeach

                <button type="button" data-tab x-on:click="$dispatch('open-menu')" aria-label="{{ __('nav.open_menu') }}" @if ($menuIsActive) aria-current="true" data-active @endif class="{{ $tab }}">
                    <span class="{{ $ownPill }}" aria-hidden="true"></span>
                    <svg data-icon class="size-5 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.9"/><circle cx="12" cy="12" r="1.9"/><circle cx="19" cy="12" r="1.9"/></svg>
                    <span class="{{ $label }}" aria-hidden="true">{{ __('nav.menu') }}</span>
                </button>
            </nav>

            @if ($canAddTransaction)
                <button type="button" x-data x-on:click="$dispatch('open-transaction-form')" aria-label="{{ __('transactions.new') }}" title="{{ __('transactions.new') }}" class="grid size-14 shrink-0 place-items-center rounded-full text-accent transition-transform duration-200 active:scale-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent {{ $bar }}">
                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                </button>
            @endif
        </div>
    </div>
@endif
