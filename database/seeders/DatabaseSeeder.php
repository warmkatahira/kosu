<?php

namespace Database\Seeders;

use App\Models\Base;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * 開発用の初期データ。
     * 拠点10か所、管理者 admin / password、本社のタブレット用アカウント honsha / password。
     * 従業員の 0134・0228 はジンジャーに打刻がある従業員ID（稼働時間の取得を試せる）。
     */
    public function run(): void
    {
        $bases = collect([
            '本社', '第1営業所', '第2営業所', '第3営業所', 'ロジポート',
            'ロジステーション', 'ロジコンタクト', '倉庫管理', '広島営業所', 'IMP三郷',
        ])->map(fn (string $name, int $index) => Base::create(['name' => $name, 'sort_order' => $index + 1]));

        // 従業員・荷主・タブのサンプルは本社にだけ入れる
        $base = $bases->first();

        User::create([
            'name' => '管理者',
            'login_id' => 'admin',
            'role' => User::ROLE_ADMIN,
            'password' => 'password',
        ]);

        User::create([
            'name' => '本社 タブレット',
            'login_id' => 'honsha',
            'role' => User::ROLE_GENERAL,
            'base_id' => $base->id,
            'password' => 'password',
        ]);

        foreach (['0134' => '従業員 0134', '0228' => '従業員 0228'] as $jinjerId => $name) {
            $base->employees()->create([
                'jinjer_employee_id' => $jinjerId,
                'name' => $name,
                'sort_order' => (int) $jinjerId,
            ]);
        }

        $customers = collect(['荷主A', '荷主B', '荷主C', '荷主D', '荷主E', '荷主F'])
            ->map(fn (string $name, int $index) => $base->customers()->create([
                'name' => $name,
                'sort_order' => ($index + 1) * 10,
            ]));

        // タブの例：前半3社を「通販」、後半3社を「店舗」
        $base->customerTabs()->create(['name' => '通販', 'sort_order' => 1])
            ->customers()->sync($customers->take(3)->pluck('id'));
        $base->customerTabs()->create(['name' => '店舗', 'sort_order' => 2])
            ->customers()->sync($customers->skip(3)->pluck('id'));
    }
}
