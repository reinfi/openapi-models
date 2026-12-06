<?php

declare(strict_types=1);

namespace Reinfi\OpenApiModels\Generator;

use DateTimeInterface;
use InvalidArgumentException;
use Nette\PhpGenerator\ClassType;
use Nette\PhpGenerator\Helpers;
use Nette\PhpGenerator\Method;
use Nette\PhpGenerator\PhpNamespace;
use NumberFormatter;
use openapiphp\openapi\spec\OpenApi;
use openapiphp\openapi\spec\Reference;
use openapiphp\openapi\spec\Schema;
use Reinfi\OpenApiModels\Configuration\Configuration;
use Reinfi\OpenApiModels\Exception\InvalidEnumSchema;
use Reinfi\OpenApiModels\Exception\InvalidInlineObjectException;
use Reinfi\OpenApiModels\Exception\UnresolvedArrayTypeException;
use Reinfi\OpenApiModels\Exception\UnsupportedTypeForArrayException;
use Reinfi\OpenApiModels\Exception\UnsupportedTypeForDictionaryException;
use Reinfi\OpenApiModels\Exception\UnsupportedTypeForOneOfException;
use Reinfi\OpenApiModels\Model\AnyOfReference;
use Reinfi\OpenApiModels\Model\ArrayType;
use Reinfi\OpenApiModels\Model\ClassModel;
use Reinfi\OpenApiModels\Model\Imports;
use Reinfi\OpenApiModels\Model\InlineSchemaReference;
use Reinfi\OpenApiModels\Model\OneOfReference;
use Reinfi\OpenApiModels\Model\OneOfType;
use Reinfi\OpenApiModels\Model\ScalarType;
use Reinfi\OpenApiModels\Serialization\SerializableResolver;

readonly class ClassTransformer
{
    public function __construct(
        private PropertyResolver $propertyResolver,
        private TypeResolver $typeResolver,
        private ReferenceResolver $referenceResolver,
        private SerializableResolver $serializableResolver,
        private ArrayObjectResolver $arrayObjectResolver,
        private AllOfPropertySchemaResolver $allOfPropertySchemaResolver,
        private DictionaryResolver $dictionaryResolver,
        private NamespaceResolver $namespaceResolver,
    ) {
    }

    public function transform(
        Configuration $configuration,
        OpenApi $openApi,
        OpenApiType $openApiType,
        string $name,
        Schema|Reference $schema,
    ): ?ClassModel {
        $namespace = $this->resolveNamespace($openApi, $openApiType, $schema);
        $class = $namespace->addClass($name)
            ->setReadOnly();
        $imports = new Imports($namespace);
        $classModel = new ClassModel($name, $namespace, $class, $imports);

        if ($schema instanceof Schema && $schema->description !== null && $schema->description !== '') {
            $class->addComment($schema->description);
        }

        if ($schema instanceof Schema && $schema->deprecated === true) {
            $class->addComment('@deprecated');
        }

        try {
            $schemaType = $this->typeResolver->resolve($openApi, $schema);
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException(
                sprintf('Could not resolve type of schema "%s": %s', $name, $exception->getMessage()),
                0,
                $exception
            );
        }

        if ($schemaType instanceof ClassReference) {
            return $this->resolveReferenceForClass($name, $namespace, $class, $schemaType, $imports);
        }

        if (is_string($schemaType) || in_array(
            $schemaType,
            [Types::Date, Types::DateTime, Types::OneOf, Types::AnyOf, Types::Null],
            true
        )) {
            return null;
        }

        $constructor = $class->addMethod('__construct');

        if ($schemaType === Types::Object || $schemaType === Types::AllOf) {
            $schemasForClass = $this->resolveSchemasForClass($openApi, $schema);

            $requiredProperties = array_reduce(
                $schemasForClass,
                static fn (array $requiredProperties, Schema $schema) => array_merge(
                    $requiredProperties,
                    is_array($schema->required) ? $schema->required : []
                ),
                []
            );
            $properties = array_reduce(
                $schemasForClass,
                static fn (array $properties, Schema $schema) => array_merge(
                    $properties,
                    $schema->properties ?? []
                ),
                []
            );

            uksort(
                $properties,
                static fn (
                    string $propertyNameFirst,
                    string $propertyNameSecond
                ): int => in_array(
                    $propertyNameSecond,
                    $requiredProperties,
                    true
                ) <=> in_array($propertyNameFirst, $requiredProperties, true)
            );

            foreach ($properties as $propertyName => $property) {
                if (! $property instanceof Schema && ! $property instanceof Reference) {
                    throw new InvalidArgumentException(sprintf(
                        'Property "%s" must be an instance of Schema or Reference',
                        $name
                    ));
                }

                $this->resolveProperty(
                    $configuration,
                    $openApi,
                    $openApiType,
                    $schema,
                    $name,
                    $classModel,
                    $constructor,
                    $namespace,
                    $imports,
                    $propertyName,
                    $property,
                    in_array($propertyName, $requiredProperties, true),
                );
            }
        }

        // $schema->additionalProperties === true could not be handled because this is the default.
        // Has the benefit that all objects can be safely typed.
        if ($schemaType === Types::Object && (
            $schema->additionalProperties instanceof Schema
                || $schema->additionalProperties instanceof Reference
        )) {
            $dictionarySchema = $schema->additionalProperties;

            if ($dictionarySchema instanceof Reference) {
                $dictionarySchema = $this->referenceResolver->resolve($openApi, $dictionarySchema)
                    ->schema;
            }

            $dictionaryType = $this->resolveDictionaryType(
                $openApi,
                $openApiType,
                $classModel,
                $dictionarySchema,
                $configuration,
                $name,
            );

            if ($dictionaryType instanceof ArrayType) {
                $imports->addImport(...$dictionaryType->imports);
            }

            $this->dictionaryResolver->resolve($classModel, $name, $class, $dictionaryType);
        }

        if ($schemaType === Types::Array) {
            $arrayType = $this->resolveArrayType(
                $configuration,
                $openApi,
                $openApiType,
                $classModel,
                $name,
                'items',
                $schema->nullable ?? false,
                $schema,
            );

            $this->arrayObjectResolver->resolve($class, $constructor, $arrayType, $imports, $namespace);
        }

        if ($schemaType === Types::Enum) {
            $namespace->removeClass($name);

            return $this->transformEnum($name, '', $schema, $namespace);
        }

        $this->serializableResolver->resolve($configuration, $openApi, $schema, $namespace, $class, $constructor);

        return $classModel;
    }

    private function resolveProperty(
        Configuration $configuration,
        OpenApi $openApi,
        OpenApiType $openApiType,
        Schema $schema,
        string $name,
        ClassModel $classModel,
        Method $constructor,
        PhpNamespace $namespace,
        Imports $imports,
        string $propertyName,
        Schema|Reference $property,
        bool $required,
    ): void {
        try {
            $type = $this->typeResolver->resolve($openApi, $property);
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException(
                sprintf(
                    'Could not resolve type of property "%s" in class "%s": %s',
                    $propertyName,
                    $name,
                    $exception->getMessage()
                ),
                0,
                $exception
            );
        }

        if ($type === Types::AllOf) {
            $allOfType = $this->allOfPropertySchemaResolver->resolve($openApi, $property, $propertyName);
            $type = $allOfType->type;
            $property = $allOfType->schema;
        }

        $parameter = $this->propertyResolver->resolve($constructor, $propertyName, $property, $required, $type);

        if ($type instanceof ClassReference) {
            $imports->addImport($type->name);
        }

        if ($type instanceof OneOfReference) {
            $property = $type->schema;
            $type = Types::OneOf;
        }

        if ($type instanceof AnyOfReference) {
            $property = $type->schema;
            $type = Types::AnyOf;
        }

        if ($type === Types::Date || $type === Types::DateTime) {
            if ($configuration->dateTimeAsObject) {
                $imports->addImport(DateTimeInterface::class);
                $parameter->setType(DateTimeInterface::class);
            } else {
                $parameter->setType('string');
            }
        }

        if ($type === Types::Object) {
            $property = $this->applyNamespaceToSchema($schema, $property);

            $inlineObject = $this->transformInlineObject(
                $configuration,
                $openApi,
                $openApiType,
                $name,
                $propertyName,
                $property,
            );

            $classModel->addInlineModel($inlineObject);
            $classModel->imports->addImport($inlineObject->namespace->resolveName($inlineObject->className));

            $parameter->setType($namespace->resolveName($inlineObject->className));
        }

        if ($type === Types::Enum) {
            $enumClassModel = $this->transformEnum($name, $propertyName, $property, $namespace);
            $classModel->addInlineModel($enumClassModel);
            $classModel->imports->addImport($namespace->resolveName($enumClassModel->className));

            $parameter->setType($namespace->resolveName($enumClassModel->className));
        }

        if ($type === Types::Array) {
            $arrayType = $this->resolveArrayType(
                $configuration,
                $openApi,
                $openApiType,
                $classModel,
                $name,
                $propertyName,
                $parameter->isNullable(),
                $property,
            );

            $parameter->setType('array')
                ->addComment(
                    sprintf(
                        '@var %s%s $%s',
                        $arrayType->docType,
                        $parameter->isNullable() ? '|null' : '',
                        $parameter->getName()
                    )
                );

            $imports->addImport(...$arrayType->imports);
        }

        if ($type === Types::OneOf || $type === Types::AnyOf) {
            $oneOfType = $this->transformOneOf(
                $configuration,
                $openApi,
                $openApiType,
                $classModel,
                $name,
                $propertyName,
                $property->oneOf ?? $property->anyOf,
            );

            if ($oneOfType->containsType('null')) {
                $parameter->setNullable();
                $oneOfType = $oneOfType->removeType('null');
            }

            $parameter->setType($oneOfType->nativeType());

            if ($oneOfType->requiresPhpDoc()) {
                $parameter->addComment(
                    sprintf(
                        '@var %s%s $%s',
                        $oneOfType->phpDocType(),
                        $parameter->isNullable() ? '|null' : '',
                        $parameter->getName()
                    )
                );
            }
        }
    }

    private function resolveReferenceForClass(
        string $name,
        PhpNamespace $namespace,
        ClassType $class,
        ClassReference $classReference,
        Imports $imports,
    ): ClassModel {
        $imports->addImport($classReference->name);
        $class->setExtends($classReference->name);

        return new ClassModel($name, $namespace, $class, $imports);
    }

    /**
     * @return Schema[]
     */
    private function resolveSchemasForClass(OpenApi $openApi, Schema $schema): array
    {
        if (is_array($schema->allOf) && count($schema->allOf) > 0) {
            return array_map(
                function (Schema|Reference $schema) use ($openApi): Schema {
                    if ($schema instanceof Reference) {
                        return $this->referenceResolver->resolve($openApi, $schema)
                            ->schema;
                    }

                    return $schema;
                },
                $schema->allOf
            );
        }

        return [$schema];
    }

    private function transformInlineObject(
        Configuration $configuration,
        OpenApi $openApi,
        OpenApiType $openApiType,
        string $parentName,
        string $propertyName,
        Schema $schema,
    ): ClassModel {
        $className = $parentName . ucfirst(PropertyName::sanitize($propertyName));

        $classModel = $this->transform($configuration, $openApi, $openApiType, $className, $schema);

        if ($classModel === null) {
            throw new InvalidInlineObjectException($parentName, $propertyName);
        }

        return $classModel;
    }

    private function transformEnum(
        string $parentName,
        string $propertyName,
        Schema $schema,
        PhpNamespace $namespace
    ): ClassModel {
        $enumName = $parentName . ucfirst(PropertyName::sanitize($propertyName));

        $enum = $namespace->addEnum($enumName);

        if ($schema->deprecated === true) {
            $enum->addComment('@deprecated');
        }
        $enum->setType(match ($schema->type) {
            'number', 'integer' => 'int',
            default => 'string'
        });

        // https://swagger.io/docs/specification/v3_0/data-models/enums/#nullable-enums
        $nullable = $schema->nullable && in_array(null, $schema->enum, true);

        if ($schema->nullable && ! in_array(null, $schema->enum, true)) {
            throw new InvalidEnumSchema(
                $enumName,
                'Defining a nullable enum requires to have the "null" value present in the enum values'
            );
        }

        // @phpstan-ignore-next-line
        $enumVarNames = isset($schema->{'x-enum-varnames'}) ? $schema->{'x-enum-varnames'} : null;
        // @phpstan-ignore-next-line
        $enumVarDescriptions = isset($schema->{'x-enum-descriptions'}) ? $schema->{'x-enum-descriptions'} : null;

        $enumCaseCount = count($schema->enum) - ($nullable ? 1 : 0);
        if (is_array($enumVarNames) && $enumCaseCount !== count($enumVarNames)) {
            throw new InvalidEnumSchema($enumName, 'x-enum-varnames count does not match enum count');
        }

        if (is_array($enumVarDescriptions) && $enumCaseCount !== count($enumVarDescriptions)) {
            throw new InvalidEnumSchema($enumName, 'x-enum-descriptions count does not match enum count');
        }

        $enumCaseIndex = 0;
        foreach ($schema->enum as $enumValue) {
            if ($nullable && $enumValue === null) {
                continue;
            }

            if (! is_string($enumValue) && ! is_int($enumValue)) {
                if ($enumValue === null) {
                    throw new InvalidEnumSchema(
                        $enumName,
                        'Defining a nullable enum requires to set the schema nullable'
                    );
                }

                throw new InvalidArgumentException(sprintf(
                    'Enum value must be string or integer, got %s',
                    gettype($enumValue)
                ));
            }

            $enumCaseName = match ($enum->getType()) {
                'int' => (new NumberFormatter('en', NumberFormatter::SPELLOUT))->format((int) $enumValue),
                default => (string) $enumValue,
            };

            if (! is_string($enumCaseName)) {
                throw new InvalidArgumentException(sprintf(
                    'Enum case name must be string , got %s',
                    gettype($enumCaseName)
                ));
            }

            $enumCaseName = ucfirst($enumCaseName);

            if (is_array($enumVarNames)) {
                $varName = $enumVarNames[$enumCaseIndex];
                if (! is_string($varName)) {
                    throw new InvalidArgumentException(sprintf(
                        'Enum var name at index %d must be a string, got %s',
                        $enumCaseIndex,
                        gettype($varName)
                    ));
                }
                $enumCaseName = $varName;
            }

            if (! Helpers::isIdentifier($enumCaseName)) {
                if (is_numeric($enumCaseName)) {
                    $formatter = new NumberFormatter('en', NumberFormatter::SPELLOUT);
                    $enumCaseName = $formatter->format((int) $enumCaseName);

                    if (! is_string($enumCaseName)) {
                        throw new InvalidArgumentException(sprintf(
                            'Enum case name must be string , got %s',
                            gettype($enumCaseName)
                        ));
                    }
                }

                $enumCaseNameParts = preg_split('/[^A-z0-9]+/', $enumCaseName);
                if (! is_array($enumCaseNameParts)) {
                    throw new InvalidArgumentException(
                        sprintf('Value %s could not be converted to a enum name.', $enumValue)
                    );
                }

                $enumCaseName = join(array_map(ucfirst(...), $enumCaseNameParts));

                if (! Helpers::isIdentifier($enumCaseName)) {
                    throw new InvalidArgumentException(
                        sprintf('Value %s could not be converted to a enum name.', $enumValue)
                    );
                }
            }

            $enumCase = $enum->addCase($enumCaseName, $enumValue);

            if (is_array($enumVarDescriptions)) {
                $description = $enumVarDescriptions[$enumCaseIndex];
                if (! is_string($description)) {
                    throw new InvalidArgumentException(sprintf(
                        'Enum description at index %d must be a string, got %s',
                        $enumCaseIndex,
                        gettype($description)
                    ));
                }
                $enumCase->addComment($description);
            }

            $enumCaseIndex++;
        }

        return new ClassModel($enumName, $namespace, $enum, new Imports($namespace));
    }

    /**
     * @param array<array-key, array<string, mixed>|Schema|Reference> $prefixItems raw schema definitions of the OpenAPI 3.1 prefixItems keyword
     */
    private function resolvePrefixItemsType(
        Configuration $configuration,
        OpenApi $openApi,
        OpenApiType $openApiType,
        ClassModel $classModel,
        string $parentName,
        string $propertyName,
        bool $nullable,
        array $prefixItems
    ): ArrayType {
        $members = [];

        foreach (array_values($prefixItems) as $index => $prefixItem) {
            if (! is_array($prefixItem) && ! $prefixItem instanceof Schema && ! $prefixItem instanceof Reference) {
                throw new UnresolvedArrayTypeException(
                    sprintf('prefixItems entry at index %d must be a schema', $index),
                    sprintf('%s.%s', $parentName, $propertyName)
                );
            }

            if (is_array($prefixItem) && isset($prefixItem['$ref'])) {
                $itemSchema = new Reference($prefixItem);
            } elseif ($prefixItem instanceof Schema || $prefixItem instanceof Reference) {
                $itemSchema = $prefixItem;
            } else {
                $itemSchema = new Schema($prefixItem);
            }

            try {
                $type = $this->typeResolver->resolve($openApi, $itemSchema);
            } catch (InvalidArgumentException $exception) {
                throw new UnresolvedArrayTypeException(
                    sprintf('unknown type at index %d: %s', $index, $exception->getMessage()),
                    sprintf('%s.%s', $parentName, $propertyName)
                );
            }

            if ($type === Types::Null) {
                $members[] = 'null';
                continue;
            }

            if ($type instanceof OneOfReference || $type instanceof AnyOfReference) {
                throw new UnsupportedTypeForArrayException(
                    sprintf('oneOf/anyOf in prefixItems at index %d', $index)
                );
            }

            if ($type instanceof ScalarType) {
                $members[] = $type->name;
                continue;
            }

            if (is_string($type)) {
                $members[] = $type;
                continue;
            }

            if ($type instanceof ClassReference) {
                $classModel->imports->addImport($type->name);
                $members[] = $classModel->namespace->simplifyType($type->name);
                continue;
            }

            if ($type === Types::Object) {
                $inlineObject = $this->transformInlineObject(
                    $configuration,
                    $openApi,
                    $openApiType,
                    $parentName,
                    $propertyName . ($index + 1),
                    $itemSchema
                );
                $classModel->addInlineModel($inlineObject);
                $classModel->imports->addImport($inlineObject->namespace->resolveName($inlineObject->className));
                $members[] = $classModel->namespace->simplifyType(
                    $inlineObject->namespace->resolveName($inlineObject->className)
                );
                continue;
            }

            if ($type === Types::Enum) {
                $enumClassModel = $this->transformEnum(
                    $parentName,
                    $propertyName . ($index + 1),
                    $itemSchema,
                    $classModel->namespace
                );
                $classModel->addInlineModel($enumClassModel);
                $classModel->imports->addImport($classModel->namespace->resolveName($enumClassModel->className));
                $members[] = $classModel->namespace->simplifyType(
                    $classModel->namespace->resolveName($enumClassModel->className)
                );
                continue;
            }

            if ($type === Types::Date || $type === Types::DateTime) {
                if (! $configuration->dateTimeAsObject) {
                    $members[] = 'string';
                    continue;
                }

                $classModel->imports->addImport(DateTimeInterface::class);
                $members[] = $classModel->namespace->simplifyType(DateTimeInterface::class);
                continue;
            }

            throw new UnresolvedArrayTypeException(
                sprintf(
                    'unsupported prefixItems type "%s" at index %d',
                    $type instanceof Types ? $type->value : 'scalar',
                    $index
                ),
                sprintf('%s.%s', $parentName, $propertyName)
            );
        }

        return new ArrayType(
            'array',
            $nullable,
            sprintf('array{%s}', join(', ', array_map(
                static fn (int $index, string $member): string => sprintf('%d: %s', $index, $member),
                array_keys($members),
                $members
            )))
        );
    }

    private function resolveArrayType(
        Configuration $configuration,
        OpenApi $openApi,
        OpenApiType $openApiType,
        ClassModel $classModel,
        string $parentName,
        string $propertyName,
        bool $nullable,
        Schema $schema,
    ): ArrayType {
        $context = sprintf('%s.%s', $parentName, $propertyName);
        $itemsSchema = $schema->items;
        if ($itemsSchema === null) {
            // @phpstan-ignore-next-line openapiphp does not declare the 3.1 prefixItems keyword
            $prefixItems = $schema->prefixItems ?? null;

            if (is_array($prefixItems) && count($prefixItems) > 0) {
                /** @var array<array-key, array<string, mixed>|Schema|Reference> $prefixItems openapiphp passes the raw 3.1 keyword through */
                return $this->resolvePrefixItemsType(
                    $configuration,
                    $openApi,
                    $openApiType,
                    $classModel,
                    $parentName,
                    $propertyName,
                    $nullable,
                    $prefixItems
                );
            }

            throw new UnresolvedArrayTypeException('missing type', $context);
        }

        try {
            $arrayType = $this->typeResolver->resolve($openApi, $itemsSchema);
        } catch (InvalidArgumentException $exception) {
            throw new UnresolvedArrayTypeException('unknown type', $context);
        }

        $containsNullAsValue = $itemsSchema->nullable ?? false;

        if ($arrayType instanceof ScalarType) {
            $arrayType = $arrayType->name;
        }

        if ($arrayType instanceof OneOfReference) {
            $itemsSchema = $arrayType->schema;
            $arrayType = Types::OneOf;
        }

        if ($arrayType instanceof AnyOfReference) {
            $itemsSchema = $arrayType->schema;
            $arrayType = Types::AnyOf;
        }

        if ($arrayType instanceof InlineSchemaReference) {
            $itemsSchema = $arrayType->schema;
            $arrayType = Types::Object;
        }

        if ($arrayType === Types::Object) {
            $itemsSchema = $this->applyNamespaceToSchema($schema, $itemsSchema);

            $inlineObject = $this->transformInlineObject(
                $configuration,
                $openApi,
                $openApiType,
                $parentName,
                $propertyName,
                $itemsSchema,
            );

            $classModel->addInlineModel($inlineObject);
            $classModel->imports->addImport($inlineObject->namespace->resolveName($inlineObject->className));

            $arrayType = $inlineObject->namespace->resolveName($inlineObject->className);
        }

        if ($arrayType === Types::Enum) {
            $enumClassModel = $this->transformEnum($parentName, $propertyName, $itemsSchema, $classModel->namespace);
            $classModel->addInlineModel($enumClassModel);
            $classModel->imports->addImport($classModel->namespace->resolveName($enumClassModel->className));
            $arrayType = $classModel->namespace->resolveName($enumClassModel->className);
        }

        if (in_array($arrayType, [Types::OneOf, Types::AnyOf], true) && is_array(
            $itemsSchema->oneOf ?? $itemsSchema->anyOf
        )) {
            $oneOfArrayType = $this->transformOneOf(
                $configuration,
                $openApi,
                $openApiType,
                $classModel,
                $parentName,
                $propertyName,
                $itemsSchema->oneOf ?? $itemsSchema->anyOf,
            );

            if ($oneOfArrayType->containsType(DateTimeInterface::class)) {
                throw new UnsupportedTypeForArrayException('date or datetime in oneOf');
            }

            return new ArrayType($oneOfArrayType, $nullable, sprintf('array<%s>', $oneOfArrayType->phpDocType()));
        }

        if (in_array($arrayType, [Types::Date, Types::DateTime], true)) {
            $classModel->imports->addImport(DateTimeInterface::class);

            return new ArrayType(
                DateTimeInterface::class,
                $nullable,
                sprintf('array<%s%s>', DateTimeInterface::class, $containsNullAsValue ? '|null' : ''),
                [DateTimeInterface::class]
            );
        }

        if ($arrayType === Types::Array) {
            $innerArrayType = $this->resolveArrayType(
                $configuration,
                $openApi,
                $openApiType,
                $classModel,
                $parentName,
                $propertyName,
                $itemsSchema->nullable ?? false,
                $itemsSchema,
            );

            if ($innerArrayType->type === DateTimeInterface::class) {
                throw new UnsupportedTypeForArrayException('date', 'This is not possible in a nested array.');
            }

            return new ArrayType('array', $nullable, sprintf(
                'array<%s%s>',
                $innerArrayType->docType,
                $containsNullAsValue ? '|null' : ''
            ));
        }

        if ($arrayType instanceof Types) {
            throw new UnresolvedArrayTypeException($arrayType->value, sprintf('%s.%s', $parentName, $propertyName));
        }

        if ($arrayType instanceof ClassReference) {
            return new ArrayType($arrayType, $nullable, sprintf(
                'array<%s%s>',
                $arrayType->name,
                $containsNullAsValue ? '|null' : ''
            ), [$arrayType->name]);
        }

        return new ArrayType($arrayType, $nullable, sprintf(
            'array<%s%s>',
            $classModel->namespace->simplifyName($arrayType),
            $containsNullAsValue ? '|null' : ''
        ));
    }

    /**
     * @param array<Schema|Reference> $oneOf
     */
    private function transformOneOf(
        Configuration $configuration,
        OpenApi $openApi,
        OpenApiType $openApiType,
        ClassModel $classModel,
        string $parentName,
        string $propertyName,
        array $oneOf,
    ): OneOfType {
        $resolvedTypes = [];

        $countInlineObjects = 0;

        foreach ($oneOf as $oneOfElement) {
            if ($oneOfElement instanceof Schema) {
                $resolvedType = $this->typeResolver->resolve($openApi, $oneOfElement);

                if ($resolvedType === Types::Object) {
                    $inlineObject = $this->transformInlineObject(
                        $configuration,
                        $openApi,
                        $openApiType,
                        $parentName,
                        $propertyName . ++$countInlineObjects,
                        $oneOfElement,
                    );

                    $classModel->addInlineModel($inlineObject);
                    $classModel->imports->addImport($inlineObject->namespace->resolveName($inlineObject->className));

                    $resolvedTypes[] = $classModel->namespace->resolveName($inlineObject->className);
                    continue;
                }

                if ($resolvedType === Types::Enum) {
                    $enumClassModel = $this->transformEnum(
                        $parentName,
                        $propertyName . ++$countInlineObjects,
                        $oneOfElement,
                        $classModel->namespace
                    );
                    $classModel->addInlineModel($enumClassModel);
                    $classModel->imports->addImport($classModel->namespace->resolveName($enumClassModel->className));
                    $resolvedTypes[] = $classModel->namespace->resolveName($enumClassModel->className);
                    continue;
                }

                $resolvedTypes[] = match ($resolvedType) {
                    Types::Null => 'null',
                    Types::DateTime, Types::Date => $configuration->dateTimeAsObject ? DateTimeInterface::class : 'string',
                    Types::Array => $this->resolveArrayType(
                        $configuration,
                        $openApi,
                        $openApiType,
                        $classModel,
                        $parentName,
                        $propertyName,
                        false,
                        $oneOfElement,
                    ),
                    Types::AllOf, Types::OneOf, Types::AnyOf => throw new UnsupportedTypeForOneOfException(
                        $resolvedType->value
                    ),
                    default => $resolvedType,
                };
            }

            if ($oneOfElement instanceof Reference) {
                $reference = $this->typeResolver->resolve($openApi, $oneOfElement);

                if ($reference instanceof OneOfReference || $reference instanceof AnyOfReference) {
                    $resolvedTypes = array_merge(
                        $resolvedTypes,
                        $this->transformOneOf(
                            $configuration,
                            $openApi,
                            $openApiType,
                            $classModel,
                            $parentName,
                            $propertyName,
                            $reference->schema->oneOf ?? $reference->schema->anyOf,
                        )->types
                    );
                }

                if ($reference instanceof ScalarType) {
                    $resolvedTypes[] = $reference->name;
                }

                if ($reference instanceof ClassReference) {
                    $classModel->imports->addImport($reference->name);
                    $resolvedTypes[] = $reference->name;
                }
            }
        }

        if (in_array(DateTimeInterface::class, $resolvedTypes, true)) {
            $classModel->imports->addImport(DateTimeInterface::class);
        }

        return new OneOfType($resolvedTypes);
    }

    private function resolveDictionaryType(
        OpenApi $openApi,
        OpenApiType $openApiType,
        ClassModel $classModel,
        Schema $dictionarySchema,
        Configuration $configuration,
        string $name,
    ): string|ArrayType|OneOfType {
        $dictionaryType = $this->typeResolver->resolve($openApi, $dictionarySchema);

        $resolvedDictionaryType = match ($dictionaryType) {
            Types::Null =>
            throw new UnsupportedTypeForDictionaryException($dictionaryType->value),
            Types::Array =>
            $this->resolveArrayType(
                $configuration,
                $openApi,
                $openApiType,
                $classModel,
                $name,
                'value',
                false,
                $dictionarySchema,
            ),
            Types::AllOf => $this->transform(
                $configuration,
                $openApi,
                $openApiType,
                sprintf('%sDictionaryValue', $name),
                $dictionarySchema,
            ) ?: throw new UnsupportedTypeForDictionaryException($dictionaryType->value, 'Could not transform object'),
            Types::Date, Types::DateTime => DateTimeInterface::class,
            Types::OneOf, Types::AnyOf => $this->transformOneOf(
                $configuration,
                $openApi,
                $openApiType,
                $classModel,
                $name,
                'DictionaryValue',
                $dictionarySchema->oneOf ?? $dictionarySchema->anyOf,
            ),
            Types::Enum => $this->transformEnum($name, 'DictionaryValue', $dictionarySchema, $classModel->namespace),
            Types::Object => $this->transformInlineObject(
                $configuration,
                $openApi,
                $openApiType,
                $name,
                'DictionaryValue',
                $dictionarySchema,
            ),
            default => $dictionaryType,
        };

        if ($resolvedDictionaryType instanceof ClassModel) {
            $classModel->addInlineModel($resolvedDictionaryType);
            $classModel->imports->addImport(
                $resolvedDictionaryType->namespace->resolveName($resolvedDictionaryType->className)
            );

            $resolvedDictionaryType = $resolvedDictionaryType->namespace->resolveName(
                $resolvedDictionaryType->className
            );
        }

        return $resolvedDictionaryType;
    }

    private function resolveNamespace(
        OpenApi $openApi,
        OpenApiType $openApiType,
        Schema|Reference $schema
    ): PhpNamespace {
        if ($schema instanceof Reference) {
            $reference = $this->referenceResolver->resolve($openApi, $schema);

            return $this->resolveNamespace($openApi, $openApiType, $reference->schema);
        }

        return $this->namespaceResolver->resolveNamespace($openApiType, $schema);
    }

    private function applyNamespaceToSchema(Schema $baseSchema, Schema $schema): Schema
    {
        // @phpstan-ignore-next-line
        $xPhpNamespace = $baseSchema->{'x-php-namespace'} ?? null;

        if (is_string($xPhpNamespace)) {
            // @phpstan-ignore-next-line
            $schema->{'x-php-namespace'} = $xPhpNamespace;
        }

        return $schema;
    }
}
