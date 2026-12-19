<?php

namespace Tests\Contract;

use PHPUnit\Framework\Assert;

/**
 * The bench logins and workspaces that `financly:benchmark --reseed` writes to the tokens file. Both
 * editions serve copies of the same template, so these tokens work on both.
 */
final class BenchData
{
    /**
     * @return array{users: list<array<string, mixed>>, workspaces: list<array<string, mixed>>}
     */
    public static function all(): array
    {
        $path = (string) config('financly.benchmark.tokens_path');
        $data = json_decode((string) @file_get_contents($path), true) ?: [];

        Assert::assertNotEmpty($data['users'] ?? [], "{$path} has no bench users: run `php artisan financly:benchmark --reseed` first.");

        return $data;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function users(): array
    {
        return self::all()['users'];
    }

    /**
     * The first workspace owner.
     *
     * @return array<string, mixed>
     */
    public static function owner(): array
    {
        $login = collect(self::users())->firstWhere('owner', true);

        Assert::assertNotNull($login, 'No bench login owns a workspace.');

        return $login;
    }

    /**
     * The first login with the role.
     *
     * @return array<string, mixed>
     */
    public static function login(string $role): array
    {
        $login = collect(self::users())->firstWhere('role', $role);

        Assert::assertNotNull($login, "No bench login has the role {$role}.");

        return $login;
    }

    /**
     * @return array<string, mixed>
     */
    public static function workspace(string $ulid): array
    {
        return collect(self::all()['workspaces'])->firstWhere('workspace', $ulid) ?? [];
    }

    /**
     * A login that is not a member of the workspace.
     *
     * @return array<string, mixed>
     */
    public static function outsiderOf(string $ulid): array
    {
        $members = collect(self::users())->where('workspace', $ulid)->pluck('email');

        $outsider = collect(self::users())->first(fn (array $login): bool => ! $members->contains($login['email']));

        Assert::assertNotNull($outsider, 'Every bench login belongs to this workspace: reseed with --scale=0.2 or more.');

        return $outsider;
    }
}
