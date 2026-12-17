<?php

declare(strict_types=1);

namespace Api\Schema\Test;

use JsonSerializable;

readonly class Test33InlineObjectNamespaceDictionary implements JsonSerializable
{
    /** @var Test33InlineObjectNamespaceDictionaryDictionary[] */
    private array $dictionaries;

    public function __construct(Test33InlineObjectNamespaceDictionaryDictionary ...$dictionaries)
    {
        $this->dictionaries = $dictionaries;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            ...array_map(
                fn (int|string $index): Test33InlineObjectNamespaceDictionaryDictionaryValue => $this->dictionaries[$index]->value,
                array_flip(
                    array_map(
                        static fn (Test33InlineObjectNamespaceDictionaryDictionary $dictionary): string => $dictionary->key,
                        $this->dictionaries
                    )
                )
            )
        ];
    }
}
