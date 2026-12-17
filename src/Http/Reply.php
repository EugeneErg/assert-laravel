<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Http;

use Illuminate\Container\Container;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use LogicException;
use Override;

/**
 * What a controller returns to answer with an object: written by the attributes of its class into the response,
 * with the status given, by the Responder of the container (bind a ResponseWriter of your own to write another
 * format). In debug ("app.debug") it is checked against the #[Responds] of the action of its route.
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
     * Laravel builds a Responsable itself: the Responder is taken from the container.
     *
     * @param Request $request
     *
     * @throws BindingResolutionException a Responder the container cannot build
     * @throws LogicException             data the format cannot hold, a Reply its route does not declare
     */
    #[Override]
    public function toResponse($request): Response
    {
        return Container::getInstance()->make(Responder::class)->respond($this, $request);
    }
}
