@php($locale = app()->getLocale())
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}" data-appearance="system">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Financly">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    <title>{{ isset($title) ? $title.' · ' : '' }}Financly</title>
    <script>
        if (window.matchMedia('(prefers-color-scheme: dark)').matches) {
            document.documentElement.classList.add('dark');
        }
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-canvas font-sans text-ink">
    <div class="flex min-h-screen flex-wrap gap-4 p-4">
        <section class="flex flex-[1_1_520px] items-center justify-center px-2 py-8 sm:px-6">
            <div class="flex w-full max-w-[460px] flex-col gap-6">
                <div class="flex items-center justify-between px-2">
                    <a href="{{ url('/') }}" class="flex items-center gap-2.5">
                        <x-logo class="size-9" />
                        <span class="text-[22px] font-bold" dir="ltr">Financly</span>
                    </a>
                    <a href="{{ request()->fullUrlWithQuery(['lang' => $locale === 'ar' ? 'en' : 'ar']) }}" class="flex h-9 items-center rounded-full bg-raised px-4 text-sm font-bold text-ink-body shadow-soft">
                        {{ $locale === 'ar' ? 'English' : 'العربية' }}
                    </a>
                </div>

                <div class="flex flex-col gap-6 rounded-[2rem] border border-line bg-surface p-6 sm:p-8">
                    {{ $slot }}
                </div>
            </div>
        </section>

        {{-- Promo panel: a gradient card with the three steps as glass tiles. --}}
        <section class="grad-meadow hidden flex-[1_1_520px] flex-col justify-center gap-8 rounded-[2.25rem] px-12 py-16 lg:flex">
            <div class="flex max-w-[520px] flex-col gap-3">
                <span class="self-start rounded-full bg-accent px-3 py-1 text-xs font-bold text-on-accent">{{ __('auth_ui.promo_eyebrow') }}</span>
                <h2 class="text-[34px] leading-snug font-light">{{ __('auth_ui.promo_title') }}</h2>
            </div>
            <ol class="flex max-w-[520px] flex-col gap-3">
                @foreach (__('auth_ui.promo_steps') as $index => $step)
                    <li class="flex items-start gap-4 rounded-3xl bg-white/20 px-5 py-4 backdrop-blur-sm">
                        <span class="dot-matrix text-[28px] leading-none" dir="ltr">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                        <span class="flex flex-col gap-1"><span class="text-[17px] font-bold">{{ $step['title'] }}</span><span class="text-sm leading-relaxed opacity-80">{{ $step['text'] }}</span></span>
                    </li>
                @endforeach
            </ol>
        </section>
    </div>
    @livewireScripts
</body>
</html>
