<?php

declare(strict_types=1);

namespace Reinfi\OpenApiModels\Test\Serialization;

use DateTimeInterface;
use Nette\PhpGenerator\ClassType;
use Nette\PhpGenerator\Method;
use Nette\PhpGenerator\PhpNamespace;
use openapiphp\openapi\spec\OpenApi;
use openapiphp\openapi\spec\Schema;
use PHPUnit\Framework\TestCase;
use Reinfi\OpenApiModels\Configuration\Configuration;
use Reinfi\OpenApiModels\Generator\ReferenceResolver;
use Reinfi\OpenApiModels\Serialization\SerializableResolver;

class SerializableResolverTest extends TestCase
{
    private Configuration $configuration;

    protected function setUp(): void
    {
        $this->configuration = new Configuration(['/spec'], '/output', 'Api', false, true, 'Y-m-d', 'Y-m-d H:i');
    }

    public function testItAddsNoJsonSerializeForRequiredScalarProperties(): void
    {
        [$namespace, $class, $constructor] = $this->buildClass(
            static fn (Method $constructor) => $constructor->addPromotedParameter('id')
                ->setType('string')
        );

        $this->buildResolver()
            ->resolve(
                $this->configuration,
                new OpenApi([]),
                new Schema([
                    'type' => 'object',
                    'properties' => [
                        'id' => [
                            'type' => 'string',
                        ],
                    ],
                ]),
                $namespace,
                $class,
                $constructor
            );

        self::assertFalse($class->hasMethod('jsonSerialize'));
    }

    public function testItAddsJsonSerializeForOptionalProperties(): void
    {
        [$namespace, $class, $constructor] = $this->buildClass(
            static fn (Method $constructor) => $constructor->addPromotedParameter('name')
                ->setType('?string')
                ->setDefaultValue(null)
        );

        $this->buildResolver()
            ->resolve(
                $this->configuration,
                new OpenApi([]),
                new Schema([
                    'type' => 'object',
                    'properties' => [
                        'name' => [
                            'type' => 'string',
                        ],
                    ],
                ]),
                $namespace,
                $class,
                $constructor
            );

        $method = $class->getMethod('jsonSerialize');
        self::assertNotNull($method);
        self::assertStringContainsString('return array_filter(', $method->getBody());
        self::assertStringContainsString("'name' => \$this->name,", $method->getBody());
    }

    public function testItSerializesDateTimePropertiesWithFormat(): void
    {
        [$namespace, $class, $constructor] = $this->buildClass(
            static function (Method $constructor): void {
                $constructor->addPromotedParameter('createdAt')
                    ->setType(DateTimeInterface::class);
            }
        );

        $this->buildResolver()
            ->resolve(
                $this->configuration,
                new OpenApi([]),
                new Schema([
                    'type' => 'object',
                    'properties' => [
                        'createdAt' => [
                            'type' => 'string',
                            'format' => 'date-time',
                        ],
                    ],
                ]),
                $namespace,
                $class,
                $constructor
            );

        $method = $class->getMethod('jsonSerialize');
        self::assertNotNull($method);
        self::assertStringContainsString(
            "'createdAt' => \$this->createdAt->format('Y-m-d H:i'),",
            $method->getBody()
        );
    }

    public function testItFiltersOnlyNullOfOptionalProperties(): void
    {
        [$namespace, $class, $constructor] = $this->buildClass(
            static function (Method $constructor): void {
                $constructor->addPromotedParameter('name')
                    ->setType('?string')
                    ->setDefaultValue(null);
            }
        );

        $this->buildResolver()
            ->resolve(
                $this->configuration,
                new OpenApi([]),
                new Schema([
                    'type' => 'object',
                    'properties' => [
                        'name' => [
                            'type' => 'string',
                        ],
                    ],
                ]),
                $namespace,
                $class,
                $constructor
            );

        $method = $class->getMethod('jsonSerialize');
        self::assertNotNull($method);
        self::assertStringContainsString('return array_filter(', $method->getBody());
        self::assertStringContainsString("'name' => \$this->name,", $method->getBody());
        self::assertStringContainsString('static fn (mixed $value): bool => $value !== null', $method->getBody());
    }

    public function testItListsMultipleOptionalPropertiesInFilter(): void
    {
        [$namespace, $class, $constructor] = $this->buildClass(
            static function (Method $constructor): void {
                $constructor->addPromotedParameter('id')
                    ->setType('string');
                $constructor->addPromotedParameter('a')
                    ->setType('?string')
                    ->setDefaultValue(null);
                $constructor->addPromotedParameter('b')
                    ->setType('?string')
                    ->setDefaultValue(null);
            }
        );

        $this->buildResolver()
            ->resolve(
                $this->configuration,
                new OpenApi([]),
                new Schema([
                    'type' => 'object',
                    'properties' => [
                        'id' => [
                            'type' => 'string',
                        ],
                        'a' => [
                            'type' => 'string',
                        ],
                        'b' => [
                            'type' => 'string',
                        ],
                    ],
                ]),
                $namespace,
                $class,
                $constructor
            );

        $method = $class->getMethod('jsonSerialize');
        self::assertNotNull($method);
        self::assertStringContainsString('in_array($key, [', $method->getBody());
        self::assertStringContainsString("'a',", $method->getBody());
        self::assertStringContainsString("'b',", $method->getBody());
        self::assertStringContainsString('ARRAY_FILTER_USE_BOTH', $method->getBody());
    }

    public function testItSerializesSingleOptionalPropertyWithKeyCheck(): void
    {
        [$namespace, $class, $constructor] = $this->buildClass(
            static function (Method $constructor): void {
                $constructor->addPromotedParameter('id')
                    ->setType('string');
                $constructor->addPromotedParameter('name')
                    ->setType('?string')
                    ->setDefaultValue(null);
            }
        );

        $this->buildResolver()
            ->resolve(
                $this->configuration,
                new OpenApi([]),
                new Schema([
                    'type' => 'object',
                    'properties' => [
                        'id' => [
                            'type' => 'string',
                        ],
                        'name' => [
                            'type' => 'string',
                        ],
                    ],
                ]),
                $namespace,
                $class,
                $constructor
            );

        $method = $class->getMethod('jsonSerialize');
        self::assertNotNull($method);
        self::assertStringContainsString("\$key === 'name' && \$value === null", $method->getBody());
        self::assertStringContainsString("'id' => \$this->id,", $method->getBody());
    }

    private function buildResolver(): SerializableResolver
    {
        $referenceResolver = new ReferenceResolver();
        $typeResolver = new \Reinfi\OpenApiModels\Generator\TypeResolver(
            $referenceResolver,
            $this->createMock(\Reinfi\OpenApiModels\Generator\NamespaceResolver::class)
        );
        $allOfPropertySchemaResolver = new \Reinfi\OpenApiModels\Generator\AllOfPropertySchemaResolver(
            $typeResolver,
            $referenceResolver
        );

        return new SerializableResolver(
            new \Reinfi\OpenApiModels\Serialization\ParameterSerializationTypeResolver(),
            new \Reinfi\OpenApiModels\Serialization\ArrayObjectSerialization(
                new \Reinfi\OpenApiModels\Serialization\DateTimeFormatResolver(
                    $typeResolver,
                    $allOfPropertySchemaResolver
                )
            ),
            new \Reinfi\OpenApiModels\Serialization\DateTimeSerializationResolver(
                $typeResolver,
                new \Reinfi\OpenApiModels\Serialization\DateTimeFormatResolver(
                    $typeResolver,
                    $allOfPropertySchemaResolver
                ),
                new \Reinfi\OpenApiModels\Serialization\PropertySchemaResolver($referenceResolver)
            ),
            new \Reinfi\OpenApiModels\Serialization\DictionarySerializationResolver(),
            new \Reinfi\OpenApiModels\Serialization\PropertySchemaResolver($referenceResolver),
        );
    }

    /**
     * @return array{0: PhpNamespace, 1: ClassType, 2: Method}
     */
    private function buildClass(callable $configure): array
    {
        $namespace = new PhpNamespace('Api');
        $class = $namespace->addClass('Test');
        $constructor = $class->addMethod('__construct');

        $configure($constructor);

        return [$namespace, $class, $constructor];
    }
}
