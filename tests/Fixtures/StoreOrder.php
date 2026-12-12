<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests\Fixtures;

use EugeneErg\AssertLaravel\ValidatesWithAssert;
use Illuminate\Http\Request;

/**
 * A form request, as far as the trait needs one.
 */
final class StoreOrder extends Request
{
    /** @use ValidatesWithAssert<Order> */
    use ValidatesWithAssert;

    /**
     * @return class-string<Order>
     */
    protected function dataClass(): string
    {
        return Order::class;
    }
}
