<?php

declare(strict_types=1);

namespace Api\Schema;

use JsonSerializable;

readonly class Test30OpenApi31 implements JsonSerializable
{
    public function __construct(
        public string $id,
        public ?string $status = null,
        public ?Test30OpenApi31Level $level = null,
        public ?Test30OpenApi31Protocol $protocol = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return array_filter(
            [
                'id' => $this->id,
                'status' => $this->status,
                'level' => $this->level,
                'protocol' => $this->protocol,
            ],
            static fn (mixed $value, string $key): bool => !(in_array($key, [
                'status',
                'level',
                'protocol',
            ], true) && $value === null),
            ARRAY_FILTER_USE_BOTH
        );
    }
}
