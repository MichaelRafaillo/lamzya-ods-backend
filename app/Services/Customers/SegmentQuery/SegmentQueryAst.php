<?php

declare(strict_types=1);

namespace App\Services\Customers\SegmentQuery;

final class SegmentQueryAst
{
    /**
     * @param  list<string>  $showColumns
     * @param  array<string, mixed>|null  $where
     */
    public function __construct(
        public readonly array $showColumns,
        public readonly ?array $where,
    ) {}
}
