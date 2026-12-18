<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests;

use EugeneErg\AssertHttp\Attributes\Responds;
use EugeneErg\AssertHttp\Decoders;
use EugeneErg\AssertHttp\Formats\Text;
use EugeneErg\AssertLaravel\Http\Action;
use EugeneErg\AssertLaravel\Http\RequestReader;
use EugeneErg\AssertLaravel\Http\ResponseWriter;
use EugeneErg\AssertLaravel\OpenApi\Described;
use EugeneErg\AssertLaravel\OpenApi\RouteDescriber;
use EugeneErg\AssertLaravel\Tests\Fixtures\OrderController;
use EugeneErg\AssertLaravel\Tests\Fixtures\ProfileController;
use EugeneErg\AssertLaravel\Tests\Fixtures\ShowOrder;
use EugeneErg\AssertLaravel\Tests\Fixtures\Line;
use EugeneErg\AssertLaravel\Tests\Fixtures\TypedController;
use EugeneErg\AssertHttp\Problems\Problem;
use EugeneErg\AssertLaravel\Tests\Fixtures\Upload;
use EugeneErg\AssertOpenApi\Http\Access;
use EugeneErg\AssertOpenApi\Http\ErrorFormat;
use EugeneErg\AssertOpenApi\Http\Requirement;
use EugeneErg\AssertOpenApi\Http\ResponseDescription;
use EugeneErg\AssertOpenApi\Http\RouteDescription;
use Illuminate\Routing\Route;
use EugeneErg\AssertHttp\Input;
use EugeneErg\AssertHttp\ReadsRequests;
use Illuminate\Http\Request;
use LogicException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use EugeneErg\AssertLaravel\Tests\Fixtures\AppAuthenticate;
use EugeneErg\AssertLaravel\Tests\Fixtures\GuardedController;
use EugeneErg\AssertLaravel\Tests\Fixtures\LegacyController;
use Illuminate\Auth\Middleware\AuthenticateWithBasicAuth;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Routing\Router;

/**
 * @internal
 */
#[CoversClass(RouteDescriber::class)]
#[CoversClass(Described::class)]
#[CoversClass(RequestReader::class)]
#[CoversClass(ResponseWriter::class)]
#[UsesClass(Action::class)]
final class RouteDescriberTest extends TestCase
{
    private const array CONSUMES = ['application/json', 'application/x-www-form-urlencoded'];

    public function testARoute(): void
    {
        $route = (new Route(['GET', 'HEAD'], 'orders/{id}', ['uses' => OrderController::class . '@show']))->name('orders.show')->where('id', '\d+');

        self::assertEquals(new Described([new RouteDescription(
            '/orders/{id}',
            ['get'],
            'orders.show',
            ShowOrder::class,
            self::CONSUMES,
            ['id' => '{^(?:\d+)$}sDu'],
            [new ResponseDescription(201, ShowOrder::class, 'application/json'), new ResponseDescription(404)],
            tags: ['Order'],
        )], []), (new RouteDescriber())->describe([$route]));
    }

    public function testOptionalVariablesAtTheEnd(): void
    {
        $route = (new Route(['GET'], 'blog/{page?}/{sort?}', ['uses' => ProfileController::class]))->name('blog')->where(['page' => '\d+', 'sort' => 'a|b']);

        self::assertSame(
            [['/blog/{page}/{sort}', ['page' => '{^(?:\d+)$}sDu', 'sort' => '{^(?:a|b)$}sDu']], ['/blog/{page}', ['page' => '{^(?:\d+)$}sDu']], ['/blog', []]],
            array_map(static fn(RouteDescription $route): array => [$route->path, $route->requirements], (new RouteDescriber())->describe([$route])->routes),
        );
    }

    public function testPaths(): void
    {
        self::assertSame(['/{page}', '/'], self::paths('{page?}'));
        self::assertSame(['/'], self::paths('/'));
        self::assertSame(['/{a}/b'], self::paths('{a?}/b'));
        self::assertSame(['/x/{pid}/{ids}/{id}', '/x/{pid}/{ids}'], self::paths('x/{pid}/{ids}/{id?}'));
    }

    public function testRequirementsOfTheVariablesOfAPath(): void
    {
        $route = (new Route(['GET'], 'x/{pid}/{ids}/{id?}', ['uses' => ProfileController::class]))->name('x')->where(['pid' => 'a', 'ids' => 'b', 'id' => 'c']);

        self::assertSame([['pid' => '{^(?:a)$}sDu', 'ids' => '{^(?:b)$}sDu', 'id' => '{^(?:c)$}sDu'], ['pid' => '{^(?:a)$}sDu', 'ids' => '{^(?:b)$}sDu']], array_map(static fn(RouteDescription $route): array => $route->requirements, (new RouteDescriber())->describe([$route])->routes));
    }

    public function testMethodsAndNames(): void
    {
        $described = (new RouteDescriber())->describe([
            (new Route(['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], 'any', ['uses' => ProfileController::class]))->name('any'),
            (new Route(['HEAD'], 'head', ['uses' => ProfileController::class]))->name('head'),
            (new Route(['HEAD', 'GET'], 'head-first', ['uses' => ProfileController::class]))->name('head-first'),
            new Route(['POST', 'PUT'], 'nameless', ['uses' => ProfileController::class]),
            (new Route(['PATCH'], 'cached', ['uses' => ProfileController::class]))->name('generated::11R8ZSB2KhiLpHZC'),
            (new Route(['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'], 'almost', ['uses' => ProfileController::class]))->name('almost'),
        ]);

        self::assertSame([['head'], ['get'], ['post', 'put'], ['patch'], ['get', 'post', 'put', 'patch', 'delete']], array_map(static fn(RouteDescription $route): array => $route->methods, $described->routes));
        self::assertSame(['head', 'head-first', null, null, 'almost'], array_map(static fn(RouteDescription $route): ?string => $route->name, $described->routes));
        self::assertSame([
            'The route any answers any method: give it the methods it answers to describe it.',
            ProfileController::class . '@__invoke has no name, the id of its operation: give it one by ->name().',
            ProfileController::class . '@__invoke has no name, the id of its operation: give it one by ->name().',
        ], $described->warnings);
    }

    public function testActions(): void
    {
        $described = (new RouteDescriber())->describe([
            (new Route(['GET'], 'bare', ['uses' => OrderController::class . '@bare']))->name('bare'),
            (new Route(['GET'], 'invokable', ['uses' => ProfileController::class]))->name('invokable'),
            (new Route(['GET'], 'closure', #[Responds(status: 204)] static fn(): null => null))->name('closure'),
            (new Route(['GET'], 'undeclared', static fn(): null => null))->name('undeclared'),
        ]);

        self::assertSame([['invokable', ['Profile']], ['closure', []]], array_map(static fn(RouteDescription $route): array => [$route->name, $route->tags], $described->routes));
    }

    public function testAnswersOfTheReturnTypeAndFailuresOfThrows(): void
    {
        $described = (new RouteDescriber())->describe([
            (new Route(['GET'], 'show', ['uses' => TypedController::class . '@show']))->name('show'),
            (new Route(['POST'], 'create', ['uses' => TypedController::class . '@create']))->name('create'),
            (new Route(['DELETE'], 'delete', ['uses' => TypedController::class . '@delete']))->name('delete'),
            (new Route(['GET'], 'invokable', ['uses' => TypedController::class]))->name('invokable'),
            (new Route(['GET'], 'legacy', ['uses' => TypedController::class . '@legacy']))->name('legacy'),
            (new Route(['GET'], 'model', ['uses' => TypedController::class . '@model']))->name('model'),
            (new Route(['GET'], 'closure', static fn(): Line => new Line('A', 1)))->name('closure'),
        ]);

        self::assertEquals(
            [
                'show' => [
                    new ResponseDescription(200, Line::class, 'application/json'),
                    new ResponseDescription(404, Problem::class, 'application/problem+json'),
                    new ResponseDescription(409, Problem::class, 'application/problem+json'),
                ],
                'create' => [new ResponseDescription(201, Line::class, 'application/json')],
                'delete' => [new ResponseDescription(204)],
                'invokable' => [new ResponseDescription(200, Line::class, 'application/json')],
                'closure' => [new ResponseDescription(200, Line::class, 'application/json')],
            ],
            array_combine(
                array_map(static fn(RouteDescription $route): string => (string) $route->name, $described->routes),
                array_map(static fn(RouteDescription $route): array => $route->responses, $described->routes),
            ),
        );
    }

    public function testTheMediaTypesAndTheErrors(): void
    {
        $described = (new RouteDescriber(errors: ErrorFormat::Laravel, reader: new RequestReader((new Decoders())->with('text/csv', new Fixtures\Csv())), writer: new ResponseWriter(new Text())))->describe([
            (new Route(['POST'], 'upload', ['uses' => ProfileController::class . '@upload']))->name('upload'),
            (new Route(['GET'], 'orders/{id}', ['uses' => OrderController::class . '@show']))->name('show'),
        ]);
        $upload = $described->routes[0] ?? null;
        $show = $described->routes[1] ?? null;

        self::assertNotNull($upload);
        self::assertNotNull($show);
        self::assertSame([Upload::class, ['multipart/form-data'], ErrorFormat::Laravel], [$upload->request, $upload->consumes, $upload->errors]);
        self::assertSame(['text/csv', ...self::CONSUMES], $show->consumes);
        self::assertSame(['text/plain; charset=utf-8', null], array_map(static fn(ResponseDescription $response): ?string => $response->mediaType, $show->responses));
    }

    /**
     * The middleware as the router runs it: of the controller, of groups, of aliases of the application.
     */
    public function testAccessOfTheRouter(): void
    {
        $app = new Container();
        $router = new Router(new Dispatcher($app), $app);
        $router->aliasMiddleware('auth', AppAuthenticate::class);
        $router->aliasMiddleware('auth.basic', AuthenticateWithBasicAuth::class);
        $router->aliasMiddleware('can', Authorize::class);
        $router->middlewareGroup('admin', ['auth:web', 'can:admin']);
        $router->get('show', [GuardedController::class, 'show'])->name('show');
        $router->get('edit', [GuardedController::class, 'edit'])->name('edit');
        $router->get('open', [GuardedController::class, 'open'])->name('open');
        $router->get('admin', [ProfileController::class, '__invoke'])->middleware('admin')->name('admin');
        $router->get('legacy', [LegacyController::class, 'show'])->name('legacy');
        $router->get('basic', [ProfileController::class, '__invoke'])->middleware('auth.basic')->name('basic');
        $router->get('without', [GuardedController::class, 'show'])->withoutMiddleware('auth:sanctum')->name('without');
        $described = (new RouteDescriber(['web' => 'session', 'sanctum' => 'bearer', 'api' => 'key'], router: $router))->describe($router->getRoutes()->getRoutes());

        self::assertEquals(
            [
                'show' => new Access([new Requirement('bearer')]),
                'edit' => new Access([new Requirement('bearer')], true),
                'open' => null,
                'admin' => new Access([new Requirement('session')], true),
                'legacy' => new Access([new Requirement('key')]),
                'basic' => new Access([new Requirement('session')]),
                'without' => null,
            ],
            array_combine(
                array_map(static fn(RouteDescription $route): string => (string) $route->name, $described->routes),
                array_map(static fn(RouteDescription $route): ?Access => $route->access, $described->routes),
            ),
        );
    }

    public function testAccess(): void
    {
        $route = static fn(string ...$middleware): Route => (new Route(['GET'], 'r', ['uses' => ProfileController::class]))->name('r')->middleware($middleware);
        $described = (new RouteDescriber(['web' => 'session', 'sanctum' => 'bearer', 'api' => 'key', 'odd:guard' => 'odd']))->describe([
            $route('auth', 'throttle:60'),
            $route('auth:odd:guard'),
            $route('auth:sanctum,api', 'can:update,post'),
            $route('Illuminate\Auth\Middleware\Authenticate:sanctum', 'Illuminate\Auth\Middleware\Authorize:view'),
            $route('throttle:60', 'web'),
            $route('auth:sanctum', 'auth:sanctum'),
            $route('auth:sanctum', 'auth:api')->withoutMiddleware('auth:sanctum'),
            $route('auth:sanctum', 'auth:sanctum,api'),
            $route('auth.basic', 'Illuminate\Auth\Middleware\AuthenticateWithBasicAuth:api,email'),
            (new Route(['GET'], 'g', ['uses' => GuardedController::class . '@edit']))->name('g'),
        ]);

        self::assertEquals([
            new Access([new Requirement('session')]),
            new Access([new Requirement('odd')]),
            new Access([new Requirement('bearer'), new Requirement('key')], true),
            new Access([new Requirement('bearer')], true),
            null,
            new Access([new Requirement('bearer')]),
            new Access([new Requirement('key')]),
            new Access([new Requirement('bearer'), new Requirement('key')]),
            new Access([new Requirement('session'), new Requirement('key')]),
            new Access([new Requirement('bearer')], true),
        ], array_map(static fn(RouteDescription $route): ?Access => $route->access, $described->routes));
        self::assertSame([], $described->warnings);
    }

    public function testAGuardOfNoScheme(): void
    {
        $this->expectExceptionObject(new LogicException(
            "The route admin is behind the guard admin, which no security scheme is given for: give the guard its scheme.\n"
            . 'The route other is behind the guard other, which no security scheme is given for: give the guard its scheme.',
        ));

        (new RouteDescriber(['sanctum' => 'bearer']))->describe([
            (new Route(['GET'], 'a', ['uses' => ProfileController::class]))->name('admin')->middleware('auth:admin,sanctum'),
            (new Route(['GET'], 'b', ['uses' => ProfileController::class]))->name('open'),
            (new Route(['GET'], 'c', ['uses' => ProfileController::class]))->name('other')->middleware('auth:other'),
        ]);
    }

    public function testTheSummaryAndTheDescription(): void
    {
        $described = (new RouteDescriber())->describe([
            (new Route(['GET'], 'a', ['uses' => ProfileController::class]))->name('a'),
            (new Route(
                ['GET'],
                'b',
                /**
                 * Pings.
                 *
                 * Answers nothing.
                 */
                #[Responds(status: 204)]
                static fn(): null => null,
            ))->name('b'),
        ]);

        self::assertSame(
            [['Answers nothing at all.', null], ['Pings.', 'Answers nothing.']],
            array_map(static fn(RouteDescription $route): array => [$route->summary, $route->description], $described->routes),
        );
    }

    public function testTheMultipartOfAReaderOnlyForFiles(): void
    {
        $reader = new
        /**
         * @implements ReadsRequests<Request>
         */
        class implements ReadsRequests {
            #[Override]
            public function read(object $request, array $path = []): Input
            {
                throw new LogicException('not read');
            }

            #[Override]
            public function consumes(): array
            {
                return ['multipart/form-data', 'application/json'];
            }
        };
        $route = (new Route(['GET'], 'r', ['uses' => ProfileController::class]))->name('r');

        self::assertSame(['application/json'], (new RouteDescriber(reader: $reader))->describe([$route])->routes[0]->consumes ?? null);
    }

    public function testTheDefaultGuard(): void
    {
        $route = (new Route(['GET'], 'r', ['uses' => ProfileController::class]))->name('r')->middleware('auth');

        self::assertEquals(new Access([new Requirement('bearer')]), (new RouteDescriber(['api' => 'bearer'], 'api'))->describe([$route])->routes[0]->access ?? null);
    }

    /**
     * @return list<string>
     */
    private static function paths(string $uri): array
    {
        return array_map(static fn(RouteDescription $route): string => $route->path, (new RouteDescriber())->describe([(new Route(['GET'], $uri, ['uses' => ProfileController::class]))->name('r')])->routes);
    }
}
