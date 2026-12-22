<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:08:49 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\State;

use ApiPlatform\Validator\Exception\ValidationException;
use Dmstr\Collections\Lifecycle\CollectionNotFoundException;
use Dmstr\Collections\Lifecycle\InvalidLifecycleInputException;
use Dmstr\Collections\Lifecycle\LifecycleConflictException;
use Dmstr\Collections\State\HttpRefusal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class HttpRefusalTest extends TestCase
{
    /** @return iterable<string, array{\RuntimeException, int, string}> */
    public static function refusals(): iterable
    {
        yield 'unknown collection' => [new CollectionNotFoundException(), 404, 'Not Found'];
        yield 'conflict' => [LifecycleConflictException::versionPublished(), 409, 'The schema version is published and cannot be changed or deleted.'];
        yield 'field' => [new InvalidLifecycleInputException('No.', 'name'), 422, 'name: No.'];
        yield 'root of the schema' => [new InvalidLifecycleInputException('No.', 'schema', ''), 422, 'schema: No.'];
        yield 'inside the schema' => [new InvalidLifecycleInputException('No.', 'schema', '/properties/title'), 422, 'schema/properties/title: No.'];
    }

    #[DataProvider('refusals')]
    public function testRefusalHasItsStatus(\RuntimeException $refusal, int $status, string $message): void
    {
        try {
            HttpRefusal::translate(static fn () => throw $refusal);
            self::fail('Nothing was thrown.');
        } catch (HttpExceptionInterface $e) {
            self::assertSame($status, $e->getStatusCode());
            self::assertSame($message, $e->getMessage());
            self::assertSame(422 === $status, $e instanceof ValidationException);
        }
    }

    public function testOtherExceptionsAndResultsPassThrough(): void
    {
        self::assertSame(7, HttpRefusal::translate(static fn (): int => 7));

        $failure = new \LogicException('Broken.');
        $this->expectExceptionObject($failure);
        HttpRefusal::translate(static fn () => throw $failure);
    }
}
