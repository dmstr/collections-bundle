<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:16:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Doctrine;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\InputParameter;
use Doctrine\ORM\Query\AST\PathExpression;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/**
 * DQL function `NAME(<jsonb column>, <parameter with a field name>)`: the
 * value of a top-level field as one SQL type, NULL when the item has no
 * value of that type there. It never fails, whatever the item holds.
 *
 * For that, the test of the JSON type and the cast stand in the same `CASE`
 * expression: PostgreSQL promises no order for conditions joined with `AND`,
 * so a guard next to the cast would not protect it.
 *
 * `#>` rather than `->` reads the field, because an item whose field names
 * are 0, 1, … is stored as a JSON array.
 */
abstract class JsonFieldFunction extends FunctionNode
{
    private PathExpression $column;
    private InputParameter $field;

    final public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);
        $this->column = $parser->StateFieldPathExpression();
        $parser->match(TokenType::T_COMMA);
        $this->field = $parser->InputParameter();
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }

    final public function getSql(SqlWalker $sqlWalker): string
    {
        $read = fn (string $operator): string => \sprintf(
            '(%s %s ARRAY[CAST(%s AS text)])',
            $this->column->dispatch($sqlWalker),
            $operator,
            $this->field->dispatch($sqlWalker),
        );

        return $this->valueSql(static fn (): string => $read('#>'), static fn (): string => $read('#>>'));
    }

    /**
     * The guarded expression. Every call of a closure binds the field name
     * once more, so call it where its result stands in the SQL, in that order.
     *
     * @param \Closure(): string $json the field as `jsonb`
     * @param \Closure(): string $text the field as `text`, strings without their quotes
     */
    abstract protected function valueSql(\Closure $json, \Closure $text): string;
}
