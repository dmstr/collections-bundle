<?php

// file generated with AI assistance: Claude Opus 5.5 - [2026-12-21 17:11:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Security\CollectionsPermissions;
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
 *  2. Per value: a non-empty string that starts with `/` but not `//`;
 *     for an `x-collection` field the caller must hold
 *     `collections:item_read` (checked before resolving, so the answer does
 *     not tell whether the target exists); then {@see ReferenceResolver},
 *     which does not find an item of a collection whose read permission the
 *     caller lacks ({@see \Dmstr\Collections\State\ItemProvider}).
 *
 * Every value that fails step 2 gets the one message
 * {@see self::MESSAGE_INVALID}, whatever the reason, so the answer reveals
 * nothing about stored data. Violations carry the JSON pointer of the value
 * below `data`, the array index included (`data/related/2`), at most
 * {@see ItemDataValidator::MAX_ERRORS} of them.
 *
 * The index has one entry per field path and IRI: the same target twice in
 * one array field gives one entry.
 */
final class ReferenceChecker
{
    public const int MAX_REFERENCES = 100;

    /** Longest reference value in bytes: the length of the index column `target_iri`. */
    public const int MAX_LENGTH = 1024;

    public const string MESSAGE_INVALID = 'The value is not a valid reference for this field.';
    public const string MESSAGE_TOO_MANY = 'The data holds more than 100 references.';
    public const string MESSAGE_TOO_LONG = 'The reference is longer than 1024 bytes.';

    public function __construct(
        private readonly ReferenceSchemaWalker $walker,
        private readonly ReferenceValueExtractor $extractor,
        private readonly ReferenceResolver $resolver,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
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
            if (\is_string($value->value) && \strlen($value->value) > self::MAX_LENGTH) {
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
        foreach ($values as $value) {
            $iri = $value->value;
            $target = null;
            if (\is_string($iri) && str_starts_with($iri, '/') && !str_starts_with($iri, '//')) {
                $field = $value->field;
                if (null !== $field->collection) {
                    $mayReadItems ??= $this->authorizationChecker->isGranted(CollectionsPermissions::ITEM_READ);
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
        }

        if ([] !== $violations) {
            return new ReferenceCheck(\array_slice($violations, 0, ItemDataValidator::MAX_ERRORS));
        }

        return new ReferenceCheck([], array_values($entries));
    }
}
