<?php

namespace App\View\Components;

use Closure;
use Illuminate\Contracts\View\View;

/**
 * The bottom tabs of the phone layout: the first links of the sidebar's opening group.
 * Every other link stays in the menu, which the last tab opens.
 */
class TabBar extends Sidebar
{
    /** @var list<array{label: string, url: string, icon: string, active: bool}> */
    public array $tabs;

    public bool $menuIsActive;

    public function __construct()
    {
        parent::__construct();

        $this->tabs = array_slice($this->groups[0]['items'] ?? [], 0, 4);
        $this->menuIsActive = ! in_array(true, array_column($this->tabs, 'active'), true);
    }

    public function render(): View|Closure|string
    {
        return view('components.tab-bar');
    }
}
