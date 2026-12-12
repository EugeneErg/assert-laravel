<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel;

use EugeneErg\AssertHttp\Attributes\FromRequest;
use EugeneErg\AssertHttp\UnreadableInput;
use EugeneErg\AssertLaravel\Http\RequestReader;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Override;
use ReflectionClass;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * A class marked #[FromRequest] is what the container gives a controller that asks for one: read from the request
 * and checked, a violation the ValidationException of Laravel (a 422), a body not in its format a 400. Discovered by
 * Laravel; bind a RequestReader of your own to read your formats.
 */
final class AssertServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {
        $this->app->beforeResolving(static function (string $class, array $parameters, Container $app): void {
            if (!class_exists($class) || $app->bound($class) || (new ReflectionClass($class))->getAttributes(FromRequest::class) === []) {
                return;
            }

            $app->bind($class, static function (Container $app) use ($class): object {
                try {
                    return $app->make(RequestReader::class)->read($app->make(Request::class))->hydrate($class, Errors::exception());
                } catch (UnreadableInput $exception) {
                    throw new BadRequestHttpException($exception->getMessage(), $exception);
                }
            });
        });
    }
}
