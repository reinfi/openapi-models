<?php

declare(strict_types=1);

namespace Reinfi\OpenApiModels\Exception;

use Exception;

class DictionarySerializeException extends Exception
{
    public function __construct(string $property = '', string $reason = '')
    {
        parent::__construct(
            sprintf(
                'Could not build serialize for dictionary property%s%s',
                $property !== '' ? sprintf(' "%s"', $property) : '',
                $reason !== '' ? sprintf(': %s', $reason) : ''
            )
        );
    }
}
