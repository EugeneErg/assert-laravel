<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests\Fixtures;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Override;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * A handler of exceptions of nothing but the contract.
 */
abstract class Handler implements ExceptionHandler
{
    #[Override]
    final public function report(Throwable $e): void {}

    #[Override]
    final public function shouldReport(Throwable $e): bool
    {
        return true;
    }

    #[Override]
    final public function render($request, Throwable $e): Response
    {
        return new Response();
    }

    #[Override]
    final public function renderForConsole($output, Throwable $e): void {}
}
