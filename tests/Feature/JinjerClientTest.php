<?php

namespace Tests\Feature;

use App\Support\Jinjer\JinjerClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesJinjer;
use Tests\TestCase;

class JinjerClientTest extends TestCase
{
    use FakesJinjer;

    public function test_working_time_is_left_minus_attended_minus_breaks(): void
    {
        // 9:00〜21:00（720分）− 休憩 15＋60＋15 分 ＝ 630分
        $this->fakeAttendance('0134', '2026-10-12', '2026-10-12 09:00:00', '2026-10-12 21:00:00', [
            ['2026-10-12 10:30:00', '2026-10-12 10:45:00'],
            ['2026-10-12 12:00:00', '2026-10-12 13:00:00'],
            ['2026-10-12 15:00:00', '2026-10-12 15:15:00'],
        ]);

        $time = app(JinjerClient::class)->workingTime('0134', CarbonImmutable::parse('2026-10-12'));

        $this->assertSame(90, $time->breakMinutes);
        $this->assertSame(630, $time->workingMinutes);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/v2/employees/attendances')
            && $request['month'] === '2026-10'
            && $request['employee-ids'] === '0134'
            && $request->hasHeader('Authorization', 'Bearer test-token'));
    }

    public function test_overnight_shift_is_counted_across_midnight(): void
    {
        $this->fakeAttendance('0228', '2026-10-15', '2026-10-15 22:00:00', '2026-10-16 07:00:00');

        $time = app(JinjerClient::class)->workingTime('0228', CarbonImmutable::parse('2026-10-15'));

        $this->assertSame(540, $time->workingMinutes);
    }

    public function test_returns_null_when_not_left_yet(): void
    {
        $this->fakeAttendance('0134', '2026-10-13', '2026-10-13 08:20:00', null);

        $this->assertNull(app(JinjerClient::class)->workingTime('0134', CarbonImmutable::parse('2026-10-13')));
    }

    public function test_returns_null_when_absent_or_no_record(): void
    {
        $this->fakeAttendance('0134', '2026-10-13', '2026-10-13 09:00:00', '2026-10-13 18:00:00', isAbsent: true);
        $client = app(JinjerClient::class);

        $this->assertNull($client->workingTime('0134', CarbonImmutable::parse('2026-10-13')));
        $this->assertNull($client->workingTime('0134', CarbonImmutable::parse('2026-10-14')));
    }

    public function test_break_without_end_stamp_is_not_counted(): void
    {
        // 休憩開始だけあって、休憩終了の打刻が無い
        $this->fakeJinjer(['attendances' => [[
            'employee_id' => '0134',
            'attendances' => [[
                'date' => '2026-10-12',
                'attended_at' => '2026-10-12 09:00:00',
                'left_at' => '2026-10-12 18:00:00',
                'is_absent' => false,
                'stamps' => [
                    ['stamp_type' => ['id' => '5'], 'stamped_at' => '2026-10-12 12:00:00'],
                ],
            ]],
        ]]]);

        $this->assertSame(540, app(JinjerClient::class)->workingTime('0134', CarbonImmutable::parse('2026-10-12'))->workingMinutes);
    }

    public function test_employees_are_read_until_an_empty_page(): void
    {
        $this->fakeJinjer(['employees' => [
            [$this->jinjerEmployeeRow('0002', '山田', '太郎'), $this->jinjerEmployeeRow('0134', '佐藤', '花子', '2020-03-31')],
            [$this->jinjerEmployeeRow('0010', '鈴木', '一郎')],
        ]]);

        $employees = app(JinjerClient::class)->employees();

        $this->assertSame(['0002', '0010', '0134'], array_map(fn ($e) => $e->id, $employees));
        $this->assertSame('山田 太郎', $employees[0]->name);
        $this->assertTrue($employees[2]->isRetired);
        $this->assertFalse($employees[0]->isRetired);
    }

    public function test_retries_with_new_token_when_cached_token_is_rejected(): void
    {
        // キャッシュに残っていた古いトークンは、ジンジャーが 403（E403AT0003）で弾く
        Cache::put('jinjer.access_token', 'expired-token');

        Http::preventStrayRequests();
        Http::fake(function ($request) {
            return match (true) {
                str_contains($request->url(), '/v2/token') => Http::response(['results' => 'success', 'data' => ['access_token' => 'new-token']]),
                $request->hasHeader('Authorization', 'Bearer expired-token') => Http::response([
                    'results' => 'failure',
                    'errors' => [['code' => 'E403AT0003', 'reason' => 'Invalid access token.']],
                ], 403),
                default => Http::response(['results' => 'success', 'data' => []]),
            };
        });

        $this->assertNull(app(JinjerClient::class)->workingTime('0134', CarbonImmutable::parse('2026-10-12')));
        $this->assertSame('new-token', Cache::get('jinjer.access_token'));
    }
}
