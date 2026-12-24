<?php

namespace Database\Seeders;

use App\Models\Base;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * 初期データ。拠点10か所と、管理者 katahira を作る。
     * 管理者のパスワードは .env の ADMIN_PASSWORD、メールアドレスは ADMIN_EMAIL で指定する。
     */
    public function run(): void
    {
        $adminPassword = config('auth.initial_admin_password');

        if (blank($adminPassword)) {
            throw new RuntimeException('.env に ADMIN_PASSWORD を設定してください。');
        }

        $bases = collect([
            '本社', '第1営業所', '第2営業所', '第3営業所', 'ロジポート',
            'ロジステーション', 'ロジコンタクト', '倉庫管理', '広島営業所', 'IMP三郷',
        ])->map(fn (string $name, int $index) => Base::create(['name' => $name, 'sort_order' => $index + 1]));

        // 従業員・荷主・タブのサンプルは本社にだけ入れる
        $base = $bases->first();

        User::create([
            'name' => '管理者',
            'login_id' => 'katahira',
            'email' => config('auth.initial_admin_email'),
            'role' => User::ROLE_ADMIN,
            'base_id' => $base->id,
            'password' => $adminPassword,
        ]);

        /* User::create([
            'name' => '本社 タブレット',
            'login_id' => 'honsha',
            'role' => User::ROLE_TABLET,
            'base_id' => $base->id,
            'password' => 'password',
        ]);

        foreach (['0134' => '従業員 0134', '0228' => '従業員 0228'] as $jinjerId => $name) {
            $base->employees()->create([
                'jinjer_employee_id' => $jinjerId,
                'name' => $name,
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
            ->customers()->sync($customers->skip(3)->pluck('id')); */
    }
}
