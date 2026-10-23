<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ジンジャーの勤務地（打刻データの store.id）と拠点の紐付け。
     * 夜間の打刻取り込みで、従業員のいちばん新しい打刻の勤務地がいまの所属拠点と違えば、その勤務地の拠点へ移す（異動）。
     * 応援に行った日も打刻の勤務地は所属のままなので、応援で移ってしまうことはない。
     */
    public function up(): void
    {
        Schema::table('bases', function (Blueprint $table) {
            $table->string('jinjer_store_id')->nullable()->unique()->after('name')->comment('ジンジャーの勤務地ID');
        });
    }

    public function down(): void
    {
        Schema::table('bases', function (Blueprint $table) {
            $table->dropColumn('jinjer_store_id');
        });
    }
};
