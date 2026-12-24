<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests;

use Closure;
use EugeneErg\AssertHttp\Problems\Error;
use EugeneErg\AssertHttp\Problems\Problem;
use EugeneErg\AssertHttp\UnreadableInput;
use EugeneErg\AssertLaravel\AssertServiceProvider;
use EugeneErg\AssertLaravel\Http\ProblemException;
use EugeneErg\AssertLaravel\Tests\Fixtures\OrderController;
use EugeneErg\AssertHttp\Attributes\Responds;
use Illuminate\Config\Repository;
use Laravel\SerializableClosure\SerializableClosure;
use Laravel\SerializableClosure\UnsignedSerializableClosure;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use EugeneErg\AssertLaravel\Http\Reply;
use EugeneErg\AssertLaravel\Http\Responder;
use EugeneErg\AssertLaravel\Http\Action;
use EugeneErg\AssertLaravel\Http\ResponseWriter;
use EugeneErg\AssertLaravel\Tests\Fixtures\Line;
use EugeneErg\AssertLaravel\Tests\Fixtures\ShowOrder;
use Illuminate\Container\Container;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Validation\ValidationException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Throwable;
use EugeneErg\AssertHttp\Formats\Form;
use EugeneErg\AssertLaravel\Errors;
use EugeneErg\AssertLaravel\Http\RequestReader;
use ReflectionException;

/**
 * @internal
 */
#[CoversClass(AssertServiceProvider::class)]
#[CoversClass(Reply::class)]
#[CoversClass(Responder::class)]
#[CoversClass(Action::class)]
#[CoversClass(ProblemException::class)]
#[UsesClass(RequestReader::class)]
#[UsesClass(ResponseWriter::class)]
#[UsesClass(Errors::class)]
final class ControllersTest extends TestCase
{
    private Container $app;

    #[Override]
    protected function setUp(): void
    {
        $this->app = new Container();
        Container::setInstance($this->app);
        (new AssertServiceProvider($this->app))->register(); // @phpstan-ignore argument.type (a container is all the provider uses)
    }

    #[Override]
    protected function tearDown(): void
    {
        Container::setInstance(null);
    }

    /**
     * @throws BindingResolutionException
     */
    public function testAClassFromTheRequest(): void
    {
        $this->request('/orders/7?page=2', '7');

        self::assertEquals(new ShowOrder(7, 'r', 2), $this->app->make(ShowOrder::class));

        // the request of each time
        $this->request('/orders/8', '8');

        self::assertEquals(new ShowOrder(8, 'r'), $this->app->make(ShowOrder::class));
    }

    /**
     * @throws BindingResolutionException
     * @throws ReflectionException
     */
    public function testOtherClassesAsTheyAre(): void
    {
        $this->request('/orders/7', '7');
        $this->app->bind('name', static fn(): string => 'n');
        $this->app->bind(ShowOrder::class, static fn(): ShowOrder => new ShowOrder(1, 'bound'));

        self::assertEquals([new Line('a', 1), 'n', new ShowOrder(1, 'bound')], [$this->app->make(Line::class, ['sku' => 'a', 'qty' => 1]), $this->app->make('name'), $this->app->make(ShowOrder::class)]);
    }

    /**
     * @throws BindingResolutionException
     */
    public function testAnInvalidRequestIsAProblem(): void
    {
        $this->request('/orders/0?page=x', '0');

        try {
            $this->app->make(ShowOrder::class);
            self::fail('an id of 0');
        } catch (Throwable $exception) {
            self::assertInstanceOf(ProblemException::class, $exception);
            self::assertEquals(Problem::invalid([
                new Error('path', '/id', 'greaterThan', 'path.id must be greater than 0'),
                new Error('query', '/page', 'type', 'query.page must be of type int, string given'),
            ]), $exception->problem);
            self::assertSame([422, [], 'The request breaks the rules of its fields.', null], [$exception->getStatusCode(), $exception->getHeaders(), $exception->getMessage(), $exception->getPrevious()]);
        }
    }

    /**
     * @throws BindingResolutionException
     */
    public function testAnUnreadableRequestIsAProblemOf400(): void
    {
        $this->app->instance(Request::class, Request::create('/orders/7', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: '{'));

        try {
            $this->app->make(ShowOrder::class);
            self::fail('not JSON');
        } catch (Throwable $exception) {
            self::assertInstanceOf(ProblemException::class, $exception);
            self::assertEquals(Problem::unreadable(self::notJson()), $exception->problem);
            self::assertSame([400, self::notJson(), 0], [$exception->getStatusCode(), $exception->getMessage(), $exception->getCode()]);
            self::assertInstanceOf(UnreadableInput::class, $exception->getPrevious());
        }
    }

    /**
     * @throws BindingResolutionException
     * @throws LogicException
     */
    public function testAProblemIsItsResponse(): void
    {
        $response = (new ProblemException(Problem::invalid([new Error('path', '/id', 'greaterThan', 'path.id must be greater than 0')])))->render();

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame(
            ['title' => 'Unprocessable Content', 'status' => 422, 'type' => 'about:blank', 'detail' => 'The request breaks the rules of its fields.', 'errors' => [['in' => 'path', 'pointer' => '/id', 'code' => 'greaterThan', 'detail' => 'path.id must be greater than 0']]],
            json_decode((string) $response->getContent(), true),
        );
    }

    /**
     * @throws BindingResolutionException
     */
    public function testTheErrorsOfLaravel(): void
    {
        $this->app->instance('config', new Repository(['assert' => ['errors' => 'laravel']]));
        $this->request('/orders/0?page=x', '0');

        try {
            $this->app->make(ShowOrder::class);
            self::fail('an id of 0');
        } catch (Throwable $exception) {
            self::assertInstanceOf(ValidationException::class, $exception);
            self::assertSame(['path.id' => ['path.id must be greater than 0'], 'query.page' => ['query.page must be of type int, string given']], $exception->errors());
        }

        $this->app->instance(Request::class, Request::create('/orders/7', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: '{'));

        try {
            $this->app->make(ShowOrder::class);
            self::fail('not JSON');
        } catch (Throwable $exception) {
            self::assertInstanceOf(BadRequestHttpException::class, $exception);
            self::assertSame(self::notJson(), $exception->getMessage());
            self::assertInstanceOf(UnreadableInput::class, $exception->getPrevious());
        }
    }

    /**
     * @throws BindingResolutionException
     */
    public function testAConfigurationOfProblems(): void
    {
        $this->app->instance('config', new Repository(['assert' => ['errors' => 'problem']]));
        $this->request('/orders/0', '0');

        $this->expectException(ProblemException::class);

        $this->app->make(ShowOrder::class);
    }

    /**
     * @throws BindingResolutionException
     */
    public function testAConfigurationNotARepository(): void
    {
        $this->app->instance('config', ['assert' => ['errors' => 'laravel']]);
        $this->request('/orders/0', '0');

        $this->expectException(ProblemException::class);

        $this->app->make(ShowOrder::class);
    }

    /**
     * @param null|(Closure(): null)|string $uses
     * @param null|array<string, mixed>     $config
     *
     * @throws BindingResolutionException
     * @throws LogicException
     */
    #[DataProvider('provideTheCheckOfRepliesCases')]
    public function testTheCheckOfReplies(string|Closure|null $uses, Reply $reply, ?array $config, ?string $error): void
    {
        if ($config !== null) {
            $this->app->instance('config', new Repository($config));
        }

        $request = Request::create('/orders/7');

        if ($uses !== null) {
            $route = (new Route('GET', '/orders/{id}', static fn(): null => null))->setAction(['uses' => $uses]);
            $request->setRouteResolver(static fn(): Route => $route);
        }

        if ($error !== null) {
            $this->expectExceptionObject(new LogicException($error));
        }

        self::assertSame($reply->status, $reply->toResponse($request)->getStatusCode());
    }

    /**
     * @return iterable<string, array{null|(Closure(): null)|string, Reply, null|array<string, mixed>, ?string}>
     */
    public static function provideTheCheckOfRepliesCases(): iterable
    {
        $debug = ['app' => ['debug' => true]];
        $show = OrderController::class . '@show';

        yield 'declared' => [$show, new Reply(new ShowOrder(7, 'r'), 201), $debug, null];

        yield 'another status' => [$show, new Reply(new ShowOrder(7, 'r')), $debug, $show . ' answered ' . ShowOrder::class . ' with 200, which no #[Responds] of it declares: add #[Responds(' . ShowOrder::class . '::class, 200)].'];

        yield 'another class' => [$show, new Reply(new Line('a', 1), 201), $debug, $show . ' answered ' . Line::class . ' with 201, which no #[Responds] of it declares: add #[Responds(' . Line::class . '::class, 201)].'];

        yield 'a status without a body' => [$show, new Reply(new ShowOrder(7, 'r'), 404), $debug, $show . ' answered ' . ShowOrder::class . ' with 404, which no #[Responds] of it declares: add #[Responds(' . ShowOrder::class . '::class, 404)].'];

        yield 'nothing declared' => [OrderController::class . '@bare', new Reply(new ShowOrder(7, 'r')), $debug, OrderController::class . '@bare answered ' . ShowOrder::class . ' with 200, which no #[Responds] of it declares: add #[Responds(' . ShowOrder::class . '::class, 200)].'];

        yield 'a closure' => [static fn(): null => null, new Reply(new ShowOrder(7, 'r')), $debug, 'The closure of orders/{id} answered ' . ShowOrder::class . ' with 200, which no #[Responds] of it declares: add #[Responds(' . ShowOrder::class . '::class, 200)].'];

        yield 'a closure declaring' => [#[Responds(ShowOrder::class)] static fn(): null => null, new Reply(new ShowOrder(7, 'r')), $debug, null];

        yield 'a cached closure' => [serialize(new SerializableClosure(static fn(): null => null)), new Reply(new ShowOrder(7, 'r')), $debug, 'The closure of orders/{id} answered ' . ShowOrder::class . ' with 200, which no #[Responds] of it declares: add #[Responds(' . ShowOrder::class . '::class, 200)].'];

        yield 'a cached closure declaring' => [serialize(new SerializableClosure(#[Responds(ShowOrder::class)] static fn(): null => null)), new Reply(new ShowOrder(7, 'r')), $debug, null];

        yield 'a cached closure unsigned' => [serialize(new UnsignedSerializableClosure(static fn(): null => null)), new Reply(new ShowOrder(7, 'r')), $debug, 'The closure of orders/{id} answered ' . ShowOrder::class . ' with 200, which no #[Responds] of it declares: add #[Responds(' . ShowOrder::class . '::class, 200)].'];

        yield 'a method that is not' => [OrderController::class . '@none', new Reply(new ShowOrder(7, 'r')), $debug, null];

        yield 'not a method' => [OrderController::class, new Reply(new ShowOrder(7, 'r')), $debug, null];

        yield 'no route' => [null, new Reply(new ShowOrder(7, 'r')), $debug, null];

        yield 'not in debug' => [$show, new Reply(new ShowOrder(7, 'r')), ['app' => ['debug' => false]], null];

        yield 'a debug not true' => [$show, new Reply(new ShowOrder(7, 'r')), ['app' => ['debug' => '1']], null];

        yield 'no configuration' => [$show, new Reply(new ShowOrder(7, 'r')), null, null];
    }

    /**
     * @throws BindingResolutionException
     */
    public function testAReply(): void
    {
        $response = (new Reply(new ShowOrder(7, 'r', note: 'n'), 201))->toResponse(Request::create('/'));

        self::assertSame([201, '{"note":"n"}', 'r'], [$response->getStatusCode(), $response->getContent(), $response->headers->get('X-Request-Id')]);
        self::assertSame(200, (new Reply(new ShowOrder(1, 'r')))->status);

        $this->app->instance(ResponseWriter::class, new ResponseWriter(new Form()));

        self::assertSame('note=n', (new Reply(new ShowOrder(7, 'r', note: 'n')))->toResponse(Request::create('/'))->getContent());
    }

    /**
     * @throws LogicException
     */
    public function testARespondentNotTold(): void
    {
        $request = Request::create('/orders/7');
        $route = (new Route('GET', '/orders/{id}', static fn(): null => null))->setAction(['uses' => OrderController::class . '@bare']);
        $request->setRouteResolver(static fn(): Route => $route);

        self::assertSame(200, (new Responder())->respond(new Reply(new ShowOrder(7, 'r')), $request)->getStatusCode());
    }

    private function request(string $uri, string $id): void
    {
        $request = Request::create($uri, server: ['HTTP_X_REQUEST_ID' => 'r']);
        $route = (new Route('GET', '/orders/{id}', static fn(): null => null))->bind($request);
        $route->setParameter('id', $id);
        $request->setRouteResolver(static fn(): Route => $route);
        $this->app->instance(Request::class, $request);
    }

    /**
     * In the words of PHP: since 8.6 they tell the place too.
     */
    private static function notJson(): string
    {
        json_decode('{');

        return 'Not JSON: ' . json_last_error_msg();
    }
}
