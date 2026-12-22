<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:40:36 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\UriVariableTransformerInterface;
use Dmstr\Collections\Entity\Item;
use Symfony\Component\Uid\Uuid;

/**
 * Leaves the id in the URI of an item as it was sent. API Platform would turn
 * it into a UUID, which refuses a shortened id with 404 before the
 * permissions are checked, and reads other spellings of a UUID (Base58,
 * Base32) that are no address of an item. What the text means is decided by
 * {@see \Dmstr\Collections\Item\ItemIdPrefix}, in the provider and the
 * processor.
 */
final class ItemIdUriVariableTransformer implements UriVariableTransformerInterface
{
    public function supportsTransformation(mixed $value, array $types, array $context = []): bool
    {
        $operation = $context['operation'] ?? null;

        return \is_string($value)
            && $operation instanceof Operation
            && Item::class === $operation->getClass()
            && is_a($types[0] ?? '', Uuid::class, true);
    }

    public function transform(mixed $value, array $types, array $context = []): mixed
    {
        return $value;
    }
}
