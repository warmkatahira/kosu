<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 本人が画面で追加した残業時間。
     * 稼働時間はスケジュールに合わせてまるめるようになり、ジンジャーのAPIでは残業申請が取れないため。
     * working_minutes は残業を足した後の時間（内訳の合計と一致する）。
     */
    public function up(): void
    {
        Schema::table('work_records', function (Blueprint $table) {
            $table->unsignedInteger('overtime_minutes')->default(0)->after('working_minutes')->comment('稼働時間のうち追加した残業（分）');
        });
    }

    public function down(): void
    {
        Schema::table('work_records', function (Blueprint $table) {
            $table->dropColumn('overtime_minutes');
        });
    }
};
