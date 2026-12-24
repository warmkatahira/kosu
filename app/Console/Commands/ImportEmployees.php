<?php

namespace App\Console\Commands;

use App\Models\Base;
use App\Models\Employee;
use App\Support\Jinjer\JinjerClient;
use App\Support\Jinjer\JinjerException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * ジンジャーにいて、まだ登録されていない従業員を登録する（夜間に毎日実行）。
 *
 * 登録先は、ジンジャーの勤務地と同じ拠点（勤務地IDで突き合わせる）。工数入力が必要な人として入れる。
 * 退職者と、勤務地が未選択か勤務地マスタに無い人は登録しない。
 * 登録済みの人は氏名も所属も変えない（異動は従業員マスタの編集で行う）。
 */
#[Signature('kosu:import-employees')]
#[Description('ジンジャーにいて未登録の従業員を、勤務地の拠点に登録する')]
class ImportEmployees extends Command
{
    public function handle(JinjerClient $jinjer): int
    {
        try {
            $jinjerEmployees = $jinjer->employees();
            $workLocations = $jinjer->employeeWorkLocations();
        } catch (JinjerException $e) {
            Log::warning("従業員の自動登録に失敗しました: {$e->getMessage()}");
            $this->error('ジンジャーから従業員を取得できませんでした。');

            return self::FAILURE;
        }

        $bases = Base::whereNotNull('jinjer_work_location_id')->get()->keyBy('jinjer_work_location_id');
        $registeredIds = Employee::pluck('jinjer_employee_id')->flip();
        $created = 0;
        $unassigned = 0;

        foreach ($jinjerEmployees as $jinjerEmployee) {
            if ($jinjerEmployee->isRetired || $registeredIds->has($jinjerEmployee->id)) {
                continue;
            }

            $base = $bases->get(($workLocations[$jinjerEmployee->id] ?? null)?->id);

            if (! $base) {
                $unassigned++;

                continue;
            }

            $base->employees()->create([
                'jinjer_employee_id' => $jinjerEmployee->id,
                'name' => $jinjerEmployee->name,
            ]);
            $created++;

            Log::info("従業員を自動で登録しました：{$jinjerEmployee->name}（{$base->name}）");
        }

        $this->info("未登録の従業員を {$created}人 登録しました（勤務地が未選択か、勤務地マスタに無い {$unassigned}人は登録していません）。");

        return self::SUCCESS;
    }
}
