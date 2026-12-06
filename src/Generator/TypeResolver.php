<?php

declare(strict_types=1);

namespace Reinfi\OpenApiModels\Generator;

use DateTimeInterface;
use InvalidArgumentException;
use openapiphp\openapi\spec\OpenApi;
use openapiphp\openapi\spec\Reference;
use openapiphp\openapi\spec\Schema;
use Reinfi\OpenApiModels\Model\AnyOfReference;
use Reinfi\OpenApiModels\Model\InlineSchemaReference;
use Reinfi\OpenApiModels\Model\OneOfReference;
use Reinfi\OpenApiModels\Model\ScalarType;

readonly class TypeResolver
{
    public function __construct(
        private ReferenceResolver $referenceResolver,
        private NamespaceResolver $namespaceResolver,
    ) {
    }

    /**
     * @phpstan-assert Schema $schema when return type is string|Types|null
     * @return ($schema is Reference ? ClassReference|InlineSchemaReference|OneOfReference|AnyOfReference|ScalarType : ($throwException is true ? string|Types : string|Types|null))
     */
    public function resolve(
        OpenApi $openApi,
        Schema|Reference $schema,
        bool $throwException = true
    ): ScalarType|ClassReference|InlineSchemaReference|OneOfReference|AnyOfReference|string|Types|null {
        if ($schema instanceof Reference) {
            $schemaWithName = $this->referenceResolver->resolve($openApi, $schema);

            $referenceType = $this->resolve($openApi, $schemaWithName->schema);

            if (in_array($referenceType, [Types::Date, Types::DateTime], true)) {
                return new ClassReference($schemaWithName->openApiType, DateTimeInterface::class);
            }

            if ($referenceType === Types::OneOf) {
                return new OneOfReference($schemaWithName->schema);
            }

            if ($referenceType === Types::AnyOf) {
                return new AnyOfReference($schemaWithName->schema);
            }

            if (is_string($referenceType)) {
                return new ScalarType($referenceType, $schemaWithName->schema);
            }

            if ($schemaWithName->name === '') {
                return new InlineSchemaReference($schemaWithName->schema);
            }

            return new ClassReference(
                $schemaWithName->openApiType,
                $this->namespaceResolver->resolveNamespace($schemaWithName->openApiType, $schemaWithName->schema)
                    ->resolveName($schemaWithName->name)
            );
        }

        $this->normalizeOpenApi31Schema($schema);

        if (is_array($schema->allOf) && count($schema->allOf) > 0) {
            return Types::AllOf;
        }

        if (is_array($schema->oneOf) && count($schema->oneOf) > 0) {
            return Types::OneOf;
        }

        if (is_array($schema->anyOf) && count($schema->anyOf) > 0) {
            return Types::AnyOf;
        }

        if (is_array($schema->enum) && $this->isValidEnum($schema)) {
            return Types::Enum;
        }

        $type = match ($schema->type) {
            'number' => 'float',
            'integer' => 'int',
            'boolean' => 'bool',
            'string' => match ($schema->format) {
                'date', => Types::Date,
                'date-time' => Types::DateTime,
                default => 'string',
            },
            'array' => Types::Array,
            'object' => Types::Object,
            'null' => Types::Null,
            default => null,
        };

        if ($type === null) {
            if (is_array($schema->properties) && count($schema->properties) > 0) {
                return Types::Object;
            }

            if ($throwException) {
                throw new InvalidArgumentException(sprintf(
                    'Not implemented type "%s" found',
                    is_array($schema->type) ? join(',', $schema->type) : $schema->type
                ));
            }
        }

        return $type;
    }

    private function isValidEnum(Schema $schema): bool
    {
        return in_array($schema->type, ['string', 'number', 'integer'], true);
    }

    /**
     * OpenAPI 3.1 expresses constructs differently than 3.0:
     *  - nullability as type array, e.g. type: [string, 'null']
     *  - enums without the type keyword (backing type is inferred)
     *  - const as single-value enum
     *
     * Those are normalized to their 3.0 equivalents here, so the rest of the
     * generator can keep working with the well-known 3.0 schema shape.
     */
    private function normalizeOpenApi31Schema(Schema $schema): void
    {
        if (is_array($schema->type)) {
            $types = array_values(array_diff($schema->type, ['null']));

            if (count($types) > 1) {
                throw new InvalidArgumentException(sprintf(
                    'Type arrays are only supported with a single type beside "null", got "%s"',
                    join(',', $schema->type)
                ));
            }

            $wasNullable = count($types) < count($schema->type);
            $singleType = $types[0] ?? null;

            // openapiphp declares type as string but passes arrays through unchecked, null is a valid 3.1 value
            // @phpstan-ignore-next-line
            $schema->type = $singleType;
            $schema->nullable = ($schema->nullable ?? false) || $wasNullable;

            if ($wasNullable && is_array($schema->enum) && ! in_array(null, $schema->enum, true)) {
                $schema->enum[] = null;
            }
        }

        // @phpstan-ignore-next-line
        $const = $schema->const ?? null;

        if (is_string($const) || is_int($const)) {
            if ($schema->type === null) {
                $schema->type = is_int($const) ? 'number' : 'string';
            }

            if (! is_array($schema->enum)) {
                $schema->enum = [$const];
            }
        }

        if ($schema->type === null && is_array($schema->enum) && count($schema->enum) > 0) {
            $values = array_filter($schema->enum, static fn (mixed $value): bool => $value !== null);

            if (count($values) > 0) {
                if (count(array_filter($values, is_int(...))) === count($values)) {
                    $schema->type = 'number';
                } elseif (count(array_filter($values, is_string(...))) === count($values)) {
                    $schema->type = 'string';
                } else {
                    throw new InvalidArgumentException(sprintf(
                        'Enum values must be all of the same type, got "%s"',
                        join(',', array_map(static fn (mixed $value): string => get_debug_type($value), $schema->enum))
                    ));
                }
            }
        }
    }
}
