<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:13:45 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Serializer;

use Dmstr\Collections\Entity\SchemaVersion;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Puts the schema of a {@see SchemaVersion} into the answer as it is stored.
 * On the normal way it becomes PHP arrays, in which `{}` is `[]` and
 * properties named 0, 1, … are a list. So the normal way runs first, and
 * the field `schema` is replaced afterwards, but only when it is there: the
 * list and callers without the permission to read do not get it.
 */
final class SchemaVersionNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /** Context key that marks the call of the normal way, which would end up here again. */
    private const string RUNNING = 'collections_schema_version_normalizer_running';

    /** @return array<mixed>|string|int|float|bool|\ArrayObject<array-key, mixed>|null */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $normalized = $this->normalizer->normalize($data, $format, [self::RUNNING => true] + $context);
        if ($data instanceof SchemaVersion && \is_array($normalized) && \array_key_exists('schema', $normalized)) {
            $normalized['schema'] = $data->getSchemaObject();
        }

        return $normalized;
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof SchemaVersion && !isset($context[self::RUNNING]);
    }

    /** Not cacheable: the answer depends on the context. */
    public function getSupportedTypes(?string $format): array
    {
        return [SchemaVersion::class => false];
    }
}
