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
final class DocumentCommandTest extends TestCase
{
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
     * @param array<string, mixed> $input
     * @param array<string, mixed> $config
     * @param list<string>         $middleware of the route of the account
     *
     * @return array{int, string}
     *
     * @throws BindingResolutionException
     * @throws ExceptionInterface
     */
    private function artisan(array $input, array $config, array $middleware = ['auth:sanctum']): array
    {
        $app = new ConsoleContainer();
        Container::setInstance($app);
        $app->instance('config', new Repository($config));
        $app->instance(\Illuminate\Contracts\Config\Repository::class, $app->make('config'));
        $router = new Router(new Dispatcher($app), $app);
        $router->get('api/account', ['uses' => AccountController::class . '@show'])->name('account')->middleware($middleware);
        $router->post('api/accounts', ['uses' => AccountController::class . '@show']);
        $router->get('orders/{id}', ['uses' => OrderController::class . '@show'])->name('order');
        $app->instance(Router::class, $router);
        $command = new DocumentCommand();
        $command->setLaravel($app);
        $output = new BufferedOutput();
        $status = $command->run(new ArrayInput($input), $output);

        return [$status, (string) preg_replace('{\s+}', ' ', $output->fetch())];
    }
}
