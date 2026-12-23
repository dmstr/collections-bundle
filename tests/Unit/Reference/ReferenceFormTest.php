<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:22:13 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Reference;

use Dmstr\Collections\Reference\ReferenceForm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReferenceFormTest extends TestCase
{
    #[DataProvider('values')]
    public function testForm(mixed $value, bool $matches, bool $tooLong): void
    {
        self::assertSame($matches, ReferenceForm::matches($value));
        self::assertSame($tooLong, ReferenceForm::isTooLong($value));
    }

    /** @return iterable<string, array{mixed, bool, bool}> */
    public static function values(): iterable
    {
        yield 'path' => ['/api/widgets/1', true, false];
        yield 'slash only' => ['/', true, false];
        yield 'later double slash' => ['/api//widgets', true, false];
        yield 'network path' => ['//example.com/api/widgets/1', false, false];
        yield 'absolute URL' => ['https://example.com/api/widgets/1', false, false];
        yield 'relative path' => ['api/widgets/1', false, false];
        yield 'leading space' => [' /api/widgets/1', false, false];
        yield 'empty' => ['', false, false];
        yield 'null' => [null, false, false];
        yield 'number' => [5, false, false];
        yield 'array' => [['/api/widgets/1'], false, false];
        yield 'object' => [new \stdClass(), false, false];

        yield '1024 bytes' => ['/'.str_repeat('x', 1023), true, false];
        yield '1025 bytes' => ['/'.str_repeat('x', 1024), false, true];
        yield '1024 bytes, no path' => [str_repeat('x', 1024), false, false];
        yield '1025 bytes, no path' => [str_repeat('x', 1025), false, true];
        yield '1025 bytes in fewer characters' => ['/'.str_repeat('é', 512), false, true];
    }
}
