<?php

use App\Models\Access;
use App\Models\User;
use App\Products\Product;
use App\Shopping\Events\ShoppingDayItemCreated;
use App\Shopping\ShoppingDay;
use App\Shopping\ShoppingDayItem;
use Illuminate\Support\Facades\Event;

/*
 * The default quantity of a product is the last one bought, unless another
 * one was chosen in the checklist (required_quantity).
 */

function purchase(
    Product $product,
    string $date,
    ?float $quantity,
    ?float $unitPrice = 10,
): ShoppingDayItem {
    return ShoppingDayItem::factory()->create([
        'shopping_day_id' => ShoppingDay::factory()->create([
            'owner_id' => $product->owner_id,
            'date' => $date,
        ])->id,
        'product_id' => $product->id,
        'quantity' => $quantity,
        'unit_price' => $unitPrice,
    ]);
}

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->product = Product::factory()->create([
        'owner_id' => $this->user->id,
        'name' => 'Jitomate',
    ]);
});

test('last quantity comes from the most recent purchase', function () {
    purchase($this->product, '2026-02-01', 0.73);
    purchase($this->product, '2026-01-01', 4);

    expect($this->product->getLastQuantity())->toBe(0.73);
});

test('last quantity ignores items that were not bought', function (?float $unitPrice) {
    purchase($this->product, '2026-01-01', 3);
    purchase($this->product, '2026-02-01', 8, $unitPrice);

    expect($this->product->getLastQuantity())->toBe(3.0);
})->with(['without price' => null, 'unchecked' => 0]);

test('last quantity only looks at purchases before the given date', function () {
    purchase($this->product, '2026-01-01', 2);
    purchase($this->product, '2026-03-01', 6);

    expect($this->product->getLastQuantity(now()->setDate(2026, 2, 1)))->toBe(2.0);
});

test('last quantity is null for a product never bought', function () {
    expect($this->product->getLastQuantity())->toBeNull();
});

test('pages with the checklist include the last quantity', function () {
    purchase($this->product, '2026-01-01', 2.5);

    $this->actingAs($this->user)
        ->get(route('home'))
        ->assertInertia(fn ($page) => $page
            ->where('products.0.lastQuantity', 2.5)
            ->where('products.0.requiredQuantity', null)
        );

    $friend = User::factory()->create();
    $access = new Access(['user_email' => $friend->email]);
    $access->user_id = $friend->id;
    $access->approved_at = now();
    $access->accessible()->associate($this->user);
    $access->save();

    $this->actingAs($friend)
        ->get(route('products-share.show', $access))
        ->assertInertia(fn ($page) => $page
            ->where('products.0.lastQuantity', 2.5)
        );
});

test('a started shopping day uses the last quantity by default', function () {
    $this->product->update(['is_required' => true]);
    purchase($this->product, '2026-01-01', 0.73);

    $this->actingAs($this->user)
        ->post(route('users.shopping-days.store', $this->user), ['date' => now()->toDateString()]);

    $item = ShoppingDayItem::query()->whereNull('unit_price')->sole();
    expect($item->quantity)->toBe(0.73);
});

test('the quantity chosen in the checklist wins over the last one, for one trip', function () {
    $this->product->update(['is_required' => true, 'required_quantity' => 5]);
    purchase($this->product, '2026-01-01', 2);

    $this->actingAs($this->user)
        ->post(route('users.shopping-days.store', $this->user), ['date' => now()->toDateString()]);

    $item = ShoppingDayItem::query()->whereNull('unit_price')->sole();
    expect($item->quantity)->toBe(5.0);
    expect($this->product->fresh()->required_quantity)->toBeNull();
});

test('a started shopping day uses 1 for products never bought', function () {
    $this->product->update(['is_required' => true]);

    $this->actingAs($this->user)
        ->post(route('users.shopping-days.store', $this->user), ['date' => now()->toDateString()]);

    expect(ShoppingDayItem::query()->sole()->quantity)->toBe(1.0);
});

test('a product added by name to a day uses its last quantity and price', function () {
    Event::fake([ShoppingDayItemCreated::class]);
    purchase($this->product, '2026-01-01', 3, 12.5);
    $day = ShoppingDay::factory()->create(['owner_id' => $this->user->id, 'date' => '2026-02-01']);

    $this->actingAs($this->user)
        ->post(route('shopping-days.products.create', $day), ['name' => 'Jitomate']);

    expect($day->items()->sole()->quantity)->toBe(3.0);

    // Other phones need the price to estimate the total
    Event::assertDispatched(
        ShoppingDayItemCreated::class,
        fn ($event) => $event->shoppingDayItem->resolve()['product']->resolve()['lastPrice'] === 12.5
    );
});

test('a product checked while editing a day uses its last quantity', function () {
    purchase($this->product, '2026-01-01', 3);
    $day = ShoppingDay::factory()->create(['owner_id' => $this->user->id, 'date' => '2026-02-01']);

    $this->actingAs($this->user)
        ->patch(route('shopping-days.update', $day), ['products' => [$this->product->id]]);

    expect($day->items()->sole()->quantity)->toBe(3.0);
});

test('a product never bought added to a day takes the quantity in its name', function () {
    $day = ShoppingDay::factory()->create(['owner_id' => $this->user->id]);

    $this->actingAs($this->user)
        ->post(route('shopping-days.products.create', $day), ['name' => 'Huevo - 12']);

    expect($day->items()->sole()->quantity)->toBe(12.0);
});

test('the edit and show pages of a day include last quantity and last price', function () {
    purchase($this->product, '2026-01-01', 3, 12.5);
    $day = ShoppingDay::factory()->create(['owner_id' => $this->user->id, 'date' => '2026-02-01']);
    ShoppingDayItem::factory()->create([
        'shopping_day_id' => $day->id,
        'product_id' => $this->product->id,
        'unit_price' => null,
    ]);

    $this->actingAs($this->user)
        ->get(route('shopping-days.edit', $day))
        ->assertInertia(fn ($page) => $page->where('products.0.lastQuantity', 3));

    $this->actingAs($this->user)
        ->get(route('shopping-days.show', $day))
        ->assertInertia(fn ($page) => $page->where('shoppingDay.items.0.product.lastPrice', 12.5));
});

test('estimated duration uses the default quantity', function () {
    purchase($this->product, '2026-01-01', 2);
    purchase($this->product, '2026-01-21', 2);

    // 20 days between purchases of 2: 10 days per unit
    expect($this->product->getEstimatedDuration())->toBe(20.0);
});

test('migration keeps only quantities chosen for required products', function () {
    $migration = require database_path(
        'migrations/2026_12_16_000000_make_required_quantity_nullable_on_products_table.php'
    );
    $make = fn (bool $required, int $quantity) => Product::factory()->create([
        'is_required' => $required,
        'required_quantity' => $quantity,
    ]);
    $chosen = $make(true, 4);
    $default = $make(true, 1);
    $stale = $make(false, 6);

    $migration->clearDefaults();

    expect($chosen->fresh()->required_quantity)->toBe(4)
        ->and($default->fresh()->required_quantity)->toBeNull()
        ->and($stale->fresh()->required_quantity)->toBeNull();
});

/*
 * Products bought in packages (5 pouches of 22 g) are counted in packages:
 * the item keeps the package size in the product's unit, and the quantity
 * stays in kg/L so prices remain comparable.
 */

function tunaPouches(User $user, array $attrs = []): Product
{
    $product = Product::factory()->create([
        'owner_id' => $user->id,
        'name' => 'Atún',
        'unit' => 'kg',
        ...$attrs,
    ]);
    purchase($product, '2026-01-01', 0.11, 727.2727)
        ->update(['package_size' => 0.022]);

    return $product;
}

test('an item update saves and clears its package size', function () {
    $item = purchase($this->product, '2026-01-01', 1);
    $url = route('shopping-days.items.update', [$item->shopping_day_id, $item]);

    $this->actingAs($this->user)
        ->patch($url, ['quantity' => 0.11, 'packageSize' => 0.022])
        ->assertSessionHasNoErrors();
    expect($item->fresh())->package_size->toBe(0.022)->quantity->toBe(0.11);

    // Other changes keep it
    $this->patch($url, ['quantity' => 0.132]);
    expect($item->fresh()->package_size)->toBe(0.022);

    $this->patch($url, ['packageSize' => null]);
    expect($item->fresh()->package_size)->toBeNull();

    $this->patch($url, ['packageSize' => 0])->assertSessionHasErrors('packageSize');
});

test('home includes the last package size, only for products with unit', function () {
    $product = tunaPouches($this->user, ['name' => 'Aaa']);

    $this->actingAs($this->user)->get(route('home'))
        ->assertInertia(fn ($page) => $page->where('products.0.lastPackageSize', 0.022));

    $product->update(['unit' => null]);

    $this->get(route('home'))
        ->assertInertia(fn ($page) => $page->missing('products.0.lastPackageSize'));
});

test('a started day repeats the packages of the last purchase', function () {
    tunaPouches($this->user, ['is_required' => true]);

    $this->actingAs($this->user)
        ->post(route('users.shopping-days.store', $this->user), ['date' => now()->toDateString()]);

    expect(ShoppingDayItem::query()->whereNull('unit_price')->sole())
        ->quantity->toBe(0.11)
        ->package_size->toBe(0.022);
});

test('the quantity chosen in the checklist counts packages', function () {
    tunaPouches($this->user, ['is_required' => true, 'required_quantity' => 6]);

    $this->actingAs($this->user)
        ->post(route('users.shopping-days.store', $this->user), ['date' => now()->toDateString()]);

    expect(ShoppingDayItem::query()->whereNull('unit_price')->sole())
        ->quantity->toBe(0.132)
        ->package_size->toBe(0.022);
});

test('products added to a day keep their package size', function () {
    $product = tunaPouches($this->user);
    $days = ShoppingDay::factory(3)->create(['owner_id' => $this->user->id, 'date' => '2026-02-01']);

    $this->actingAs($this->user);
    $this->post(route('shopping-days.products.create', $days[0]), ['name' => 'Atún']);
    $this->patch(route('shopping-days.update', $days[1]), ['products' => [$product->id]]);
    $this->post(route('shopping-days.items.store', $days[2]), [
        'product_id' => $product->id, 'index' => 0, 'items' => [],
    ]);

    $days->each(fn ($day) => expect($day->items()->first()?->package_size)->toBe(0.022));
});

test('pending packages are preserved as a number of packages', function () {
    $product = tunaPouches($this->user);
    $day = ShoppingDay::factory()->create(['owner_id' => $this->user->id, 'date' => '2026-02-01']);
    ShoppingDayItem::factory()->create([
        'shopping_day_id' => $day->id,
        'product_id' => $product->id,
        'unit_price' => null,
        'quantity' => 0.066,
        'package_size' => 0.022,
    ]);

    $this->actingAs($this->user)
        ->post(route('shopping-days.preserve-pending', $day));

    expect($product->fresh())->is_required->toBeTrue()->required_quantity->toBe(3);
});
