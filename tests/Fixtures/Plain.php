<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests\Fixtures;

use EugeneErg\Assert\Assert;
use EugeneErg\Assert\Rule;
use EugeneErg\AssertLaravel\ValidatesWithAssert;
use Illuminate\Http\Request;

/**
 * A request checked by a rule, with no class to become.
 */
final class Plain extends Request
{
    /** @use ValidatesWithAssert<object> */
    use ValidatesWithAssert;

    protected function assertRule(): Rule
    {
        return Assert::key('name')->isString();
    }
}
