<?php

use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\ProductUnit;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\StoreStock;
use App\Models\Supplier;
use App\Models\User;
use App\Support\ProductSku;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->store = Store::create(['name' => 'Main Store', 'is_default' => true, 'active' => true]);
    ProductBrand::create(['name' => 'Yamaha']);
    ProductUnit::create(['name' => 'Piece', 'type' => 'Quantity']);
    $this->supplier = Supplier::create(['name' => 'Parts Supplier']);
    $this->entry = ['name' => 'Brake Pad', 'brand' => 'Yamaha', 'cost_price' => 100, 'selling_price' => 150, 'minimum_stock' => 0, 'opening_quantity' => 0];
});

test('product entry and adjustment forms render shared fields without a category requirement', function () {
    $this->get(route('products.create'))->assertOk()->assertSeeText('Part Number')->assertSee('placeholder="PRD-000001"', false)
        ->assertDontSee('name="category_id"', false)->assertSee('data-placeholder="Search supplier…"', false);
    $this->get(route('products.adjustments'))->assertOk()->assertSee('id="adjustment-new-product-form"', false)
        ->assertSee('id="adjustment-product-details-form"', false)->assertSeeText('Apply Details');
    $product = Product::create(['name' => 'Old part', 'code' => 'OLD-001', 'unit' => 'Piece']);
    $this->get(route('products.edit', $product))->assertOk()->assertSeeText('Part Number')->assertDontSee('name="category_id"', false);
});

test('blank SKUs generate sequential unused codes across shops including deleted products and default to Piece', function () {
    $used = Product::create(['name' => 'Existing', 'code' => 'PRD-000001', 'shop_type' => 'helmet']);
    $used->delete();
    $this->postJson(route('products.store'), $this->entry)->assertCreated()->assertJsonPath('product.code', 'PRD-000002')
        ->assertJsonPath('product.unit', 'Piece')->assertJsonPath('product.category_id', null)->assertJsonPath('next_sku', 'PRD-000003');
    $this->postJson(route('products.store'), array_replace($this->entry, ['code' => '']))->assertCreated()->assertJsonPath('product.code', 'PRD-000003');
    $this->postJson(route('products.store'), array_replace($this->entry, ['code' => 'CUSTOM-SKU']))->assertCreated()->assertJsonPath('product.code', 'CUSTOM-SKU');
    expect(ProductSku::preview())->toBe('PRD-000004');
});

test('popup creation saves all product details image and opening stock and returns usable stock data', function () {
    Storage::fake('public');
    $response = $this->postJson(route('products.store'), array_replace($this->entry, [
        'barcode' => 'PART-101', 'rack_number' => 'A1', 'model_compatibility' => 'FZ-S',
        'supplier_id' => $this->supplier->id, 'unit' => 'Piece', 'reorder_level' => 5,
        'opening_quantity' => 3, 'image' => UploadedFile::fake()->image('part.jpg'),
    ]))->assertCreated()->assertJsonPath('product.barcode', 'PART-101')->assertJsonPath('product.supplier_id', $this->supplier->id);
    $product = Product::findOrFail($response->json('product.id'));
    Storage::disk('public')->assertExists($product->image_path);
    expect($product->rack_number)->toBe('A1')->and($product->model_compatibility)->toBe('FZ-S')
        ->and((float) $product->reorder_level)->toBe(5.0)->and((float) StoreStock::sole()->quantity)->toBe(3.0)
        ->and(StockMovement::sole()->type)->toBe('opening');
});

test('adjustments can save name and product details with zero quantity and preserve omitted fields', function () {
    $product = Product::create(['name' => 'Old name', 'code' => 'DETAIL-1', 'cost_price' => 100, 'selling_price' => 150, 'brand' => 'Yamaha', 'unit' => 'Piece']);
    $this->post(route('products.adjustments.store'), ['store_id' => $this->store->id, 'direction' => 'increase', 'products' => [[
        'id' => $product->id, 'quantity' => 0, 'name' => 'Correct name', 'brand' => 'Yamaha', 'supplier_id' => $this->supplier->id,
        'unit' => 'Set', 'model_compatibility' => 'FZ', 'barcode' => 'PART-NEW', 'rack_number' => 'B2', 'minimum_stock' => 2, 'reorder_level' => 6,
    ]]])->assertSessionHasNoErrors();
    $product->refresh();
    expect($product->name)->toBe('Correct name')->and($product->supplier_id)->toBe($this->supplier->id)->and($product->unit)->toBe('Set')
        ->and($product->barcode)->toBe('PART-NEW')->and($product->rack_number)->toBe('B2')->and((float) $product->reorder_level)->toBe(6.0)
        ->and((float) $product->cost_price)->toBe(100.0)->and((float) StoreStock::sole()->quantity)->toBe(0.0)->and(StockMovement::count())->toBe(1);
    $this->post(route('products.adjustments.store'), ['store_id' => $this->store->id, 'direction' => 'increase', 'products' => [[
        'id' => $product->id, 'quantity' => 1, 'name' => 'Final name',
    ]]])->assertSessionHasNoErrors();
    expect($product->fresh()->barcode)->toBe('PART-NEW')->and($product->fresh()->unit)->toBe('Set');
});

test('duplicate part numbers invalid details and suppliers in another shop are rejected', function () {
    $product = Product::create(['name' => 'Part', 'code' => 'DETAIL-1']);
    Product::create(['name' => 'Other', 'code' => 'DETAIL-2', 'barcode' => 'TAKEN']);
    $otherSupplier = Supplier::create(['name' => 'Other supplier', 'shop_type' => 'helmet']);
    $base = ['store_id' => $this->store->id, 'direction' => 'increase', 'products' => [['id' => $product->id, 'quantity' => 0]]];
    foreach (['barcode' => 'TAKEN', 'name' => '', 'unit' => '', 'reorder_level' => -1, 'supplier_id' => $otherSupplier->id] as $field => $value) {
        $data = $base;
        $data['products'][0][$field] = $value;
        $this->postJson(route('products.adjustments.store'), $data)->assertUnprocessable()->assertJsonValidationErrors('products.0.'.$field);
    }
    expect($product->fresh()->name)->toBe('Part')->and(StockMovement::count())->toBe(0);
});

test('a failed adjustment rolls back every product detail change', function () {
    $first = Product::create(['name' => 'First', 'code' => 'ROLLBACK-1']);
    $second = Product::create(['name' => 'Second', 'code' => 'ROLLBACK-2']);
    StoreStock::create(['store_id' => $this->store->id, 'product_id' => $first->id, 'quantity' => 2]);
    $this->postJson(route('products.adjustments.store'), ['store_id' => $this->store->id, 'direction' => 'decrease', 'products' => [
        ['id' => $first->id, 'quantity' => 1, 'name' => 'Changed first', 'barcode' => 'ROLLBACK-PART'],
        ['id' => $second->id, 'quantity' => 1, 'name' => 'Changed second'],
    ]])->assertUnprocessable();
    expect($first->fresh()->name)->toBe('First')->and($first->fresh()->barcode)->toBeNull()
        ->and($second->fresh()->name)->toBe('Second')->and((float) StoreStock::sole()->quantity)->toBe(2.0)->and(StockMovement::count())->toBe(0);
});
