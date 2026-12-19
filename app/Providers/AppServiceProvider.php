<?php

namespace App\Providers;

use App\Http\Middleware\EnsureWorkspaceMember;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Support\Search\ConceptEmbedder;
use App\Support\SessionRegistry;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(CurrentWorkspace::class);
        $this->app->singleton(ConceptEmbedder::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Password::defaults(fn (): Password => Password::min(10)->uncompromised());

        Blade::anonymousComponentPath(resource_path('views/layouts'), 'layouts');

        JsonResource::withoutWrapping();

        Livewire::addPersistentMiddleware([
            SetLocale::class,
            EnsureWorkspaceMember::class,
        ]);

        $this->registerWorkspacePermissionGate();

        Event::listen(function (Logout $event): void {
            if ($event->user !== null && request()->hasSession()) {
                app(SessionRegistry::class)->forget((int) $event->user->getAuthIdentifier(), request()->session()->getId());
            }
        });
    }

    /**
     * Resolves "{area}.{action}" abilities inside the current workspace:
     * owners may do everything, a per-member denial always wins, otherwise the member's roles and direct grants decide.
     */
    private function registerWorkspacePermissionGate(): void
    {
        Gate::before(function (User $user, string $ability): ?bool {
            if (! str_contains($ability, '.')) {
                return null;
            }

            $current = app(CurrentWorkspace::class);
            $workspace = $current->workspace();

            if ($workspace === null) {
                return false;
            }

            if ($workspace->isOwnedBy($user)) {
                return true;
            }

            $membership = $current->membership()?->user_id === $user->id
                ? $current->membership()
                : $user->activeMembershipIn($workspace)?->load('denials');

            if ($membership === null || ! $membership->isActive()) {
                return false;
            }

            if ($membership->denials->contains('permission', $ability)) {
                return false;
            }

            return in_array($ability, $current->grantedTo($user), true);
        });
    }
}
