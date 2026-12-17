<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Null means no quantity was chosen: the last one bought is used.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('required_quantity')->nullable()->default(null)->change();
        });

        $this->clearDefaults();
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
        DB::table('products')
            ->whereNull('required_quantity')
            ->update(['required_quantity' => 1]);

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('required_quantity')->nullable(false)->default(1)->change();
        });
    }
};
