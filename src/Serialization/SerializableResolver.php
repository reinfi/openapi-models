<?php

declare(strict_types=1);

namespace Reinfi\OpenApiModels\Serialization;

use IteratorAggregate;
use JsonSerializable;
use Nette\PhpGenerator\ClassType;
use Nette\PhpGenerator\Method;
use Nette\PhpGenerator\PhpNamespace;
use openapiphp\openapi\spec\OpenApi;
use openapiphp\openapi\spec\Reference;
use openapiphp\openapi\spec\Schema;
use Reinfi\OpenApiModels\Configuration\Configuration;
use Reinfi\OpenApiModels\Generator\ReferenceResolver;
use Reinfi\OpenApiModels\Model\ParameterSerializationType;

readonly class SerializableResolver
{
    public function __construct(
        private ParameterSerializationTypeResolver $parameterSerializationTypeResolver,
        private ArrayObjectSerialization $arrayObjectSerialization,
        private DateTimeSerializationResolver $dateTimeSerializationResolver,
        private DictionarySerializationResolver $dictionarySerializationResolver,
        private ReferenceResolver $referenceResolver,
    ) {
    }

    public function resolve(
        Configuration $configuration,
        OpenApi $openApi,
        Schema $schema,
        PhpNamespace $namespace,
        ClassType $class,
        Method $constructor
    ): void {
        $isArrayObject = in_array(IteratorAggregate::class, $class->getImplements(), true);

        if ($isArrayObject) {
            $this->arrayObjectSerialization->apply($configuration, $namespace, $class, $openApi, $schema);
            return;
        }

        $parameters = $this->parameterSerializationTypeResolver->resolve($class, $constructor);

        // writeOnly properties are request-only and must not appear in serialized responses
        $parameters = array_values(array_filter(
            $parameters,
            fn (ParameterSerializationType $parameterSerializationType): bool => ! $this->isWriteOnly(
                $openApi,
                $schema,
                $parameterSerializationType->parameter->getName()
            )
        ));

        $allParameters = $this->parameterSerializationTypeResolver->resolve($class, $constructor);
        $hasWriteOnlyParameter = count($allParameters) > count($parameters);

        $notRequiredParameters = array_filter(
            $parameters,
            static fn (ParameterSerializationType $parameterSerializationType): bool => ! $parameterSerializationType->required
        );
        $dateTimeParameters = array_filter(
            $parameters,
            static fn (ParameterSerializationType $parameterSerializationType): bool => $parameterSerializationType->type === SerializableType::DateTime
        );

        $hasNotRequiredParameter = count($notRequiredParameters) > 0;
        $hasDateTimeParameter = count($dateTimeParameters) > 0;
        $isDictionary = ($schema->additionalProperties instanceof Reference || $schema->additionalProperties instanceof Schema);
        if (! $hasDateTimeParameter && ! $hasNotRequiredParameter && ! $isDictionary && ! $hasWriteOnlyParameter) {
            return;
        }

        $namespace->addUse(JsonSerializable::class);
        $class->setImplements([...$class->getImplements(), JsonSerializable::class]);

        $method = $class->addMethod('jsonSerialize')
            ->addComment('@return array<string, mixed>')
            ->setReturnType('array');

        /** @var string[] $parameterSerializeCodeParts */
        $parameterSerializeCodeParts = [];

        foreach ($parameters as $parameter) {
            if ($parameter->type === SerializableType::Dictionary) {
                array_push(
                    $parameterSerializeCodeParts,
                    ...$this->dictionarySerializationResolver->resolve($namespace, $parameter)
                );
                continue;
            }

            $parameterSerializeCodeParts[] = match ($parameter->type) {
                SerializableType::None => sprintf(
                    '\'%1$s\' => $this->%2$s,',
                    $parameter->originalPropertyName(),
                    $parameter->parameter->getName()
                ),
                SerializableType::DateTime => $this->dateTimeSerializationResolver->resolve(
                    $configuration,
                    $openApi,
                    $schema,
                    $parameter
                ),
            };
        }

        if (! $hasNotRequiredParameter) {
            $method->addBody('return [');
            array_map(fn (string $code) => $method->addBody(Indentation::indent($code)), $parameterSerializeCodeParts);
            $method->addBody('];');
            return;
        }

        $method->addBody('return array_filter(');
        $method->addBody(Indentation::indent('['));

        array_map(fn (string $code) => $method->addBody(Indentation::indent($code, 2)), $parameterSerializeCodeParts);

        $notRequiredParameterNames = array_map(
            static fn (ParameterSerializationType $serializationType): string => $serializationType->originalPropertyName(),
            $notRequiredParameters
        );

        $method->addBody(Indentation::indent('],'));

        if (count($notRequiredParameterNames) === count($parameters)) {
            $method->addBody(Indentation::indent('static fn (mixed $value): bool => $value !== null'));
        } elseif (count($notRequiredParameterNames) === 1) {
            $method->addBody(Indentation::indent(
                sprintf(
                    'static fn (mixed $value, string $key): bool => !($key === \'%1$s\' && $value === null),',
                    reset($notRequiredParameterNames)
                )
            ));
            $method->addBody(Indentation::indent('ARRAY_FILTER_USE_BOTH'));
        } else {
            $method->addBody(Indentation::indent('static fn (mixed $value, string $key): bool => !(in_array($key, ['));

            array_map(
                fn (string $name) => $method->addBody(Indentation::indent(sprintf('\'%1$s\',', $name), 2)),
                $notRequiredParameterNames
            );

            $method->addBody(Indentation::indent('], true) && $value === null),'));
            $method->addBody(Indentation::indent('ARRAY_FILTER_USE_BOTH'));
        }

        $method->addBody(');');
    }

    private function isWriteOnly(OpenApi $openApi, Schema $schema, string $name): bool
    {
        $property = $this->dateTimeSerializationResolver->findPropertySchema($openApi, $schema, $name);

        if ($property instanceof Reference) {
            $property = $this->referenceResolver->resolve($openApi, $property)
                ->schema;
        }

        return $property instanceof Schema && $property->writeOnly === true;
    }
}
