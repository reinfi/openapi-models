<?php

declare(strict_types=1);

namespace Reinfi\OpenApiModels\Test\Serialization;

use DateTimeInterface;
use openapiphp\openapi\spec\OpenApi;
use openapiphp\openapi\spec\Schema;
use PHPUnit\Framework\TestCase;
use Reinfi\OpenApiModels\Configuration\Configuration;
use Reinfi\OpenApiModels\Generator\ReferenceResolver;
use Reinfi\OpenApiModels\Generator\TypeResolver;
use Reinfi\OpenApiModels\Model\ParameterSerializationType;
use Reinfi\OpenApiModels\Serialization\DateTimeFormatResolver;
use Reinfi\OpenApiModels\Serialization\DateTimeSerializationResolver;

class DateTimeSerializationResolverTest extends TestCase
{
    private Configuration $configuration;

    private DateTimeSerializationResolver $resolver;

    protected function setUp(): void
    {
        $this->configuration = new Configuration(['/spec'], '/output', 'Api', false, true, 'Y-m-d', 'Y-m-d H:i');
        $referenceResolver = new ReferenceResolver();
        $typeResolver = new TypeResolver($referenceResolver, $this->createMock(
            \Reinfi\OpenApiModels\Generator\NamespaceResolver::class
        ));
        $this->resolver = new DateTimeSerializationResolver(
            $typeResolver,
            new DateTimeFormatResolver(
                $typeResolver,
                new \Reinfi\OpenApiModels\Generator\AllOfPropertySchemaResolver($typeResolver, $referenceResolver)
            ),
            new \Reinfi\OpenApiModels\Serialization\PropertySchemaResolver($referenceResolver)
        );
    }

    public function testItBuildsSerializationForDateTimeProperty(): void
    {
        $code = $this->resolver->resolve(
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
            $this->buildParameter('createdAt', DateTimeInterface::class)
        );

        self::assertSame('\'createdAt\' => $this->createdAt->format(\'Y-m-d H:i\'),', $code);
    }

    public function testItBuildsSerializationForNullableDateTimeProperty(): void
    {
        $code = $this->resolver->resolve(
            $this->configuration,
            new OpenApi([]),
            new Schema([
                'type' => 'object',
                'properties' => [
                    'deletedAt' => [
                        'type' => 'string',
                        'format' => 'date',
                        'nullable' => true,
                    ],
                ],
            ]),
            $this->buildParameter('deletedAt', '?' . DateTimeInterface::class, true)
        );

        self::assertSame('\'deletedAt\' => $this->deletedAt?->format(\'Y-m-d\'),', $code);
    }

    public function testItBuildsSerializationForDateArrayProperty(): void
    {
        $parameter = $this->buildParameter('dates', 'array');
        $parameter->parameter->setComment('@var array<\DateTimeInterface>');

        $code = $this->resolver->resolve(
            $this->configuration,
            new OpenApi([]),
            new Schema([
                'type' => 'object',
                'properties' => [
                    'dates' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'string',
                            'format' => 'date',
                        ],
                    ],
                ],
            ]),
            $parameter
        );

        self::assertSame(
            "'dates' => array_map(static fn (DateTimeInterface \$date): string => \$date->format('Y-m-d'), \$this->dates),",
            $code
        );
    }

    public function testItBuildsSerializationForOneOfProperty(): void
    {
        $code = $this->resolver->resolve(
            $this->configuration,
            new OpenApi([]),
            new Schema([
                'type' => 'object',
                'properties' => [
                    'value' => [
                        'oneOf' => [
                            [
                                'type' => 'string',
                            ],
                            [
                                'type' => 'string',
                                'format' => 'date',
                            ],
                        ],
                    ],
                ],
            ]),
            $this->buildParameter('value', DateTimeInterface::class . '|string', true)
        );

        self::assertSame(
            "'value' => \$this->value instanceOf DateTimeInterface ? \$this->value->format('Y-m-d') : \$this->value,",
            $code
        );
    }

    public function testItThrowsExceptionIfPropertyIsNotFound(): void
    {
        self::expectException(\Reinfi\OpenApiModels\Exception\PropertyNotFoundException::class);

        $this->resolver->resolve(
            $this->configuration,
            new OpenApi([]),
            new Schema([
                'type' => 'object',
                'properties' => [],
            ]),
            $this->buildParameter('createdAt', DateTimeInterface::class)
        );
    }

    public function testItFindsPropertyInAllOfSchema(): void
    {
        $code = $this->resolver->resolve(
            $this->configuration,
            new OpenApi([]),
            new Schema([
                'allOf' => [
                    [
                        'type' => 'object',
                        'properties' => [
                            'createdAt' => [
                                'type' => 'string',
                                'format' => 'date',
                            ],
                        ],
                    ],
                ],
            ]),
            $this->buildParameter('createdAt', DateTimeInterface::class)
        );

        self::assertSame('\'createdAt\' => $this->createdAt->format(\'Y-m-d\'),', $code);
    }

    private function buildParameter(string $name, string $type, bool $nullable = false): ParameterSerializationType
    {
        $class = new \Nette\PhpGenerator\ClassType('Test');
        $constructor = $class->addMethod('__construct');

        $parameter = $constructor->addPromotedParameter($name)
            ->setType($type);
        if ($nullable) {
            $parameter->setNullable()
                ->setDefaultValue(null);
        }

        return new ParameterSerializationType(
            \Reinfi\OpenApiModels\Serialization\SerializableType::DateTime,
            $parameter,
            ! $nullable
        );
    }
}
