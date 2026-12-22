<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:05:31 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Validator\Exception\ValidationException;
use Dmstr\Collections\Lifecycle\CollectionNotFoundException;
use Dmstr\Collections\Lifecycle\InvalidLifecycleInputException;
use Dmstr\Collections\Lifecycle\LifecycleConflictException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * The one translation of a refused change of collections and schema
 * versions to HTTP. Exceptions that are no refusal pass through and end as
 * 500.
 */
final class HttpRefusal
{
    private function __construct()
    {
    }

    /**
     * Runs $change and translates its refusal:
     *  - an unknown collection is 404 with the text of every other 404;
     *  - a conflict with the stored state is 409;
     *  - an invalid input is 422 with one violation, its `propertyPath` the
     *    field, followed by the place inside a schema
     *    (`schema/properties/title`, at the root `schema`).
     *
     * @template T
     *
     * @param \Closure(): T $change
     *
     * @return T
     */
    public static function translate(\Closure $change): mixed
    {
        try {
            return $change();
        } catch (CollectionNotFoundException) {
            throw self::notFound();
        } catch (LifecycleConflictException $e) {
            throw new ConflictHttpException($e->getMessage());
        } catch (InvalidLifecycleInputException $e) {
            throw self::invalid([$e->getField().$e->getPointer() => $e->getMessage()]);
        }
    }

    /** The same text as API Platform's own 404, so that an answer never tells a hidden object from an unknown one. */
    public static function notFound(): NotFoundHttpException
    {
        return new NotFoundHttpException('Not Found');
    }

    /** @param non-empty-array<array-key, string> $messages property path => message */
    public static function invalid(array $messages): ValidationException
    {
        $violations = new ConstraintViolationList();
        foreach ($messages as $path => $message) {
            $violations->add(new ConstraintViolation($message, null, [], null, (string) $path, null));
        }

        return new ValidationException($violations);
    }
}
