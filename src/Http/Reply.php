<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Http;

use EugeneErg\AssertHttp\Attributes\Responds;
use EugeneErg\AssertHttp\Output;
use EugeneErg\AssertLaravel\AssertServiceProvider;
use Illuminate\Routing\Route;
use ReflectionMethod;
use Illuminate\Container\Container;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use LogicException;
use Override;

/**
 * What a controller returns to answer with an object: written by the attributes of its class into the response,
 * with the status given, by the ResponseWriter of the container (bind another to write another format). In debug
 * ("app.debug") it is checked against the #[Responds] of the action of the route.
 *
 *     return new Reply($order, 201);
 */
final readonly class Reply implements Responsable
{
    public function __construct(
        public object $data,
        public int $status = 200,
    ) {}

    /**
     * @param Request $request
     *
     * @throws BindingResolutionException a ResponseWriter the container cannot build
     * @throws LogicException             data the format cannot hold
     */
    #[Override]
    public function toResponse($request): Response
    {
        $app = Container::getInstance();

        if (AssertServiceProvider::config($app, 'app.debug', false) === true) {
            $this->check($request);
        }

        return $app->make(ResponseWriter::class)->write(Output::of($this->data), $this->status);
    }

    /**
     * In debug (dev and the tests) a Reply is one the method of the controller of its route declares by #[Responds],
     * so the document of the route says what it answers. A closure is not checked.
     *
     * @throws LogicException a Reply its action does not declare
     */
    private function check(Request $request): void
    {
        $route = $request->route();

        if (!$route instanceof Route) {
            return;
        }

        $uses = $route->getAction('uses');
        $parts = \is_string($uses) ? explode('@', $uses) : [];

        if (\count($parts) !== 2 || !method_exists($parts[0], $parts[1])) {
            return; // a closure, which no attribute of a method can mark
        }

        $name = $parts[0] . '@' . $parts[1];

        // @phpstan-ignore missingType.checkedException (a method that exists)
        foreach ((new ReflectionMethod($parts[0], $parts[1]))->getAttributes(Responds::class) as $attribute) {
            $responds = $attribute->newInstance();

            if ($responds->status === $this->status && $responds->class !== null && $this->data instanceof $responds->class) {
                return;
            }
        }

        throw new LogicException(\sprintf(
            '%s answered %s with %d, which no #[Responds] of it declares: add #[Responds(%2$s::class, %3$d)].',
            $name,
            $this->data::class,
            $this->status,
        ));
    }
}
