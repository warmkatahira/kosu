<?php

namespace App\Support\Jinjer;

/**
 * ジンジャーの従業員1人（取り込みに使う項目だけ）。
 */
final readonly class JinjerEmployee
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $enrollment,
        public bool $isRetired,
    ) {}
}
