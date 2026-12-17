<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_category(): void
    {
        $this->postJson('/api/categories', [
            'name' => 'Papelaria', 'slug' => 'papelaria',
        ])->assertCreated()->assertJsonPath('data.slug', 'papelaria');

        $this->assertDatabaseHas('categories', ['slug' => 'papelaria']);
    }

    public function test_rejects_duplicate_slug(): void
    {
        Category::factory()->create(['slug' => 'papelaria']);

        $this->postJson('/api/categories', [
            'name' => 'Outra', 'slug' => 'papelaria',
        ])->assertUnprocessable()->assertJsonValidationErrors('slug');
    }

    public function test_lists_categories_with_product_count(): void
    {
        $category = Category::factory()->create();
        Product::factory()->count(3)->create(['category_id' => $category->id]);

        $this->getJson('/api/categories')
            ->assertOk()
            ->assertJsonPath('data.0.products_count', 3);
    }

    public function test_cannot_delete_category_with_products(): void
    {
        $category = Category::factory()->create();
        Product::factory()->create(['category_id' => $category->id]);

        $this->deleteJson("/api/categories/{$category->id}")
            ->assertUnprocessable();

        $this->assertDatabaseHas('categories', ['id' => $category->id]);
    }

    public function test_deletes_empty_category(): void
    {
        $category = Category::factory()->create();

        $this->deleteJson("/api/categories/{$category->id}")->assertNoContent();
        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }
}
