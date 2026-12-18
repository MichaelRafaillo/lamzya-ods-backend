<?php

declare(strict_types=1);

namespace App\Services\Customers\SegmentQuery;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SegmentQueryCompiler
{
    public function __construct(
        private readonly SegmentQueryParser $parser = new SegmentQueryParser,
    ) {}

    public function parse(string $queryText): SegmentQueryAst
    {
        return $this->parser->parse($queryText);
    }

    /**
     * @return Builder<Customer>
     */
    public function compile(string $queryText): Builder
    {
        return $this->compileAst($this->parse($queryText));
    }

    /**
     * @return Builder<Customer>
     */
    public function compileAst(SegmentQueryAst $ast): Builder
    {
        $matchingIds = $this->matchingIdQuery($ast);

        return Customer::query()
            ->select('customers.*')
            ->whereIn('customers.id', $matchingIds);
    }

    /**
     * Subquery of matching customer ids (safe with GROUP BY / HAVING).
     */
    public function matchingIdQuery(SegmentQueryAst $ast): QueryBuilder
    {
        $needsOrderAggregates = $this->astNeedsOrderAggregates($ast->where);

        $sub = DB::table('customers')->select('customers.id');

        if ($needsOrderAggregates) {
            $sub->leftJoin('orders', 'orders.customer_id', '=', 'customers.id')
                ->groupBy('customers.id');
        }

        if ($ast->where !== null) {
            $this->applyNode($sub, $ast->where, $needsOrderAggregates);
        }

        return $sub;
    }

    /**
     * @param  QueryBuilder  $query
     * @param  array<string, mixed>  $node
     */
    private function applyNode(QueryBuilder $query, array $node, bool $hasOrderAggregates): void
    {
        $type = $node['type'] ?? null;

        if ($type === 'and') {
            $query->where(function (QueryBuilder $inner) use ($node, $hasOrderAggregates): void {
                $this->applyNode($inner, $node['left'], $hasOrderAggregates);
                $this->applyNode($inner, $node['right'], $hasOrderAggregates);
            });

            return;
        }

        if ($type === 'or') {
            $query->where(function (QueryBuilder $inner) use ($node, $hasOrderAggregates): void {
                $inner->where(function (QueryBuilder $left) use ($node, $hasOrderAggregates): void {
                    $this->applyNode($left, $node['left'], $hasOrderAggregates);
                })->orWhere(function (QueryBuilder $right) use ($node, $hasOrderAggregates): void {
                    $this->applyNode($right, $node['right'], $hasOrderAggregates);
                });
            });

            return;
        }

        if ($type === 'predicate') {
            $this->applyPredicate($query, $node, $hasOrderAggregates);

            return;
        }

        throw ValidationException::withMessages([
            'query_text' => ['Invalid query AST node.'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $predicate
     */
    private function applyPredicate(QueryBuilder $query, array $predicate, bool $hasOrderAggregates): void
    {
        $field = (string) $predicate['field'];
        $operator = (string) $predicate['operator'];
        $value = $predicate['value'] ?? null;

        match ($field) {
            'email_subscription_status' => $this->applySimpleColumn(
                $query,
                'customers.email_marketing_state',
                $operator,
                $value,
            ),
            'email' => $this->applySimpleColumn($query, 'customers.email', $operator, $value),
            'phone' => $this->applySimpleColumn($query, 'customers.phone', $operator, $value),
            'customer_name' => $this->applyCustomerName($query, $operator, $value),
            'tags' => $this->applyTags($query, $operator, $value),
            'city' => $this->applyDefaultAddress($query, 'city', $operator, $value),
            'province' => $this->applyDefaultAddress($query, 'province', $operator, $value),
            'country' => $this->applyDefaultAddress($query, 'country', $operator, $value),
            'number_of_orders' => $this->applyOrderAggregate(
                $query,
                'COUNT(orders.id)',
                $operator,
                $value,
                $hasOrderAggregates,
            ),
            'amount_spent' => $this->applyOrderAggregate(
                $query,
                'COALESCE(SUM(orders.total_price), 0)',
                $operator,
                $value,
                $hasOrderAggregates,
            ),
            'abandoned_checkouts_last_days' => $this->applyAbandonedCheckouts($query, $operator, $value),
            default => throw ValidationException::withMessages([
                'query_text' => ["Unsupported field: {$field}."],
            ]),
        };
    }

    private function applySimpleColumn(QueryBuilder $query, string $column, string $operator, mixed $value): void
    {
        match ($operator) {
            'eq' => $query->where($column, '=', $value),
            'neq' => $query->where($column, '!=', $value),
            'gt' => $query->where($column, '>', $value),
            'gte' => $query->where($column, '>=', $value),
            'lt' => $query->where($column, '<', $value),
            'lte' => $query->where($column, '<=', $value),
            'contains' => $query->where($column, 'like', '%'.$this->escapeLike((string) $value).'%'),
            'not_contains' => $query->where(function (QueryBuilder $inner) use ($column, $value): void {
                $inner->whereNull($column)
                    ->orWhere($column, 'not like', '%'.$this->escapeLike((string) $value).'%');
            }),
            'is_null' => $query->whereNull($column),
            'is_not_null' => $query->whereNotNull($column),
            default => throw ValidationException::withMessages([
                'query_text' => ["Unsupported operator for {$column}."],
            ]),
        };
    }

    private function applyCustomerName(QueryBuilder $query, string $operator, mixed $value): void
    {
        $expr = "TRIM(CONCAT(COALESCE(customers.first_name, ''), ' ', COALESCE(customers.last_name, '')))";

        match ($operator) {
            'eq' => $query->whereRaw("{$expr} = ?", [$value]),
            'neq' => $query->whereRaw("{$expr} != ?", [$value]),
            'contains' => $query->whereRaw("{$expr} LIKE ?", ['%'.$this->escapeLike((string) $value).'%']),
            'not_contains' => $query->whereRaw("{$expr} NOT LIKE ?", ['%'.$this->escapeLike((string) $value).'%']),
            'is_null' => $query->where(function (QueryBuilder $inner): void {
                $inner->whereNull('customers.first_name')->whereNull('customers.last_name');
            }),
            'is_not_null' => $query->where(function (QueryBuilder $inner): void {
                $inner->whereNotNull('customers.first_name')->orWhereNotNull('customers.last_name');
            }),
            default => throw ValidationException::withMessages([
                'query_text' => ['Unsupported operator for customer_name.'],
            ]),
        };
    }

    private function applyTags(QueryBuilder $query, string $operator, mixed $value): void
    {
        $tag = (string) $value;
        $driver = DB::connection()->getDriverName();

        // JSON contains differs by driver; use LIKE fallback for SQLite tests.
        if (in_array($operator, ['eq', 'contains'], true)) {
            if ($driver === 'sqlite') {
                $query->where('customers.tags', 'like', '%"'.$this->escapeLike($tag).'"%');
            } else {
                $query->whereJsonContains('customers.tags', $tag);
            }

            return;
        }

        if (in_array($operator, ['neq', 'not_contains'], true)) {
            $query->where(function (QueryBuilder $inner) use ($tag, $driver): void {
                $inner->whereNull('customers.tags');
                if ($driver === 'sqlite') {
                    $inner->orWhere('customers.tags', 'not like', '%"'.$this->escapeLike($tag).'"%');
                } else {
                    $inner->orWhereJsonDoesntContain('customers.tags', $tag);
                }
            });

            return;
        }

        if ($operator === 'is_null') {
            $query->where(function (QueryBuilder $inner): void {
                $inner->whereNull('customers.tags')
                    ->orWhere('customers.tags', '=', '[]')
                    ->orWhere('customers.tags', '=', 'null');
            });

            return;
        }

        if ($operator === 'is_not_null') {
            $query->whereNotNull('customers.tags')->where('customers.tags', '!=', '[]');

            return;
        }

        throw ValidationException::withMessages([
            'query_text' => ['Unsupported operator for tags.'],
        ]);
    }

    private function applyDefaultAddress(QueryBuilder $query, string $column, string $operator, mixed $value): void
    {
        $addressSql = function (string $op, mixed $val) use ($column): array {
            return match ($op) {
                'eq' => ["customer_addresses.{$column} = ?", [$val]],
                'neq' => ["customer_addresses.{$column} != ?", [$val]],
                'contains' => ["customer_addresses.{$column} LIKE ?", ['%'.$this->escapeLike((string) $val).'%']],
                'not_contains' => ["customer_addresses.{$column} NOT LIKE ?", ['%'.$this->escapeLike((string) $val).'%']],
                default => throw ValidationException::withMessages([
                    'query_text' => ["Unsupported operator for {$column}."],
                ]),
            };
        };

        if ($operator === 'is_null') {
            $query->where(function (QueryBuilder $inner) use ($column): void {
                $inner->whereNull('customers.default_address_id')
                    ->orWhereNotExists(function (QueryBuilder $sub) use ($column): void {
                        $sub->select(DB::raw(1))
                            ->from('customer_addresses')
                            ->whereColumn('customer_addresses.id', 'customers.default_address_id')
                            ->whereNotNull("customer_addresses.{$column}");
                    });
            });

            return;
        }

        if ($operator === 'is_not_null') {
            $query->whereExists(function (QueryBuilder $sub) use ($column): void {
                $sub->select(DB::raw(1))
                    ->from('customer_addresses')
                    ->whereColumn('customer_addresses.id', 'customers.default_address_id')
                    ->whereNotNull("customer_addresses.{$column}");
            });

            return;
        }

        [$sql, $bindings] = $addressSql($operator, $value);
        $exists = ! in_array($operator, ['neq', 'not_contains'], true);

        $method = $exists ? 'whereExists' : 'whereNotExists';
        $query->{$method}(function (QueryBuilder $sub) use ($sql, $bindings): void {
            $sub->select(DB::raw(1))
                ->from('customer_addresses')
                ->whereColumn('customer_addresses.id', 'customers.default_address_id')
                ->whereRaw($sql, $bindings);
        });
    }

    private function applyOrderAggregate(
        QueryBuilder $query,
        string $sqlExpr,
        string $operator,
        mixed $value,
        bool $hasOrderAggregates,
    ): void {
        $sqlOp = match ($operator) {
            'eq' => '=',
            'neq' => '!=',
            'gt' => '>',
            'gte' => '>=',
            'lt' => '<',
            'lte' => '<=',
            default => throw ValidationException::withMessages([
                'query_text' => ['Unsupported operator for order aggregates.'],
            ]),
        };

        if ($hasOrderAggregates) {
            $query->havingRaw("{$sqlExpr} {$sqlOp} ?", [$value]);

            return;
        }

        $query->whereRaw(
            "(SELECT {$sqlExpr} FROM orders WHERE orders.customer_id = customers.id) {$sqlOp} ?",
            [$value],
        );
    }

    private function applyAbandonedCheckouts(QueryBuilder $query, string $operator, mixed $value): void
    {
        if (! in_array($operator, ['eq', 'gte', 'lte', 'gt', 'lt'], true)) {
            throw ValidationException::withMessages([
                'query_text' => ['abandoned_checkouts_last_days only supports comparison operators.'],
            ]);
        }

        $days = max(1, (int) $value);
        $since = now()->subDays($days)->toDateTimeString();

        $query->whereExists(function (QueryBuilder $sub) use ($since): void {
            $sub->select(DB::raw(1))
                ->from('carts')
                ->whereColumn('carts.customer_id', 'customers.id')
                ->whereNotNull('carts.abandoned_at')
                ->where('carts.abandoned_at', '>=', $since)
                ->where('carts.recovery_status', 'not_recovered')
                ->whereNull('carts.completed_order_id')
                ->where(function (QueryBuilder $contact): void {
                    $contact->where(function (QueryBuilder $email): void {
                        $email->whereNotNull('carts.email')->where('carts.email', '!=', '');
                    })->orWhere(function (QueryBuilder $phone): void {
                        $phone->whereNotNull('carts.phone')->where('carts.phone', '!=', '');
                    });
                })
                ->whereExists(function (QueryBuilder $items): void {
                    $items->select(DB::raw(1))
                        ->from('cart_items')
                        ->whereColumn('cart_items.cart_id', 'carts.id');
                });
        });
    }

    /**
     * @param  array<string, mixed>|null  $node
     */
    private function astNeedsOrderAggregates(?array $node): bool
    {
        if ($node === null) {
            return false;
        }

        $type = $node['type'] ?? null;
        if ($type === 'predicate') {
            return in_array($node['field'] ?? null, ['number_of_orders', 'amount_spent'], true);
        }

        if ($type === 'and' || $type === 'or') {
            return $this->astNeedsOrderAggregates($node['left'] ?? null)
                || $this->astNeedsOrderAggregates($node['right'] ?? null);
        }

        return false;
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
