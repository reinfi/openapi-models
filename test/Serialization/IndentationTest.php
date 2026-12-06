<?php

declare(strict_types=1);

namespace Reinfi\OpenApiModels\Test\Serialization;

use PHPUnit\Framework\TestCase;
use Reinfi\OpenApiModels\Serialization\Indentation;

class IndentationTest extends TestCase
{
    public function testItIndentsByOneLevelByDefault(): void
    {
        self::assertSame('    return true;', Indentation::indent('return true;'));
    }

    public function testItIndentsByGivenLevel(): void
    {
        self::assertSame('        return true;', Indentation::indent('return true;', 2));
    }
}
