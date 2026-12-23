<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:31:44 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\State;

use ApiPlatform\Validator\Exception\ValidationException;
use Dmstr\Collections\ApiResource\DeletionLimitExceededException;
use Dmstr\Collections\Item\AmbiguousItemIdException;
use Dmstr\Collections\Item\ItemDeletionLimitException;
use Dmstr\Collections\Item\ItemNotFoundException;
use Dmstr\Collections\Item\ItemWriteRefusedException;
use Dmstr\Collections\State\ItemRefusal;
use Dmstr\Collections\Validation\ItemDataViolation;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class ItemRefusalTest extends TestCase
{
    public function testResultPasses(): void
    {
        self::assertSame(5, ItemRefusal::translate(static fn (): int => 5));
    }

    public function testEveryViolationIsKeptInOrder(): void
    {
        $violations = [['data/title', 'Too short.'], ['data/title', 'Wrong form.'], ['data', 'Incomplete.'], ['data/title', 'Too short.']];

        try {
            ItemRefusal::translate(static fn () => throw ItemWriteRefusedException::invalidData(
                array_map(static fn (array $violation): ItemDataViolation => new ItemDataViolation(...$violation), $violations),
            ));
            self::fail('Not translated.');
        } catch (ValidationException $e) {
            self::assertSame($violations, array_map(
                static fn ($violation): array => [$violation->getPropertyPath(), (string) $violation->getMessage()],
                iterator_to_array($e->getConstraintViolationList(), false),
            ));
        }
    }

    public function testRefusalWithoutViolationsIsAPlainMessage(): void
    {
        $refusal = ItemWriteRefusedException::noPublishedSchemaVersion();

        $this->expectExceptionObject(new UnprocessableEntityHttpException($refusal->getMessage()));
        ItemRefusal::translate(static fn () => throw $refusal);
    }

    /** The text is that of every other 404. */
    public function testMissingItemIsNotFound(): void
    {
        $this->expectExceptionObject(new NotFoundHttpException('Not Found'));
        ItemRefusal::translate(static fn () => throw new ItemNotFoundException());
    }

    public function testAmbiguousIdIsAConflict(): void
    {
        $refusal = new AmbiguousItemIdException();

        $this->expectExceptionObject(new ConflictHttpException($refusal->getMessage()));
        ItemRefusal::translate(static fn () => throw $refusal);
    }

    public function testTooLargeDeletionIsAConflictWithTheLimit(): void
    {
        $this->expectExceptionObject(new DeletionLimitExceededException());
        ItemRefusal::translate(static fn () => throw new ItemDeletionLimitException());
    }

    public function testOtherExceptionPasses(): void
    {
        $exception = new \LogicException('Broken.');

        $this->expectExceptionObject($exception);
        ItemRefusal::translate(static fn () => throw $exception);
    }
}
