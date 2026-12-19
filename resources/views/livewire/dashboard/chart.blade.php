@php
    use App\Support\Money\MoneyFormatter;

    $points = $figures['chart'];
    $peak = max(1, ...array_map(fn ($point) => max($point['income']->getMinorAmount()->toInt(), $point['expenses']->getMinorAmount()->toInt()), $points));
    $peakThousands = $peak / 100 / 1000;
    $step = max(1, (int) ceil($peakThousands / 3 / 5) * 5);
    $top = $step * 3;
    $height = fn ($money) => max(1, round($money->getMinorAmount()->toInt() / 100 / 1000 / $top * 100, 1));
@endphp

{{-- Income (solid white bars) against expenses (translucent bars) on the ember gradient card. --}}
<div class="grad-ember flex min-w-0 flex-col gap-5 rounded-card p-5 sm:p-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="flex flex-col gap-0.5">
            <h2 class="text-lg">{{ __('dashboard.chart_title') }}</h2>
            <span class="text-sm opacity-75">{{ __('dashboard.chart_subtitle', ['currency' => $baseLabel]) }}</span>
        </div>
        <ul class="flex gap-2 text-xs font-bold" aria-label="{{ __('dashboard.chart_title') }}">
            <li class="flex h-7 items-center gap-1.5 rounded-full bg-white/20 px-3"><span class="size-2.5 rounded-full bg-white"></span>{{ __('dashboard.legend_income') }}</li>
            <li class="flex h-7 items-center gap-1.5 rounded-full bg-white/20 px-3"><span class="size-2.5 rounded-full bg-white/40 ring-1 ring-white/70"></span>{{ __('dashboard.legend_expenses') }}</li>
        </ul>
    </div>

    <figure class="flex flex-col gap-2">
        <div class="flex gap-3" aria-hidden="true">
            <div class="tabular flex h-44 flex-col justify-between text-xs opacity-75">
                @foreach ([3, 2, 1, 0] as $tick)
                    <span>{{ $tick * $step }}</span>
                @endforeach
            </div>
            <div class="grid h-44 flex-1 grid-cols-6 gap-2 border-b border-current/25">
                @foreach ($points as $index => $point)
                    <div wire:key="chart-{{ $index }}" tabindex="0" dir="ltr" class="group relative flex items-end justify-center gap-1.5 rounded-lg outline-none focus-visible:ring-2 focus-visible:ring-current">
                        <div class="w-1/4 max-w-4 origin-bottom rounded-t-full bg-white transition-[height] duration-500 ease-out motion-safe:animate-grow" style="height: {{ $height($point['income']) }}%; animation-delay: {{ 250 + $index * 60 }}ms"></div>
                        <div class="w-1/4 max-w-4 origin-bottom rounded-t-full bg-white/40 transition-[height] duration-500 ease-out motion-safe:animate-grow" style="height: {{ $height($point['expenses']) }}%; animation-delay: {{ 310 + $index * 60 }}ms"></div>
                        <div class="pointer-events-none absolute -top-2 z-10 hidden -translate-y-full flex-col gap-0.5 whitespace-nowrap rounded-2xl bg-hero px-3.5 py-2.5 text-xs text-white shadow-lg group-hover:flex group-focus-visible:flex">
                            <span class="font-bold">{{ $point['month']->locale(app()->getLocale())->translatedFormat('F Y') }}</span>
                            <span>{{ __('dashboard.legend_income') }}: <span dir="ltr">{{ MoneyFormatter::number($point['income']) }}</span></span>
                            <span>{{ __('dashboard.legend_expenses') }}: <span dir="ltr">{{ MoneyFormatter::number($point['expenses']) }}</span></span>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="ms-8 grid grid-cols-6 gap-2 text-center text-xs sm:text-sm" aria-hidden="true">
            @foreach ($points as $point)
                <span @class(['truncate', 'font-bold' => $loop->last, 'opacity-75' => ! $loop->last])>{{ $point['month']->locale(app()->getLocale())->translatedFormat('F') }}</span>
            @endforeach
        </div>
        <div class="sr-only"><table>
            <caption>{{ __('dashboard.chart_table') }}</caption>
            <thead><tr><th scope="col">{{ __('transactions.columns.date') }}</th><th scope="col">{{ __('dashboard.legend_income') }}</th><th scope="col">{{ __('dashboard.legend_expenses') }}</th></tr></thead>
            <tbody>
                @foreach ($points as $point)
                    <tr><th scope="row">{{ $point['month']->locale(app()->getLocale())->translatedFormat('F Y') }}</th><td>{{ MoneyFormatter::number($point['income']) }}</td><td>{{ MoneyFormatter::number($point['expenses']) }}</td></tr>
                @endforeach
            </tbody>
        </table></div>
    </figure>

    <dl class="flex flex-wrap items-baseline justify-between gap-x-10 gap-y-2 border-t border-current/20 pt-4">
        <dt class="text-sm opacity-75">{{ __('dashboard.average_expenses') }}</dt>
        <dd class="tabular dot-matrix text-2xl leading-none" dir="ltr" x-data x-init="window.countUp?.($el)">{{ MoneyFormatter::whole($figures['average_expenses_6m']) }}</dd>
    </dl>
</div>
