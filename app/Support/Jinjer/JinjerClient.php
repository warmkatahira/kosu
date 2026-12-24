<?php

namespace App\Support\Jinjer;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * ジンジャーAPIの呼び出しをまとめたクラス。
 *
 * 1. GET /v2/token に X-API-KEY / X-SECRET-KEY を付けてアクセストークンを取る（data.access_token）。
 *    トークンはしばらく使い回せるのでキャッシュしておく。
 * 2. GET /v2/employees/attendances?month=YYYY-MM&employee-ids=XXXX で、その月の打刻実績を取る。
 *    日付だけで取る指定は無いので、月で取ってから該当日を探す（夜間の打刻取り込みは月ぶんをまとめて使う）。
 *
 * 3. GET /v2/employees/work-schedules?month=YYYY-MM&employee-ids=XXXX で、その月のスケジュール（始業・終業・休憩の予定）を取る。
 *
 * ジンジャーの打刻実績には「労働時間」の項目が無いため、出勤・退勤の打刻とスケジュールから計算する（WorkingTime）。
 * 休憩は、スケジュールの休憩の予定から引く。休憩の予定が無い日（スケジュールが無い日を含む）は、休憩の打刻から引く。
 * ジンジャーが計算した労働時間は、日締めをするかファイルに出力しないと取れない。残業申請を取るAPIは見つかっていない。
 *
 * 4. GET /v1/employees?page=N で従業員の一覧を取る（1ページ10人。空のページが返るまで続ける）。
 * 5. GET /v1/employees/affiliations?page=N で従業員の所属（勤務地など）を取る（1ページ100人。空のページが返るまで続ける）。
 *    勤務地の一覧を返すAPIは見つかっていないため、所属に出てくる勤務地を集めて一覧にする。
 *    GET /v1/stores は打刻グループの一覧で、勤務地ではない。
 */
class JinjerClient
{
    /** トークンを置いておくキャッシュのキー */
    private const TOKEN_CACHE_KEY = 'jinjer.access_token';

    /** トークンを使い回す時間（有効期限より短めにしておく） */
    private const TOKEN_TTL_MINUTES = 180;

    /** 従業員・所属の一覧を読みにいくページ数の上限（止まらなくなるのを防ぐため） */
    private const MAX_EMPLOYEE_PAGES = 200;

    /** トークンが無効・期限切れのときのエラーコード（403 で返ってくる。例: E403AT0003） */
    private const TOKEN_ERROR_CODE_PREFIX = 'E403AT';

    /** 打刻の種類（stamps[].stamp_type.id） */
    private const STAMP_BREAK_START = '5';

    private const STAMP_BREAK_END = '6';

    /** 所属の勤務地が「未選択」のときのID */
    private const WORK_LOCATION_UNSELECTED = '0';

    public function __construct(
        private string $baseUrl,
        private ?string $apiKey,
        private ?string $apiSecret,
    ) {}

    /**
     * 従業員のその日の稼働時間。
     * 打刻が無い・欠勤・まだ退勤していない日は null（＝割り振りできない）。
     *
     * @throws JinjerException
     */
    public function workingTime(string $jinjerEmployeeId, CarbonImmutable $date): ?WorkingTime
    {
        return $this->monthlyWorkingTimes($jinjerEmployeeId, $date)[$date->toDateString()] ?? null;
    }

    /**
     * 従業員のその月の稼働時間（日付ごと）。
     * 打刻が無い・欠勤・まだ退勤していない日は入らない。
     *
     * @return array<string, WorkingTime> "Y-m-d" => 稼働時間
     *
     * @throws JinjerException
     */
    public function monthlyWorkingTimes(string $jinjerEmployeeId, CarbonImmutable $month): array
    {
        $data = $this->get('/v2/employees/attendances', [
            'month' => $month->format('Y-m'),
            'employee-ids' => $jinjerEmployeeId,
        ]);

        $attendances = collect($data)
            ->firstWhere('employee_id', $jinjerEmployeeId)['attendances'] ?? [];

        if (! $attendances) {
            return [];
        }

        $schedules = $this->monthlySchedules($jinjerEmployeeId, $month);
        $workingTimes = [];

        foreach ($attendances as $attendance) {
            $date = $attendance['date'] ?? '';
            $workingTime = $this->toWorkingTime($attendance, $schedules[$date] ?? null);

            if ($workingTime && $date !== '') {
                $workingTimes[$date] = $workingTime;
            }
        }

        return $workingTimes;
    }

    /**
     * 従業員のその月のスケジュール（日付ごとの始業・終業・休憩の予定）。始業・終業が入っていない日は入らない。
     *
     * @return array<string, array{start: CarbonImmutable, end: CarbonImmutable, breaks: array<int, array{start: CarbonImmutable, end: CarbonImmutable}>}> "Y-m-d" => スケジュール
     *
     * @throws JinjerException
     */
    private function monthlySchedules(string $jinjerEmployeeId, CarbonImmutable $month): array
    {
        $data = $this->get('/v2/employees/work-schedules', [
            'month' => $month->format('Y-m'),
            'employee-ids' => $jinjerEmployeeId,
        ]);

        $schedules = [];

        foreach (collect($data)->firstWhere('employee_id', $jinjerEmployeeId)['work_schedules'] ?? [] as $row) {
            $date = $row['date'] ?? '';
            $start = $row['work_schedule']['start'] ?? '';
            $end = $row['work_schedule']['end'] ?? '';

            if ($date === '' || $start === '' || $end === '') {
                continue;
            }

            $startAt = $this->scheduledAt($date, $start);
            $endAt = $this->scheduledAt($date, $end);
            // 夜勤（終業が始業以前の時刻）は翌日の終業
            $endAt = $endAt->lte($startAt) ? $endAt->addDay() : $endAt;

            $schedules[$date] = [
                'start' => $startAt,
                'end' => $endAt,
                'breaks' => $this->scheduledBreaks($date, $row['break_schedules'] ?? [], $startAt, $endAt),
            ];
        }

        return $schedules;
    }

    /**
     * スケジュールの休憩の予定。開始・終了のどちらかが入っていないものは入れない。
     *
     * @param  array<int, array{start?: string, end?: string}>  $rows
     * @return array<int, array{start: CarbonImmutable, end: CarbonImmutable}>
     */
    private function scheduledBreaks(string $date, array $rows, CarbonImmutable $scheduleStart, CarbonImmutable $scheduleEnd): array
    {
        $breaks = [];

        foreach ($rows as $row) {
            $start = $row['start'] ?? '';
            $end = $row['end'] ?? '';

            if ($start === '' || $end === '') {
                continue;
            }

            $startAt = $this->scheduledAt($date, $start);
            $endAt = $this->scheduledAt($date, $end);

            // 夜勤で、始業より前の時刻の休憩（22:00始業の 1:00 など）は翌日の休憩
            if ($startAt->lt($scheduleStart) && $startAt->addDay()->lt($scheduleEnd)) {
                $startAt = $startAt->addDay();
            }

            $breaks[] = [
                'start' => $startAt,
                'end' => $endAt->lte($startAt) ? $endAt->addDay() : $endAt,
            ];
        }

        return $breaks;
    }

    /** スケジュールの時刻（"9:00:00"）を日時にする。24時以降の表記（"25:00:00"）は翌日になる */
    private function scheduledAt(string $date, string $time): CarbonImmutable
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time.':0'));

        return CarbonImmutable::parse($date)->startOfDay()->addMinutes($hours * 60 + $minutes);
    }

    /**
     * 1日ぶんの打刻実績から稼働時間を出す。欠勤・出勤か退勤の打刻が無い日は null。
     * スケジュールがある日は、始業より前の出勤と終業より後の退勤をまるめる。
     * 休憩は、休憩の予定があれば予定、無ければ打刻のうち、勤務と重なる分を引く。
     *
     * @param  array<string, mixed>  $attendance
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, breaks: array<int, array{start: CarbonImmutable, end: CarbonImmutable}>}|null  $schedule
     */
    private function toWorkingTime(array $attendance, ?array $schedule): ?WorkingTime
    {
        if (($attendance['is_absent'] ?? false)
            || empty($attendance['attended_at']) || empty($attendance['left_at'])) {
            return null;
        }

        $attendedAt = CarbonImmutable::parse($attendance['attended_at']);
        $leftAt = CarbonImmutable::parse($attendance['left_at']);
        $startedAt = $schedule ? $attendedAt->max($schedule['start']) : $attendedAt;
        $endedAt = $schedule ? $leftAt->min($schedule['end']) : $leftAt;

        // 勤務がスケジュールとまったく重ならない日は、まるめると0分になる（残業として追加する）
        if ($endedAt->lt($startedAt)) {
            $endedAt = $startedAt;
        }

        $breaks = ($schedule['breaks'] ?? []) ?: $this->stampedBreaks($attendance['stamps'] ?? []);
        $breakMinutes = $this->breakMinutes($breaks, $startedAt, $endedAt);
        $workingMinutes = max(0, (int) $startedAt->diffInMinutes($endedAt) - $breakMinutes);
        $stampedMinutes = max(0, (int) $attendedAt->diffInMinutes($leftAt) - $this->breakMinutes($breaks, $attendedAt, $leftAt));

        return new WorkingTime(
            attendedAt: $attendedAt,
            leftAt: $leftAt,
            startedAt: $startedAt,
            endedAt: $endedAt,
            breakMinutes: $breakMinutes,
            workingMinutes: $workingMinutes,
            roundedOffMinutes: max(0, $stampedMinutes - $workingMinutes),
        );
    }

    /**
     * ジンジャーの従業員すべて（従業員ID順）。
     *
     * @return array<int, JinjerEmployee>
     *
     * @throws JinjerException
     */
    public function employees(): array
    {
        $employees = [];

        for ($page = 1; $page <= self::MAX_EMPLOYEE_PAGES; $page++) {
            $rows = $this->get('/v1/employees', ['page' => (string) $page]);

            if (! $rows) {
                break;
            }

            foreach ($rows as $row) {
                $employees[] = $this->toEmployee($row);
            }
        }

        usort($employees, fn (JinjerEmployee $a, JinjerEmployee $b) => strnatcmp($a->id, $b->id));

        return $employees;
    }

    /**
     * ジンジャーの勤務地（勤務地ID順）。従業員の所属に出てくるものだけで、誰も所属していない勤務地は入らない。
     *
     * @return array<int, JinjerWorkLocation>
     *
     * @throws JinjerException
     */
    public function workLocations(): array
    {
        $workLocations = [];

        foreach ($this->affiliations() as $affiliations) {
            foreach ($affiliations as $affiliation) {
                if ($workLocation = $this->toWorkLocation($affiliation)) {
                    $workLocations[$workLocation->id] = $workLocation;
                }
            }
        }

        usort($workLocations, fn (JinjerWorkLocation $a, JinjerWorkLocation $b) => strnatcmp($a->id, $b->id));

        return $workLocations;
    }

    /**
     * 従業員ごとのいまの勤務地。発令日が今日以前の所属のうち、いちばん新しいもの。
     * 所属が無い・勤務地が「未選択」の人は入らない。
     *
     * @return array<string, JinjerWorkLocation> 従業員ID => 勤務地
     *
     * @throws JinjerException
     */
    public function employeeWorkLocations(): array
    {
        $workLocations = [];

        foreach ($this->affiliations() as $employeeId => $affiliations) {
            $current = collect($affiliations)
                ->filter(fn (array $affiliation) => ($affiliation['date_of_issue'] ?? '') <= today()->toDateString())
                ->sortBy([['date_of_issue', 'asc'], ['id', 'asc']])
                ->last();

            if ($current && $workLocation = $this->toWorkLocation($current)) {
                $workLocations[$employeeId] = $workLocation;
            }
        }

        return $workLocations;
    }

    /**
     * 従業員すべての所属。
     *
     * @return array<string, array<int, array<string, mixed>>> 従業員ID => 所属（発令ごと）
     *
     * @throws JinjerException
     */
    private function affiliations(): array
    {
        $affiliations = [];

        for ($page = 1; $page <= self::MAX_EMPLOYEE_PAGES; $page++) {
            $rows = $this->get('/v1/employees/affiliations', ['page' => (string) $page]);

            if (! $rows) {
                break;
            }

            foreach ($rows as $row) {
                $affiliations[(string) $row['employee_id']] = $row['affiliations'] ?? [];
            }
        }

        return $affiliations;
    }

    /** @param  array<string, mixed>  $affiliation */
    private function toWorkLocation(array $affiliation): ?JinjerWorkLocation
    {
        $id = (string) ($affiliation['work_location']['id'] ?? '');

        return $id === '' || $id === self::WORK_LOCATION_UNSELECTED
            ? null
            : new JinjerWorkLocation($id, (string) $affiliation['work_location']['name']);
    }

    /**
     * 氏名は会社用の氏名（company）を使い、無ければ個人情報の氏名（personal）。
     * 退職日が今日以前、または在籍区分が「退職」なら退職者として扱う。
     *
     * @param  array<string, mixed>  $row
     */
    private function toEmployee(array $row): JinjerEmployee
    {
        $company = $row['company'] ?? [];
        $personal = $row['personal'] ?? [];

        $name = trim(($company['last_name'] ?? '').' '.($company['first_name'] ?? ''));

        if ($name === '') {
            $name = trim(($personal['last_name'] ?? '').' '.($personal['first_name'] ?? ''));
        }

        $retiredOn = $company['retirement_date'] ?? null;
        $enrollment = $company['enrollment_classification']['name'] ?? null;

        return new JinjerEmployee(
            id: (string) $row['id'],
            name: $name !== '' ? $name : (string) $row['id'],
            enrollment: $enrollment,
            isRetired: (! empty($retiredOn) && CarbonImmutable::parse($retiredOn)->lte(today()))
                || str_contains((string) $enrollment, '退職'),
        );
    }

    /**
     * 打刻された休憩の一覧。休憩開始と、その次の休憩終了を1組とする。
     * 終了の打刻が無い休憩（打刻漏れ）は入れない。
     *
     * @param  array<int, array{stamp_type: array{id: string}, stamped_at: string}>  $stamps
     * @return array<int, array{start: CarbonImmutable, end: CarbonImmutable}>
     */
    private function stampedBreaks(array $stamps): array
    {
        $breaks = [];
        $breakStartedAt = null;

        foreach (collect($stamps)->sortBy('stamped_at') as $stamp) {
            $type = (string) ($stamp['stamp_type']['id'] ?? '');

            if ($type === self::STAMP_BREAK_START) {
                $breakStartedAt = CarbonImmutable::parse($stamp['stamped_at']);
            } elseif ($type === self::STAMP_BREAK_END && $breakStartedAt) {
                $breaks[] = ['start' => $breakStartedAt, 'end' => CarbonImmutable::parse($stamp['stamped_at'])];
                $breakStartedAt = null;
            }
        }

        return $breaks;
    }

    /**
     * 休憩の合計（分）。$from〜$to に入る分だけ数える。
     *
     * @param  array<int, array{start: CarbonImmutable, end: CarbonImmutable}>  $breaks
     */
    private function breakMinutes(array $breaks, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $minutes = 0;

        foreach ($breaks as $break) {
            $start = $break['start']->max($from);
            $end = $break['end']->min($to);

            if ($end->gt($start)) {
                $minutes += (int) $start->diffInMinutes($end);
            }
        }

        return $minutes;
    }

    /**
     * GETして data を返す。トークン切れのときは取り直して1回だけやり直す。
     *
     * @param  array<string, string>  $query
     * @return array<int|string, mixed>
     *
     * @throws JinjerException
     */
    private function get(string $path, array $query): array
    {
        $response = $this->request($path, $query, $this->token());

        if ($this->isTokenRejected($response)) {
            Cache::forget(self::TOKEN_CACHE_KEY);
            $response = $this->request($path, $query, $this->token());
        }

        if (! $response->successful()) {
            throw new JinjerException("ジンジャーAPIがエラーを返しました（{$response->status()}）: ".$response->body());
        }

        return $response->json('data') ?? [];
    }

    /**
     * キャッシュしたトークンが使えなくなったか。
     * ジンジャーは期限切れ・無効なトークンを 401 ではなく 403（E403AT〜）で返す。
     */
    private function isTokenRejected(Response $response): bool
    {
        if ($response->status() === 401) {
            return true;
        }

        return $response->status() === 403
            && collect($response->json('errors') ?? [])
                ->contains(fn ($error) => str_starts_with((string) ($error['code'] ?? ''), self::TOKEN_ERROR_CODE_PREFIX));
    }

    /**
     * @param  array<string, string>  $query
     *
     * @throws JinjerException
     */
    private function request(string $path, array $query, string $token): Response
    {
        try {
            return Http::baseUrl($this->baseUrl)
                ->withToken($token)
                ->acceptJson()
                ->timeout(15)
                ->get($path, $query);
        } catch (ConnectionException $e) {
            throw new JinjerException('ジンジャーAPIにつながりませんでした。', previous: $e);
        }
    }

    /** @throws JinjerException */
    private function token(): string
    {
        return Cache::remember(self::TOKEN_CACHE_KEY, now()->addMinutes(self::TOKEN_TTL_MINUTES), function () {
            if (! $this->apiKey || ! $this->apiSecret) {
                throw new JinjerException('ジンジャーAPIのキーが設定されていません（.env の JINJER_API_KEY / JINJER_API_SECRET）。');
            }

            try {
                $response = Http::baseUrl($this->baseUrl)
                    ->withHeaders([
                        'X-API-KEY' => $this->apiKey,
                        'X-SECRET-KEY' => $this->apiSecret,
                    ])
                    ->acceptJson()
                    ->timeout(15)
                    ->get('/v2/token');
            } catch (ConnectionException $e) {
                throw new JinjerException('ジンジャーAPIにつながりませんでした。', previous: $e);
            }

            $token = $response->json('data.access_token');

            if (! $response->successful() || ! $token) {
                throw new JinjerException("ジンジャーAPIのトークンを取得できませんでした（{$response->status()}）。");
            }

            return $token;
        });
    }
}
