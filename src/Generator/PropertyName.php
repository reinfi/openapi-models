<?php

declare(strict_types=1);

namespace Reinfi\OpenApiModels\Generator;

use Nette\PhpGenerator\Helpers;

final class PropertyName
{
    public static function sanitize(string $name): string
    {
        if ($name === '' || Helpers::isIdentifier($name)) {
            return $name;
        }

        $name = join('', array_map(ucfirst(...), preg_split('/[^A-Za-z0-9]+/', $name) ?: []));

        if (! Helpers::isIdentifier($name)) {
            // e.g. a digit-leading name like "2fa"
            $name = '_' . $name;
        }

        return $name;
    }
}
