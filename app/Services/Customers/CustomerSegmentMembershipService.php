<?php

declare(strict_types=1);

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\CustomerSegment;
use App\Services\Customers\SegmentQuery\SegmentQueryAst;
use App\Services\Customers\SegmentQuery\SegmentQueryCompiler;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CustomerSegmentMembershipService
{
    public function __construct(
        private readonly SegmentQueryCompiler $compiler,
    ) {}

    public function parse(string $queryText): SegmentQueryAst
    {
        return $this->compiler->parse($queryText);
    }

    /**
     * @return Builder<Customer>
     */
    public function matchingQuery(string $queryText): Builder
    {
        return $this->compiler->compile($queryText);
    }

    /**
     * @return Builder<Customer>
     */
    public function matchingQueryForSegment(CustomerSegment $segment): Builder
    {
        return $this->matchingQuery((string) $segment->query_text);
    }

    public function matchingCount(string $queryText): int
    {
        $ast = $this->compiler->parse($queryText);

        return (int) DB::query()
            ->fromSub($this->compiler->matchingIdQuery($ast), 'segment_matches')
            ->count();
    }

    public function customerMatches(Customer $customer, string $queryText): bool
    {
        return $this->matchingQuery($queryText)
            ->where('customers.id', $customer->id)
            ->exists();
    }

    public function customerInSegment(Customer $customer, CustomerSegment $segment): bool
    {
        return $segment->customers()->where('customers.id', $customer->id)->exists();
    }

    public function customerInAnySegment(Customer $customer, array $segmentIds): bool
    {
        if ($segmentIds === []) {
            return false;
        }

        return DB::table('customer_segment_customer')
            ->where('customer_id', $customer->id)
            ->whereIn('customer_segment_id', $segmentIds)
            ->exists();
    }

    public function syncSegment(CustomerSegment $segment): int
    {
        $ast = $this->compiler->parse((string) $segment->query_text);
        $ids = $this->compiler->matchingIdQuery($ast)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $segment->customers()->sync($ids);

        return count($ids);
    }

    public function reconcileAll(): void
    {
        CustomerSegment::query()
            ->orderBy('id')
            ->each(function (CustomerSegment $segment): void {
                $this->syncSegment($segment);
            });
    }
}
