<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests\Fixtures;

use Illuminate\Container\Container;

/**
 * A container a command of Laravel runs in, as the application is in the tests.
 */
final class ConsoleContainer extends Container
{
    public function runningUnitTests(): bool
    {
        return true;
    }
}
