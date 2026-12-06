<?php

declare(strict_types=1);

namespace Api\Schema;

use JsonSerializable;

readonly class Test27AnyOfDictionary implements JsonSerializable
{
    /** @var Test27AnyOfDictionaryDictionary[] */
    private array $dictionaries;

    public function __construct(Test27AnyOfDictionaryDictionary ...$dictionaries)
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
                fn (int|string $index): string|Test1 => $this->dictionaries[$index]->value,
                array_flip(
                    array_map(
                        static fn (Test27AnyOfDictionaryDictionary $dictionary): string => $dictionary->key,
                        $this->dictionaries
                    )
                )
            )
        ];
    }
}
