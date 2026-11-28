<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\TrustLevel;

final readonly class TrustResult
{
    /**
     * @param  list<string>  $flags
     */
    public function __construct(
        public int $score,
        public TrustLevel $level,
        public array $flags,
    ) {}

    /**
     * @return array{score: int, level: string, flags: list<string>}
     */
    public function toArray(): array
    {
        return [
            'score' => $this->score,
            'level' => $this->level->value,
            'flags' => $this->flags,
        ];
    }
}
