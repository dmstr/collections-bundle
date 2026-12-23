<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:50:40 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Command;

use ApiPlatform\Validator\Exception\ValidationException;
use Dmstr\Collections\ApiResource\DeletionBlockedException;
use Dmstr\Collections\ApiResource\DeletionLimitExceededException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * What a command tells when it is refused: the text and the fields REST
 * answers with, and the exit code. That is 1 where REST answers 404, 409 or
 * 422, and 2 for 400, 413 and an input only a command knows.
 *
 * @internal
 */
final readonly class Refusal
{
    /** @param array<string, mixed> $fields named as in the answer of REST */
    private function __construct(
        public int $exitCode,
        private array $fields,
    ) {
    }

    /** Null when $e is no refusal but a failure, which is not to be hidden. */
    public static function fromException(\Throwable $e): ?self
    {
        if ($e instanceof InvalidInputException) {
            return new self(Command::INVALID, ['detail' => $e->getMessage()]);
        }

        $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : null;
        $exitCode = match ($status) {
            404, 409, 422 => Command::FAILURE,
            400, 413 => Command::INVALID,
            default => null,
        };
        if (null === $exitCode) {
            return null;
        }

        return new self($exitCode, ['status' => $status, 'detail' => $e->getMessage()] + match (true) {
            $e instanceof ValidationException => ['violations' => self::violations($e)],
            $e instanceof DeletionBlockedException => ['blockers' => $e->getBlockers(), 'totalBlockers' => $e->getTotalBlockers()],
            $e instanceof DeletionLimitExceededException => ['limit' => $e->getLimit()],
            default => [],
        });
    }

    /** One line of JSON in ASCII without any control character. */
    public function toJson(): string
    {
        $json = json_encode($this->fields, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE);

        // The only control character json_encode() leaves as it is.
        return str_replace("\x7f", '\u007f', $json);
    }

    /** @return non-empty-list<string> lines for the formatter of the console */
    public function toLines(): array
    {
        $lines = [];
        foreach ($this->fields['violations'] ?? [] as ['propertyPath' => $path, 'message' => $message]) {
            $lines[] = TerminalText::line('' === $path ? $message : $path.': '.$message);
        }
        if ([] !== $lines) {
            // The detail is the same text again.
            return $lines;
        }

        $lines[] = TerminalText::line($this->fields['detail']);
        foreach ($this->fields['blockers'] ?? [] as $blocker) {
            $lines[] = TerminalText::line(\sprintf('  %s (%s)', $blocker['item'], implode(', ', $blocker['fields'])));
        }
        if (isset($this->fields['totalBlockers'])) {
            $lines[] = \sprintf('%d of %d items are listed.', \count($this->fields['blockers']), $this->fields['totalBlockers']);
        }

        return $lines;
    }

    /** @return list<array{propertyPath: string, message: string}> several may have the same path */
    private static function violations(ValidationException $e): array
    {
        $violations = [];
        foreach ($e->getConstraintViolationList() as $violation) {
            $violations[] = ['propertyPath' => $violation->getPropertyPath(), 'message' => (string) $violation->getMessage()];
        }

        return $violations;
    }
}
