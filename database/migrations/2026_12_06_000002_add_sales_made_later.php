<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A sales bill for products not made yet: the customer is billed now, the goods leave the stock
 * when they are ready (sales.goods_pending until then).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->boolean('goods_pending')->default(false)->after('delivery_status')->index();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['goods_pending']);
            $table->dropColumn('goods_pending');
        });
    }
};
