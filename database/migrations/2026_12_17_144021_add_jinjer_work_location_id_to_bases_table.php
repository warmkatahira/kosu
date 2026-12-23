<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ジンジャーの勤務地（従業員の所属情報の work_location.id）と拠点の紐付け。拠点の取り込みで使う。
     * jinjer_store_id は打刻グループ（打刻データの store.id）で、勤務地とは別のもの。
     */
    public function up(): void
    {
        Schema::table('bases', function (Blueprint $table) {
            $table->string('jinjer_work_location_id')->nullable()->unique()->after('name')->comment('ジンジャーの勤務地ID');
        });
    }

    public function down(): void
    {
        Schema::table('bases', function (Blueprint $table) {
            $table->dropColumn('jinjer_work_location_id');
        });
    }
};
