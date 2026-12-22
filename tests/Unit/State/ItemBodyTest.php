<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:31:44 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\State;

use Dmstr\Collections\State\ItemBody;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ItemBodyTest extends TestCase
{
    public function testDataKeepsItsForm(): void
    {
        $data = '{"b":{},"a":[],"0":{"c":1.5}}';

        self::assertSame($data, json_encode(ItemBody::data(self::request('{"data": '.$data.'}'))));
    }

    /** @return iterable<string, array{string, int}> */
    public static function refusedBodies(): iterable
    {
        yield 'no JSON' => ['{"data": ', 400];
        yield 'no object' => ['[{"data": {}}]', 400];
        yield 'no data' => ['{}', 400];
        yield 'data is a list' => ['{"data": []}', 400];
        yield 'data is null' => ['{"data": null}', 400];
        yield 'another key' => ['{"data": {}, "id": 1}', 400];
        yield 'too deep' => ['{"data": {"a": '.str_repeat('[', ItemBody::MAX_DEPTH - 1).str_repeat(']', ItemBody::MAX_DEPTH - 1).'}}', 400];
        yield 'too large' => ['{"data": {"a": "'.str_repeat('x', ItemBody::MAX_BYTES).'"}}', 413];
    }

    #[DataProvider('refusedBodies')]
    public function testOtherBodyIsRefused(string $content, int $status): void
    {
        try {
            ItemBody::data(self::request($content));
            self::fail('The body was not refused.');
        } catch (HttpExceptionInterface $e) {
            self::assertSame($status, $e->getStatusCode());
        }
    }

    private static function request(string $content): Request
    {
        return Request::create('/', 'POST', content: $content);
    }
}
