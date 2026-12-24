<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 荷主名・タブ名は同じ拠点で重複できないようにする（別の拠点なら同じ名前でよい）。
     *
     * 照合順序を utf8mb4_bin にして、完全に同じ名前だけを重複とみなす。
     * 既定の utf8mb4_unicode_ci だと「ハハ」と「パパ」、「あ」と「ア」、「ABC」と「ＡＢＣ」が同じ扱いになり、
     * 別の荷主まで登録できなくなるため。
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('name')->collation('utf8mb4_bin')->comment('荷主名')->change();
            $table->unique(['base_id', 'name']);
        });

        Schema::table('customer_tabs', function (Blueprint $table) {
            $table->string('name')->collation('utf8mb4_bin')->comment('タブ名')->change();
            $table->unique(['base_id', 'name']);
        });
    }

    /**
     * MySQL はユニーク制約のインデックスを base_id の外部キーにも使うため、そのままでは消せない。
     * 外部キーをいったん外し、ユニーク制約を消してから付け直す。
     */
    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropForeign(['base_id']);
            $table->dropUnique(['base_id', 'name']);
            $table->string('name')->collation('utf8mb4_unicode_ci')->comment('荷主名')->change();
            $table->foreign('base_id')->references('id')->on('bases');
        });

        Schema::table('customer_tabs', function (Blueprint $table) {
            $table->dropForeign(['base_id']);
            $table->dropUnique(['base_id', 'name']);
            $table->string('name')->collation('utf8mb4_unicode_ci')->comment('タブ名')->change();
            $table->foreign('base_id')->references('id')->on('bases')->cascadeOnDelete();
        });
    }
};
