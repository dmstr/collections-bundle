<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:08:49 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\State;

use ApiPlatform\Metadata\Put;
use ApiPlatform\Validator\Exception\ValidationException;
use Dmstr\Collections\State\LifecycleBody;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class LifecycleBodyTest extends TestCase
{
    public function testObjectsKeepTheirForm(): void
    {
        $schema = '{"b":{},"a":[],"0":{"c":1.5}}';

        self::assertSame($schema, json_encode(self::body('{"schema": '.$schema.'}')->object('schema')));
    }

    /** As deep as `json_decode()` reads by default. */
    public function testDepthLimit(): void
    {
        $lists = LifecycleBody::MAX_DEPTH - 1;
        $content = '{"schema": '.str_repeat('[', $lists).str_repeat(']', $lists).'}';

        self::assertNotNull(json_decode($content));
        self::assertTrue(self::body($content)->has('schema'));
    }

    public function testValueThatIsNoObjectIsRefused(): void
    {
        foreach (['[]', 'null', '"{}"', 'true'] as $value) {
            self::assertSame(['schema'], self::refusedPaths(static fn () => self::body('{"schema": '.$value.'}')->object('schema')));
        }
        self::assertSame(['schema'], self::refusedPaths(static fn () => self::body('{}')->object('schema')));
    }

    public function testUnknownKeysAreNamedUpToALimit(): void
    {
        self::assertSame(['a', '1'], self::refusedPaths(static fn () => self::body('{"a": 1, "schema": {}, "1": 2}')));
        self::assertCount(20, self::refusedPaths(static fn () => self::body((string) json_encode(array_fill_keys(range(100, 200), 1)))));
    }

    private static function body(string $content): LifecycleBody
    {
        return LifecycleBody::read(
            Request::create('/', 'PUT', server: ['CONTENT_TYPE' => 'application/json'], content: $content),
            new Put(inputFormats: ['json' => ['application/json']]),
            ['schema'],
        );
    }

    /** @return list<string> */
    private static function refusedPaths(\Closure $read): array
    {
        try {
            $read();
        } catch (ValidationException $e) {
            return array_map(static fn ($violation): string => $violation->getPropertyPath(), iterator_to_array($e->getConstraintViolationList(), false));
        }
        self::fail('The body was not refused.');
    }
}
