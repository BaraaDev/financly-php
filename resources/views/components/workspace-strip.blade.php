@props(['workspace' => null])

<div class="h-1" style="background: {{ $workspace?->color() ?? '#0B7A5C' }}" aria-hidden="true"></div>
