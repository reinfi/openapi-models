<?php

declare(strict_types=1);

namespace Api\Schema;

readonly class Test27AnyOfDictionaryDictionary
{
    public function __construct(
        public string $key,
        /** string|Api\Schema\Test1 */
        public string|Test1 $value,
    ) {
    }
}
