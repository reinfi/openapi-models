<?php

declare(strict_types=1);

namespace Reinfi\OpenApiModels\Generator;

use InvalidArgumentException;
use Nette\PhpGenerator\Helpers;
use Nette\PhpGenerator\Method;
use Nette\PhpGenerator\PromotedParameter;
use openapiphp\openapi\spec\Reference;
use openapiphp\openapi\spec\Schema;
use Reinfi\OpenApiModels\Model\AnyOfReference;
use Reinfi\OpenApiModels\Model\InlineSchemaReference;
use Reinfi\OpenApiModels\Model\OneOfReference;
use Reinfi\OpenApiModels\Model\ScalarType;

readonly class PropertyResolver
{
    public function resolve(
        Method $constructor,
        string $name,
        Schema|Reference $schema,
        bool $required,
        ScalarType|ClassReference|InlineSchemaReference|OneOfReference|AnyOfReference|Types|string $type,
    ): PromotedParameter {
        $originalName = $name;

        if (! Helpers::isIdentifier($name)) {
            $name = PropertyName::sanitize($name);
        }

        if ($constructor->hasParameter($name)) {
            throw new InvalidArgumentException(sprintf(
                'Property name "%s" would result in a duplicate property name "%s", adjust your specification',
                $originalName,
                $name
            ));
        }

        $property = $constructor->addPromotedParameter($name);

        if ($name !== $originalName) {
            // the original name is the serialized key and the lookup key into the specification
            $property->addComment(sprintf('@originalName %s', $originalName));
        }

        if (is_string($type)) {
            $property->setType($type);
        }

        if ($type instanceof ClassReference || $type instanceof ScalarType) {
            $property->setType($type->name);

            if ($type instanceof ScalarType && $type->schema->nullable) {
                $property->setNullable();
            }
        }

        if ($schema instanceof Schema && ($schema->nullable ?? false)) {
            $property->setNullable();
        }

        if ($schema instanceof Schema && ($schema->deprecated ?? false) === true) {
            $property->addComment('@deprecated');
        }

        if (! $required) {
            $default = $this->resolveDefault($type, $schema);

            if ($default !== null) {
                $property->setDefaultValue($default);
            } else {
                $property->setDefaultValue(null)
                    ->setNullable();
            }
        }

        if ($type === Types::Null) {
            $property->setType('null');
        }

        return $property;
    }

    /**
     * A default value is only supported for scalar native types, because
     * inline enums, classes, arrays and dates cannot be expressed as a
     * literal default value.
     */
    private function resolveDefault(
        ScalarType|ClassReference|InlineSchemaReference|OneOfReference|AnyOfReference|Types|string $type,
        Schema|Reference $schema,
    ): mixed {
        if (! $schema instanceof Schema || ! is_string($type)) {
            return null;
        }

        $isValidDefault = match ($type) {
            'int' => is_int($schema->default),
            'float' => is_int($schema->default) || is_float($schema->default),
            'string' => is_string($schema->default),
            'bool' => is_bool($schema->default),
            default => false,
        };

        return $isValidDefault ? $schema->default : null;
    }
}
