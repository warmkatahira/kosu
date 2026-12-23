<?php

namespace App\Http\Controllers;

use App\Models\Base;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * いま扱う拠点を切り替える（ヘッダーの拠点セレクト）。2つ以上の拠点を見られる人だけ。
 * 選べるのは、その人が見られる拠点（所属拠点と、ほかに見られる拠点）だけ。
 */
class CurrentBaseController extends Controller
{
    /**
     * 拠点のもの（従業員・荷主・タブ）を1件選んで開く画面と、その一覧。
     * 拠点が変わると開けなくなるので、切り替えたら一覧へ戻す。
     */
    private const LIST_ROUTES = [
        'input.show' => 'input.index',
        'admin.employees.edit' => 'admin.employees.index',
        'admin.customers.edit' => 'admin.customers.index',
        'admin.customer-tabs.edit' => 'admin.customer-tabs.index',
    ];

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'base_id' => ['required', 'integer', Rule::in($request->user()->accessibleBases()->pluck('id')->all())],
        ], [
            'base_id.in' => 'この拠点は見られません。',
        ]);

        $request->session()->put(User::SESSION_CURRENT_BASE, (int) $validated['base_id']);

        $base = Base::find($validated['base_id']);

        return redirect()->to($this->returnUrl())->with('status', "拠点を「{$base->name}」に切り替えました。");
    }

    /**
     * 切り替えた後に開くURL。切り替える前に見ていた画面（日付・月などの条件もそのまま）。
     * 前の拠点の従業員での絞り込みとページ番号は外す。前の画面が分からないときは入力の一覧。
     */
    private function returnUrl(): string
    {
        $previous = Request::create(url()->previous());

        try {
            $routeName = Route::getRoutes()->match($previous)->getName();
        } catch (HttpExceptionInterface) {
            $routeName = null;
        }

        if ($routeName === null) {
            return route('input.index');
        }

        $query = Arr::except($previous->query(), ['employee_id', 'page']);

        if (isset(self::LIST_ROUTES[$routeName])) {
            return route(self::LIST_ROUTES[$routeName], $query);
        }

        // 外部のURLへ飛ばないように、パスだけを使う
        return url($previous->path()).($query ? '?'.Arr::query($query) : '');
    }
}
