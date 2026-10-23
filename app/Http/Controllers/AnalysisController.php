<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/**
 * 分析（ユーザーマスタで「分析を見られる」をオンにした人だけ）。拠点をまたいで見る想定なので、ヘッダーで選んだ拠点には絞らない。
 * 中身はこれから作る。
 */
class AnalysisController extends Controller
{
    public function index(): View
    {
        return view('analysis.index');
    }
}
