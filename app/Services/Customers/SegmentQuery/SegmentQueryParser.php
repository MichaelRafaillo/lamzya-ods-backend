<?php

declare(strict_types=1);

namespace App\Services\Customers\SegmentQuery;

use Illuminate\Validation\ValidationException;

/**
 * Parses a constrained Shopify-like segment query:
 *
 * FROM customers
 * SHOW col1, col2
 * WHERE field >= 1 AND email_subscription_status = 'subscribed'
 */
final class SegmentQueryParser
{
    public const DEFAULT_SHOW_COLUMNS = [
        'customer_name',
        'email_subscription_status',
        'location',
        'number_of_orders',
        'amount_spent',
    ];

    public const SHOW_COLUMNS = [
        'customer_name',
        'email',
        'phone',
        'email_subscription_status',
        'location',
        'number_of_orders',
        'amount_spent',
        'tags',
    ];

    public const WHERE_FIELDS = [
        'email_subscription_status',
        'number_of_orders',
        'amount_spent',
        'tags',
        'abandoned_checkouts_last_days',
        'city',
        'province',
        'country',
        'customer_name',
        'email',
        'phone',
    ];

    /** @var list<array{type: string, value: string}> */
    private array $tokens = [];

    private int $pos = 0;

    public function parse(string $queryText): SegmentQueryAst
    {
        $this->tokens = $this->tokenize($queryText);
        $this->pos = 0;

        $this->expectKeyword('FROM');
        $this->expectKeyword('CUSTOMERS');

        $showColumns = self::DEFAULT_SHOW_COLUMNS;
        if ($this->matchKeyword('SHOW')) {
            $showColumns = $this->parseIdentifierList();
            foreach ($showColumns as $column) {
                if (! in_array($column, self::SHOW_COLUMNS, true)) {
                    throw ValidationException::withMessages([
                        'query_text' => ["Unsupported SHOW column: {$column}."],
                    ]);
                }
            }
        }

        $where = null;
        if ($this->matchKeyword('WHERE')) {
            $where = $this->parseExpression();
        }

        if (! $this->isAtEnd()) {
            $token = $this->peek();
            throw ValidationException::withMessages([
                'query_text' => ['Unexpected token near "'.($token['value'] ?? '').'".'],
            ]);
        }

        return new SegmentQueryAst($showColumns, $where);
    }

    /**
     * @return list<array{type: string, value: string}>
     */
    private function tokenize(string $input): array
    {
        $tokens = [];
        $length = strlen($input);
        $i = 0;

        while ($i < $length) {
            $char = $input[$i];

            if (ctype_space($char)) {
                $i++;

                continue;
            }

            if ($char === '(' || $char === ')' || $char === ',') {
                $tokens[] = ['type' => $char, 'value' => $char];
                $i++;

                continue;
            }

            if ($char === "'" || $char === '"') {
                $quote = $char;
                $i++;
                $value = '';
                while ($i < $length && $input[$i] !== $quote) {
                    if ($input[$i] === '\\' && $i + 1 < $length) {
                        $value .= $input[$i + 1];
                        $i += 2;

                        continue;
                    }
                    $value .= $input[$i];
                    $i++;
                }
                if ($i >= $length) {
                    throw ValidationException::withMessages([
                        'query_text' => ['Unterminated string literal.'],
                    ]);
                }
                $i++; // closing quote
                $tokens[] = ['type' => 'string', 'value' => $value];

                continue;
            }

            // Multi-char operators
            $two = substr($input, $i, 2);
            if (in_array($two, ['!=', '>=', '<='], true)) {
                $tokens[] = ['type' => 'op', 'value' => $two];
                $i += 2;

                continue;
            }

            if (in_array($char, ['=', '>', '<'], true)) {
                $tokens[] = ['type' => 'op', 'value' => $char];
                $i++;

                continue;
            }

            // Number
            if (ctype_digit($char) || ($char === '.' && $i + 1 < $length && ctype_digit($input[$i + 1]))) {
                $start = $i;
                $i++;
                while ($i < $length && (ctype_digit($input[$i]) || $input[$i] === '.')) {
                    $i++;
                }
                $tokens[] = ['type' => 'number', 'value' => substr($input, $start, $i - $start)];

                continue;
            }

            // Identifier / keyword
            if (ctype_alpha($char) || $char === '_') {
                $start = $i;
                $i++;
                while ($i < $length && (ctype_alnum($input[$i]) || $input[$i] === '_')) {
                    $i++;
                }
                $word = substr($input, $start, $i - $start);
                $upper = strtoupper($word);

                if (in_array($upper, ['FROM', 'CUSTOMERS', 'SHOW', 'WHERE', 'AND', 'OR', 'NOT', 'CONTAINS', 'IS', 'NULL'], true)) {
                    $tokens[] = ['type' => 'keyword', 'value' => $upper];
                } else {
                    $tokens[] = ['type' => 'ident', 'value' => strtolower($word)];
                }

                continue;
            }

            throw ValidationException::withMessages([
                'query_text' => ["Unexpected character \"{$char}\" in query."],
            ]);
        }

        return $tokens;
    }

    /**
     * @return list<string>
     */
    private function parseIdentifierList(): array
    {
        $items = [];
        $items[] = $this->expectIdent();

        while ($this->matchType(',')) {
            $items[] = $this->expectIdent();
        }

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseExpression(): array
    {
        return $this->parseOr();
    }

    /**
     * @return array<string, mixed>
     */
    private function parseOr(): array
    {
        $left = $this->parseAnd();

        while ($this->matchKeyword('OR')) {
            $right = $this->parseAnd();
            $left = ['type' => 'or', 'left' => $left, 'right' => $right];
        }

        return $left;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseAnd(): array
    {
        $left = $this->parseUnary();

        while ($this->matchKeyword('AND')) {
            $right = $this->parseUnary();
            $left = ['type' => 'and', 'left' => $left, 'right' => $right];
        }

        return $left;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseUnary(): array
    {
        if ($this->matchType('(')) {
            $expr = $this->parseExpression();
            $this->expectType(')');

            return $expr;
        }

        return $this->parseComparison();
    }

    /**
     * @return array<string, mixed>
     */
    private function parseComparison(): array
    {
        $field = $this->expectIdent();

        if (! in_array($field, self::WHERE_FIELDS, true)) {
            throw ValidationException::withMessages([
                'query_text' => ["Unsupported WHERE field: {$field}."],
            ]);
        }

        // IS NULL / IS NOT NULL
        if ($this->matchKeyword('IS')) {
            $negated = $this->matchKeyword('NOT');
            $this->expectKeyword('NULL');

            return [
                'type' => 'predicate',
                'field' => $field,
                'operator' => $negated ? 'is_not_null' : 'is_null',
                'value' => null,
            ];
        }

        // NOT CONTAINS
        if ($this->matchKeyword('NOT')) {
            $this->expectKeyword('CONTAINS');
            $value = $this->expectValue();

            return [
                'type' => 'predicate',
                'field' => $field,
                'operator' => 'not_contains',
                'value' => $value,
            ];
        }

        // CONTAINS
        if ($this->matchKeyword('CONTAINS')) {
            $value = $this->expectValue();

            return [
                'type' => 'predicate',
                'field' => $field,
                'operator' => 'contains',
                'value' => $value,
            ];
        }

        $opToken = $this->peek();
        if (($opToken['type'] ?? null) !== 'op') {
            throw ValidationException::withMessages([
                'query_text' => ["Expected operator after field \"{$field}\"."],
            ]);
        }
        $this->pos++;
        $operator = match ($opToken['value']) {
            '=' => 'eq',
            '!=' => 'neq',
            '>' => 'gt',
            '>=' => 'gte',
            '<' => 'lt',
            '<=' => 'lte',
            default => throw ValidationException::withMessages([
                'query_text' => ["Unsupported operator: {$opToken['value']}."],
            ]),
        };

        $value = $this->expectValue();

        return [
            'type' => 'predicate',
            'field' => $field,
            'operator' => $operator,
            'value' => $value,
        ];
    }

    private function expectValue(): string|int|float
    {
        $token = $this->peek();
        if ($token === null) {
            throw ValidationException::withMessages([
                'query_text' => ['Expected a value.'],
            ]);
        }

        if ($token['type'] === 'string') {
            $this->pos++;

            return $token['value'];
        }

        if ($token['type'] === 'number') {
            $this->pos++;
            $raw = $token['value'];

            return str_contains($raw, '.') ? (float) $raw : (int) $raw;
        }

        if ($token['type'] === 'ident') {
            $this->pos++;

            return $token['value'];
        }

        throw ValidationException::withMessages([
            'query_text' => ['Expected a string or number value.'],
        ]);
    }

    private function expectIdent(): string
    {
        $token = $this->peek();
        if (($token['type'] ?? null) !== 'ident') {
            throw ValidationException::withMessages([
                'query_text' => ['Expected an identifier.'],
            ]);
        }
        $this->pos++;

        return $token['value'];
    }

    private function expectKeyword(string $keyword): void
    {
        if (! $this->matchKeyword($keyword)) {
            throw ValidationException::withMessages([
                'query_text' => ["Expected keyword {$keyword}."],
            ]);
        }
    }

    private function expectType(string $type): void
    {
        if (! $this->matchType($type)) {
            throw ValidationException::withMessages([
                'query_text' => ["Expected \"{$type}\"."],
            ]);
        }
    }

    private function matchKeyword(string $keyword): bool
    {
        $token = $this->peek();
        if (($token['type'] ?? null) === 'keyword' && ($token['value'] ?? null) === strtoupper($keyword)) {
            $this->pos++;

            return true;
        }

        return false;
    }

    private function matchType(string $type): bool
    {
        $token = $this->peek();
        if (($token['type'] ?? null) === $type) {
            $this->pos++;

            return true;
        }

        return false;
    }

    /**
     * @return array{type: string, value: string}|null
     */
    private function peek(): ?array
    {
        return $this->tokens[$this->pos] ?? null;
    }

    private function isAtEnd(): bool
    {
        return $this->pos >= count($this->tokens);
    }
}
