{{-- Shows session('status') or a dispatched "toast" event for a few seconds. --}}
<div
    x-data="{ message: @js(session('status')), show: @js((bool) session('status')) }"
    x-init="if (show) setTimeout(() => show = false, 8000)"
    x-on:toast.window="message = $event.detail.message ?? $event.detail; show = true; setTimeout(() => show = false, 8000)"
    x-show="show"
    x-cloak
    role="status"
    class="fixed inset-x-4 bottom-[calc(env(safe-area-inset-bottom)+5.75rem)] z-50 mx-auto lg:bottom-6 flex max-w-md items-center gap-3 rounded-full bg-hero px-5 py-3.5 text-sm text-white shadow-lg sm:inset-x-auto sm:end-6"
>
    <svg class="size-[18px] shrink-0 text-accent" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 12l5 5 9-10"/></svg>
    <span class="flex-1" x-text="message"></span>
</div>
