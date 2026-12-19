<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Database\Seeder;

/**
 * Ten thousand signed-up users, each with the personal workspace that registration creates.
 * Not part of DatabaseSeeder: run it on its own, to compare with the Rust edition's `users` seeder.
 */
class UsersSeeder extends Seeder
{
    public const COUNT = 10_000;

    public function run(): void
    {
        $batch = now()->timestamp;

        User::factory()
            ->count(self::COUNT)
            ->withPersonalWorkspace()
            ->sequence(fn (Sequence $sequence): array => ['email' => 'user'.($sequence->index + 1).".{$batch}@example.com"])
            ->create();
    }
}
