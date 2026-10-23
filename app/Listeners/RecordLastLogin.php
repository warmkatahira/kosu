<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Login;

/**
 * 最終ログイン日時を記録する。
 * ログイン画面からのログインと、「ログイン状態を保持」のクッキーでのログイン（セッションが切れたあと）の両方で呼ばれる。
 */
class RecordLastLogin
{
    public function handle(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        // ログインしただけでユーザーの更新日時は変えない
        $event->user->timestamps = false;
        $event->user->forceFill(['last_login_at' => now()])->save();
        $event->user->timestamps = true;
    }
}
