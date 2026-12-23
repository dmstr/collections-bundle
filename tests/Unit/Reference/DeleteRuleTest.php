<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:03:34 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Reference;

use Dmstr\Collections\Reference\DeleteRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeleteRuleTest extends TestCase
{
    /** @return iterable<string, array{mixed, DeleteRule}> */
    public static function values(): iterable
    {
        yield 'restrict' => ['restrict', DeleteRule::Restrict];
        yield 'nullify' => ['nullify', DeleteRule::Nullify];
        yield 'cascade' => ['cascade', DeleteRule::Cascade];
        yield 'missing' => [null, DeleteRule::Restrict];
        yield 'unknown' => ['delete', DeleteRule::Restrict];
        yield 'another case' => ['Cascade', DeleteRule::Restrict];
        yield 'empty' => ['', DeleteRule::Restrict];
        yield 'number' => [1, DeleteRule::Restrict];
        yield 'boolean' => [true, DeleteRule::Restrict];
        yield 'list' => [['cascade'], DeleteRule::Restrict];
        yield 'object' => [(object) ['cascade' => true], DeleteRule::Restrict];
    }

    #[DataProvider('values')]
    public function testValueOfTheKeyword(mixed $value, DeleteRule $rule): void
    {
        self::assertSame($rule, DeleteRule::fromKeyword($value));
    }
}
