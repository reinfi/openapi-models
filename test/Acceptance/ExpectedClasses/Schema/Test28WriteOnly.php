<?php

declare(strict_types=1);

namespace Api\Schema;

use JsonSerializable;

readonly class Test28WriteOnly implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $token,
        public ?string $name = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
        ];
    }
}
