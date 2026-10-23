<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 所属拠点（users.base_id）のほかに、見られる拠点。人によって複数の拠点を扱えるようにする。
     * 2つ以上の拠点を見られる人は、ヘッダーで拠点を切り替える。
     *
     * 管理者も「所属拠点なし＝全拠点」はやめて、見られる拠点を選ぶ形にする。
     * 今いる所属拠点なしの管理者は、使えなくならないよう、先頭の拠点を所属拠点にして残りを見られる拠点にしておく。
     */
    public function up(): void
    {
        Schema::create('base_user', function (Blueprint $table) {
            $table->foreignId('base_id')->constrained('bases')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            $table->primary(['base_id', 'user_id']);
        });

        $baseIds = DB::table('bases')->orderBy('sort_order')->orderBy('id')->pluck('id');

        if ($baseIds->isEmpty()) {
            return;
        }

        foreach (DB::table('users')->whereNull('base_id')->where('role', 'admin')->pluck('id') as $userId) {
            DB::table('users')->where('id', $userId)->update(['base_id' => $baseIds->first()]);
            DB::table('base_user')->insert(
                $baseIds->slice(1)->map(fn ($baseId) => ['base_id' => $baseId, 'user_id' => $userId])->values()->all(),
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('base_user');
    }
};
