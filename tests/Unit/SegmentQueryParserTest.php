<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Customers\SegmentQuery\SegmentQueryParser;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SegmentQueryParserTest extends TestCase
{
    public function test_parses_basic_where_and_show(): void
    {
        $ast = (new SegmentQueryParser)->parse(<<<'SQL'
FROM customers
SHOW customer_name, number_of_orders
WHERE number_of_orders >= 1 AND email_subscription_status = 'subscribed'
SQL);

        $this->assertSame(['customer_name', 'number_of_orders'], $ast->showColumns);
        $this->assertSame('and', $ast->where['type']);
        $this->assertSame('number_of_orders', $ast->where['left']['field']);
        $this->assertSame('gte', $ast->where['left']['operator']);
        $this->assertSame(1, $ast->where['left']['value']);
        $this->assertSame('email_subscription_status', $ast->where['right']['field']);
        $this->assertSame('eq', $ast->where['right']['operator']);
        $this->assertSame('subscribed', $ast->where['right']['value']);
    }

    public function test_parses_or_and_parentheses(): void
    {
        $ast = (new SegmentQueryParser)->parse(<<<'SQL'
FROM customers
WHERE (number_of_orders = 0 OR number_of_orders > 1) AND tags CONTAINS 'vip'
SQL);

        $this->assertSame('and', $ast->where['type']);
        $this->assertSame('or', $ast->where['left']['type']);
        $this->assertSame('contains', $ast->where['right']['operator']);
    }

    public function test_rejects_unknown_field(): void
    {
        $this->expectException(ValidationException::class);

        (new SegmentQueryParser)->parse(<<<'SQL'
FROM customers
WHERE unknown_field = 1
SQL);
    }
}
