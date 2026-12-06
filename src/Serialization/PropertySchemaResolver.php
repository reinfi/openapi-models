<?php

declare(strict_types=1);

namespace Reinfi\OpenApiModels\Serialization;

use openapiphp\openapi\spec\OpenApi;
use openapiphp\openapi\spec\Reference;
use openapiphp\openapi\spec\Schema;
use Reinfi\OpenApiModels\Generator\ReferenceResolver;

readonly class PropertySchemaResolver
{
    public function __construct(
        private ReferenceResolver $referenceResolver
    ) {
    }

    public function resolve(OpenApi $openApi, Schema $schema, string $name): ?Schema
    {
        $property = $schema->properties[$name] ?? null;

        if ($property instanceof Reference) {
            $property = $this->referenceResolver->resolve($openApi, $property)
                ->schema;
        }

        if ($property !== null) {
            return $property;
        }

        if (is_array($schema->allOf) && count($schema->allOf) > 0) {
            foreach ($schema->allOf as $allOfSchemaOrReference) {
                if ($allOfSchemaOrReference instanceof Reference) {
                    $allOfSchemaOrReference = $this->referenceResolver->resolve(
                        $openApi,
                        $allOfSchemaOrReference
                    )->schema;
                }

                $property = $this->resolve($openApi, $allOfSchemaOrReference, $name);

                if ($property !== null) {
                    return $property;
                }
            }
        }

        return null;
    }
}
