<?php

namespace Database\Factories;

use App\Models\Attachment;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Tests that use this factory should call Storage::fake('local') first.
 *
 * @extends Factory<Attachment>
 */
class AttachmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ulid' => fn (): string => (string) Str::ulid(),
            'workspace_id' => fn (array $attributes): int => Transaction::query()->withoutGlobalScopes()->findOrFail($attributes['attachable_id'])->workspace_id,
            'attachable_type' => (new Transaction)->getMorphClass(),
            'attachable_id' => Transaction::factory(),
            'disk' => 'local',
            'path' => fn (array $attributes): string => tap('attachments/test/'.$attributes['ulid'].'.jpg', fn (string $path) => Storage::disk('local')->put($path, 'image')),
            'original_name' => 'receipt.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 5,
        ];
    }

    public function image(): static
    {
        return $this->state(fn (): array => ['mime_type' => 'image/jpeg', 'original_name' => 'receipt.jpg']);
    }

    public function pdf(): static
    {
        return $this->state(fn (): array => ['mime_type' => 'application/pdf', 'original_name' => 'invoice.pdf']);
    }
}
