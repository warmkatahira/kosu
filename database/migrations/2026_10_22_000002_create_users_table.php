<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ユーザーマスタ（ログインするアカウント）。
     * role: admin=管理者 / base_manager=拠点責任者 / general=一般
     * 一般は拠点のタブレットで使う共通アカウントを想定している。
     * 工数を入力する人は従業員マスタ（employees）で、このテーブルとは別に持つ。
     * ※ base_id が bases を参照するため、bases テーブルより後に実行する。
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // ログインはメールではなく login_id で行う
            $table->string('login_id')->unique()->comment('ログインID');
            $table->string('role')->default('general')->comment('権限: admin/base_manager/general');
            // 管理者は全拠点を扱うので所属拠点が無くてもよい
            $table->foreignId('base_id')->nullable()->constrained('bases')->nullOnDelete()->comment('所属拠点');
            $table->boolean('is_active')->default(true)->comment('有効フラグ');
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
