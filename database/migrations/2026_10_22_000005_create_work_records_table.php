<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 工数実績（従業員1人の1日ぶん）。荷主ごとの内訳は work_record_details に持つ。
     *
     * 稼働時間は確定した時点でジンジャーから取得した値を残しておく
     * （あとでジンジャー側の打刻が直されても、確定した割り振りの前提が分かるように）。
     * 内訳の合計は必ず working_minutes と一致する（一致しないと確定できない）。
     */
    public function up(): void
    {
        Schema::create('work_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete()->comment('従業員');
            // 従業員が異動しても、確定したときの拠点で集計できるように持っておく
            $table->foreignId('base_id')->constrained('bases')->comment('拠点');
            $table->date('work_date')->comment('勤務日');
            $table->dateTime('attended_at')->comment('出勤（ジンジャー）');
            $table->dateTime('left_at')->comment('退勤（ジンジャー）');
            $table->unsignedInteger('break_minutes')->comment('休憩（分）');
            $table->unsignedInteger('working_minutes')->comment('稼働時間（分）＝退勤−出勤−休憩');
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete()->comment('確定したユーザー');
            $table->dateTime('confirmed_at')->comment('確定日時');
            $table->timestamps();

            $table->unique(['employee_id', 'work_date']);
            $table->index(['base_id', 'work_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_records');
    }
};
