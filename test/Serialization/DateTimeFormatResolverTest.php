<?php

declare(strict_types=1);

namespace Reinfi\OpenApiModels\Test\Serialization;

use openapiphp\openapi\spec\OpenApi;
use openapiphp\openapi\spec\Schema;
use PHPUnit\Framework\TestCase;
use Reinfi\OpenApiModels\Configuration\Configuration;
use Reinfi\OpenApiModels\Generator\AllOfPropertySchemaResolver;
use Reinfi\OpenApiModels\Generator\TypeResolver;
use Reinfi\OpenApiModels\Generator\Types;
use Reinfi\OpenApiModels\Serialization\DateTimeFormatResolver;

class DateTimeFormatResolverTest extends TestCase
{
    private Configuration $configuration;

    private DateTimeFormatResolver $resolver;

    private AllOfPropertySchemaResolver $allOfPropertySchemaResolver;

    protected function setUp(): void
    {
        $this->configuration = new Configuration(['/spec'], '/output', 'Api', false, true, 'Y-m-d', 'Y-m-d H:i');
        $this->allOfPropertySchemaResolver = new AllOfPropertySchemaResolver(
            new TypeResolver(
                $this->createMock(\Reinfi\OpenApiModels\Generator\ReferenceResolver::class),
                $this->createMock(\Reinfi\OpenApiModels\Generator\NamespaceResolver::class)
            ),
            $this->createMock(\Reinfi\OpenApiModels\Generator\ReferenceResolver::class)
        );
        $this->resolver = new DateTimeFormatResolver(
            new TypeResolver(
                $this->createMock(\Reinfi\OpenApiModels\Generator\ReferenceResolver::class),
                $this->createMock(\Reinfi\OpenApiModels\Generator\NamespaceResolver::class)
            ),
            $this->allOfPropertySchemaResolver
        );
    }

    public function testItResolvesDateFormat(): void
    {
        $format = $this->resolver->resolveFormat(
            $this->configuration,
            new OpenApi([]),
            new Schema([
                'type' => 'string',
                'format' => 'date',
            ]),
            Types::Date,
            'date'
        );

        self::assertSame('Y-m-d', $format);
    }

    public function testItResolvesDateTimeFormat(): void
    {
        $format = $this->resolver->resolveFormat(
            $this->configuration,
            new OpenApi([]),
            new Schema([
                'type' => 'string',
                'format' => 'date-time',
            ]),
            Types::DateTime,
            'dateTime'
        );

        self::assertSame('Y-m-d H:i', $format);
    }

    public function testItResolvesFormatFromOneOfMembers(): void
    {
        $schema = new Schema([
            'oneOf' => [
                [
                    'type' => 'string',
                ],
                [
                    'type' => 'string',
                    'format' => 'date-time',
                ],
            ],
        ]);

        $format = $this->resolver->resolveFormat(
            $this->configuration,
            new OpenApi([]),
            $schema,
            Types::OneOf,
            'value'
        );

        self::assertSame('Y-m-d H:i', $format);
    }

    public function testItResolvesFormatFromArrayItems(): void
    {
        $schema = new Schema([
            'type' => 'array',
            'items' => [
                'type' => 'string',
                'format' => 'date',
            ],
        ]);

        $format = $this->resolver->resolveFormat(
            $this->configuration,
            new OpenApi([]),
            $schema,
            Types::Array,
            'dates'
        );

        self::assertSame('Y-m-d', $format);
    }

    public function testItThrowsExceptionIfFormatIsNotResolvable(): void
    {
        self::expectException(\Reinfi\OpenApiModels\Exception\InvalidDateFormatException::class);

        $this->resolver->resolveFormat(
            $this->configuration,
            new OpenApi([]),
            new Schema([
                'type' => 'string',
            ]),
            'string',
            'value'
        );
    }
}
