<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 分析の画面を見られるか（権限に関係なく、ユーザーごとにオン・オフする。初めはオフ）。
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('can_view_analysis')->default(false)->after('is_active')->comment('分析を見られるか');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('can_view_analysis');
        });
    }
};
