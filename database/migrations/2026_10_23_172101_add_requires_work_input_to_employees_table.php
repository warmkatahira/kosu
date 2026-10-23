<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 工数入力が要らない従業員もいるので、従業員ごとにオン・オフできるようにする（基本はオン）。
     * オフの人は夜間の打刻取り込みと未入力の一覧から外す。
     */
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->boolean('requires_work_input')->default(true)->after('is_active')->comment('工数入力が必要か');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('requires_work_input');
        });
    }
};
