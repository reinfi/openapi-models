<?php

declare(strict_types=1);

namespace Api\Schema;

use JsonSerializable;

readonly class Test29WeirdPropertyNames implements JsonSerializable
{
    public function __construct(
        /** @originalName foo-bar */
        public string $FooBar,
        /** @originalName 2fa */
        public string $_2fa,
        /** @originalName with space */
        public ?string $WithSpace = null,
        public ?string $foo_bar = null,
        /** @originalName content.type */
        public ?string $ContentType = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return array_filter(
            [
                'foo-bar' => $this->FooBar,
                '2fa' => $this->_2fa,
                'with space' => $this->WithSpace,
                'foo_bar' => $this->foo_bar,
                'content.type' => $this->ContentType,
            ],
            static fn (mixed $value, string $key): bool => !(in_array($key, [
                'with space',
                'foo_bar',
                'content.type',
            ], true) && $value === null),
            ARRAY_FILTER_USE_BOTH
        );
    }
}
