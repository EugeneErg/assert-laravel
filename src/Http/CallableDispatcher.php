<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Http;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Routing\Contracts\CallableDispatcher as Dispatches;
use Illuminate\Routing\Route;
use LogicException;
use Override;

/**
 * The dispatcher of closures of Laravel, and what a closure of a return type returned written as its answer.
 *
 * @internal
 */
final readonly class CallableDispatcher implements Dispatches
{
    public function __construct(private Dispatches $dispatcher, private Container $app) {}

    /**
     * @param callable(): mixed $callable
     *
     * @throws BindingResolutionException a Responder the container cannot build
     * @throws LogicException             data the format cannot hold, an action of its data that may return null
     */
    #[Override]
    public function dispatch(Route $route, $callable): mixed
    {
        return $this->app->make(Responder::class)->answer($route, $this->dispatcher->dispatch($route, $callable));
    }
}
