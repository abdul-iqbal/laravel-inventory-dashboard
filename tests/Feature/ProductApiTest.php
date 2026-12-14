<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductApiTest extends TestCase
{
    use RefreshDatabase;

    private const HEADERS = ['X-API-Key' => 'test-api-key'];

    public function test_api_requires_a_key(): void
    {
        $this->getJson('/api/v1/products')->assertUnauthorized();
    }

    public function test_product_can_be_created(): void
    {
        $this->postJson('/api/v1/products', $this->payload(), self::HEADERS)
            ->assertCreated()
            ->assertJsonPath('data.sku', 'SKU-100')
            ->assertJsonPath('data.low_stock', false);
    }

    public function test_duplicate_sku_is_rejected(): void
    {
        Product::create($this->payload());

        $this->postJson('/api/v1/products', $this->payload(), self::HEADERS)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sku');
    }

    public function test_low_stock_filter_and_summary_are_consistent(): void
    {
        Product::create($this->payload(['quantity' => 3, 'reorder_level' => 5]));
        Product::create($this->payload(['sku' => 'SKU-200', 'quantity' => 20]));

        $this->getJson('/api/v1/products?low_stock=1', self::HEADERS)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('summary.low_stock_count', 1);
    }

    public function test_stock_adjustment_is_atomic_and_cannot_go_negative(): void
    {
        $product = Product::create($this->payload(['quantity' => 5]));

        $this->postJson("/api/v1/products/{$product->id}/adjust-stock", [
            'change' => -3,
            'reason' => 'Order allocation',
        ], self::HEADERS)->assertOk()->assertJsonPath('data.quantity', 2);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'change' => -3,
            'reason' => 'Order allocation',
            'resulting_quantity' => 2,
        ]);

        $this->postJson("/api/v1/products/{$product->id}/adjust-stock", [
            'change' => -3,
            'reason' => 'Invalid allocation',
        ], self::HEADERS)->assertConflict();

        $this->assertDatabaseHas('products', ['id' => $product->id, 'quantity' => 2]);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_quantity_cannot_bypass_the_stock_movement_workflow(): void
    {
        $product = Product::create($this->payload(['quantity' => 5]));

        $this->patchJson("/api/v1/products/{$product->id}", [
            'quantity' => 99,
        ], self::HEADERS)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quantity');

        $this->assertDatabaseHas('products', ['id' => $product->id, 'quantity' => 5]);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'sku' => 'SKU-100',
            'name' => 'Client-safe product',
            'quantity' => 10,
            'reorder_level' => 5,
        ], $overrides);
    }
}
