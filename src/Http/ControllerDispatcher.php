<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Http;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Routing\Contracts\ControllerDispatcher as Dispatches;
use Illuminate\Routing\Route;
use LogicException;
use Override;
use Illuminate\Routing\Controller;

/**
 * The dispatcher of controllers of Laravel, and what a controller of a return type returned written as its answer.
 *
 * @internal
 */
final readonly class ControllerDispatcher implements Dispatches
{
    public function __construct(private Dispatches $dispatcher, private Container $app) {}

    /**
     * @param mixed  $controller
     * @param string $method
     *
     * @throws BindingResolutionException a Responder the container cannot build
     * @throws LogicException             data the format cannot hold, an action of its data that may return null
     */
    #[Override]
    public function dispatch(Route $route, $controller, $method): mixed
    {
        return $this->app->make(Responder::class)->answer($route, $this->dispatcher->dispatch($route, $controller, $method));
    }

    /**
     * @param Controller $controller
     * @param string     $method
     *
     * @return array<mixed>
     */
    #[Override]
    public function getMiddleware($controller, $method): array
    {
        return $this->dispatcher->getMiddleware($controller, $method);
    }
}
