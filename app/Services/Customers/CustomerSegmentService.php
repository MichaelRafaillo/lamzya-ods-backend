<?php

declare(strict_types=1);

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\CustomerSegment;
use App\Models\User;
use App\Services\Customers\SegmentQuery\SegmentQueryParser;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerSegmentService
{
    public function __construct(
        private readonly CustomerSegmentMembershipService $membership,
    ) {}

    /**
     * @param  array{search?: string, per_page?: int}  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = CustomerSegment::query()
            ->with(['creator:id,name'])
            ->withCount('customers')
            ->latest('updated_at');

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $perPage = (int) ($filters['per_page'] ?? 25);
        $paginator = $query->paginate(max(1, min($perPage, 100)));

        $totalCustomers = max(1, Customer::query()->count());
        $paginator->getCollection()->transform(function (CustomerSegment $segment) use ($totalCustomers) {
            $segment->setAttribute(
                'percent_of_customers',
                round(($segment->customers_count / $totalCustomers) * 100, 1),
            );

            return $segment;
        });

        return $paginator;
    }

    /**
     * @return list<array{id: int, name: string, customers_count: int}>
     */
    public function options(): array
    {
        return CustomerSegment::query()
            ->withCount('customers')
            ->orderBy('name')
            ->get()
            ->map(fn (CustomerSegment $segment) => [
                'id' => $segment->id,
                'name' => $segment->name,
                'customers_count' => (int) $segment->customers_count,
            ])
            ->all();
    }

    public function loadFull(CustomerSegment $segment): CustomerSegment
    {
        $segment->load(['creator:id,name'])->loadCount('customers');

        $totalCustomers = max(1, Customer::query()->count());
        $segment->setAttribute(
            'percent_of_customers',
            round(($segment->customers_count / $totalCustomers) * 100, 1),
        );

        return $segment;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $actor = null): CustomerSegment
    {
        $ast = $this->membership->parse((string) $data['query_text']);

        $segment = CustomerSegment::query()->create([
            'name' => trim((string) $data['name']),
            'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
            'query_text' => trim((string) $data['query_text']),
            'show_columns' => $data['show_columns'] ?? $ast->showColumns,
            'is_system' => (bool) ($data['is_system'] ?? false),
            'created_by' => $actor?->id,
        ]);

        $this->membership->syncSegment($segment);

        return $this->loadFull($segment->refresh());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CustomerSegment $segment, array $data): CustomerSegment
    {
        $payload = Arr::only($data, ['name', 'description', 'query_text', 'show_columns']);

        if (array_key_exists('query_text', $payload)) {
            $ast = $this->membership->parse((string) $payload['query_text']);
            if (! array_key_exists('show_columns', $payload)) {
                $payload['show_columns'] = $ast->showColumns;
            }
        }

        if (array_key_exists('name', $payload)) {
            $payload['name'] = trim((string) $payload['name']);
        }

        if (array_key_exists('description', $payload)) {
            $payload['description'] = filled($payload['description'])
                ? trim((string) $payload['description'])
                : null;
        }

        $segment->update($payload);

        if (array_key_exists('query_text', $payload)) {
            $this->membership->syncSegment($segment->refresh());
        }

        return $this->loadFull($segment->refresh());
    }

    public function delete(CustomerSegment $segment): void
    {
        if ($segment->is_system) {
            throw ValidationException::withMessages([
                'segment' => ['System segments cannot be deleted. Duplicate them instead.'],
            ]);
        }

        $segment->delete();
    }

    public function duplicate(CustomerSegment $segment, ?User $actor = null): CustomerSegment
    {
        return $this->create([
            'name' => $segment->name.' (copy)',
            'description' => $segment->description,
            'query_text' => $segment->query_text,
            'show_columns' => $segment->show_columns,
            'is_system' => false,
        ], $actor);
    }

    /**
     * @param  array{query_text: string, per_page?: int, page?: int}  $payload
     * @return array{count: int, percent: float, show_columns: list<string>, customers: LengthAwarePaginator}
     */
    public function preview(array $payload): array
    {
        $queryText = trim((string) ($payload['query_text'] ?? ''));
        $ast = $this->membership->parse($queryText);
        $count = $this->membership->matchingCount($queryText);
        $totalCustomers = max(1, Customer::query()->count());

        $perPage = max(1, min((int) ($payload['per_page'] ?? 25), 100));
        $customers = $this->presentMembers(
            $this->membership->matchingQuery($queryText),
            $ast->showColumns,
            $perPage,
        );

        return [
            'count' => $count,
            'percent' => round(($count / $totalCustomers) * 100, 1),
            'show_columns' => $ast->showColumns,
            'customers' => $customers,
        ];
    }

    public function sync(CustomerSegment $segment): CustomerSegment
    {
        $this->membership->syncSegment($segment);

        return $this->loadFull($segment->refresh());
    }

    /**
     * @param  Builder<\App\Models\Customer>|\Illuminate\Database\Eloquent\Builder  $query
     * @param  list<string>  $showColumns
     */
    public function presentMembers($query, array $showColumns, int $perPage = 25): LengthAwarePaginator
    {
        $page = $query
            ->with(['defaultAddress'])
            ->withCount('orders')
            ->orderBy('customers.id')
            ->paginate($perPage);

        $ids = $page->getCollection()->pluck('id')->all();
        $spentByCustomer = [];
        if ($ids !== []) {
            $spentByCustomer = DB::table('orders')
                ->selectRaw('customer_id, COALESCE(SUM(total_price), 0) as amount_spent')
                ->whereIn('customer_id', $ids)
                ->groupBy('customer_id')
                ->pluck('amount_spent', 'customer_id')
                ->all();
        }

        $page->getCollection()->transform(function (Customer $customer) use ($showColumns, $spentByCustomer) {
            $address = $customer->defaultAddress;
            $location = null;
            if ($address) {
                $location = collect([
                    $address->city,
                    $address->province,
                    $address->country,
                ])->filter()->implode(', ');
            }

            $row = [
                'id' => $customer->id,
                'display_name' => $customer->display_name,
            ];

            foreach ($showColumns as $column) {
                $row[$column] = match ($column) {
                    'customer_name' => $customer->display_name,
                    'email' => $customer->email,
                    'phone' => $customer->phone,
                    'email_subscription_status' => $customer->email_marketing_state?->value,
                    'email_subscription_status_label' => $customer->email_marketing_state?->label(),
                    'location' => $location ?: null,
                    'number_of_orders' => (int) ($customer->orders_count ?? 0),
                    'amount_spent' => round((float) ($spentByCustomer[$customer->id] ?? 0), 2),
                    'tags' => $customer->tags ?? [],
                    default => null,
                };
            }

            // Always include label helper for marketing badge.
            if (in_array('email_subscription_status', $showColumns, true)) {
                $row['email_subscription_status_label'] = $customer->email_marketing_state?->label();
            }

            $customer->setAttribute('segment_row', $row);

            return $customer;
        });

        return $page;
    }

    /**
     * Members of a persisted segment (from membership pivot for speed).
     */
    public function members(CustomerSegment $segment, int $perPage = 25): array
    {
        $showColumns = $segment->show_columns ?: SegmentQueryParser::DEFAULT_SHOW_COLUMNS;
        $ast = $this->membership->parse((string) $segment->query_text);
        $showColumns = $segment->show_columns ?: $ast->showColumns;

        $query = Customer::query()
            ->select('customers.*')
            ->whereIn('customers.id', function ($sub) use ($segment): void {
                $sub->select('customer_id')
                    ->from('customer_segment_customer')
                    ->where('customer_segment_id', $segment->id);
            });

        $customers = $this->presentMembers($query, $showColumns, $perPage);
        $totalCustomers = max(1, Customer::query()->count());

        return [
            'count' => (int) $segment->customers()->count(),
            'percent' => round(((int) $segment->customers()->count() / $totalCustomers) * 100, 1),
            'show_columns' => $showColumns,
            'customers' => $customers,
        ];
    }
}
