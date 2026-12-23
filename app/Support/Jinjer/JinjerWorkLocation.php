<?php

namespace App\Support\Jinjer;

/**
 * ジンジャーの勤務地1件（拠点マスタへの取り込みに使う項目だけ）。
 */
final readonly class JinjerWorkLocation
{
    public function __construct(
        public string $id,
        public string $name,
    ) {}
}
