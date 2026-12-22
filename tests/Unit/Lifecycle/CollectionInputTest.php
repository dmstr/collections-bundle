<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:19:47 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Lifecycle;

use Dmstr\Collections\Lifecycle\CollectionInput;
use Dmstr\Collections\Lifecycle\InvalidLifecycleInputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CollectionInputTest extends TestCase
{
    /** @return iterable<string, array{string, string|int|null, bool}> rule, value, accepted */
    public static function values(): iterable
    {
        yield 'slug' => ['NewSlug', 'my-shop-2', true];
        yield 'slug of one character' => ['NewSlug', 'a', true];
        yield 'slug with two hyphens inside' => ['NewSlug', 'a--b', true];
        yield 'slug, longest' => ['NewSlug', str_repeat('a', 190), true];
        yield 'slug, too long' => ['NewSlug', str_repeat('a', 191), false];
        yield 'slug, empty' => ['NewSlug', '', false];
        yield 'slug, upper case' => ['NewSlug', 'Shop', false];
        yield 'slug, umlaut' => ['NewSlug', 'küche', false];
        yield 'slug, leading hyphen' => ['NewSlug', '-shop', false];
        yield 'slug, trailing hyphen' => ['NewSlug', 'shop-', false];
        yield 'slug, trailing newline' => ['NewSlug', "shop\n", false];
        yield 'slug, slash' => ['NewSlug', 'a/b', false];
        yield 'slug, underscore' => ['NewSlug', 'a_b', false];

        yield 'name' => ['Name', 'Küche & Bad', true];
        yield 'name, longest, counted in characters' => ['Name', str_repeat('ü', 255), true];
        yield 'name, too long' => ['Name', str_repeat('ü', 256), false];
        yield 'name, empty' => ['Name', '', false];
        yield 'name, blank' => ['Name', " \t\n", false];
        yield 'name, no-break space only' => ['Name', "\u{A0}", false];
        yield 'name, null byte' => ['Name', "a\0b", false];
        yield 'name, invalid UTF-8' => ['Name', "a\xFFb", false];

        yield 'group' => ['Group', 'Shop', true];
        yield 'group, none' => ['Group', null, true];
        yield 'group, longest' => ['Group', str_repeat('x', 190), true];
        yield 'group, too long' => ['Group', str_repeat('x', 191), false];
        yield 'group, blank' => ['Group', ' ', false];

        yield 'priority, negative' => ['Priority', -2147483648, true];
        yield 'priority, largest' => ['Priority', 2147483647, true];
        yield 'priority, too large for the column' => ['Priority', 2147483648, false];
        yield 'priority, too small for the column' => ['Priority', -2147483649, false];
    }

    #[DataProvider('values')]
    public function testRules(string $rule, string|int|null $value, bool $accepted): void
    {
        $refusal = null;
        try {
            match ($rule) {
                'NewSlug' => CollectionInput::assertNewSlug((string) $value),
                'Name' => CollectionInput::assertName((string) $value),
                'Group' => CollectionInput::assertGroup(null === $value ? null : (string) $value),
                'Priority' => CollectionInput::assertPriority((int) $value),
            };
        } catch (InvalidLifecycleInputException $e) {
            $refusal = $e;
        }

        self::assertSame($accepted, null === $refusal);
        if (null !== $refusal) {
            self::assertSame('NewSlug' === $rule ? 'slug' : strtolower($rule), $refusal->getField());
            self::assertNull($refusal->getPointer());
        }
    }
}
