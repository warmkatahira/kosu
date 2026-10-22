<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 工数実績の内訳（どの荷主に何分使ったか）。1つの実績に荷主ごと1行。
     */
    public function up(): void
    {
        Schema::create('work_record_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_record_id')->constrained('work_records')->cascadeOnDelete()->comment('工数実績');
            $table->foreignId('customer_id')->constrained('customers')->comment('荷主');
            $table->unsignedInteger('minutes')->comment('時間（分）');
            $table->timestamps();

            $table->unique(['work_record_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_record_details');
    }
};
