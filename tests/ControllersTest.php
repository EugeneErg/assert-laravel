<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests;

use EugeneErg\AssertLaravel\AssertServiceProvider;
use EugeneErg\AssertLaravel\Http\Reply;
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
use EugeneErg\AssertHttp\Formats\Form;
use EugeneErg\AssertLaravel\Errors;
use EugeneErg\AssertLaravel\Http\RequestReader;
use ReflectionException;
use Throwable;

/**
 * @internal
 */
#[CoversClass(AssertServiceProvider::class)]
#[CoversClass(Reply::class)]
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
    public function testAnInvalidRequestIsTheValidationExceptionOfLaravel(): void
    {
        $this->request('/orders/0?page=x', '0');

        try {
            $this->app->make(ShowOrder::class);
            self::fail('an id of 0');
        } catch (Throwable $exception) {
            self::assertInstanceOf(ValidationException::class, $exception);
            self::assertSame(['path.id' => ['path.id must be greater than 0'], 'query.page' => ['query.page must be of type int, string given']], $exception->errors());
        }
    }

    /**
     * @throws BindingResolutionException
     */
    public function testAnUnreadableRequestIs400(): void
    {
        $this->app->instance(Request::class, Request::create('/orders/7', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: '{'));

        $this->expectException(BadRequestHttpException::class);

        $this->app->make(ShowOrder::class);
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

    private function request(string $uri, string $id): void
    {
        $request = Request::create($uri, server: ['HTTP_X_REQUEST_ID' => 'r']);
        $route = (new Route('GET', '/orders/{id}', static fn(): null => null))->bind($request);
        $route->setParameter('id', $id);
        $request->setRouteResolver(static fn(): Route => $route);
        $this->app->instance(Request::class, $request);
    }
}
