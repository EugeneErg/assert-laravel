<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests;

use EugeneErg\AssertHttp\Attributes\Responds;
use EugeneErg\AssertLaravel\AssertServiceProvider;
use EugeneErg\AssertLaravel\Http\Action;
use EugeneErg\AssertLaravel\Http\CallableDispatcher;
use EugeneErg\AssertLaravel\Http\ControllerDispatcher;
use EugeneErg\AssertLaravel\Http\ProblemException;
use EugeneErg\AssertLaravel\Http\Responder;
use EugeneErg\AssertLaravel\Http\ResponseWriter;
use EugeneErg\AssertLaravel\Tests\Fixtures\Line;
use EugeneErg\AssertLaravel\Tests\Fixtures\Handler;
use EugeneErg\AssertLaravel\Tests\Fixtures\Missing;
use EugeneErg\AssertLaravel\Tests\Fixtures\TypedController;
use Illuminate\Container\Container;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Routing\Contracts\CallableDispatcher as DispatchesCallables;
use Illuminate\Routing\Contracts\ControllerDispatcher as Dispatches;
use Illuminate\Routing\Router;
use LogicException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use EugeneErg\AssertHttp\Attributes\Status;
use EugeneErg\AssertHttp\Problems\Failure;
use Illuminate\Routing\Route;
use Illuminate\Routing\Controller;

/**
 * @internal
 */
#[CoversClass(AssertServiceProvider::class)]
#[CoversClass(ControllerDispatcher::class)]
#[CoversClass(CallableDispatcher::class)]
#[CoversClass(Responder::class)]
#[CoversClass(Action::class)]
#[UsesClass(ResponseWriter::class)]
#[UsesClass(ProblemException::class)]
final class AnswersTest extends TestCase
{
    private Container $app;

    private Router $router;

    #[Override]
    protected function setUp(): void
    {
        $this->app = new Container();
        Container::setInstance($this->app);
        $this->app->singleton(DispatchesCallables::class, static fn(Container $app): DispatchesCallables => new \Illuminate\Routing\CallableDispatcher($app));
        (new AssertServiceProvider($this->app))->register(); // @phpstan-ignore argument.type (a container is all the provider uses)
        $this->router = new Router(new Dispatcher($this->app), $this->app);
    }

    #[Override]
    protected function tearDown(): void
    {
        Container::setInstance(null);
    }

    /**
     * @param array{class-string, string}|class-string $action
     *
     * @throws Throwable
     */
    #[DataProvider('provideAControllerOfAReturnTypeCases')]
    public function testAControllerOfAReturnType(array|string $action, int $status, string $content): void
    {
        $this->router->get('/r', $action);
        $response = $this->router->dispatch(Request::create('/r'));

        self::assertSame([$status, $content], [$response->getStatusCode(), $response->getContent()]);
    }

    /**
     * @return iterable<string, array{array{class-string, string}|class-string, int, string}>
     */
    public static function provideAControllerOfAReturnTypeCases(): iterable
    {
        yield 'its data' => [[TypedController::class, 'show'], 200, '{"sku":"A","qty":1}'];

        yield 'its status' => [[TypedController::class, 'create'], 201, '{"sku":"A","qty":1}'];

        yield 'void' => [[TypedController::class, 'delete'], 204, ''];

        yield 'one of its classes' => [[TypedController::class, 'other'], 200, '{"note":null}'];

        yield 'invokable' => [TypedController::class, 200, '{"sku":"A","qty":1}'];

        yield 'a response of Laravel' => [[TypedController::class, 'legacy'], 202, 'legacy'];

        yield 'what Laravel writes itself' => [[TypedController::class, 'model'], 200, '{"a":1}'];
    }

    /**
     * @throws Throwable
     */
    public function testAClosure(): void
    {
        $this->router->get('/typed', #[Status(202)] static fn(): Line => new Line('A', 1));
        $this->router->get('/declared', #[Responds(status: 204)] static fn(): string => 'as it is');
        $this->router->get('/declared-void', #[Responds(status: 204)] static function (): void {});

        self::assertSame(
            [[202, '{"sku":"A","qty":1}'], [200, 'as it is'], [200, '']],
            array_map(fn(string $uri): array => [($response = $this->router->dispatch(Request::create($uri)))->getStatusCode(), $response->getContent()], ['/typed', '/declared', '/declared-void']),
        );
    }

    /**
     * @throws LogicException
     */
    public function testAnActionOfNothing(): void
    {
        self::assertSame('as it is', (new Responder())->answer(new Route('GET', '/r', ['uses' => 'App\Nowhere@none']), 'as it is'));
    }

    /**
     * @throws Throwable
     */
    public function testTheDispatcherOfTheApplicationKept(): void
    {
        $app = new Container();
        $inner = new class implements Dispatches {
            #[Override]
            public function dispatch(Route $route, $controller, $method): mixed
            {
                return new Line('B', 2);
            }

            /**
             * @return list<string>
             */
            #[Override]
            public function getMiddleware($controller, $method): array
            {
                return ['inner'];
            }
        };
        $app->instance(Dispatches::class, $inner);
        (new AssertServiceProvider($app))->register(); // @phpstan-ignore argument.type (a container is all the provider uses)
        $dispatcher = $app->make(Dispatches::class);
        $route = (new Route('GET', '/r', [TypedController::class, 'show']))->setContainer($app);

        self::assertInstanceOf(ControllerDispatcher::class, $dispatcher);
        self::assertSame(['inner'], $dispatcher->getMiddleware(new class extends Controller {}, 'show'));
        self::assertSame('{"sku":"B","qty":2}', self::content($dispatcher->dispatch($route, new TypedController(), 'show')));
    }

    /**
     * @throws BindingResolutionException
     * @throws LogicException
     */
    public function testAFailureIsItsProblemNotReported(): void
    {
        $handler = new class extends Handler {
            /** @var list<callable(Missing): mixed> */
            public array $renderables = [];

            /** @var list<string> */
            public array $ignored = [];

            /**
             * @param callable(Missing): mixed $render
             */
            public function renderable(callable $render): void
            {
                $this->renderables[] = $render;
            }

            public function dontReport(string $class): void
            {
                $this->ignored[] = $class;
            }
        };
        $this->app->instance(ExceptionHandler::class, $handler);
        (new AssertServiceProvider($this->app))->boot(); // @phpstan-ignore argument.type (a container is all the provider uses)
        $this->app->make(ExceptionHandler::class);
        $response = ($handler->renderables[0] ?? static fn(): null => null)(new Missing('No line 7'));

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(
            [404, 'application/problem+json', '{"title":"Not Found","status":404,"type":"about:blank","detail":"No line 7"}'],
            [$response->getStatusCode(), $response->headers->get('Content-Type'), $response->getContent()],
        );
        self::assertSame([Failure::class], $handler->ignored);
    }

    /**
     * @throws BindingResolutionException
     */
    public function testAHandlerOfNeither(): void
    {
        $this->app->instance(ExceptionHandler::class, $handler = new class extends Handler {});
        (new AssertServiceProvider($this->app))->boot(); // @phpstan-ignore argument.type (a container is all the provider uses)

        self::assertSame($handler, $this->app->make(ExceptionHandler::class));
    }

    private static function content(mixed $response): string|false|null
    {
        return $response instanceof Response ? $response->getContent() : null;
    }
}
