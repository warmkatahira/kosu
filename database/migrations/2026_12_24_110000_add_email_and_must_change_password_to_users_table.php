<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * メールアドレス（案内メールの送り先。ログインには使わない）と、パスワードの変更が必要か。
     * 拠点の共通アカウントなどメールアドレスの無い人もいるので、空でもよい。同じアドレスを複数のアカウントに使ってもよい。
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->after('login_id')->comment('メールアドレス（案内メールの送り先）');
            $table->boolean('must_change_password')->default(false)->after('password')->comment('次のログインでパスワードの変更が必要か');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email', 'must_change_password']);
        });
    }
};
