<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:06:46 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Filter;

use Dmstr\Collections\Filter\FieldKind;
use Dmstr\Collections\Filter\FilterOperator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FieldKindTest extends TestCase
{
    /** @param list<string> $parameters */
    #[DataProvider('kinds')]
    public function testParametersAndSorting(FieldKind $kind, array $parameters, bool $sortable): void
    {
        self::assertSame($parameters, array_map(
            static fn (FilterOperator $operator): string => $operator->parameterName('f'),
            $kind->operators(),
        ));
        self::assertSame($sortable, $kind->isSortable());
    }

    /** @return iterable<string, array{FieldKind, list<string>, bool}> */
    public static function kinds(): iterable
    {
        yield 'text' => [FieldKind::Text, ['f', 'f[contains]'], true];
        yield 'date' => [FieldKind::Date, ['f[after]', 'f[before]'], true];
        yield 'date-time' => [FieldKind::DateTime, ['f[after]', 'f[before]'], true];
        yield 'enum' => [FieldKind::Enum, ['f', 'f[]'], true];
        yield 'number' => [FieldKind::Number, ['f', 'f[gte]', 'f[lte]'], true];
        yield 'boolean' => [FieldKind::Boolean, ['f'], false];
    }
}
