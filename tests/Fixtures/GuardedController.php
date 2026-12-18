<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests\Fixtures;

use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Override;

/**
 * A controller that names its middleware itself.
 */
final class GuardedController implements HasMiddleware
{
    /**
     * @return list<Middleware>
     */
    #[Override]
    public static function middleware(): array
    {
        return [
            new Middleware('auth:sanctum', except: ['open']),
            new Middleware('can:edit,post', only: ['edit']),
        ];
    }

    public function show(): void {}

    public function edit(): void {}

    public function open(): void {}
}
