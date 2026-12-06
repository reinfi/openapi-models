<?php

declare(strict_types=1);

namespace Reinfi\OpenApiModels\Test\Serialization;

use DateTimeInterface;
use Nette\PhpGenerator\ClassType;
use PHPUnit\Framework\TestCase;
use Reinfi\OpenApiModels\Serialization\ParameterSerializationTypeResolver;
use Reinfi\OpenApiModels\Serialization\SerializableType;

class ParameterSerializationTypeResolverTest extends TestCase
{
    private ParameterSerializationTypeResolver $resolver;

    protected function setUp(): void
    {
        $this->resolver = new ParameterSerializationTypeResolver();
    }

    public function testItResolvesPromotedParameterAsNoneAndRequired(): void
    {
        $classType = new ClassType('Test');
        $constructor = $classType->addMethod('__construct');

        $constructor->addPromotedParameter('id')
            ->setType('string');

        $parameters = array_values($this->resolver->resolve($classType, $constructor));

        self::assertCount(1, $parameters);
        self::assertSame(SerializableType::None, $parameters[0]->type);
        self::assertTrue($parameters[0]->required);
    }

    public function testItResolvesOptionalParameterAsNotRequired(): void
    {
        $classType = new ClassType('Test');
        $constructor = $classType->addMethod('__construct');

        $constructor->addPromotedParameter('name')
            ->setType('string')
            ->setDefaultValue(null);

        $parameters = array_values($this->resolver->resolve($classType, $constructor));

        self::assertFalse($parameters[0]->required);
    }

    public function testItResolvesDateTimeParameterByType(): void
    {
        $classType = new ClassType('Test');
        $constructor = $classType->addMethod('__construct');

        $constructor->addPromotedParameter('createdAt')
            ->setType(DateTimeInterface::class);

        $parameters = array_values($this->resolver->resolve($classType, $constructor));

        self::assertSame(SerializableType::DateTime, $parameters[0]->type);
    }

    public function testItResolvesDateTimeParameterByNullableType(): void
    {
        $classType = new ClassType('Test');
        $constructor = $classType->addMethod('__construct');

        $constructor->addPromotedParameter('createdAt')
            ->setType('?' . DateTimeInterface::class);

        $parameters = array_values($this->resolver->resolve($classType, $constructor));

        self::assertSame(SerializableType::DateTime, $parameters[0]->type);
    }

    public function testItResolvesDateTimeParameterByArrayComment(): void
    {
        $classType = new ClassType('Test');
        $constructor = $classType->addMethod('__construct');

        $constructor->addPromotedParameter('createdAt')
            ->setType('array')
            ->setComment(sprintf('@var %s[]', DateTimeInterface::class));

        $parameters = array_values($this->resolver->resolve($classType, $constructor));

        self::assertSame(SerializableType::DateTime, $parameters[0]->type);
    }

    public function testItResolvesDictionaryParameter(): void
    {
        $classType = new ClassType('Test');
        $classType->addProperty('dictionaries')
            ->setType('array')
            ->setPrivate();
        $constructor = $classType->addMethod('__construct')
            ->setVariadic();

        $constructor->addParameter('dictionaries')
            ->setType('TestDictionary');

        $parameters = array_values($this->resolver->resolve($classType, $constructor));

        self::assertSame(SerializableType::Dictionary, $parameters[0]->type);
    }
}
