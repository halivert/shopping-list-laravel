<?php

namespace App\Products;

use App\Models\User;
use App\Shopping\ShoppingDay;
use App\Shopping\ShoppingDayItem;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Product extends Model
{
    /** @use HasFactory<\Database\Factories\ProductFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * Canonical units a product's price can be expressed per. Kept in sync
     * with the frontend's PRODUCT_UNITS (resources/js/types/Product.ts).
     * Only the large units: prices per g/ml are tiny numbers that lose
     * precision in decimal(9, 4). Packages in g/ml are still entered through
     * UnitPriceCalculator.vue, which converts them to kg/L.
     */
    public const UNITS = ['L', 'kg'];

    protected $fillable = [
        'owner_id',
        'name',
        'unit',
        'search_index',
        'shopping_index',
        'is_required',
        'required_quantity',
    ];

    protected $with = [
        'owner',
    ];

    protected function casts(): array
    {
        return [
            'search_index' => 'integer',
            'shopping_index' => 'integer',
            'is_required' => 'boolean',
            'required_quantity' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<ShoppingDayItem, Product>
     */
    public function shoppingDayItems(): HasMany
    {
        return $this->hasMany(ShoppingDayItem::class);
    }

    protected static function newFactory(): ProductFactory
    {
        return new ProductFactory;
    }

    public function getLastPrice(?Carbon $date = null): float | null
    {
        return $this->lastPurchase($date)?->unit_price;
    }

    public function getLastQuantity(?Carbon $date = null): float | null
    {
        return $this->lastPurchase($date)?->quantity;
    }

    /**
     * Content of each package in the last purchase, in the product's unit.
     * Null when it was bought loose or the product has no unit.
     */
    public function getLastPackageSize(?Carbon $date = null): float | null
    {
        return $this->unit ? $this->lastPurchase($date)?->package_size : null;
    }

    /**
     * Sets the last purchase attributes that ProductResource includes.
     */
    public function appendLastPurchase(?Carbon $date = null): void
    {
        $this->lastPrice = $this->getLastPrice($date);
        $this->lastQuantity = $this->getLastQuantity($date);
        $this->lastPackageSize = $this->getLastPackageSize($date);
    }

    /**
     * Most recent item bought (priced) before $date, now by default.
     */
    private function lastPurchase(?Carbon $date = null): ?ShoppingDayItem
    {
        $date ??= now();

        return $this->shoppingDayItems->filter(
            fn(ShoppingDayItem $item) => $item->unit_price
                && $item->shoppingDay->date->lessThan($date)
        )->sortByDesc(
            fn(ShoppingDayItem $item) => $item->shoppingDay->date
        )->first();
    }

    /**
     * Quantity to buy from the checklist, in the product's unit: the chosen
     * one (a number of packages for products bought in packages) or, by
     * default, the last one bought. Kept in sync with the frontend's quantityToBuy()
     * (resources/js/composables/productHelpers.ts).
     */
    public function quantityToBuy(): float
    {
        if ($this->required_quantity !== null) {
            return $this->required_quantity * ($this->getLastPackageSize() ?? 1);
        }

        return $this->getLastQuantity() ?? 1;
    }

    /**
     * Quantity of this product when added directly to a shopping day: the
     * last one bought before it or, if never bought, the one in its name
     * ("Huevo - 12").
     */
    public function defaultQuantityFor(ShoppingDay $shoppingDay): float
    {
        return $this->getLastQuantity($shoppingDay->date)
            ?? (str($this->name)->after('-')->toInteger() ?: 1);
    }

    /**
     * Find an active or trashed product by owner + case-insensitive name and return it
     * (restoring if trashed). Creates a fresh product when no match exists.
     * Single source of truth — prevents duplicate "ghost" products when re-adding a
     * previously deleted product.
     */
    public static function findOrRestoreOrCreate(User $owner, string $name): self
    {
        $existing = $owner->products()->withTrashed()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
            }
            return $existing;
        }

        return $owner->products()->create(['name' => $name]);
    }

    /**
     * Items that were actually purchased: attached to a shopping day and have a price.
     *
     * @return \Illuminate\Support\Collection<int, ShoppingDayItem>
     */
    private function purchasedItems(): \Illuminate\Support\Collection
    {
        return $this->shoppingDayItems->filter(
            fn(ShoppingDayItem $item) => $item->shoppingDay !== null
                && $item->unit_price !== null
        );
    }

    /**
     * Returns purchase history sorted oldest-first, each entry carrying
     * the shopping day id, date string, quantity, and unit price.
     *
     * @return array<int, array{shoppingDayId: string, date: string, quantity: float|null, unitPrice: float|null}>
     */
    public function getPurchaseHistory(): array
    {
        return $this->purchasedItems()
            ->sortBy(fn(ShoppingDayItem $item) => $item->shoppingDay->date)
            ->values()
            ->map(fn(ShoppingDayItem $item) => [
                'shoppingDayId' => $item->shopping_day_id,
                'date'          => $item->shoppingDay->date->toDateString(),
                'quantity'      => $item->quantity,
                'unitPrice'     => $item->unit_price,
            ])
            ->all();
    }

    public function getTimesBought(): int
    {
        return $this->purchasedItems()->count();
    }

    public function getAverageUnitPrice(): float | null
    {
        $prices = $this->shoppingDayItems
            ->filter(fn(ShoppingDayItem $item) => $item->unit_price !== null)
            ->pluck('unit_price');

        return $prices->isEmpty() ? null : round($prices->avg(), 4);
    }

    public function getMinUnitPrice(): float | null
    {
        $prices = $this->shoppingDayItems
            ->filter(fn(ShoppingDayItem $item) => $item->unit_price !== null)
            ->pluck('unit_price');

        return $prices->isEmpty() ? null : $prices->min();
    }

    public function getMaxUnitPrice(): float | null
    {
        $prices = $this->shoppingDayItems
            ->filter(fn(ShoppingDayItem $item) => $item->unit_price !== null)
            ->pluck('unit_price');

        return $prices->isEmpty() ? null : $prices->max();
    }

    public function getAverageQuantity(): float | null
    {
        $quantities = $this->purchasedItems()
            ->filter(fn(ShoppingDayItem $item) => $item->quantity !== null)
            ->pluck('quantity');

        return $quantities->isEmpty() ? null : round($quantities->avg(), 4);
    }

    /**
     * Average number of days between consecutive purchases. Null when fewer
     * than two purchase records exist.
     */
    public function getAverageDaysBetweenPurchases(): float | null
    {
        $dates = $this->purchasedItems()
            ->sortBy(fn(ShoppingDayItem $item) => $item->shoppingDay->date)
            ->map(fn(ShoppingDayItem $item) => $item->shoppingDay->date)
            ->values();

        if ($dates->count() < 2) {
            return null;
        }

        $gaps = collect();
        for ($i = 1; $i < $dates->count(); $i++) {
            $gaps->push($dates[$i - 1]->diffInDays($dates[$i]));
        }

        return round($gaps->avg(), 4);
    }

    /**
     * How many days one unit of this product lasts on average.
     * = avg days between purchases / avg quantity.
     */
    public function getDaysPerUnit(): float | null
    {
        $avgDays = $this->getAverageDaysBetweenPurchases();
        $avgQty  = $this->getAverageQuantity();

        if ($avgDays === null || $avgQty === null || $avgQty == 0) {
            return null;
        }

        return round($avgDays / $avgQty, 4);
    }

    /**
     * Estimated how long one purchase (at quantityToBuy) will last.
     * = days per unit * quantityToBuy.
     */
    public function getEstimatedDuration(): float | null
    {
        $daysPerUnit = $this->getDaysPerUnit();

        if ($daysPerUnit === null) {
            return null;
        }

        return round($daysPerUnit * $this->quantityToBuy(), 4);
    }

    public function getTotalSpent(): float
    {
        return round(
            $this->shoppingDayItems
                ->filter(fn(ShoppingDayItem $item) => $item->unit_price !== null && $item->quantity !== null)
                ->sum(fn(ShoppingDayItem $item) => $item->unit_price * $item->quantity),
            4
        );
    }
}
