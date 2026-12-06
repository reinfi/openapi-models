<?php

declare(strict_types=1);

namespace Reinfi\OpenApiModels\Model;

use Nette\PhpGenerator\Parameter;
use Reinfi\OpenApiModels\Serialization\SerializableType;

readonly class ParameterSerializationType
{
    public function __construct(
        public SerializableType $type,
        public Parameter $parameter,
        public bool $required,
    ) {
    }

    /**
     * Properties with names that are not valid PHP identifiers get a sanitized
     * name; the original name is kept as "@originalName" comment and is used
     * for serialization keys and specification lookups.
     */
    public function originalPropertyName(): string
    {
        $comment = $this->parameter->getComment();

        if (
            is_string($comment)
            && preg_match('/^@originalName (.+)$/m', $comment, $matches) === 1
        ) {
            return $matches[1];
        }

        return $this->parameter->getName();
    }
}
