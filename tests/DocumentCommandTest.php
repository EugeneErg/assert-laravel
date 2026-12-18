<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests;

use EugeneErg\AssertLaravel\AssertServiceProvider;
use EugeneErg\AssertLaravel\Http\Action;
use EugeneErg\AssertLaravel\Http\RequestReader;
use EugeneErg\AssertLaravel\Http\Responder;
use EugeneErg\AssertLaravel\Http\ResponseWriter;
use EugeneErg\AssertLaravel\OpenApi\Described;
use EugeneErg\AssertLaravel\OpenApi\DocumentCommand;
use EugeneErg\AssertLaravel\OpenApi\RouteDescriber;
use EugeneErg\AssertLaravel\Tests\Fixtures\AccountController;
use EugeneErg\AssertLaravel\Tests\Fixtures\TypedController;
use EugeneErg\AssertLaravel\Tests\Fixtures\ConsoleContainer;
use EugeneErg\AssertLaravel\Tests\Fixtures\OrderController;
use Illuminate\Config\Repository;
use Illuminate\Console\Application;
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Routing\Router;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Symfony\Component\Console\Output\OutputInterface;
use EugeneErg\AssertLaravel\OpenApi\BaseDocument;
use EugeneErg\AssertLaravel\OpenApi\YamlDecoder;
use Illuminate\Contracts\Container\BindingResolutionException;
use Symfony\Component\Console\Exception\ExceptionInterface;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * @internal
 */
#[CoversClass(DocumentCommand::class)]
#[CoversClass(AssertServiceProvider::class)]
#[UsesClass(RouteDescriber::class)]
#[UsesClass(Described::class)]
#[UsesClass(RequestReader::class)]
#[UsesClass(ResponseWriter::class)]
#[UsesClass(Responder::class)]
#[UsesClass(Action::class)]
#[CoversClass(BaseDocument::class)]
#[CoversClass(YamlDecoder::class)]
final class DocumentCommandTest extends TestCase
{
    /** an older document: the route account described anew, with a schema only it needed, a path the routes have not */
    private const string LEGACY = <<<'JSON'
        {
            "openapi": "3.1.0",
            "info": {"title": "Old", "version": "1"},
            "paths": {
                "/api/account": {
                    "get": {"responses": {"200": {"description": "Old", "content": {"application/json": {"schema": {"$ref": "#/components/schemas/OldAccount"}}}}}},
                    "post": {"responses": {"204": {"description": "Made"}}}
                },
                "/legacy": {"get": {"responses": {"204": {"description": "Gone"}}}}
            },
            "info": {"title": "Old twice, which JSON reads and YAML does not", "version": "1"},
            "components": {"schemas": {"OldAccount": {"type": "object"}}}
        }
        JSON;

    private string $directory = '';

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/assert-laravel-' . uniqid();
    }

    #[Override]
    protected function tearDown(): void
    {
        $files = glob($this->directory . '/*');

        foreach ($files === false ? [] : $files as $file) {
            unlink($file);
        }

        is_dir($this->directory) && rmdir($this->directory);
        Container::setInstance(null);
    }

    /**
     * @throws BindingResolutionException
     * @throws ExceptionInterface
     */
    public function testWrittenThenCurrent(): void
    {
        $path = $this->directory . '/openapi.json';
        [$status, $text] = $this->artisan([], ['assert' => ['openapi' => ['path' => $path, 'title' => 'Shop', 'version' => '2.0', 'security_schemes' => ['bearer' => ['type' => 'bearer']], 'guards' => ['sanctum' => 'bearer'], 'servers' => ['https://api.example.com', ['url' => 'https://staging.example.com', 'description' => 'Staging']]], 'errors' => 'laravel']]);

        self::assertSame(0, $status);
        self::assertStringContainsString('openapi.json is written: 3 routes.', $text);
        self::assertStringContainsString('The document does not say iban of Account.iban: no JSON Schema keyword', $text);
        self::assertStringContainsString('has no name, the id of its operation', $text);

        /** @var array{openapi: string, info: array<string, string>, servers?: mixed, components: array{securitySchemes: array<string, mixed>, responses?: array<string, mixed>}, paths: array<string, array<string, array{security?: mixed}>>} $document what the file holds */
        $document = json_decode((string) file_get_contents($path), true);

        self::assertSame(['3.1.0', ['title' => 'Shop', 'version' => '2.0'], ['bearer' => ['type' => 'http', 'scheme' => 'bearer']]], [$document['openapi'], $document['info'], $document['components']['securitySchemes']]);
        self::assertArrayHasKey('LaravelValidationFailed', $document['components']['responses'] ?? []);
        self::assertSame([['url' => 'https://api.example.com'], ['url' => 'https://staging.example.com', 'description' => 'Staging']], $document['servers'] ?? null);
        self::assertSame([['bearer' => []]], $document['paths']['/api/account']['get']['security'] ?? null);

        [$status, $text] = $this->artisan(['--check' => true], ['assert' => ['openapi' => ['path' => $path, 'title' => 'Shop', 'version' => '2.0', 'security_schemes' => ['bearer' => ['type' => 'bearer']], 'guards' => ['sanctum' => 'bearer'], 'servers' => ['https://api.example.com', ['url' => 'https://staging.example.com', 'description' => 'Staging']]], 'errors' => 'laravel']]);

        self::assertSame([0, true], [$status, str_contains($text, 'openapi.json is the document of the routes.')]);
    }

    /**
     * @throws BindingResolutionException
     * @throws ExceptionInterface
     */
    public function testExamplesWhenAsked(): void
    {
        $path = $this->directory . '/openapi.json';

        self::assertSame(0, $this->artisan([], ['assert' => ['openapi' => ['path' => $path]]], [], line: true)[0]);
        self::assertStringNotContainsString('"examples"', (string) file_get_contents($path));
        self::assertSame(0, $this->artisan([], ['assert' => ['openapi' => ['path' => $path, 'examples' => true]]], [], line: true)[0]);
        self::assertStringContainsString('"examples": [ "A" ]', (string) preg_replace('{\s+}', ' ', (string) file_get_contents($path)));
    }

    /**
     * @throws BindingResolutionException
     * @throws ExceptionInterface
     */
    public function testANoteOfAPattern(): void
    {
        [$status, $text] = $this->artisan([], ['assert' => ['openapi' => ['path' => $this->directory . '/openapi.json']]], [], wheres: ['code' => '(a+)+b']);

        self::assertSame(0, $status);
        self::assertStringContainsString('The requirement of path.code is worth a second look:', $text);
    }

    /**
     * @throws BindingResolutionException
     * @throws ExceptionInterface
     */
    public function testAGroupOfTheKernel(): void
    {
        $path = $this->directory . '/openapi.json';
        [$status] = $this->artisan([], ['assert' => ['openapi' => ['path' => $path, 'guards' => ['sanctum' => 'bearer'], 'security_schemes' => ['bearer' => ['type' => 'bearer']]]]], ['signed']);

        self::assertSame(0, $status);
        self::assertStringContainsString('"security": [ { "bearer": [] } ]', (string) preg_replace('{\s+}', ' ', (string) file_get_contents($path)));
    }

    /**
     * @throws BindingResolutionException
     * @throws ExceptionInterface
     */
    public function testLaidIntoABase(): void
    {
        $path = $this->directory . '/openapi.json';
        $base = $this->base('legacy.json', self::LEGACY);
        $config = ['assert' => ['openapi' => ['path' => $path]]];
        [$status, $text] = $this->artisan(['--base' => $base], $config, []);

        self::assertSame(0, $status);
        self::assertStringContainsString('The routes replace 2 of the base ' . $base . ' (-v lists them).', $text);

        /** @var array{paths: array<string, array<string, mixed>>, components: array{schemas?: array<string, mixed>}} $document what the file holds */
        $document = json_decode((string) file_get_contents($path), true);

        self::assertSame(['/api/account', '/legacy', '/api/accounts', '/orders/{id}'], array_keys($document['paths']));
        self::assertSame(['get', 'post'], array_keys($document['paths']['/api/account'] ?? []));
        self::assertArrayNotHasKey('OldAccount', $document['components']['schemas'] ?? []);

        [$status, $text] = $this->artisan(['--base' => $base, '--check' => true], $config, [], OutputInterface::VERBOSITY_VERBOSE);

        self::assertSame(0, $status);
        self::assertStringContainsString('openapi.json is the document of the routes.', $text);
        self::assertStringContainsString(': GET /api/account', $text);
        self::assertSame(1, $this->artisan(['--check' => true], $config, [])[0]);
    }

    /**
     * @throws BindingResolutionException
     * @throws ExceptionInterface
     */
    public function testABaseOfTheConfigurationInYaml(): void
    {
        $base = $this->base('legacy.yaml', "openapi: 3.1.0\ninfo: { title: Old, version: '1' }\npaths:\n  /legacy: { get: { responses: { '204': { description: Gone } } } }\n");
        $config = ['assert' => ['openapi' => ['path' => $this->directory . '/openapi.yaml', 'base' => $base]]];

        self::assertSame(0, $this->artisan([], $config, [])[0]);
        self::assertStringContainsString('/legacy:', (string) file_get_contents($this->directory . '/openapi.yaml'));
        self::assertSame(0, $this->artisan(['--base' => ''], $config, [])[0]);
        self::assertStringNotContainsString('/legacy:', (string) file_get_contents($this->directory . '/openapi.yaml'));
    }

    /**
     * @throws BindingResolutionException
     * @throws ExceptionInterface
     */
    public function testTheWarningsOfTheMerge(): void
    {
        $base = $this->base('legacy.json', '{"openapi": "3.1.0", "info": {"title": "Old", "version": "1"}, "paths": {"/orders/{order}": {"parameters": [{"name": "order", "in": "path", "required": true, "schema": {"type": "string"}}], "get": {"responses": {"204": {"description": "Old"}}}, "delete": {"responses": {"204": {"description": "Gone"}}}}}}');
        [$status, $text] = $this->artisan(['--base' => $base], ['assert' => ['openapi' => ['path' => $this->directory . '/openapi.json']]], []);

        self::assertSame(0, $status);
        self::assertStringContainsString('The routes have /orders/{id} where the base has /orders/{order}', $text);
    }

    /**
     * @throws BindingResolutionException
     * @throws ExceptionInterface
     */
    #[DataProvider('provideABaseRefusedCases')]
    public function testABaseRefused(string $name, string $content, string $error): void
    {
        $base = $name === '' ? $this->directory . '/none.json' : $this->base($name, $content);
        [$status, $text] = $this->artisan(['--base' => $base], ['assert' => ['openapi' => ['path' => $this->directory . '/openapi.json']]], []);

        self::assertSame(1, $status);
        self::assertStringContainsString($error, $text);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideABaseRefusedCases(): iterable
    {
        yield 'the document written' => ['openapi.json', self::LEGACY, 'is the document written: give the older document, kept apart'];

        yield 'none' => ['', '', 'Cannot read the base'];

        yield 'not YAML' => ['legacy.yaml', 'a: [b', 'base: Document is not valid YAML'];

        yield 'YAML of no map' => ['legacy.yml', '- a', 'base: Document must be a mapping at the top level, got array.'];

        yield 'not one document with the routes' => ['legacy.json', '{"openapi": "3.0.3", "info": {"title": "Old", "version": "1"}, "paths": {}}', 'base.openapi: '];
    }

    /**
     * @throws BindingResolutionException
     * @throws ExceptionInterface
     */
    public function testCheckedAndBehind(): void
    {
        mkdir($this->directory);
        file_put_contents($this->directory . '/openapi.json', '{}');
        [$status, $text] = $this->artisan(['--check' => true], ['assert' => ['openapi' => ['path' => $this->directory . '/openapi.json']]], []);

        self::assertSame(1, $status);
        self::assertStringContainsString('openapi.json is not the document of the routes: run php artisan assert:openapi and commit it.', $text);
        self::assertSame('{}', file_get_contents($this->directory . '/openapi.json'));
    }

    /**
     * @throws BindingResolutionException
     * @throws ExceptionInterface
     */
    public function testDefaultsAndAnotherFile(): void
    {
        [$status] = $this->artisan(['path' => $this->directory . '/openapi.yaml'], ['assert' => ['openapi' => ['openapi' => '3.0.3']], 'auth' => ['defaults' => ['guard' => 'sanctum']]], []);
        $yaml = (string) file_get_contents($this->directory . '/openapi.yaml');

        self::assertSame(0, $status);
        self::assertStringStartsWith("openapi: 3.0.3\ninfo:\n  title: API\n  version: 1.0.0\n", $yaml);
        self::assertStringContainsString('    ValidationFailed:', $yaml);
    }

    /**
     * @throws BindingResolutionException
     * @throws ExceptionInterface
     */
    public function testTheGuardOfABareAuth(): void
    {
        $path = $this->directory . '/openapi.json';
        $this->artisan([], ['assert' => ['openapi' => ['path' => $path, 'security_schemes' => ['bearer' => ['type' => 'bearer'], 'session' => ['type' => 'basic']], 'guards' => ['sanctum' => 'bearer', 'web' => 'session']]]], ['auth']);

        /** @var array{paths: array<string, array<string, array{security?: mixed}>>} $document what the file holds */
        $document = json_decode((string) file_get_contents($path), true);

        self::assertSame([['session' => []]], $document['paths']['/api/account']['get']['security'] ?? null);
    }

    private function base(string $name, string $content): string
    {
        is_dir($this->directory) || mkdir($this->directory);
        file_put_contents($this->directory . '/' . $name, $content);

        return $this->directory . '/' . $name;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @throws BindingResolutionException
     * @throws ExceptionInterface
     */
    #[DataProvider('provideRefusedCases')]
    public function testRefused(array $config, string $message): void
    {
        $this->expectExceptionObject(new InvalidArgumentException($message));

        $this->artisan([], ['assert' => ['openapi' => ['path' => $this->directory . '/openapi.json'] + $config]], []);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideRefusedCases(): iterable
    {
        $guards = 'assert.openapi.guards is the security scheme of each guard: "sanctum" => "bearer".';
        $schemes = 'assert.openapi.security_schemes is the settings of each scheme by its name: "bearer" => ["type" => "bearer"].';

        yield 'a version' => [['openapi' => '2.0'], '2.0 is no version of OpenAPI: "3.0", "3.1" or "3.2".'];

        yield 'guards not a map' => [['guards' => 'bearer'], $guards];

        yield 'a guard of no name' => [['guards' => ['bearer']], $guards];

        yield 'a guard of no scheme' => [['guards' => ['web' => 1]], $guards];

        yield 'schemes not a map' => [['security_schemes' => 'bearer'], $schemes];

        yield 'a scheme of no name' => [['security_schemes' => [['type' => 'bearer']]], $schemes];

        yield 'a scheme of no settings' => [['security_schemes' => ['bearer' => 'bearer']], $schemes];

        $servers = 'assert.openapi.servers is a list of urls, or of ["url" => …, "description" => …].';

        yield 'servers not a list' => [['servers' => 'https://api.example.com'], $servers];

        yield 'a server of no url' => [['servers' => [['description' => 'Production']]], $servers];

        yield 'a server of an empty url' => [['servers' => ['']], $servers];

        yield 'a server of a description not a string' => [['servers' => [['url' => 'https://a.example.com', 'description' => 1]]], $servers];

        yield 'a server not a string nor a map' => [['servers' => [1]], $servers];
    }

    public function testTheCommandOfTheProvider(): void
    {
        $app = new Container();
        (new AssertServiceProvider($app))->boot(); // @phpstan-ignore argument.type (a container is all the provider uses)

        self::assertTrue((new Application($app, new Dispatcher($app), 'test'))->has('assert:openapi'));
    }

    /**
     * @param array<string, mixed>  $input
     * @param array<string, mixed>  $config
     * @param list<string>          $middleware of the route of the account
     * @param array<string, string> $wheres     the patterns of a route codes/{code}, if any
     *
     * @return array{int, string}
     *
     * @throws BindingResolutionException
     * @throws ExceptionInterface
     */
    private function artisan(array $input, array $config, array $middleware = ['auth:sanctum'], int $verbosity = OutputInterface::VERBOSITY_NORMAL, array $wheres = [], bool $line = false): array
    {
        $app = new ConsoleContainer();
        Container::setInstance($app);
        $app->instance('config', new Repository($config));
        $app->instance(\Illuminate\Contracts\Config\Repository::class, $app->make('config'));
        $router = new Router(new Dispatcher($app), $app);
        $router->get('api/account', ['uses' => AccountController::class . '@show'])->name('account')->middleware($middleware);
        $router->post('api/accounts', ['uses' => AccountController::class . '@show']);
        $router->get('orders/{id}', ['uses' => OrderController::class . '@show'])->name('order');

        if ($line) {
            $router->post('lines', ['uses' => TypedController::class . '@create'])->name('line');
        }

        if ($wheres !== []) {
            $router->get('codes/{code}', ['uses' => AccountController::class . '@show'])->name('code')->where($wheres);
        }
        $app->instance(Router::class, $router);
        // the kernel of HTTP, made, gives the router its groups, as Laravel's does
        $app->singleton(HttpKernel::class, static function () use ($router): HttpKernel {
            $router->middlewareGroup('signed', ['auth:sanctum']);

            return self::createStub(HttpKernel::class);
        });
        $command = new DocumentCommand();
        $command->setLaravel($app);
        $output = new BufferedOutput($verbosity);
        $status = $command->run(new ArrayInput($input), $output);

        return [$status, (string) preg_replace('{\s+}', ' ', $output->fetch())];
    }
}
