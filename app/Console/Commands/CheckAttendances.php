<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Base;
use App\Models\Employee;
use App\Support\Jinjer\JinjerClient;
use App\Support\Jinjer\JinjerException;
use App\Support\Jinjer\WorkingTime;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ジンジャーの打刻を取り込む（夜間に毎日実行）。
 *
 * 工数入力が必要な従業員（有効で、工数入力がオン）全員について、昨日から指定日数さかのぼった期間の打刻を attendances に入れ直す。
 * 打刻があるのに工数実績が無い日が「未入力」の一覧に出る。
 * ジンジャーは月単位でしか取れないので、1人につき期間にかかる月の数だけAPIを呼ぶ。
 *
 * あわせて異動を反映する。いちばん新しい打刻の勤務地（store.id）を見て、勤務地IDを設定した拠点が
 * いまの所属拠点と違えば、その拠点へ移す（応援に行った日も打刻の勤務地は所属のままなので、応援では移らない）。
 * 確定済みの工数は、確定したときの拠点のまま。
 */
#[Signature('kosu:check-attendances {--days=10 : 昨日から何日さかのぼるか}')]
#[Description('ジンジャーの打刻を取り込み、工数の未入力を探せるようにする')]
class CheckAttendances extends Command
{
    public function handle(JinjerClient $jinjer): int
    {
        $to = CarbonImmutable::yesterday();
        $from = $to->subDays(max(1, (int) $this->option('days')) - 1);

        $employees = Employee::requiresWorkInput()->with('base')->ordered()->get();
        // 勤務地ID => 拠点
        $basesByStore = Base::whereNotNull('jinjer_store_id')->get()->keyBy('jinjer_store_id');
        $failed = 0;
        $moved = 0;

        foreach ($employees as $employee) {
            try {
                $workingTimes = $this->workingTimes($jinjer, $employee, $from, $to);
            } catch (JinjerException $e) {
                // 1人失敗しても他の人は続ける（失敗した人の取り込み済みの打刻はそのまま残す）
                Log::warning("打刻の取り込みに失敗しました（{$employee->name}）: {$e->getMessage()}");
                $failed++;

                continue;
            }

            DB::transaction(fn () => $this->replaceAttendances($employee, $from, $to, $workingTimes));

            if ($this->moveToLatestStoreBase($employee, $workingTimes, $basesByStore)) {
                $moved++;
            }
        }

        $this->info("{$from->toDateString()}〜{$to->toDateString()} の打刻を取り込みました（{$employees->count()}人中 失敗 {$failed}人・異動 {$moved}人）。");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * 期間内の稼働時間（日付ごと）。期間にかかる月ごとにAPIを呼ぶ。
     *
     * @return array<string, WorkingTime> "Y-m-d" => 稼働時間
     *
     * @throws JinjerException
     */
    private function workingTimes(JinjerClient $jinjer, Employee $employee, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $workingTimes = [];

        for ($month = $from->startOfMonth(); $month->lte($to); $month = $month->addMonth()) {
            $workingTimes += $jinjer->monthlyWorkingTimes($employee->jinjer_employee_id, $month);
        }

        return array_filter(
            $workingTimes,
            fn (string $date) => $date >= $from->toDateString() && $date <= $to->toDateString(),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * いちばん新しい打刻の勤務地の拠点へ移す（異動）。移したら true。
     * 勤務地が無い・どの拠点にも勤務地IDが設定されていないときは移さない。
     *
     * @param  array<string, WorkingTime>  $workingTimes
     * @param  Collection<string, Base>  $basesByStore  勤務地ID => 拠点
     */
    private function moveToLatestStoreBase(Employee $employee, array $workingTimes, Collection $basesByStore): bool
    {
        if (! $workingTimes) {
            return false;
        }

        ksort($workingTimes);
        $storeId = end($workingTimes)->storeId;
        $newBase = $storeId !== null ? $basesByStore->get($storeId) : null;

        if (! $newBase || $newBase->id === $employee->base_id) {
            return false;
        }

        $oldBaseName = $employee->base->name;
        $employee->update(['base_id' => $newBase->id]);

        Log::info("異動を反映しました：{$employee->name}（{$oldBaseName} → {$newBase->name}）");
        $this->line("異動：{$employee->name}（{$oldBaseName} → {$newBase->name}）");

        return true;
    }

    /**
     * 期間内の打刻を入れ直す。ジンジャーで消された日の行は消す。
     *
     * @param  array<string, WorkingTime>  $workingTimes
     */
    private function replaceAttendances(Employee $employee, CarbonImmutable $from, CarbonImmutable $to, array $workingTimes): void
    {
        $employee->attendances()
            ->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
            ->whereNotIn('work_date', array_keys($workingTimes))
            ->delete();

        foreach ($workingTimes as $date => $workingTime) {
            Attendance::updateOrCreate(
                ['employee_id' => $employee->id, 'work_date' => $date],
                [
                    'attended_at' => $workingTime->attendedAt,
                    'left_at' => $workingTime->leftAt,
                    'break_minutes' => $workingTime->breakMinutes,
                    'working_minutes' => $workingTime->workingMinutes,
                ],
            );
        }
    }
}
