<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:05:31 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\State;

use Dmstr\Collections\State\JsonBody;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class JsonBodyTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function acceptedBodies(): iterable
    {
        yield 'objects and lists stay apart' => ['{"a":{},"b":[],"0":1.5}'];
        yield 'as large as allowed' => ['"'.str_repeat('x', 98).'"'];
        yield 'as deep as allowed' => ['[[{"a":1}]]'];
        yield 'scalar' => ['null'];
    }

    #[DataProvider('acceptedBodies')]
    public function testBodyWithinTheLimitsIsDecoded(string $content): void
    {
        self::assertSame($content, json_encode((new JsonBody(100, 3))->read(self::request($content))));
    }

    /** @return iterable<string, array{string, int, string}> */
    public static function refusedBodies(): iterable
    {
        yield 'one byte too large' => ['"'.str_repeat('x', 99).'"', 413, 'The request body is larger than 100 bytes.'];
        yield 'one level too deep' => ['[[[[]]]]', 400, 'The request body is nested deeper than 3 levels.'];
        yield 'empty' => ['', 400, 'The request body is not valid JSON.'];
        yield 'cut off' => ['{"a": ', 400, 'The request body is not valid JSON.'];
        yield 'invalid UTF-8' => ["\"\xFF\"", 400, 'The request body is not valid JSON.'];
        yield 'property name with a leading null byte' => ['{"\u0000a": 1}', 400, 'The request body is not valid JSON.'];
    }

    #[DataProvider('refusedBodies')]
    public function testBodyBeyondTheLimitsIsRefused(string $content, int $status, string $message): void
    {
        try {
            (new JsonBody(100, 3))->read(self::request($content));
            self::fail('The body was not refused.');
        } catch (HttpExceptionInterface $e) {
            self::assertSame($status, $e->getStatusCode());
            self::assertSame($message, $e->getMessage());
        }
    }

    private static function request(string $content): Request
    {
        return Request::create('/', 'POST', content: $content);
    }
}
