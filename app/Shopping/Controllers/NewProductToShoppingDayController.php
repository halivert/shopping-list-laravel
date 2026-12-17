<?php

namespace App\Shopping\Controllers;

use App\Http\Controllers\Controller;
use App\Products\Product;
use App\Shopping\Events\ShoppingDayItemCreated;
use App\Shopping\Resources\ShoppingDayItemResource;
use App\Shopping\ShoppingDay;
use App\Shopping\ShoppingDayItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NewProductToShoppingDayController extends Controller
{
    public function __invoke(
        Request $request,
        ShoppingDay $shoppingDay
    ): JsonResponse|RedirectResponse {
        $this->authorize('update', $shoppingDay);

        $attrs = $request->validate([
            'name' => 'string|required',
        ]);

        $shoppingDayItem = DB::transaction(
            function () use ($attrs, $shoppingDay) {
                $lastItem = ShoppingDayItem::query()
                    ->where('shopping_day_id', $shoppingDay->id)
                    ->orderByDesc('index')
                    ->first();

                $product = Product::findOrRestoreOrCreate(
                    $shoppingDay->owner,
                    $attrs['name']
                );

                return $shoppingDay->items()->firstOrCreate(
                    ['product_id' => $product->id],
                    [
                        'index' => $shoppingDay->itemIndexFor($product)
                            ?? ($lastItem?->index ? $lastItem->index + 1 : 0),
                        'quantity' => $product->defaultQuantityFor($shoppingDay),
                        'package_size' => $product->getLastPackageSize($shoppingDay->date),
                    ]
                );
            }
        );

        $shoppingDayItem->load('product.shoppingDayItems.shoppingDay');

        // The other phones estimate the day's total with it
        $shoppingDayItem->product->appendLastPurchase($shoppingDay->date);

        broadcast(new ShoppingDayItemCreated($shoppingDayItem))->toOthers();

        return $request->wantsJson()
            ? response()->json(
                201,
                ShoppingDayItemResource::make($shoppingDayItem)
            ) : back();
    }
}
