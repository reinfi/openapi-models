<?php

declare(strict_types=1);

namespace Api\Schema;

use JsonSerializable;

readonly class Test31PrefixItems implements JsonSerializable
{
    public function __construct(
        public string $id,
        /** @var array{0: string, 1: Test1, 2: Test31PrefixItemsTuple3, 3: Test31PrefixItemsTuple4}|null $tuple */
        public ?array $tuple = null,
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
                'tuple' => $this->tuple,
            ],
            static fn (mixed $value, string $key): bool => !($key === 'tuple' && $value === null),
            ARRAY_FILTER_USE_BOTH
        );
    }
}
