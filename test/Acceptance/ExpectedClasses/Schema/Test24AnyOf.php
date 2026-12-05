<?php

declare(strict_types=1);

namespace Api\Schema;

use JsonSerializable;

readonly class Test24AnyOf implements JsonSerializable
{
    public function __construct(
        public Test7|Test8 $anyOfReference,
        public Test24AnyOfAnyOfInline1|Test1|null $anyOfInline = null,
        public string|Test1|null $anyOfString = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return array_filter(
            [
                'anyOfReference' => $this->anyOfReference,
                'anyOfInline' => $this->anyOfInline,
                'anyOfString' => $this->anyOfString,
            ],
            static fn (mixed $value, string $key): bool => !(in_array($key, [
                'anyOfInline',
                'anyOfString',
            ], true) && $value === null),
            ARRAY_FILTER_USE_BOTH
        );
    }
}
