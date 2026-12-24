<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Employee;
use App\Support\Jinjer\JinjerClient;
use App\Support\Jinjer\JinjerException;
use App\Support\Jinjer\WorkingTime;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ジンジャーの打刻を取り込む（夜間に毎日実行）。
 *
 * 工数入力が必要な従業員（有効で、工数入力がオン）全員について、昨日から指定日数さかのぼった期間の打刻を attendances に入れ直す。
 * 打刻があるのに工数実績が無い日が「未入力」の一覧に出る。
 * ジンジャーは月単位でしか取れないので、1人につき期間にかかる月の数だけAPIを呼ぶ。
 *
 * 異動は反映しない。発令日にすぐ移れるとは限らないので、従業員マスタの編集で所属拠点を変える。
 */
#[Signature('kosu:check-attendances {--days=10 : 昨日から何日さかのぼるか}')]
#[Description('ジンジャーの打刻を取り込み、工数の未入力を探せるようにする')]
class CheckAttendances extends Command
{
    public function handle(JinjerClient $jinjer): int
    {
        $to = CarbonImmutable::yesterday();
        $from = $to->subDays(max(1, (int) $this->option('days')) - 1);

        $employees = Employee::requiresWorkInput()->ordered()->get();
        $failed = 0;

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
        }

        $this->info("{$from->toDateString()}〜{$to->toDateString()} の打刻を取り込みました（{$employees->count()}人中 失敗 {$failed}人）。");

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
