<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:19:47 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Filter;

use Dmstr\Collections\Filter\FieldKind;
use Dmstr\Collections\Filter\FilterField;
use Dmstr\Collections\Filter\FilterOperator;
use Dmstr\Collections\Filter\FilterValue;
use Dmstr\Collections\Filter\InvalidListParameterException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FilterValueTest extends TestCase
{
    #[DataProvider('accepted')]
    public function testAcceptedValue(FieldKind $kind, FilterOperator $operator, string $value, string $expected): void
    {
        self::assertSame($expected, FilterValue::read(self::field($kind), $operator, $value));
    }

    /** @return iterable<string, array{FieldKind, FilterOperator, string, string}> */
    public static function accepted(): iterable
    {
        yield 'text' => [FieldKind::Text, FilterOperator::Exact, " A\n%_ ", " A\n%_ "];
        yield 'enum' => [FieldKind::Enum, FilterOperator::AnyOf, '1', '1'];
        yield 'boolean' => [FieldKind::Boolean, FilterOperator::Exact, 'false', 'false'];
        yield 'number' => [FieldKind::Number, FilterOperator::AtLeast, '-0.50E+08', '-0.50E+08'];
        yield 'largest exponent' => [FieldKind::Number, FilterOperator::Exact, '1e0400', '1e0400'];
        yield 'date' => [FieldKind::Date, FilterOperator::After, '2024-02-29', '2024-02-29'];
        yield 'day as lower bound' => [FieldKind::DateTime, FilterOperator::After, '2024-02-29', '2024-02-29T00:00:00Z'];
        yield 'day as upper bound' => [FieldKind::DateTime, FilterOperator::Before, '2024-02-29', '2024-02-29T23:59:59.999999Z'];
        yield 'time without offset' => [FieldKind::DateTime, FilterOperator::Before, '2024-02-29t10:00:00.5', '2024-02-29T10:00:00.5Z'];
        yield 'time with offset' => [FieldKind::DateTime, FilterOperator::After, '2024-02-29T10:00:00-15:59', '2024-02-29T10:00:00-15:59'];
    }

    #[DataProvider('refused')]
    public function testRefusedValue(FieldKind $kind, mixed $value): void
    {
        $this->expectException(InvalidListParameterException::class);
        $this->expectExceptionMessage('"field[after]"');

        FilterValue::read(self::field($kind), FilterOperator::After, $value);
    }

    /** @return iterable<string, array{FieldKind, mixed}> */
    public static function refused(): iterable
    {
        foreach (FieldKind::cases() as $kind) {
            yield $kind->name.': list' => [$kind, ['a']];
            yield $kind->name.': null' => [$kind, null];
            yield $kind->name.': integer' => [$kind, 1];
            yield $kind->name.': null byte' => [$kind, "1\0"];
            yield $kind->name.': no UTF-8' => [$kind, "\xff"];
            if (FieldKind::Text !== $kind) {
                yield $kind->name.': empty' => [$kind, ''];
            }
        }
        yield 'enum: looks equal to PHP' => [FieldKind::Enum, '01'];
        yield 'number: exponent' => [FieldKind::Number, '1e-401'];
        yield 'number: length' => [FieldKind::Number, '0.'.str_repeat('1', 399)];
        yield 'number: line break' => [FieldKind::Number, "1\n"];
        yield 'date: no such day' => [FieldKind::Date, '2023-02-29'];
        yield 'date-time: offset' => [FieldKind::DateTime, '2024-02-29T10:00:00+16:00'];
        yield 'date-time: length' => [FieldKind::DateTime, '2024-02-29T10:00:00.'.str_repeat('0', 44).'Z'];
    }

    private static function field(FieldKind $kind): FilterField
    {
        return new FilterField('field', $kind, true, true, FieldKind::Enum === $kind ? ['1', 'a'] : []);
    }
}
