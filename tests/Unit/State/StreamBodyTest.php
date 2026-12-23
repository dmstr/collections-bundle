<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:18:46 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\State;

use ApiPlatform\Validator\Exception\ValidationException;
use Dmstr\Collections\State\ItemBody;
use Dmstr\Collections\State\JsonBody;
use Dmstr\Collections\State\LifecycleBody;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Bodies that come from a stream and not from a request have the same limits. */
final class StreamBodyTest extends TestCase
{
    /** @return iterable<string, array{\Closure(resource): mixed, string, string, int, int}> */
    public static function bodies(): iterable
    {
        yield 'item' => [ItemBody::fromStream(...), '{"data":{"a":', '}}', ItemBody::MAX_BYTES, ItemBody::MAX_DEPTH - 2];
        yield 'collection or schema version' => [
            static fn ($stream): LifecycleBody => LifecycleBody::fromStream($stream, ['schema']),
            '{"schema":',
            '}',
            LifecycleBody::MAX_BYTES,
            LifecycleBody::MAX_DEPTH - 1,
        ];
    }

    /** @param \Closure(resource): mixed $read */
    #[DataProvider('bodies')]
    public function testLimits(\Closure $read, string $start, string $end, int $maxBytes, int $lists): void
    {
        $text = static fn (int $bytes): string => $start.'"'.str_repeat('x', $bytes - \strlen($start.$end) - 2).'"'.$end;
        $nested = static fn (int $lists): string => $start.str_repeat('[', $lists).str_repeat(']', $lists).$end;

        self::assertNull(self::refusal($read, $text($maxBytes)));
        self::assertSame(413, self::refusal($read, $text($maxBytes + 1)));
        self::assertNull(self::refusal($read, $nested($lists)));
        self::assertSame(400, self::refusal($read, $nested($lists + 1)));
        self::assertSame(400, self::refusal($read, ''));
    }

    public function testReadsAtMostOneByteMoreThanTheLimit(): void
    {
        $stream = self::stream(str_repeat('x', 50));
        try {
            (new JsonBody(10, 1))->readStream($stream);
            self::fail('The body was not refused.');
        } catch (HttpExceptionInterface $e) {
            self::assertSame(413, $e->getStatusCode());
        }
        self::assertSame(11, ftell($stream));
    }

    public function testUnknownKeyIsRefused(): void
    {
        $this->expectException(ValidationException::class);
        LifecycleBody::fromStream(self::stream('{"other": 1}'), ['schema']);
    }

    /** @param \Closure(resource): mixed $read */
    private static function refusal(\Closure $read, string $content): ?int
    {
        try {
            $read(self::stream($content));
        } catch (HttpExceptionInterface $e) {
            return $e->getStatusCode();
        }

        return null;
    }

    /** @return resource */
    private static function stream(string $content)
    {
        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, $content);
        rewind($stream);

        return $stream;
    }
}
