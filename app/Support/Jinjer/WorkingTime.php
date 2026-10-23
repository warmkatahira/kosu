<?php

namespace App\Support\Jinjer;

use Carbon\CarbonImmutable;

/**
 * ジンジャーの打刻から求めた1日の稼働時間。
 * 稼働時間＝退勤−出勤−休憩（休憩開始〜休憩終了の合計）。
 * storeId は打刻の勤務地（所属の勤務地。応援に行った日も変わらない）。
 */
final readonly class WorkingTime
{
    public function __construct(
        public CarbonImmutable $attendedAt,
        public CarbonImmutable $leftAt,
        public int $breakMinutes,
        public int $workingMinutes,
        public ?string $storeId = null,
    ) {}
}
