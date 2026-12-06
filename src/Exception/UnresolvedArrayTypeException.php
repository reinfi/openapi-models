<?php

declare(strict_types=1);

namespace Reinfi\OpenApiModels\Exception;

use Exception;

class UnresolvedArrayTypeException extends Exception
{
    public function __construct(string $type, string $context = '')
    {
        parent::__construct(
            sprintf(
                'Could not resolve array type%s, got type "%s"',
                $context !== '' ? sprintf(' of property "%s"', $context) : '',
                $type
            )
        );
    }
}
