<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Base;
use App\Support\Jinjer\JinjerClient;
use App\Support\Jinjer\JinjerException;
use App\Support\Jinjer\JinjerWorkLocation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * ジンジャーの勤務地を拠点マスタに取り込む（管理者のみ）。
 *
 * 勤務地1件＝拠点1件。選んだ勤務地を、勤務地IDが同じ拠点があれば更新、無ければ追加する。
 * 勤務地IDが未設定で同じ名前の拠点があれば、その拠点に勤務地IDを付ける（荷主などの登録を残すため）。
 * 更新するのは勤務地ID・拠点名だけ。表示順と有効・無効はこのシステムの設定を変えない。拠点の削除もしない。
 */
class BaseImportController extends Controller
{
    public function __construct(private JinjerClient $jinjer) {}

    public function index(): View
    {
        try {
            $workLocations = $this->jinjer->workLocations();
        } catch (JinjerException $e) {
            Log::warning($e->getMessage());

            return view('admin.bases.import', [
                'rows' => [],
                'error' => 'ジンジャーから勤務地を取得できませんでした。時間をおいてやり直してください。',
            ]);
        }

        $bases = Base::ordered()->get();

        $rows = array_map(fn (JinjerWorkLocation $workLocation) => [
            'workLocation' => $workLocation,
            'base' => $this->matchingBase($bases, $workLocation),
        ], $workLocations);

        return view('admin.bases.import', ['rows' => $rows, 'error' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'work_location_ids' => ['required', 'array'],
            'work_location_ids.*' => ['string', 'max:50'],
        ], [
            'work_location_ids.required' => '取り込む勤務地を選んでください。',
        ]);

        // 選ばれたIDはジンジャーにある勤務地に限る（名前もジンジャーの値を使う）
        try {
            $workLocations = array_filter(
                $this->jinjer->workLocations(),
                fn (JinjerWorkLocation $workLocation) => in_array($workLocation->id, $validated['work_location_ids'], true),
            );
        } catch (JinjerException $e) {
            Log::warning($e->getMessage());

            return back()->with('status', 'ジンジャーから勤務地を取得できませんでした。時間をおいてやり直してください。');
        }

        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($workLocations, &$created, &$updated) {
            $bases = Base::ordered()->get();

            foreach ($workLocations as $workLocation) {
                $attributes = [
                    'jinjer_work_location_id' => $workLocation->id,
                    'name' => $workLocation->name,
                ];

                if ($base = $this->matchingBase($bases, $workLocation)) {
                    $base->update($attributes);
                    $updated++;
                } else {
                    Base::create($attributes + ['sort_order' => (int) $workLocation->id, 'is_active' => true]);
                    $created++;
                }
            }
        });

        return redirect()->route('admin.bases.index')
            ->with('status', "ジンジャーから取り込みました（追加 {$created} 件 ／ 更新 {$updated} 件）。");
    }

    /**
     * 勤務地に当たる拠点。勤務地IDが同じ拠点、無ければ勤務地IDが未設定で同じ名前の拠点。
     *
     * @param  Collection<int, Base>  $bases
     */
    private function matchingBase(Collection $bases, JinjerWorkLocation $workLocation): ?Base
    {
        return $bases->first(fn (Base $base) => $base->jinjer_work_location_id === $workLocation->id)
            ?? $bases->first(fn (Base $base) => $base->jinjer_work_location_id === null && $base->name === $workLocation->name);
    }
}
