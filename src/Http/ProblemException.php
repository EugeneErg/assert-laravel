<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Http;

use EugeneErg\AssertHttp\Output;
use EugeneErg\AssertHttp\Problems\Problem;
use Illuminate\Container\Container;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Http\Response;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;
use Override;

/**
 * A request this adapter refused, with the Problem it answers with: Laravel calls render() of it, and writes any
 * other exception as it does. An HTTP exception, so it is not reported as an error of the application.
 */
final class ProblemException extends RuntimeException implements HttpExceptionInterface
{
    public function __construct(public readonly Problem $problem, ?Throwable $previous = null)
    {
        parent::__construct($problem->detail ?? $problem->title, 0, $previous);
    }

    /**
     * The Problem in application/problem+json, by the ResponseWriter of the container.
     *
     * @throws BindingResolutionException a ResponseWriter the container cannot build
     * @throws LogicException             a Problem the format cannot hold
     */
    public function render(): Response
    {
        $response = Container::getInstance()->make(ResponseWriter::class)->write(Output::of($this->problem), $this->problem->status);
        $response->headers->set('Content-Type', 'application/problem+json');

        return $response;
    }

    #[Override]
    public function getStatusCode(): int
    {
        return $this->problem->status;
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    public function getHeaders(): array
    {
        return [];
    }
}
