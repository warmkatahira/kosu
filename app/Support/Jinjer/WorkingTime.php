<?php

namespace App\Support\Jinjer;

use Carbon\CarbonImmutable;

/**
 * ジンジャーの打刻から求めた1日の稼働時間。
 * 稼働時間＝退勤−出勤−休憩（休憩開始〜休憩終了の合計）。
 */
final readonly class WorkingTime
{
    public function __construct(
        public CarbonImmutable $attendedAt,
        public CarbonImmutable $leftAt,
        public int $breakMinutes,
        public int $workingMinutes,
    ) {}
}
