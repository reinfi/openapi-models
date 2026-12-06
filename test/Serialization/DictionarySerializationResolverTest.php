<?php

declare(strict_types=1);

namespace Reinfi\OpenApiModels\Test\Serialization;

use Nette\PhpGenerator\ClassType;
use Nette\PhpGenerator\PhpNamespace;
use PHPUnit\Framework\TestCase;
use Reinfi\OpenApiModels\Model\ParameterSerializationType;
use Reinfi\OpenApiModels\Serialization\DictionarySerializationResolver;
use Reinfi\OpenApiModels\Serialization\SerializableType;

class DictionarySerializationResolverTest extends TestCase
{
    public function testItBuildsSerializationForScalarDictionaryValue(): void
    {
        $code = $this->resolve('string');

        self::assertStringContainsString('...array_map(', $code);
        self::assertStringContainsString(
            'fn (int|string $index): string => $this->dictionaries[$index]->value,',
            $code
        );
        self::assertStringContainsString('array_flip(', $code);
        self::assertStringContainsString('array_map(', $code);
        self::assertStringContainsString('static fn (TestDictionary $dictionary): string => $dictionary->key,', $code);
        self::assertStringContainsString('$this->dictionaries', $code);
    }

    public function testItBuildsSerializationForClassDictionaryValue(): void
    {
        $code = $this->resolve('Api\\Schema\\Test1');

        self::assertStringContainsString('fn (int|string $index): Test1 => $this->dictionaries[$index]->value,', $code);
    }

    public function testItKeepsScalarAliasesUnqualifiedInUnionValueType(): void
    {
        $code = $this->resolve('string|Api\\Schema\\Test1');

        self::assertStringContainsString(
            'fn (int|string $index): string|Test1 => $this->dictionaries[$index]->value,',
            $code
        );
        self::assertStringNotContainsString('\\string', $code);
    }

    public function testItAddsInlineArrayReturnTypeComment(): void
    {
        $code = $this->resolve('array', '@var array<Test1>');

        self::assertStringContainsString('/** @return array<Test1> */', $code);
        self::assertStringContainsString('fn (int|string $index): array => $this->dictionaries[$index]->value,', $code);
    }

    public function testItThrowsExceptionIfDictionaryClassIsMissing(): void
    {
        self::expectException(\Reinfi\OpenApiModels\Exception\DictionarySerializeException::class);
        self::expectExceptionMessage('Could not build serialize for dictionary property');

        $namespace = new PhpNamespace('Api');

        (new DictionarySerializationResolver())->resolve(
            $namespace,
            $this->buildParameter('Api\\MissingDictionary')
        );
    }

    private function buildParameter(string $dictionaryClass): ParameterSerializationType
    {
        $class = new ClassType('Test');
        $class->addProperty('dictionaries')
            ->setType('array')
            ->setPrivate();
        $constructor = $class->addMethod('__construct')
            ->setVariadic();
        $constructor->addParameter('dictionaries')
            ->setType($dictionaryClass);

        return new ParameterSerializationType(
            SerializableType::Dictionary,
            $constructor->getParameter('dictionaries'),
            true
        );
    }

    private function resolve(string $valueType, ?string $comment = null): string
    {
        $namespace = new PhpNamespace('Api');
        $dictionaryClass = $namespace->addClass('TestDictionary');
        $dictionaryConstructor = $dictionaryClass->addMethod('__construct');
        $dictionaryConstructor->addPromotedParameter('key')
            ->setType('string');
        $valueParameter = $dictionaryConstructor->addPromotedParameter('value')
            ->setType($valueType);

        if ($comment !== null) {
            $valueParameter->setComment($comment);
        }

        if (str_contains($valueType, '\\')) {
            $namespace->addUse('Api\\Schema\\Test1');
        }

        return join('', (new DictionarySerializationResolver())->resolve(
            $namespace,
            $this->buildParameter('Api\\TestDictionary')
        ));
    }
}
