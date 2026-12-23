<?php

// file generated with AI assistance: Claude Opus 5.5 - [2026-12-21 17:11:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Security\TrustedRun;
use Dmstr\Collections\Validation\ItemDataValidator;
use Dmstr\Collections\Validation\ItemDataViolation;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Checks the reference values of item data that already matched the schema
 * of $version, and returns the desired reference index of the item.
 *
 * In this order:
 *  1. Limits, before anything is resolved: more than
 *     {@see self::MAX_REFERENCES} reference values in the item are refused
 *     as a whole (path `data`); every non-null value at a reference field
 *     counts, duplicates and values of the wrong type included. Then every
 *     string longer than {@see self::MAX_LENGTH} bytes is refused.
 *  2. Per value: the form of a reference ({@see ReferenceForm});
 *     for an `x-collection` field the caller must hold
 *     `collections:item_read` (checked before resolving, so the answer does
 *     not tell whether the target exists); then {@see ReferenceResolver},
 *     which does not find an item of a collection whose read permission the
 *     caller lacks ({@see \Dmstr\Collections\State\ItemProvider}).
 *     A trusted caller ({@see TrustedRun}) lacks neither permission; the
 *     target must exist all the same.
 *
 * Every value that fails step 2 gets the one message
 * {@see self::MESSAGE_INVALID}, whatever the reason, so the answer reveals
 * nothing about stored data. Violations carry the JSON pointer of the value
 * below `data`, the array index included (`data/related/2`), at most
 * {@see ItemDataValidator::MAX_ERRORS} of them.
 *
 * The index has one entry per field path and IRI: the same target twice in
 * one array field gives one entry. The targets are told by the path of each
 * value as well: they may be deleted before the item is saved
 * ({@see TargetLocks}).
 */
final class ReferenceChecker
{
    public const int MAX_REFERENCES = 100;

    /** Longest reference value in bytes. */
    public const int MAX_LENGTH = ReferenceForm::MAX_LENGTH;

    public const string MESSAGE_INVALID = 'The value is not a valid reference for this field.';
    public const string MESSAGE_TOO_MANY = 'The data holds more than 100 references.';
    public const string MESSAGE_TOO_LONG = 'The reference is longer than 1024 bytes.';

    public function __construct(
        private readonly ReferenceSchemaWalker $walker,
        private readonly ReferenceValueExtractor $extractor,
        private readonly ReferenceResolver $resolver,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly ?TrustedRun $trustedRun = null,
    ) {
    }

    public function check(SchemaVersion $version, \stdClass $data): ReferenceCheck
    {
        $fields = $this->walker->scan($version->getSchema())->fields;
        if ([] === $fields) {
            return new ReferenceCheck();
        }
        $values = $this->extractor->extract($fields, $data);

        if (\count($values) > self::MAX_REFERENCES) {
            return new ReferenceCheck([new ItemDataViolation('data', self::MESSAGE_TOO_MANY)]);
        }

        $violations = [];
        foreach ($values as $value) {
            if (ReferenceForm::isTooLong($value->value)) {
                $violations[] = new ItemDataViolation($value->dataPath, self::MESSAGE_TOO_LONG);
            }
        }
        if ([] !== $violations) {
            return new ReferenceCheck(\array_slice($violations, 0, ItemDataValidator::MAX_ERRORS));
        }

        $mayReadItems = null;
        /** @var array<string, ?ReferenceTarget> $resolved field path and value => target */
        $resolved = [];
        $entries = [];
        $targets = [];
        foreach ($values as $value) {
            $iri = $value->value;
            $target = null;
            if (ReferenceForm::matches($iri)) {
                $field = $value->field;
                if (null !== $field->collection) {
                    $mayReadItems ??= true === $this->trustedRun?->isActive() || $this->authorizationChecker->isGranted(CollectionsPermissions::ITEM_READ);
                }
                if (null === $field->collection || $mayReadItems) {
                    $key = ReferenceEntry::keyOf($field->path(), $iri);
                    if (!\array_key_exists($key, $resolved)) {
                        $resolved[$key] = $this->resolver->resolve($field, $iri);
                    }
                    $target = $resolved[$key];
                }
            }

            if (null === $target) {
                $violations[] = new ItemDataViolation($value->dataPath, self::MESSAGE_INVALID);
                continue;
            }
            $entry = new ReferenceEntry($value->field->path(), $target);
            $entries[$entry->key()] = $entry;
            $targets[$value->dataPath] = $target;
        }

        if ([] !== $violations) {
            return new ReferenceCheck(\array_slice($violations, 0, ItemDataValidator::MAX_ERRORS));
        }

        return new ReferenceCheck([], array_values($entries), $targets);
    }
}
