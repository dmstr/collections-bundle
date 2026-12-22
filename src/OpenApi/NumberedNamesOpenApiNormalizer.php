<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:04:09 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\OpenApi;

use ApiPlatform\OpenApi\OpenApi;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Decorates `api_platform.openapi.normalizer`: the Symfony serializer turns
 * every ArrayObject into a PHP array, and one whose keys are 0, 1, … is a
 * list then. A collection schema with properties of these names would reach
 * the document as `"properties": […]`. Such objects are put back; the rest
 * of the document stays as it is.
 */
final class NumberedNamesOpenApiNormalizer implements NormalizerInterface
{
    public function __construct(private readonly NormalizerInterface $decorated)
    {
    }

    /** @return array<mixed>|string|int|float|bool|\ArrayObject<array-key, mixed>|null */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $document = $this->decorated->normalize($data, $format, $context);
        if (!$data instanceof OpenApi || !\is_array($document)) {
            return $document;
        }

        foreach ($data->getComponents()->getSchemas() ?? [] as $name => $schema) {
            if (str_starts_with((string) $name, CollectionItemsOpenApiFactory::DATA_SCHEMA_PREFIX) && isset($document['components']['schemas'][$name])) {
                $document['components']['schemas'][$name] = self::restore($document['components']['schemas'][$name], $schema);
            }
        }

        return $document;
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $this->decorated->supportsNormalization($data, $format, $context);
    }

    public function getSupportedTypes(?string $format): array
    {
        return $this->decorated->getSupportedTypes($format);
    }

    private static function restore(mixed $normalized, mixed $source): mixed
    {
        if (!\is_array($normalized) || (!\is_array($source) && !$source instanceof \ArrayObject)) {
            return $normalized;
        }
        foreach ($source as $key => $value) {
            if (isset($normalized[$key])) {
                $normalized[$key] = self::restore($normalized[$key], $value);
            }
        }

        return $source instanceof \ArrayObject && [] !== $normalized && array_is_list($normalized) ? new \ArrayObject($normalized) : $normalized;
    }
}
