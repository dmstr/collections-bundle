<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:30:59 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Validator\Exception\ValidationException;
use Dmstr\Collections\ApiResource\DeletionLimitExceededException;
use Dmstr\Collections\Item\AmbiguousItemIdException;
use Dmstr\Collections\Item\ItemDeletionLimitException;
use Dmstr\Collections\Item\ItemNotFoundException;
use Dmstr\Collections\Item\ItemReferencedException;
use Dmstr\Collections\Item\ItemWriteConflictException;
use Dmstr\Collections\Item\ItemWriteRefusedException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * The one translation of what the item services refuse to HTTP, the counterpart
 * of {@see HttpRefusal} for collections and schema versions. Exceptions that
 * are no refusal pass through and end as 500.
 */
final class ItemRefusal
{
    private function __construct()
    {
    }

    /**
     * Runs $write and translates its refusal:
     *  - an id without an item is 404 with the text of every other 404;
     *  - a shortened id that several items start with is 409;
     *  - an item whose deletion others refuse is 409 with those the caller
     *    may read ({@see \Dmstr\Collections\ApiResource\DeletionBlockedException});
     *  - one whose deletion would delete or change too many others is 409 with
     *    the limit ({@see DeletionLimitExceededException});
     *  - a write the database ended because of another one is 409 with a text
     *    that says it can be repeated. The exception of the database is left
     *    out, its message contains SQL;
     *  - data that does not match is 422 with one violation per mismatch, its
     *    `propertyPath` the path inside the data
     *    ({@see \Dmstr\Collections\Validation\ItemDataViolation});
     *  - an item that cannot be validated at all is 422 with a plain message.
     *
     * The violations are added one by one and not through
     * {@see HttpRefusal::invalid()}, which keeps one message per path: a
     * value may break several rules at once.
     *
     * @template T
     *
     * @param \Closure(): T $write
     *
     * @return T
     */
    public static function translate(\Closure $write): mixed
    {
        try {
            return $write();
        } catch (ItemNotFoundException) {
            throw HttpRefusal::notFound();
        } catch (AmbiguousItemIdException $e) {
            throw new ConflictHttpException($e->getMessage());
        } catch (ItemReferencedException $e) {
            throw $e->blockers->toHttpException();
        } catch (ItemDeletionLimitException) {
            throw new DeletionLimitExceededException();
        } catch (ItemWriteConflictException) {
            throw new ConflictHttpException('The request collided with a simultaneous one. Nothing was changed, and it can be repeated.');
        } catch (ItemWriteRefusedException $e) {
            if (!$e->hasViolations()) {
                throw new UnprocessableEntityHttpException($e->getMessage());
            }

            $list = new ConstraintViolationList();
            foreach ($e->violations as $violation) {
                $list->add(new ConstraintViolation($violation->message, null, [], null, $violation->path, null));
            }
            throw new ValidationException($list);
        }
    }
}
