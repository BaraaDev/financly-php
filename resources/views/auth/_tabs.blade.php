@props(['active'])

<nav class="flex gap-1 rounded-full bg-subtle p-1" aria-label="{{ __('auth_ui.sign_in') }} / {{ __('auth_ui.create_account') }}">
    @foreach (['login' => __('auth_ui.sign_in'), 'register' => __('auth_ui.create_account')] as $route => $label)
        <a href="{{ route($route) }}" @if ($active === $route) aria-current="page" @endif @class([
            'flex h-11 flex-1 items-center justify-center rounded-full text-[15px] transition-colors',
            'bg-raised font-bold text-ink shadow-soft' => $active === $route,
            'text-ink-secondary hover:text-ink' => $active !== $route,
        ])>{{ $label }}</a>
    @endforeach
</nav>
