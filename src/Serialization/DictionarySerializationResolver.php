<?php

declare(strict_types=1);

namespace Reinfi\OpenApiModels\Serialization;

use Nette\PhpGenerator\PhpNamespace;
use Reinfi\OpenApiModels\Exception\DictionarySerializeException;
use Reinfi\OpenApiModels\Model\ParameterSerializationType;

class DictionarySerializationResolver
{
    /**
     * @return string[]
     */
    public function resolve(PhpNamespace $namespace, ParameterSerializationType $parameter): array
    {
        $dictionaryProperty = $parameter->parameter->getName();
        $dictionaryType = $parameter->parameter->getType();

        if (! is_string($dictionaryType)) {
            throw new DictionarySerializeException($dictionaryProperty, 'the dictionary type is not a string');
        }

        $dictionaryClass = $namespace->getClasses()[$namespace->simplifyName($dictionaryType)] ?? null;

        if ($dictionaryClass === null) {
            throw new DictionarySerializeException($dictionaryProperty, 'the dictionary class could not be found');
        }

        $dictionaryClassConstructor = $dictionaryClass->getMethod('__construct');
        $valueParameter = $dictionaryClassConstructor->getParameter('value');
        $valueType = $valueParameter
            ->getType();

        if (! is_string($valueType)) {
            throw new DictionarySerializeException($dictionaryProperty, 'the dictionary value type is not a string');
        }

        $inlineArrayReturnType = null;

        if ($valueType === 'array' && $valueParameter->getComment() !== null) {
            if (preg_match('/^@var array<(?<type>.*)>/', $valueParameter->getComment(), $matches) === 1) {
                $inlineArrayReturnType = Indentation::indent(sprintf('/** @return array<%s> */', $matches['type']));
            }
        }

        // scalar type aliases (string, int, ...) must stay unqualified in return types,
        // only class names may be simplified
        $fnValueType = join('|', array_map(
            static fn (string $typePart): string => str_contains($typePart, '\\') ? $namespace->simplifyName(
                $typePart
            ) : $typePart,
            explode('|', $valueType),
        ));

        return array_filter([
            '...array_map(',
            $inlineArrayReturnType,
            Indentation::indent(
                sprintf('fn (int|string $index): %s => $this->%s[$index]->value,', $fnValueType, $dictionaryProperty)
            ),
            Indentation::indent('array_flip('),
            Indentation::indent('array_map(', 2),
            Indentation::indent(
                sprintf(
                    'static fn (%s $dictionary): string => $dictionary->key,',
                    $namespace->simplifyName($dictionaryType)
                ),
                3
            ),
            Indentation::indent(sprintf('$this->%s', $dictionaryProperty), 3),
            Indentation::indent(')', 2),
            Indentation::indent(')'),
            ')',
        ], static fn (?string $code): bool => $code !== null);
    }
}
