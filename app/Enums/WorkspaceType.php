<?php

namespace App\Enums;

enum WorkspaceType: string
{
    case Personal = 'personal';
    case Family = 'family';
    case Business = 'business';

    public function label(): string
    {
        return __('enums.workspace_type.'.$this->value);
    }

    /**
     * The fixed identifying color of this workspace type (design system, workspace colors).
     */
    public function color(): string
    {
        return match ($this) {
            self::Personal => '#0B7A5C',
            self::Family => '#6345B8',
            self::Business => '#2457C5',
        };
    }

    public function acceptsMembers(): bool
    {
        return $this !== self::Personal;
    }

    /**
     * The role given to the workspace owner.
     */
    public function ownerRole(): string
    {
        return match ($this) {
            self::Personal => 'owner',
            self::Family => 'family_manager',
            self::Business => 'business_owner',
        };
    }
}
