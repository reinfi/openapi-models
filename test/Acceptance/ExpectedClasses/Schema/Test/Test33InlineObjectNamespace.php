<?php

declare(strict_types=1);

namespace Api\Schema\Test;

use JsonSerializable;

readonly class Test33InlineObjectNamespace implements JsonSerializable
{
    public function __construct(
        /** @var array<Test33InlineObjectNamespaceArray> $array */
        public array $array,
        public Test33InlineObjectNamespaceDictionary $dictionary,
        public Test33InlineObjectNamespaceOneOf1 $oneOf,
        public Test33InlineObjectNamespaceAnyOf1 $anyOf,
        /** @var array<\Api\Schema\Own\Test33InlineObjectNamespaceArrayWithOwnNamespace>|null $arrayWithOwnNamespace */
        public ?array $arrayWithOwnNamespace = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return array_filter(
            [
                'array' => $this->array,
                'dictionary' => $this->dictionary,
                'oneOf' => $this->oneOf,
                'anyOf' => $this->anyOf,
                'arrayWithOwnNamespace' => $this->arrayWithOwnNamespace,
            ],
            static fn (mixed $value, string $key): bool => !($key === 'arrayWithOwnNamespace' && $value === null),
            ARRAY_FILTER_USE_BOTH
        );
    }
}
