<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `combine_price_parts`: documents print the parts of a package price that have the same taxes on one line. Off
     * prints each part. See docs/09-packages/06-price-parts.md#documents.
     */
    public function up(): void
    {
        Schema::table('print_settings', function (Blueprint $table) {
            $table->boolean('combine_price_parts')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('print_settings', function (Blueprint $table) {
            $table->dropColumn('combine_price_parts');
        });
    }
};
