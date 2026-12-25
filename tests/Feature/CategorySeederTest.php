<?php

namespace Tests\Feature;

use App\Models\Category;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategorySeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_running_twice_does_not_duplicate_shared_categories(): void
    {
        // Demo verisi komuttan önce çalışmış olabilir.
        Category::create(['name' => 'Market', 'is_default' => true]);

        $this->seed(CategorySeeder::class);
        $this->seed(CategorySeeder::class);

        $this->assertSame(
            ['Eğlence', 'Fatura', 'Freelance', 'Maaş', 'Market'],
            Category::where('is_default', true)->pluck('name')->sort()->values()->all(),
        );
    }
}
