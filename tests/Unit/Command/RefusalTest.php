<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:53:23 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Command;

use ApiPlatform\Validator\Exception\ValidationException;
use Dmstr\Collections\ApiResource\DeletionLimitExceededException;
use Dmstr\Collections\Command\InvalidInputException;
use Dmstr\Collections\Command\Refusal;
use Dmstr\Collections\Reference\DeletionResult;
use Dmstr\Collections\Reference\ReferenceBlocker;
use Dmstr\Collections\Reference\ReferenceBlockers;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

final class RefusalTest extends TestCase
{
    public function testExitCodeByStatus(): void
    {
        foreach ([404 => 1, 409 => 1, 422 => 1, 400 => 2, 413 => 2] as $status => $exitCode) {
            self::assertSame($exitCode, Refusal::fromException(new HttpException($status, 'No.'))?->exitCode, (string) $status);
        }
        self::assertSame(2, Refusal::fromException(new InvalidInputException('No.'))?->exitCode);
        foreach ([new HttpException(500), new HttpException(403), new AccessDeniedException(), new \RuntimeException()] as $failure) {
            self::assertNull(Refusal::fromException($failure));
        }
    }

    public function testSeveralViolationsAtOnePath(): void
    {
        $violation = static fn (string $path, string $message): ConstraintViolation => new ConstraintViolation($message, null, [], null, $path, null);
        $refusal = Refusal::fromException(new ValidationException(new ConstraintViolationList([$violation('/a', 'First.'), $violation('/a', "Sec\u{f6}nd\x7f."), $violation('', 'Whole.')])));

        self::assertSame(['/a: First.', "/a: Sec\u{f6}nd\\u007f.", 'Whole.'], $refusal?->toLines());
        self::assertStringEndsWith('"violations":[{"propertyPath":"/a","message":"First."},{"propertyPath":"/a","message":"Sec\u00f6nd\u007f."},{"propertyPath":"","message":"Whole."}]}', $refusal->toJson());
    }

    public function testBlockersAndLimit(): void
    {
        $blocked = Refusal::fromException((new ReferenceBlockers([new ReferenceBlocker('/items/1', 'products', ['/owner', '/a'])], 3))->toHttpException());
        self::assertSame(['It cannot be deleted, because items refer to it.', '  /items/1 (/owner, /a)', '1 of 3 items are listed.'], $blocked?->toLines());
        self::assertSame('{"status":409,"detail":"It cannot be deleted, because items refer to it.","blockers":[{"item":"/items/1","collection":"products","fields":["/owner","/a"]}],"totalBlockers":3}', $blocked->toJson());

        $limit = Refusal::fromException(new DeletionLimitExceededException());
        self::assertCount(1, $limit?->toLines() ?? []);
        self::assertSame(DeletionResult::MAX_ITEMS, json_decode((string) $limit?->toJson(), true)['limit']);
    }
}
