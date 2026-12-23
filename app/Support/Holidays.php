<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 国民の祝日（内閣府が公開している syukujitsu.csv）。取れたものは1週間キャッシュする。
 * 取れなかったときは祝日なしとして扱い、少し間をおいてから取り直す。
 */
class Holidays
{
    public const SOURCE_URL = 'https://www8.cao.go.jp/chosei/shukujitsu/syukujitsu.csv';

    private const CACHE_KEY = 'holidays.cao';

    private const RETRY_CACHE_KEY = 'holidays.cao.failed';

    /**
     * その月の祝日。
     *
     * @return array<string, string> "Y-m-d" => 祝日名
     */
    public static function inMonth(string $yearMonth): array
    {
        return array_filter(
            self::all(),
            fn (string $date) => str_starts_with($date, $yearMonth.'-'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /** @return array<string, string> "Y-m-d" => 祝日名 */
    public static function all(): array
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached)) {
            return $cached;
        }

        if (Cache::has(self::RETRY_CACHE_KEY)) {
            return [];
        }

        try {
            $response = Http::timeout(5)->get(self::SOURCE_URL)->throw();
            $holidays = self::parse($response->body());
        } catch (Throwable $e) {
            Log::warning('祝日の取得に失敗しました: '.$e->getMessage());
            $holidays = [];
        }

        if ($holidays === []) {
            Cache::put(self::RETRY_CACHE_KEY, true, now()->addHour());

            return [];
        }

        Cache::put(self::CACHE_KEY, $holidays, now()->addWeek());

        return $holidays;
    }

    /**
     * Shift_JIS の CSV（1行目は見出し、"2026/1/1,元日"）を読む。
     *
     * @return array<string, string>
     */
    public static function parse(string $csv): array
    {
        $holidays = [];

        foreach (preg_split('/\r\n|\n|\r/', mb_convert_encoding($csv, 'UTF-8', 'SJIS-win')) as $line) {
            [$date, $name] = array_pad(str_getcsv($line, escape: ''), 2, '');

            if (preg_match('#^(\d{4})/(\d{1,2})/(\d{1,2})$#', trim($date), $m)) {
                $holidays[sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3])] = trim($name);
            }
        }

        return $holidays;
    }
}
