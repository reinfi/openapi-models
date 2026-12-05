<?php

declare(strict_types=1);

namespace Api\Schema;

use JsonSerializable;

readonly class Test26Defaults implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $greeting = 'hello world',
        public int $limit = 10,
        public float $ratio = 0.5,
        public bool $active = false,
        public ?string $nullableTitle = 'untitled',
        public ?string $noDefault = null,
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
                'greeting' => $this->greeting,
                'limit' => $this->limit,
                'ratio' => $this->ratio,
                'active' => $this->active,
                'nullableTitle' => $this->nullableTitle,
                'noDefault' => $this->noDefault,
            ],
            static fn (mixed $value, string $key): bool => !(in_array($key, [
                'greeting',
                'limit',
                'ratio',
                'active',
                'nullableTitle',
                'noDefault',
            ], true) && $value === null),
            ARRAY_FILTER_USE_BOTH
        );
    }
}
