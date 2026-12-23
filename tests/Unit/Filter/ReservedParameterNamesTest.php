<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:06:46 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Filter;

use ApiPlatform\State\Pagination\Pagination;
use Dmstr\Collections\Filter\ReservedParameterNames;
use PHPUnit\Framework\TestCase;

final class ReservedParameterNamesTest extends TestCase
{
    public function testDefaultNames(): void
    {
        $names = new ReservedParameterNames(new Pagination());

        self::assertSame(['page', 'itemsPerPage', 'pagination', 'partial'], $names->pagination());
        foreach (['page', 'itemsPerPage', 'pagination', 'partial', 'order', 'refersTo'] as $name) {
            self::assertTrue($names->contains($name), $name);
        }
        foreach (['Page', 'refersto', 'title', '0', ''] as $name) {
            self::assertFalse($names->contains($name), $name);
        }
    }

    public function testNamesOfTheHostCountWhileTheirOptionIsOff(): void
    {
        $names = new ReservedParameterNames(new Pagination([
            'enabled' => false,
            'client_enabled' => false,
            'client_items_per_page' => false,
            'client_partial' => false,
            'page_parameter_name' => '1',
            'items_per_page_parameter_name' => 'size',
            'enabled_parameter_name' => 'paged',
            'partial_parameter_name' => 'part',
        ]));

        self::assertSame(['1', 'size', 'paged', 'part'], $names->pagination());
        self::assertTrue($names->contains('1'));
        self::assertTrue($names->contains('order'));
        self::assertFalse($names->contains('page'));
    }
}
