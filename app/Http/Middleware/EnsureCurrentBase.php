<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 画面に出す拠点が決まっていることを確かめ、コントローラーで使えるように渡す
 * （$request->attributes->get('currentBase')）。
 *
 * 拠点の無いユーザー（所属拠点が未設定・無効、または有効な拠点が1つも無い）は
 * 荷主も従業員も出せないので先へ進ませない。
 */
class EnsureCurrentBase
{
    public function handle(Request $request, Closure $next): Response
    {
        $base = $request->user()?->currentBase();

        if (! $base || ! $base->is_active) {
            abort(403, $request->user()?->isAdmin()
                ? '有効な拠点がありません。拠点マスタから拠点を登録してください。'
                : '所属拠点が設定されていません。管理者に連絡してください。');
        }

        $request->attributes->set('currentBase', $base);

        return $next($request);
    }
}
