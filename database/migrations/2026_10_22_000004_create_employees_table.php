<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 従業員マスタ（工数を入力する人）。
     * ログインはせず、タブレットの従業員一覧から自分の名前を選ぶ。
     * jinjer_employee_id でジンジャーの勤怠（稼働時間）と結びつける。
     */
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('base_id')->constrained('bases')->comment('所属拠点');
            $table->string('jinjer_employee_id')->unique()->comment('ジンジャーの従業員ID');
            $table->string('name')->comment('氏名');
            $table->unsignedInteger('sort_order')->default(0)->comment('表示順');
            $table->boolean('is_active')->default(true)->comment('有効フラグ');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
