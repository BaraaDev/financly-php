<?php

namespace App\Models;

use App\Enums\MembershipStatus;
use App\Models\Concerns\Auditable;
use App\Support\CurrentWorkspace;
use Database\Factories\MembershipFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Once;

#[Fillable([
    'workspace_id', 'user_id', 'invited_email', 'role', 'status', 'invitation_token_hash',
    'invited_by', 'invitation_expires_at', 'joined_at', 'removed_at',
])]
#[Hidden(['invitation_token_hash'])]
class Membership extends Model
{
    /** @use HasFactory<MembershipFactory> */
    use Auditable, HasFactory;

    /**
     * A changed membership forgets the lookups remembered for this request (User::activeMembershipIn).
     */
    protected static function booted(): void
    {
        static::saved(function (): void {
            Once::flush();
        });
        static::deleted(function (): void {
            Once::flush();
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MembershipStatus::class,
            'invitation_expires_at' => 'datetime',
            'joined_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /**
     * @return HasMany<MembershipPermissionDenial, $this>
     */
    public function denials(): HasMany
    {
        return $this->hasMany(MembershipPermissionDenial::class);
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active;
    }

    /**
     * Make the member's spatie role in this workspace match the role column.
     */
    public function syncRoleAssignment(): void
    {
        if ($this->user === null) {
            return;
        }

        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId($this->workspace_id);

        $this->user->unsetRelation('roles');
        $this->user->syncRoles($this->isActive() ? [$this->role] : []);
        $this->user->unsetRelation('roles')->unsetRelation('permissions');

        setPermissionsTeamId($previousTeam);
        app(CurrentWorkspace::class)->forgetGrants();
    }

    public function invitationHasExpired(): bool
    {
        return $this->invitation_expires_at !== null && $this->invitation_expires_at->isPast();
    }
}
