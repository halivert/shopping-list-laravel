<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * - products.required_quantity: null means no quantity was chosen, so
     *   the last one bought is used.
     * - shopping_day_items.package_size: content of each package in the
     *   product's unit (a 22 g pouch is 0.022 kg), null when bought loose.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('required_quantity')->nullable()->default(null)->change();
        });

        $this->clearDefaults();

        Schema::table('shopping_day_items', function (Blueprint $table) {
            $table->decimal('package_size', 9, 4)->nullable();
        });
    }

    /**
     * Until now 1 was the default, and quantities of past trips were kept.
     * Only quantities chosen for products still in the checklist remain.
     */
    public function clearDefaults(): void
    {
        DB::table('products')
            ->where('is_required', false)
            ->orWhere('required_quantity', 1)
            ->update(['required_quantity' => null]);
    }

    public function down(): void
    {
        Schema::table('shopping_day_items', function (Blueprint $table) {
            $table->dropColumn('package_size');
        });

        DB::table('products')
            ->whereNull('required_quantity')
            ->update(['required_quantity' => 1]);

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('required_quantity')->nullable(false)->default(1)->change();
        });
    }
};
