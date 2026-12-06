<?php

declare(strict_types=1);

namespace Api\Schema;

readonly class Test32IntegerEnum
{
    public function __construct(
        public Test32IntegerEnumState $state,
    ) {
    }
}
