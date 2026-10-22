<?php

namespace App\Support;

/**
 * 分 ⇔ 「7:45」の表記の変換。
 */
class Minutes
{
    /** 465 → "7:45" */
    public static function format(?int $minutes): string
    {
        $minutes = (int) $minutes;

        return intdiv($minutes, 60).':'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }

    /** 465 → "7時間45分"（稼働時間など、時刻と見分けたいところで使う） */
    public static function japanese(?int $minutes): string
    {
        $minutes = (int) $minutes;

        return intdiv($minutes, 60).'時間'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).'分';
    }

    /** 465 → 7.75（集計やCSVで「何時間」として使う） */
    public static function toHours(?int $minutes): float
    {
        return round(((int) $minutes) / 60, 2);
    }
}
