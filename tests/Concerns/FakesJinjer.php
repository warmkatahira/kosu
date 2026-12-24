<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Http;

/**
 * ジンジャーAPIの応答を作る（実際のAPIには投げない）。
 * 形は本物の GET /v2/employees/attendances・/v2/employees/work-schedules・/v1/employees・/v1/employees/affiliations に合わせてある。
 */
trait FakesJinjer
{
    /**
     * いまの応答の内容。Http::fake は後から足した分が効かないので、
     * 差し替えはこの値を書き換え、fake の登録は最初の1回だけにする。
     *
     * @var array<string, mixed>
     */
    private array $jinjerData = [];

    private bool $jinjerFaked = false;

    /**
     * その従業員のその日の打刻を返すようにする。
     *
     * @param  array<int, array{0: string, 1: string}>  $breaks  [休憩開始, 休憩終了] の組（"Y-m-d H:i:s"）
     * @param  array{0: string, 1: string}|null  $schedule  [始業, 終業]（"H:i:s"）。null はスケジュールなし
     * @param  array<int, array{0: string, 1: string}>  $breakSchedules  スケジュールの休憩の予定（[開始, 終了] の組。"H:i:s"）
     */
    protected function fakeAttendance(string $jinjerEmployeeId, string $date, ?string $attendedAt, ?string $leftAt, array $breaks = [], bool $isAbsent = false, ?array $schedule = null, array $breakSchedules = []): void
    {
        $stamps = [];

        if ($attendedAt) {
            $stamps[] = $this->stamp('1', '出勤', $attendedAt);
        }

        foreach ($breaks as [$start, $end]) {
            $stamps[] = $this->stamp('5', '休憩開始', $start);
            $stamps[] = $this->stamp('6', '休憩終了', $end);
        }

        if ($leftAt) {
            $stamps[] = $this->stamp('3', '退勤', $leftAt);
        }

        $this->fakeJinjer([
            'attendances' => [[
                'employee_id' => $jinjerEmployeeId,
                'attendances' => [[
                    'date' => $date,
                    'store' => ['id' => '1', 'name' => '打刻グループ1'],
                    'attended_at' => $attendedAt,
                    'left_at' => $leftAt ?? '',
                    'is_absent' => $isAbsent,
                    'stamps' => $stamps,
                ]],
            ]],
            'schedules' => $schedule ? [[
                'employee_id' => $jinjerEmployeeId,
                'work_schedules' => [[
                    'date' => $date,
                    'work_schedule' => ['start' => $schedule[0], 'end' => $schedule[1]],
                    'break_schedules' => array_map(
                        fn (array $break, int $index) => ['number' => $index + 1, 'start' => $break[0], 'end' => $break[1]],
                        $breakSchedules,
                        array_keys($breakSchedules),
                    ),
                ]],
            ]] : [],
        ]);
    }

    /**
     * ジンジャーの各エンドポイントの応答をまとめて差し替える。
     *
     * @param  array{attendances?: array<int, mixed>, schedules?: array<int, mixed>, employees?: array<int, array<int, mixed>>, affiliations?: array<int, array<int, mixed>>}  $data
     *                                                                                                                                                                                employees・affiliations はページごとの配列（[1ページ目, 2ページ目, ...]）
     */
    protected function fakeJinjer(array $data): void
    {
        $this->jinjerData = $data;

        if ($this->jinjerFaked) {
            return;
        }

        $this->jinjerFaked = true;
        Http::preventStrayRequests();

        Http::fake(function ($request) {
            $data = $this->jinjerData;
            $path = parse_url($request->url(), PHP_URL_PATH);
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return match ($path) {
                '/v2/token' => Http::response(['results' => 'success', 'data' => ['access_token' => 'test-token']]),
                '/v2/employees/attendances' => Http::response(['results' => 'success', 'data' => $data['attendances'] ?? []]),
                '/v2/employees/work-schedules' => Http::response(['results' => 'success', 'data' => $data['schedules'] ?? []]),
                '/v1/employees' => Http::response([
                    'results' => 'success',
                    'data' => $data['employees'][((int) ($query['page'] ?? 1)) - 1] ?? [],
                ]),
                '/v1/employees/affiliations' => Http::response([
                    'results' => 'success',
                    'data' => $data['affiliations'][((int) ($query['page'] ?? 1)) - 1] ?? [],
                ]),
                default => Http::response(['results' => 'failure'], 404),
            };
        });
    }

    /** @return array<string, mixed> ジンジャーの /v1/employees の1人ぶん */
    protected function jinjerEmployeeRow(string $id, string $lastName, string $firstName, ?string $retirementDate = null): array
    {
        return [
            'id' => $id,
            'company' => [
                'last_name' => $lastName,
                'first_name' => $firstName,
                'enrollment_classification' => ['id' => '1', 'name' => '在籍'],
                'retirement_date' => $retirementDate ?? '',
            ],
            'personal' => [],
        ];
    }

    /** @return array<string, mixed> ジンジャーの /v1/employees/affiliations の1人ぶん */
    protected function jinjerAffiliationRow(string $employeeId, string $workLocationId, string $workLocationName, string $dateOfIssue = '2026-10-01'): array
    {
        return [
            'employee_id' => $employeeId,
            'affiliations' => [[
                'id' => '1',
                'date_of_issue' => $dateOfIssue,
                'work_location' => ['id' => $workLocationId, 'name' => $workLocationName],
                'attendance_group' => ['id' => 'SYS', 'name' => 'システム課'],
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private function stamp(string $typeId, string $typeName, string $stampedAt): array
    {
        return [
            'stamp_type' => ['id' => $typeId, 'name' => $typeName],
            'stamped_at' => $stampedAt,
            'break_type' => ['id' => '0', 'name' => '通常休憩または休憩以外'],
        ];
    }
}
