<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel;

use EugeneErg\AssertHttp\Attributes\FromRequest;
use EugeneErg\AssertHttp\Problems\Problem;
use EugeneErg\AssertHttp\UnreadableInput;
use EugeneErg\AssertLaravel\Http\ProblemException;
use EugeneErg\AssertLaravel\OpenApi\DocumentCommand;
use EugeneErg\AssertOpenApi\Http\DocumentBuilder;
use Illuminate\Console\Command;
use EugeneErg\AssertLaravel\Http\Responder;
use EugeneErg\AssertLaravel\Http\ResponseWriter;
use EugeneErg\AssertLaravel\Http\RequestReader;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Override;
use ReflectionClass;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * A class marked #[FromRequest] is what the container gives a controller that asks for one: read from the request
 * and checked. A violation (422) and a body not in its format (400) are a ProblemException, answered as a Problem in
 * application/problem+json; with the configuration "assert.errors" of "laravel", the ValidationException of Laravel
 * and a BadRequestHttpException, written as Laravel writes them. Discovered by Laravel; bind a RequestReader of your
 * own to read your formats.
 */
final class AssertServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {
        $this->app->bind(Responder::class, static fn(Container $app): Responder => new Responder(
            $app->make(ResponseWriter::class),
            self::config($app, 'app.debug', false) === true,
        ));
        $this->app->beforeResolving(static function (string $class, array $parameters, Container $app): void {
            if (!class_exists($class) || $app->bound($class) || (new ReflectionClass($class))->getAttributes(FromRequest::class) === []) {
                return;
            }

            $app->bind($class, static function (Container $app) use ($class): object {
                $native = self::config($app, 'assert.errors', 'problem') === 'laravel';

                try {
                    return $app->make(RequestReader::class)->read($app->make(Request::class))->hydrate(
                        $class,
                        $native ? Errors::exception() : static fn(array $violations, Problem $problem): ProblemException => new ProblemException($problem),
                    );
                } catch (UnreadableInput $exception) {
                    throw $native
                        ? new BadRequestHttpException($exception->getMessage(), $exception)
                        : new ProblemException(Problem::unreadable($exception->getMessage()), $exception);
                }
            });
        });
    }

    /**
     * The command assert:openapi, when the bridge and the console are there.
     */
    public function boot(): void
    {
        if (class_exists(DocumentBuilder::class) && class_exists(Command::class)) {
            $this->commands([DocumentCommand::class]);
        }
    }

    /**
     * A value of the configuration of the application; the default when it has none.
     *
     * @throws BindingResolutionException a configuration the container cannot build
     */
    private static function config(Container $app, string $key, mixed $default): mixed
    {
        $config = $app->bound('config') ? $app->make('config') : null;

        return $config instanceof Repository ? $config->get($key, $default) : $default;
    }
}
