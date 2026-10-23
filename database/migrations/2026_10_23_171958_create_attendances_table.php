<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ジンジャーの打刻（従業員1人の1日ぶん）。夜間のスケジュール処理（kosu:check-attendances）で取り込む。
     *
     * 工数入力の漏れを探すためのもので、「打刻があるのに工数実績（work_records）が無い」日を未入力として一覧に出す。
     * 退勤まで打刻がある日だけ入れる（欠勤・退勤していない日は入れない）。
     * 取り込むたびに対象期間の分は入れ直すので、ジンジャー側で打刻が直されたり消されたりしても合わせられる。
     */
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete()->comment('従業員');
            $table->date('work_date')->comment('勤務日');
            $table->dateTime('attended_at')->comment('出勤（ジンジャー）');
            $table->dateTime('left_at')->comment('退勤（ジンジャー）');
            $table->unsignedInteger('break_minutes')->comment('休憩（分）');
            $table->unsignedInteger('working_minutes')->comment('稼働時間（分）＝退勤−出勤−休憩');
            $table->timestamps();

            $table->unique(['employee_id', 'work_date']);
            $table->index('work_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
