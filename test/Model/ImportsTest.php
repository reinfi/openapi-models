<?php

declare(strict_types=1);

namespace Reinfi\OpenApiModels\Test\Model;

use Nette\PhpGenerator\PhpNamespace;
use PHPUnit\Framework\TestCase;
use Reinfi\OpenApiModels\Model\Imports;

class ImportsTest extends TestCase
{
    public function testItAddsUniqueImports(): void
    {
        $namespace = new PhpNamespace('Test');
        $imports = new Imports($namespace);

        $imports->addImport('Foo\\Bar', 'Foo\\Baz');
        $imports->addImport('Foo\\Bar', 'Foo\\Baz', 'Foo\\Bat');

        self::assertSame(['Foo\\Bar', 'Foo\\Baz', 'Foo\\Bat'], $imports->getImports());
    }
}
