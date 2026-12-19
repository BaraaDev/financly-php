@php
    $navItem = 'flex h-11 shrink-0 items-center gap-3 rounded-full px-4 text-sm transition-colors';
    $navItem .= ' group bg-surface/70 text-ink-body hover:bg-raised hover:text-ink data-current:bg-raised data-current:font-bold data-current:text-ink data-current:shadow-soft';
@endphp

{{-- Brand and workspace stay on top, settings and the user card at the foot; the links between them scroll when they do not fit (accountant mode adds a whole group). --}}
<div class="flex h-full flex-col gap-1.5 px-4 pt-2 pb-6 lg:pt-6">
    <a href="{{ route('home') }}" wire:navigate.hover class="flex shrink-0 items-center gap-2.5 px-2 pb-4 max-lg:hidden">
        <x-logo class="size-8" />
        <span class="text-xl font-bold text-ink" dir="ltr">Financly</span>
    </a>

    @if ($workspace)
        <div class="shrink-0">
            <livewire:workspace-switcher :workspace="$workspace" />
        </div>
    @endif

    <nav
        aria-label="{{ __('nav.main') }}"
        {{-- When the links scroll, start with the current page in view. --}}
        x-data
        x-init="const current = $el.querySelector('[aria-current=page]'); if (current) $el.scrollTop = current.offsetTop - ($el.clientHeight - current.offsetHeight) / 2"
        {{-- wire:current moves data-current between links on each visit; aria-current follows it. --}}
        x-on:livewire:navigated.document="$root.closest('aside').querySelectorAll('a[wire\\:current], a[wire\\:current\\.exact]').forEach((link) => link.hasAttribute('data-current') ? link.setAttribute('aria-current', 'page') : link.removeAttribute('aria-current'))"
        class="relative -mx-3 flex min-h-32 flex-1 flex-col gap-1.5 overflow-y-auto px-3 pb-6 [mask-image:linear-gradient(to_bottom,black_calc(100%-1.5rem),transparent)] [scrollbar-width:thin]"
    >
        @foreach ($groups as $group)
            <p class="shrink-0 px-4 pt-4 pb-1 text-xs text-ink-muted">{{ $group['title'] }}</p>
            @foreach ($group['items'] as $item)
                <a
                    href="{{ $item['url'] }}"
                    wire:navigate.hover
                    @if ($item['active']) aria-current="page" data-current @endif
                    @if ($item['exact']) wire:current.exact @else wire:current @endif
                    class="{{ $navItem }}"
                >
                    <svg class="size-[18px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $item['icon'] }}"/></svg>
                    <span class="min-w-0 flex-1 truncate">{{ $item['label'] }}</span>
                    <span class="hidden size-2 shrink-0 rounded-full bg-accent ring-1 ring-on-accent/15 group-data-current:block" aria-hidden="true"></span>
                </a>
            @endforeach
        @endforeach
    </nav>

    <div class="flex shrink-0 flex-col gap-2">
        @if (Route::has('settings'))
            <a href="{{ route('settings') }}" wire:navigate.hover wire:current @if (request()->routeIs('settings*')) aria-current="page" data-current @endif class="{{ $navItem }}">
                <svg class="size-[18px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 9a3 3 0 1 0 0 6a3 3 0 1 0 0-6zM12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1"/></svg>
                {{ __('nav.settings') }}
            </a>
        @endif

        {{-- The signed-in user with sign-out, then the language and appearance switches. --}}
        @auth
            @php($membership = app(\App\Support\CurrentWorkspace::class)->membership())
            <div class="flex flex-col gap-3 rounded-3xl bg-surface p-3.5">
                <div class="flex items-center gap-3">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-accent font-bold text-on-accent">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
                    <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                        <span class="truncate text-sm font-bold text-ink">{{ auth()->user()->name }}</span>
                        @if ($membership)
                            <span class="truncate text-xs text-ink-muted">{{ __('enums.role.'.$membership->role) }}</span>
                        @endif
                    </span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" title="{{ __('auth_ui.sign_out') }}" aria-label="{{ __('auth_ui.sign_out') }}" class="flex size-9 items-center justify-center rounded-full bg-raised text-ink-secondary transition-colors hover:text-ink">
                            <svg class="size-[18px] rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 20H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h3M15 16l4-4-4-4M19 12H9"/></svg>
                        </button>
                    </form>
                </div>
                <x-preference-toggles />
            </div>
        @endauth
    </div>
</div>
