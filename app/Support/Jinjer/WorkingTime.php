<?php

namespace App\Support\Jinjer;

use Carbon\CarbonImmutable;

/**
 * ジンジャーの打刻とスケジュールから求めた1日の稼働時間。
 *
 * 始業より前の出勤は始業に、終業より後の退勤は終業にまるめる（startedAt・endedAt）。遅刻・早退は打刻のまま。
 * スケジュールが無い日はまるめない。
 * 稼働時間＝まるめた後の時間−その間の休憩。
 *
 * ジンジャーのAPIでは残業申請が取れないので、残業・早出は本人が画面で追加する。
 * 追加できるのは、まるめで削られた時間（roundedOffMinutes）まで。
 *
 * attendedAt・leftAt は打刻そのもの。
 * storeId は打刻の勤務地（所属の勤務地。応援に行った日も変わらない）。
 */
final readonly class WorkingTime
{
    /** 残業を追加する単位（分） */
    public const OVERTIME_UNIT_MINUTES = 15;

    public function __construct(
        public CarbonImmutable $attendedAt,
        public CarbonImmutable $leftAt,
        public CarbonImmutable $startedAt,
        public CarbonImmutable $endedAt,
        public int $breakMinutes,
        public int $workingMinutes,
        public int $roundedOffMinutes = 0,
        public ?string $storeId = null,
    ) {}

    /** スケジュールに合わせてまるめたか */
    public function isRounded(): bool
    {
        return ! $this->startedAt->equalTo($this->attendedAt) || ! $this->endedAt->equalTo($this->leftAt);
    }

    /** 追加できる残業の上限（分）。まるめで削られた時間を、残業の単位で切り捨てたもの */
    public function maxOvertimeMinutes(): int
    {
        return intdiv($this->roundedOffMinutes, self::OVERTIME_UNIT_MINUTES) * self::OVERTIME_UNIT_MINUTES;
    }
}
