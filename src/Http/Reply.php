<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Http;

use EugeneErg\AssertHttp\Output;
use Illuminate\Container\Container;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use LogicException;
use Override;

/**
 * What a controller returns to answer with an object: written by the attributes of its class into the response,
 * with the status given, by the ResponseWriter of the container (bind another to write another format).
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
        return Container::getInstance()->make(ResponseWriter::class)->write(Output::of($this->data), $this->status);
    }
}
