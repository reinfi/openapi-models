<?php

declare(strict_types=1);

namespace Api\Schema;

use JsonSerializable;

/**
 * @deprecated
 */
readonly class Test25Deprecated implements JsonSerializable
{
    public function __construct(
        /** @deprecated */
        public string $id,
        /** @deprecated */
        public ?Test25DeprecatedState $state = null,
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
                'state' => $this->state,
            ],
            static fn (mixed $value, string $key): bool => !($key === 'state' && $value === null),
            ARRAY_FILTER_USE_BOTH
        );
    }
}
