<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * タブの中の荷主の並び（タブ画面でドラッグして並び替える）。
     * 同じ値のときは荷主マスタの表示順で並ぶので、今ある紐付けは 0 のままで今までと同じ並びになる。
     */
    public function up(): void
    {
        Schema::table('customer_customer_tab', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->default(0)->after('customer_tab_id')->comment('タブの中の表示順');
        });
    }

    public function down(): void
    {
        Schema::table('customer_customer_tab', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });
    }
};
