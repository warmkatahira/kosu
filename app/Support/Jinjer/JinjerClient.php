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
 * ジンジャーの打刻実績には「労働時間」の項目が無いため、出勤・退勤・休憩の打刻から計算する。
 * 3. GET /v1/employees?page=N で従業員の一覧を取る（1ページ10人。空のページが返るまで続ける）。
 */
class JinjerClient
{
    /** トークンを置いておくキャッシュのキー */
    private const TOKEN_CACHE_KEY = 'jinjer.access_token';

    /** トークンを使い回す時間（有効期限より短めにしておく） */
    private const TOKEN_TTL_MINUTES = 180;

    /** 従業員一覧を読みにいくページ数の上限（1ページ10人。止まらなくなるのを防ぐため） */
    private const MAX_EMPLOYEE_PAGES = 200;

    /** トークンが無効・期限切れのときのエラーコード（403 で返ってくる。例: E403AT0003） */
    private const TOKEN_ERROR_CODE_PREFIX = 'E403AT';

    /** 打刻の種類（stamps[].stamp_type.id） */
    private const STAMP_BREAK_START = '5';

    private const STAMP_BREAK_END = '6';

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

        $workingTimes = [];

        foreach ($attendances as $attendance) {
            $workingTime = $this->toWorkingTime($attendance);

            if ($workingTime && ! empty($attendance['date'])) {
                $workingTimes[$attendance['date']] = $workingTime;
            }
        }

        return $workingTimes;
    }

    /**
     * 1日ぶんの打刻実績から稼働時間を出す。欠勤・出勤か退勤の打刻が無い日は null。
     *
     * @param  array<string, mixed>  $attendance
     */
    private function toWorkingTime(array $attendance): ?WorkingTime
    {
        if (($attendance['is_absent'] ?? false)
            || empty($attendance['attended_at']) || empty($attendance['left_at'])) {
            return null;
        }

        $attendedAt = CarbonImmutable::parse($attendance['attended_at']);
        $leftAt = CarbonImmutable::parse($attendance['left_at']);
        $breakMinutes = $this->breakMinutes($attendance['stamps'] ?? []);

        return new WorkingTime(
            attendedAt: $attendedAt,
            leftAt: $leftAt,
            breakMinutes: $breakMinutes,
            workingMinutes: max(0, (int) $attendedAt->diffInMinutes($leftAt) - $breakMinutes),
            storeId: isset($attendance['store']['id']) ? (string) $attendance['store']['id'] : null,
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
     * 休憩の合計（分）。休憩開始と、その次の休憩終了を1組として足す。
     * 終了の打刻が無い休憩（打刻漏れ）は数えない。
     *
     * @param  array<int, array{stamp_type: array{id: string}, stamped_at: string}>  $stamps
     */
    private function breakMinutes(array $stamps): int
    {
        $stamps = collect($stamps)->sortBy('stamped_at');
        $minutes = 0;
        $breakStartedAt = null;

        foreach ($stamps as $stamp) {
            $type = (string) ($stamp['stamp_type']['id'] ?? '');

            if ($type === self::STAMP_BREAK_START) {
                $breakStartedAt = CarbonImmutable::parse($stamp['stamped_at']);
            } elseif ($type === self::STAMP_BREAK_END && $breakStartedAt) {
                $minutes += (int) $breakStartedAt->diffInMinutes(CarbonImmutable::parse($stamp['stamped_at']));
                $breakStartedAt = null;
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
