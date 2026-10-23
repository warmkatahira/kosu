<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 他の拠点への応援。内訳1行は「荷主に何分」か「応援先の拠点に何分」のどちらか
     * （customer_id と support_base_id は片方だけ入る）。
     * 工数入力の「応援」タブで、自拠点以外の拠点に時間を割り振る。
     */
    public function up(): void
    {
        Schema::table('work_record_details', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->comment('荷主（応援のときは空）')->change();
            $table->foreignId('support_base_id')->nullable()->after('customer_id')->constrained('bases')->comment('応援先の拠点（荷主のときは空）');

            $table->unique(['work_record_id', 'support_base_id']);
        });
    }

    public function down(): void
    {
        Schema::table('work_record_details', function (Blueprint $table) {
            $table->dropUnique(['work_record_id', 'support_base_id']);
            $table->dropConstrainedForeignId('support_base_id');
            $table->foreignId('customer_id')->nullable(false)->comment('荷主')->change();
        });
    }
};
