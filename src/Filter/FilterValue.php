<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:16:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Filter;

use Dmstr\Collections\Lifecycle\CollectionInput;

/**
 * Checks the value of a filter and writes it the way the database compares
 * it. Whatever passes is a value PostgreSQL can read as the type of the
 * field, so no request can make the query fail.
 *
 * @internal
 */
final class FilterValue
{
    /**
     * Items hold numbers within the range of a PHP float (up to 309 digits,
     * exponents from -324 to 308); PostgreSQL fails far beyond that.
     */
    private const int MAX_NUMBER_LENGTH = 400;
    private const int MAX_EXPONENT = 400;

    /** PostgreSQL refuses times with a very long fraction. */
    private const int MAX_DATE_TIME_LENGTH = 64;

    private const string DATE = '/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/';

    /** PostgreSQL knows offsets below 16 hours only. */
    private const string DATE_TIME = '/\A([0-9]{4})-([0-9]{2})-([0-9]{2})T(?:[01][0-9]|2[0-3]):[0-5][0-9]:(?:[0-5][0-9]|60)(?:\.[0-9]+)?(Z|[+-](?:0[0-9]|1[0-5]):[0-5][0-9])?\z/i';

    private const string NUMBER = '/\A-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE]([+-]?[0-9]+))?\z/';

    private function __construct()
    {
    }

    /** @throws InvalidListParameterException */
    public static function read(FilterField $field, FilterOperator $operator, mixed $value): string
    {
        if (!\is_string($value)) {
            throw self::refusal($field, $operator, 'must be a single value');
        }
        if (!CollectionInput::isText($value)) {
            throw self::refusal($field, $operator, 'must be valid UTF-8 without null bytes');
        }

        return match ($field->kind) {
            FieldKind::Text => $value,
            FieldKind::Enum => \in_array($value, $field->enumValues, true) ? $value : null,
            FieldKind::Boolean => \in_array($value, ['true', 'false'], true) ? $value : null,
            FieldKind::Number => self::isNumber($value) ? $value : null,
            FieldKind::Date => self::isDate($value) ? $value : null,
            FieldKind::DateTime => self::dateTime($value, $operator),
        } ?? throw self::refusal($field, $operator, match ($field->kind) {
            FieldKind::Enum => 'must be one of the values the schema lists',
            FieldKind::Boolean => 'must be true or false',
            FieldKind::Number => 'must be a number as JSON writes it, within the range of a double',
            FieldKind::Date => 'must be a date (YYYY-MM-DD)',
            default => 'must be a date (YYYY-MM-DD) or a date and time (YYYY-MM-DDThh:mm:ss, with an offset such as Z or +02:00, its plus sign encoded as %2B)',
        });
    }

    private static function isNumber(string $value): bool
    {
        return \strlen($value) <= self::MAX_NUMBER_LENGTH
            && 1 === preg_match(self::NUMBER, $value, $match)
            && abs((int) ($match[1] ?? 0)) <= self::MAX_EXPONENT;
    }

    private static function isDate(string $value): bool
    {
        return 1 === preg_match(self::DATE, $value, $match) && self::isDay($match);
    }

    /**
     * A bare date means the whole day in UTC: its first instant as lower
     * bound, its last microsecond as upper one. PostgreSQL counts in
     * microseconds and would round a longer fraction up to the next day.
     */
    private static function dateTime(string $value, FilterOperator $operator): ?string
    {
        if (self::isDate($value)) {
            return $value.(FilterOperator::Before === $operator ? 'T23:59:59.999999Z' : 'T00:00:00Z');
        }
        if (\strlen($value) > self::MAX_DATE_TIME_LENGTH || 1 !== preg_match(self::DATE_TIME, $value, $match) || !self::isDay($match)) {
            return null;
        }

        // Without an offset it is UTC, as in the items.
        return strtoupper($value).(isset($match[4]) ? '' : 'Z');
    }

    /** @param array<string> $match year, month and day from index 1 */
    private static function isDay(array $match): bool
    {
        return checkdate((int) $match[2], (int) $match[3], (int) $match[1]);
    }

    private static function refusal(FilterField $field, FilterOperator $operator, string $reason): InvalidListParameterException
    {
        return new InvalidListParameterException(\sprintf('The value of the parameter "%s" %s.', $operator->parameterName($field->name), $reason));
    }
}
