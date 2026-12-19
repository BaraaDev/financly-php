<?php

namespace App\Actions\Categories;

use App\Models\Category;
use Illuminate\Support\Facades\DB;

class RestoreCategory
{
    public function handle(Category $category): void
    {
        DB::transaction(function () use ($category): void {
            $category->update(['archived_at' => null]);
            $category->ledgerAccount()->withoutGlobalScope('workspace')->sole()->update(['archived_at' => null]);

            if ($category->parent !== null && $category->parent->isArchived()) {
                (new self)->handle($category->parent);
            }
        });
    }
}
