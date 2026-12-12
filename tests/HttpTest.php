<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests;

use EugeneErg\Assert\ValidationException;
use EugeneErg\AssertHttp\Decoders;
use EugeneErg\AssertHttp\Formats\Text;
use EugeneErg\AssertHttp\Output;
use EugeneErg\AssertHttp\UnreadableInput;
use EugeneErg\AssertLaravel\Http\ClientRequestWriter;
use EugeneErg\AssertLaravel\Http\ClientResponseReader;
use EugeneErg\AssertLaravel\Http\RequestReader;
use EugeneErg\AssertLaravel\Http\ResponseWriter;
use EugeneErg\AssertLaravel\Http\UploadedFiles;
use EugeneErg\AssertLaravel\Tests\Fixtures\Csv;
use EugeneErg\AssertLaravel\Tests\Fixtures\ShowOrder;
use Exception;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use GuzzleHttp\Promise\PromiseInterface;
use SplFileInfo;
use stdClass;
use EugeneErg\Assert\Assert;
use Symfony\Component\HttpFoundation\File\Exception\FileException;

/**
 * @internal
 */
#[CoversClass(RequestReader::class)]
#[CoversClass(ResponseWriter::class)]
#[CoversClass(ClientRequestWriter::class)]
#[CoversClass(ClientResponseReader::class)]
#[CoversClass(UploadedFiles::class)]
final class HttpTest extends TestCase
{
    /**
     * @throws UnreadableInput
     * @throws ValidationException
     */
    public function testARequestBecomesAnObject(): void
    {
        $request = Request::create('/orders/7?page=2', 'POST', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_REQUEST_ID' => 'r'], cookies: ['session' => 's', 'skip' => ['x']], content: '{"note": "n"}');
        $route = (new Route('POST', '/orders/{id}/{model?}', static fn(): null => null))->bind($request);
        $route->setParameter('id', '7');
        $route->setParameter('model', new stdClass());
        $request->setRouteResolver(static fn(): Route => $route);
        $request->headers->set('X-None', [null, 'a']); // @phpstan-ignore argument.type (a null the bag holds, as all() says it may)
        $input = (new RequestReader())->read($request);

        self::assertEquals(new ShowOrder(7, 'r', 2, 's', 'n'), $input->hydrate(ShowOrder::class));
        self::assertSame(['id' => '7'], $input->path);
        self::assertSame(['a'], $input->headers['x-none'] ?? null);
        self::assertSame(['session' => 's'], $input->cookies);
        self::assertFalse($input->textual);
        self::assertSame(['id' => '8'], (new RequestReader())->read($request, ['id' => '8'])->path);
        self::assertSame([], (new RequestReader())->read(Request::create('/'))->path);
    }

    /**
     * @throws UnreadableInput
     */
    public function testAFormWithFiles(): void
    {
        $file = UploadedFile::fake()->create('photo.jpg', 1);
        $request = Request::create('/', 'POST', ['chat_id' => '5', 'nested' => ['a' => '1']], files: ['p1' => $file, 'nested' => ['b' => $file]], server: ['CONTENT_TYPE' => 'multipart/form-data; boundary=x']);
        $input = (new RequestReader())->read($request);

        self::assertSame(['chat_id' => '5', 'nested' => ['a' => '1', 'b' => $file], 'p1' => $file], $input->body);
        self::assertTrue($input->textual);
        self::assertSame(['p1' => $file, 'nested' => ['b' => $file]], $input->files);
    }

    /**
     * @throws UnreadableInput
     */
    public function testOtherBodies(): void
    {
        $text = (new RequestReader())->read(Request::create('/', 'POST', server: ['CONTENT_TYPE' => 'text/plain'], content: 'hi'));
        $request = Request::create('/');
        $request->headers->remove('Content-Type');
        $none = (new RequestReader())->read($request);
        $csv = (new RequestReader((new Decoders())->with('text/csv', new Csv())))->read(Request::create('/', 'POST', server: ['CONTENT_TYPE' => 'text/csv'], content: 'a;b'));

        self::assertSame(['hi', true, null, false, ['a', 'b']], [$text->body, $text->textual, $none->body, $none->textual, $csv->body]);
    }

    /**
     * @throws UnreadableInput
     */
    public function testABadBody(): void
    {
        $this->expectException(UnreadableInput::class);

        (new RequestReader())->read(Request::create('/', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: '{'));
    }

    public function testAResponse(): void
    {
        $response = (new ResponseWriter())->write(new Output(headers: ['X-A' => ['1']], cookies: ['a' => 'x y'], body: ['note' => 'n']), 201);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('1', $response->headers->get('X-A'));
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertSame('{"note":"n"}', $response->getContent());
        self::assertSame([['a', 'x y']], array_map(static fn($cookie): array => [$cookie->getName(), $cookie->getValue()], $response->headers->getCookies()));
        self::assertSame('hi', (new ResponseWriter(new Text()))->write(new Output(body: 'hi'))->getContent());

        $empty = (new ResponseWriter())->write(new Output());

        self::assertSame([200, '', false], [$empty->getStatusCode(), $empty->getContent(), $empty->headers->has('Content-Type')]);
    }

    /**
     * @throws Exception
     */
    public function testAnApiCalledAndItsAnswer(): void
    {
        $http = new Factory();
        $http->fake(static fn(): PromiseInterface => Factory::response('{"title": "No"}', 404, ['Content-Type' => 'application/problem+json']));
        $response = (new ClientRequestWriter($http))->write(Output::of(new ShowOrder(7, 'r', 2, 's', 'n')), 'POST', 'https://api.test/orders/{id}');
        $answer = (new ClientResponseReader())->read($response);
        [[$sent]] = $http->recorded();

        self::assertInstanceOf(ClientRequest::class, $sent);
        self::assertSame(['POST', 'https://api.test/orders/7?page=2', '{"note":"n"}', ['r'], ['session=s'], ['application/json']], [$sent->method(), $sent->url(), $sent->body(), $sent->header('X-Request-Id'), $sent->header('Cookie'), $sent->header('Content-Type')]);
        self::assertSame(['title' => 'No'], $answer->body);
        self::assertSame(['application/problem+json'], $answer->headers['content-type'] ?? null);
        self::assertFalse($answer->textual);
    }

    /**
     * @throws Exception
     */
    public function testNoBodyAndOtherFormats(): void
    {
        $http = new Factory();
        $http->fake(static fn(): PromiseInterface => Factory::response('a;b', 200, ['Content-Type' => 'text/csv']));
        $response = (new ClientRequestWriter($http, new Text()))->write(new Output(), 'GET', 'https://api.test/');
        [[$sent]] = $http->recorded();

        self::assertInstanceOf(ClientRequest::class, $sent);
        self::assertSame(['', []], [$sent->body(), $sent->header('Content-Type')]);
        self::assertSame(['a', 'b'], (new ClientResponseReader((new Decoders())->with('text/csv', new Csv())))->read($response)->body);
        self::assertTrue((new ClientResponseReader())->read($response)->textual);
    }

    public function testUploadedFilesByTheNameTheyCameWith(): void
    {
        $file = UploadedFile::fake()->create('photo.jpg', 1);

        self::assertSame(['photo.jpg', null], [(UploadedFiles::name())($file), (UploadedFiles::name())(new SplFileInfo(__FILE__))]);
        self::assertStringContainsString('filename="photo.jpg"', UploadedFiles::multipart('B')->encode(['f' => $file]));
        self::assertSame('B', UploadedFiles::multipart('B')->boundary);
        self::assertNotSame('', UploadedFiles::multipart()->boundary);
    }

    /**
     * @throws FileException
     */
    public function testAssertReadsTheNameAnUploadedFileCameWith(): void
    {
        $file = UploadedFile::fake()->create('photo.jpg', 1);

        self::assertTrue(Assert::extension(Assert::value(), ['jpg'])->validate($file));
        self::assertFalse(Assert::extension(Assert::value(), ['php'])->validate($file));
    }
}
