<?php

declare(strict_types=1);

namespace Reinfi\OpenApiModels\Serialization;

final class Indentation
{
    public static function indent(string $code, int $levels = 1): string
    {
        return sprintf('%s%s', join('', array_fill(0, $levels, '    ')), $code);
    }
}
