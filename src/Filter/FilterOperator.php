<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:05:44 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Filter;

/**
 * How a filter compares a field with the given value. The value of a case
 * is what follows the field name in the query parameter, so `price` with
 * {@see self::AtLeast} is the parameter `price[gte]`.
 */
enum FilterOperator: string
{
    case Exact = '';
    /** One of several values, given as a list. */
    case AnyOf = '[]';
    case Contains = '[contains]';
    /** Not before the given date or time, which is included. */
    case After = '[after]';
    /** Not after the given date or time, which is included. */
    case Before = '[before]';
    case AtLeast = '[gte]';
    case AtMost = '[lte]';

    /** The name of the query parameter for the field $name. */
    public function parameterName(string $name): string
    {
        return $name.$this->value;
    }
}
