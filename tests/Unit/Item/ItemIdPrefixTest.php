<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:31:46 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Item;

use Dmstr\Collections\Item\ItemIdPrefix;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/** Which texts are an id or its beginning, and the range of ids they stand for. */
final class ItemIdPrefixTest extends TestCase
{
    private const string ID = '019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b5';
    private const string DIGITS = '019b4a7c3f2e7d158a6bc0d1e2f3a4b5';

    /** @return iterable<string, array{string, string, string}> text, first and last id */
    public static function ids(): iterable
    {
        $eight = ['019b4a7c-0000-0000-0000-000000000000', '019b4a7c-ffff-ffff-ffff-ffffffffffff'];
        yield '8 digits' => [substr(self::ID, 0, 8), ...$eight];
        yield '8 digits and the hyphen' => [substr(self::ID, 0, 9), ...$eight];
        yield '8 digits, uppercase' => ['019B4A7C', ...$eight];
        yield '12 digits' => [substr(self::DIGITS, 0, 12), '019b4a7c-3f2e-0000-0000-000000000000', '019b4a7c-3f2e-ffff-ffff-ffffffffffff'];
        yield '12 characters with hyphen' => [substr(self::ID, 0, 12), '019b4a7c-3f20-0000-0000-000000000000', '019b4a7c-3f2f-ffff-ffff-ffffffffffff'];
        yield '16 digits' => [substr(self::DIGITS, 0, 16), '019b4a7c-3f2e-7d15-0000-000000000000', '019b4a7c-3f2e-7d15-ffff-ffffffffffff'];
        yield '22 digits' => [substr(self::DIGITS, 0, 22), '019b4a7c-3f2e-7d15-8a6b-c00000000000', '019b4a7c-3f2e-7d15-8a6b-c0ffffffffff'];
        yield '24 characters, all hyphens' => [substr(self::ID, 0, 24), '019b4a7c-3f2e-7d15-8a6b-000000000000', '019b4a7c-3f2e-7d15-8a6b-ffffffffffff'];
        yield '26 digits' => [substr(self::DIGITS, 0, 26), '019b4a7c-3f2e-7d15-8a6b-c0d1e2000000', '019b4a7c-3f2e-7d15-8a6b-c0d1e2ffffff'];
        yield '31 digits' => [substr(self::DIGITS, 0, 31), '019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b0', '019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4bf'];
        yield '32 digits' => [self::DIGITS, self::ID, self::ID];
        yield '35 characters' => [substr(self::ID, 0, 35), '019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b0', '019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4bf'];
        yield 'complete' => [self::ID, self::ID, self::ID];
        yield 'complete, uppercase' => [strtoupper(self::ID), self::ID, self::ID];
        yield 'the first of all ids' => ['00000000', '00000000-0000-0000-0000-000000000000', '00000000-ffff-ffff-ffff-ffffffffffff'];
        yield 'the last of all ids' => ['FFFFFFFF', 'ffffffff-0000-0000-0000-000000000000', 'ffffffff-ffff-ffff-ffff-ffffffffffff'];
    }

    #[DataProvider('ids')]
    public function testId(string $text, string $lower, string $upper): void
    {
        $prefix = ItemIdPrefix::tryParse($text);

        self::assertNotNull($prefix);
        self::assertSame([$lower, $upper], [$prefix->lower->toRfc4122(), $prefix->upper->toRfc4122()]);
    }

    /** @return iterable<string, array{string}> */
    public static function otherTexts(): iterable
    {
        yield 'empty' => [''];
        yield '7 digits' => [substr(self::ID, 0, 7)];
        yield '7 digits and a hyphen' => ['019b4a7-'];
        yield '33 digits' => [self::DIGITS.'0'];
        yield 'complete and a hyphen' => [self::ID.'-'];
        yield 'complete and a digit' => [self::ID.'0'];
        yield 'only hyphens' => ['--------'];
        yield 'leading hyphen' => ['-019b4a7c'];
        yield 'hyphen too early' => ['019b4a7-c3f2e'];
        yield 'hyphen too late' => ['019b4a7c3-f2e'];
        yield 'two hyphens' => ['019b4a7c--3f2e'];
        yield 'second hyphen missing' => ['019b4a7c-3f2e7d15'];
        yield 'first hyphen missing' => ['019b4a7c3f2e-7d15'];
        yield 'one hyphen misplaced in a complete id' => ['019b4a7c-3f2e-7d158-a6b-c0d1e2f3a4b5'];
        yield 'Base58' => [Uuid::fromString(self::ID)->toBase58()];
        yield 'Base32' => [Uuid::fromString(self::ID)->toBase32()];
        yield 'binary' => [Uuid::fromString(self::ID)->toBinary()];
        yield 'NUL' => ["019b4a7c\0"];
        yield 'line break' => ["019b4a7c\n"];
        yield 'space' => [' 019b4a7c'];
        yield 'braces' => ['{'.self::ID.'}'];
        yield 'URN' => ['urn:uuid:'.self::ID];
        yield 'other digits' => ['٠١٢٣٤٥٦٧'];
        yield 'wildcard' => ['019b4a7%'];
    }

    #[DataProvider('otherTexts')]
    public function testOtherTextIsNoId(string $text): void
    {
        self::assertNull(ItemIdPrefix::tryParse($text));
    }
}
