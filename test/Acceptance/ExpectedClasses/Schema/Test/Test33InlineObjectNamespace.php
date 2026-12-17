<?php

declare(strict_types=1);

namespace Api\Schema\Test;

readonly class Test33InlineObjectNamespace
{
    public function __construct(
        /** @var array<Test33InlineObjectNamespaceArray> $array */
        public array $array,
        public Test33InlineObjectNamespaceDictionary $dictionary,
        public Test33InlineObjectNamespaceOneOf1 $oneOf,
        public Test33InlineObjectNamespaceAnyOf1 $anyOf,
    ) {
    }
}
