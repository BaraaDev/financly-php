<?php

namespace App\View\Components;

use App\Enums\WorkspaceType;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Component;

/**
 * The approved sidebar: sections depend on the workspace type and on the member's permissions.
 * Items whose route does not exist yet (later features) are hidden automatically.
 */
class Sidebar extends Component
{
    public ?Workspace $workspace;

    /** @var list<array{title: string, items: list<array{label: string, url: string, icon: string, active: bool, exact: bool}>}> */
    public array $groups;

    public function __construct()
    {
        $this->workspace = app(CurrentWorkspace::class)->workspace();
        $this->groups = $this->workspace ? $this->buildGroups($this->workspace) : [];
    }

    /**
     * Names the desktop sidebar kept across wire:navigate visits. Anything the sidebar shows changes the name,
     * so a new workspace, language, role or set of links draws it afresh, while plain page visits reuse it.
     */
    public static function persistKey(string $name = 'sidebar', bool $bare = false): string
    {
        $sidebar = new self;
        $links = array_map(fn (array $group): array => [$group['title'], array_column($group['items'], 'url')], $sidebar->groups);

        return $name.'-'.md5((string) json_encode([
            app()->getLocale(),
            $bare,
            auth()->user()?->name,
            auth()->user()?->appearance,
            app(CurrentWorkspace::class)->membership()?->role,
            $sidebar->workspace?->only(['ulid', 'name', 'base_currency', 'archived_at']),
            $links,
        ]));
    }

    public function render(): View|Closure|string
    {
        return view('components.sidebar');
    }

    /**
     * @return list<array{title: string, items: list<array{label: string, url: string, icon: string, active: bool, exact: bool}>}>
     */
    private function buildGroups(Workspace $workspace): array
    {
        $user = auth()->user();
        $showLedger = $workspace->type === WorkspaceType::Business || (bool) $user?->accountant_mode;

        $definitions = [
            [__('nav.overview'), [
                ['dashboard', __('nav.home'), 'M3 10l9-6 9 6v10H3zM9 20v-6h6v6', null],
                ['transactions.index', __('nav.transactions'), 'M4 7h13l-3-3M20 17H7l3 3', 'transactions.view'],
                ['accounts.index', __('nav.accounts'), 'M3 6h18v12H3zM3 10h18M16 15h2', 'accounts.view'],
                ['debts.index', __('nav.debts'), 'M4 8h14l-3-3M20 16H6l3 3', 'debts.view'],
                ['parties.index', __('nav.parties'), 'M12 4a4 4 0 1 0 0 8a4 4 0 1 0 0-8zM4 21a8 8 0 0 1 16 0', 'parties.view'],
            ]],
            [__('nav.accounting'), $showLedger ? [
                ['ledger.entries', __('nav.ledger_entries'), 'M4 4h16v16H4zM4 9h16M10 9v11', 'ledger.view'],
                ['ledger.trial-balance', __('nav.trial_balance'), 'M4 19V9M10 19V5M16 19v-7M22 19H2', 'ledger.view'],
                ['ledger.accounts', __('nav.chart_of_accounts'), 'M6 3h9l4 4v14H6zM9 13h6M9 17h4', 'ledger.view'],
                ['ledger.periods', __('nav.periods'), 'M3 5h18v16H3zM3 10h18M8 3v4M16 3v4', 'periods.view'],
            ] : []],
            [__('nav.admin'), [
                ['members.index', __('nav.members'), 'M9 4.5a3.5 3.5 0 1 0 0 7a3.5 3.5 0 1 0 0-7zM2.5 20a6.5 6.5 0 0 1 13 0M17 7a2.5 2.5 0 1 0 0 5a2.5 2.5 0 1 0 0-5zM15 14.5a5 5 0 0 1 6.5 5.5', $workspace->type->acceptsMembers() ? 'members.view' : false],
                ['currencies.rates', __('nav.exchange_rates'), 'M7 7h11l-3-3M17 17H6l3 3', 'currencies.view'],
                ['audit.index', __('nav.audit'), 'M12 8v4l3 2M12 3a9 9 0 1 0 0 18a9 9 0 1 0 0-18z', 'audit.view'],
            ]],
        ];

        $groups = [];

        foreach ($definitions as [$title, $items]) {
            $visible = [];

            foreach ($items as [$route, $label, $icon, $permission]) {
                if ($permission === false || ! Route::has($route)) {
                    continue;
                }

                if ($permission !== null && ! $user?->can($permission)) {
                    continue;
                }

                $visible[] = [
                    'label' => $label,
                    'url' => route($route, ['workspace' => $workspace]),
                    'icon' => $icon,
                    'active' => request()->routeIs($route) || request()->routeIs(str_replace('.index', '.*', $route)),
                    'exact' => ! str_ends_with($route, '.index'),
                ];
            }

            if ($visible !== []) {
                $groups[] = ['title' => $title, 'items' => $visible];
            }
        }

        return $groups;
    }
}
