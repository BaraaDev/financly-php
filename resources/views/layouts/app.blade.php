@php
    $locale = app()->getLocale();
    $appearance = auth()->user()?->appearance?->value ?? 'system';
    $workspace = app(\App\Support\CurrentWorkspace::class)->workspace();
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}" @class(['dark' => $appearance === 'dark']) data-appearance="{{ $appearance }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#E9EAED">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Financly">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' · ' : '' }}Financly</title>
    {{-- wire:navigate swaps pages without reloading, so the appearance is re-applied on every navigation. --}}
    <script data-navigate-once>
        window.applyAppearance = () => {
            const appearance = document.documentElement.dataset.appearance;
            const dark = appearance === 'dark' || (appearance === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.classList.toggle('dark', dark);
            document.querySelector('meta[name="theme-color"]').content = dark ? '#0D0E10' : '#E9EAED';
        };
        window.applyAppearance();
        {{-- The swap copies the server's <html> attributes, which drop "dark" in system mode: apply it again before the new page is painted. --}}
        document.addEventListener('livewire:navigating', (event) => event.detail.onSwap(window.applyAppearance));
        document.addEventListener('livewire:navigated', window.applyAppearance);
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-canvas font-sans text-ink">
    <x-workspace-strip :workspace="$workspace" />

    <div class="flex min-h-[calc(100vh-4px)]">
        {{-- Desktop sidebar (pages may opt out with the "bare" layout flag, e.g. onboarding, artboard 34) --}}
        {{-- Kept as it is across wire:navigate visits, so only the page changes; the current link is marked in the browser (wire:current). --}}
        @persist(\App\View\Components\Sidebar::persistKey(bare: $bare ?? false))
            <aside @class(['hidden w-[264px] shrink-0 lg:sticky lg:top-0 lg:h-dvh lg:self-start lg:overflow-y-auto', 'lg:block' => ! ($bare ?? false)])>
                <x-sidebar />
            </aside>
        @endpersist

        {{-- Phone and tablet: the rest of the menu is a sheet that rises from the bottom, opened by the last tab of the bottom bar or by the avatar. --}}
        {{-- Kept across wire:navigate visits like the desktop sidebar; a visit closes it. --}}
        @persist(\App\View\Components\Sidebar::persistKey(name: 'menu'))
        <div x-data="{ menuOpen: false }" x-on:open-menu.window="menuOpen = true" x-on:keydown.escape.window="menuOpen = false" x-on:livewire:navigate.document="menuOpen = false" x-show="menuOpen" x-cloak class="fixed inset-0 z-40 lg:hidden">
            <div x-show="menuOpen" x-transition.opacity.duration.200ms class="absolute inset-0 bg-black/40 backdrop-blur-sm" x-on:click="menuOpen = false"></div>
            <aside
                data-menu-sheet
                x-show="menuOpen"
                x-transition:enter="transition duration-300 ease-out"
                x-transition:enter-start="translate-y-full"
                x-transition:enter-end="translate-y-0"
                x-transition:leave="transition duration-200 ease-in"
                x-transition:leave-start="translate-y-0"
                x-transition:leave-end="translate-y-full"
                class="absolute inset-x-0 bottom-0 mx-auto flex max-h-[88dvh] max-w-lg flex-col rounded-t-[2rem] bg-canvas shadow-xl"
            >
                <button type="button" x-on:click="menuOpen = false" aria-label="{{ __('nav.close_menu') }}" class="flex h-7 shrink-0 items-center justify-center">
                    <span class="h-1.5 w-10 rounded-full bg-line-strong" aria-hidden="true"></span>
                </button>
                <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain pb-[env(safe-area-inset-bottom)]">
                    <x-sidebar />
                </div>
            </aside>
        </div>
        @endpersist

        <div class="flex min-w-0 flex-1 flex-col">
            {{-- The phone's top bar: where you are, and the avatar that opens the menu (language, appearance and sign-out live there). --}}
            <header @class(['sticky top-0 z-30 h-16 items-center gap-3 bg-canvas/85 px-4 backdrop-blur-md sm:px-8 lg:hidden', 'flex' => ! ($bare ?? false), 'hidden' => $bare ?? false])>
                <a href="{{ route('home') }}" wire:navigate.hover class="flex min-w-0 items-center gap-2.5">
                    <x-logo class="size-9 shrink-0" />
                    <span class="flex min-w-0 flex-col gap-0.5 leading-tight">
                        <span class="truncate text-[15px] font-bold text-ink">{{ $workspace?->name ?? 'Financly' }}</span>
                        @if ($workspace)
                            <span class="truncate text-xs text-ink-muted">{{ $workspace->type->label() }} · <span dir="ltr">{{ $workspace->base_currency }}</span></span>
                        @endif
                    </span>
                </a>

                <div class="min-w-0 flex-1">
                    @isset($header)
                        {{ $header }}
                    @endisset
                </div>

                <button type="button" x-data x-on:click="$dispatch('open-menu')" aria-label="{{ __('nav.open_menu') }}" class="flex size-11 shrink-0 items-center justify-center rounded-full bg-accent font-bold text-on-accent shadow-soft transition-transform active:scale-95">
                    {{ mb_substr(auth()->user()->name, 0, 1) }}
                </button>
            </header>

            {{-- Below the lg breakpoint the page ends above the bottom tabs. --}}
            <main @class(['flex flex-1 flex-col gap-5 px-4 py-6 sm:px-8', 'lg:ps-2' => ! ($bare ?? false), 'max-lg:pb-[calc(env(safe-area-inset-bottom)+6.5rem)]' => ! ($bare ?? false)])>
                {{ $slot }}
            </main>
        </div>
    </div>

    @if ($workspace && auth()->user()?->can('create', \App\Models\Transaction::class))
        <livewire:transactions.form :workspace="$workspace" />
    @endif

    @if ($workspace && auth()->user()?->can('create', \App\Models\Debt::class))
        <livewire:debts.form :workspace="$workspace" />
    @endif

    @unless ($bare ?? false)
        <x-tab-bar />
    @endunless

    <x-toast />
    @livewireScripts
</body>
</html>
