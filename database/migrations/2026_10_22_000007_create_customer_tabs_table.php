<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 工数入力画面で荷主ボタンを絞り込むタブ（拠点ごと。作成は管理者のみ）。
     *
     * 「全て」タブはここには持たず、画面側で常に先頭に出す（全荷主を表示）。
     * 荷主とは多対多で、1つの荷主を複数のタブに入れられる。
     */
    public function up(): void
    {
        Schema::create('customer_tabs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('base_id')->constrained('bases')->cascadeOnDelete()->comment('拠点');
            $table->string('name')->comment('タブ名');
            $table->unsignedInteger('sort_order')->default(0)->comment('表示順');
            $table->timestamps();
        });

        Schema::create('customer_customer_tab', function (Blueprint $table) {
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('customer_tab_id')->constrained('customer_tabs')->cascadeOnDelete();

            $table->primary(['customer_id', 'customer_tab_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_customer_tab');
        Schema::dropIfExists('customer_tabs');
    }
};
