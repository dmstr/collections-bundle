<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:05:31 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Metadata\HttpOperation;
use Dmstr\Collections\Validation\ItemDataValidator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;

/**
 * The request body of an operation that changes collections or schema
 * versions: a JSON object of which only known keys are accepted, each read
 * with its type.
 *
 * The types are checked here, because some values mean something else to
 * {@see \Dmstr\Collections\Lifecycle\CollectionLifecycle} (`null` leaves a
 * name as it is, for example). A wrong type, a missing key and an unknown
 * key are 422 at the key; everything that is no JSON object is 400.
 */
final readonly class LifecycleBody
{
    /** Largest accepted body: 256 KiB, room for a schema of 64 KiB with white space and escapes. */
    public const int MAX_BYTES = 262144;

    /** Most nested objects and arrays, the limit of `json_decode()` by default; that of a schema is lower. */
    public const int MAX_DEPTH = 511;

    /** @param array<array-key, mixed> $values */
    private function __construct(private array $values)
    {
    }

    /**
     * @param list<string> $keys the accepted keys
     */
    public static function read(Request $request, HttpOperation $operation, array $keys): self
    {
        self::assertContentType($request, $operation);

        $value = (new JsonBody(self::MAX_BYTES, self::MAX_DEPTH))->read($request);
        if (!$value instanceof \stdClass) {
            throw new BadRequestHttpException('The request body must be a JSON object.');
        }

        $values = get_object_vars($value);
        $unknown = array_diff(array_map(strval(...), array_keys($values)), $keys);
        if ([] !== $unknown) {
            throw HttpRefusal::invalid(array_fill_keys(\array_slice($unknown, 0, ItemDataValidator::MAX_ERRORS), 'This key is not accepted here.'));
        }

        return new self($values);
    }

    /** The values of the query string, for an operation without a body; other parameters are ignored. */
    public static function query(Request $request): self
    {
        return new self($request->query->all());
    }

    public function has(string $key): bool
    {
        return \array_key_exists($key, $this->values);
    }

    public function string(string $key): string
    {
        $value = $this->required($key);

        return \is_string($value) ? $value : throw HttpRefusal::invalid([$key => 'The value must be a string.']);
    }

    public function stringOrNull(string $key): ?string
    {
        $value = $this->required($key);

        return null === $value || \is_string($value) ? $value : throw HttpRefusal::invalid([$key => 'The value must be a string or null.']);
    }

    public function integer(string $key): int
    {
        $value = $this->required($key);

        return \is_int($value) ? $value : throw HttpRefusal::invalid([$key => 'The value must be an integer.']);
    }

    public function object(string $key): \stdClass
    {
        $value = $this->required($key);

        return $value instanceof \stdClass ? $value : throw HttpRefusal::invalid([$key => 'The value must be an object.']);
    }

    /** A string that is not empty: an empty token names no state, like a missing one. */
    public function token(string $key): string
    {
        $value = $this->string($key);

        return '' !== $value ? $value : throw HttpRefusal::invalid([$key => 'A value is required.']);
    }

    private function required(string $key): mixed
    {
        return $this->has($key) ? $this->values[$key] : throw HttpRefusal::invalid([$key => 'A value is required.']);
    }

    /** API Platform checks the content type only of bodies it deserializes itself. */
    private static function assertContentType(Request $request, HttpOperation $operation): void
    {
        $accepted = array_merge(...array_values($operation->getInputFormats() ?? []));
        $contentType = strtolower(trim(explode(';', (string) $request->headers->get('Content-Type'), 2)[0]));
        if (!\in_array($contentType, $accepted, true)) {
            throw new UnsupportedMediaTypeHttpException(\sprintf('The content type is not supported. Supported are "%s".', implode('", "', $accepted)));
        }
    }
}
