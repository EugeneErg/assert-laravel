<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\OpenApi;

use EugeneErg\AssertLaravel\Http\RequestReader;
use EugeneErg\AssertLaravel\Http\ResponseWriter;
use EugeneErg\AssertOpenApi\Http\BaseDocument;
use EugeneErg\AssertOpenApi\Http\DocumentBuilder;
use EugeneErg\AssertOpenApi\Http\DocumentFile;
use EugeneErg\AssertOpenApi\Http\ErrorFormat;
use EugeneErg\AssertOpenApi\Http\SecuritySchemes;
use EugeneErg\OpenApi\Info;
use EugeneErg\OpenApi\Servers;
use EugeneErg\OpenApi\Servers\Server;
use EugeneErg\OpenApi\Version;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Routing\Router;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

/**
 * Writes the document of OpenAPI of the routes into a file of the repository; with --check, only tells whether the
 * file is the document of the routes as they are, for a CI that refuses a document left behind the code. As
 * config/assert.php says:
 *
 *     'openapi' => [
 *         'path' => base_path('openapi.json'),          // or .yaml
 *         'title' => 'Shop',
 *         'version' => '1.0.0',
 *         'openapi' => '3.1',                           // 3.0, 3.1, 3.2
 *         'security_schemes' => ['bearer' => ['type' => 'bearer', 'format' => 'JWT']],
 *         'guards' => ['sanctum' => 'bearer'],          // the scheme of each guard
 *         'servers' => ['https://api.example.com'],     // or ['url' => …, 'description' => …] each
 *     ],
 *
 * The guard of a bare "auth" is auth.defaults.guard; the errors are those of Laravel when assert.errors is "laravel".
 */
final class DocumentCommand extends Command
{
    /** @var string */
    protected $signature = 'assert:openapi {path? : The file of the document, JSON or YAML by its name} {--check : Only check the file is current: fails when it is not} {--base= : An older document, JSON or YAML, the routes are laid into}';

    /** @var string */
    protected $description = 'Writes the document of OpenAPI of the routes, or checks it is current';

    /**
     * @throws InvalidArgumentException   a version of OpenAPI or a security scheme the configuration has wrong
     * @throws RuntimeException           a file that cannot be written
     * @throws BindingResolutionException a reader or a writer the container cannot build
     * @throws LogicException             routes behind a guard no security scheme is given for
     */
    public function handle(Router $router, Repository $config): int
    {
        // the kernel of HTTP gives the router its groups and aliases of middleware, and a command runs without it
        if ($this->laravel->bound(HttpKernel::class)) {
            $this->laravel->make(HttpKernel::class);
        }

        $describer = new RouteDescriber(
            self::guards($config->get('assert.openapi.guards', [])),
            self::string($config->get('auth.defaults.guard'), 'web'),
            $config->get('assert.errors') === 'laravel' ? ErrorFormat::Laravel : ErrorFormat::Problem,
            $this->laravel->make(RequestReader::class),
            $this->laravel->make(ResponseWriter::class),
            $router,
        );
        $described = $describer->describe($router->getRoutes()->getRoutes());
        $document = (new DocumentBuilder(
            new Info(self::string($config->get('assert.openapi.title'), 'API'), self::string($config->get('assert.openapi.version'), '1.0.0')),
            SecuritySchemes::of(self::schemes($config->get('assert.openapi.security_schemes', []))),
            self::version(self::string($config->get('assert.openapi.openapi'), '3.1')),
            servers: self::servers($config->get('assert.openapi.servers', [])),
            // an example is a promise to the reader: only when asked
            examples: $config->get('assert.openapi.examples') === true,
        ))->build($described->routes);
        $path = $this->argument('path');
        $file = new DocumentFile(\is_string($path) ? $path : self::string($config->get('assert.openapi.path'), 'openapi.json'));

        foreach ($described->warnings as $warning) {
            $this->warn($warning);
        }

        $base = $this->option('base') ?? $config->get('assert.openapi.base');

        try {
            $merged = \is_string($base) && $base !== '' ? (new BaseDocument($base))->merge($document, $file->path) : null;
        } catch (RuntimeException $exception) { // MergeException among them
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($merged === null ? [] : $merged->warnings as $warning) {
            $this->warn($warning);
        }

        if ($merged !== null && $merged->replaced !== []) {
            $this->line(\sprintf('The routes replace %d of the base %s%s', \count($merged->replaced), $base, $this->output->isVerbose() ? ': ' . implode(', ', $merged->replaced) : ' (-v lists them).'));
        }

        foreach ($document->unexpressed as $unexpressed) {
            $this->line(\sprintf('The document does not say %s of %s: %s', $unexpressed->rule, $unexpressed->path, $unexpressed->reason));
        }

        foreach ($document->notes as $note) {
            $this->warn(\sprintf('The %s of %s is worth a second look: %s', $note->rule, $note->path, $note->message));
        }

        if ($this->option('check') === true) {
            if ($file->isCurrent($merged ?? $document->openapi)) {
                $this->info(\sprintf('%s is the document of the routes.', $file->path));

                return self::SUCCESS;
            }

            $this->error(\sprintf('%s is not the document of the routes: run php artisan assert:openapi and commit it.', $file->path));

            return self::FAILURE;
        }

        $file->write($merged ?? $document->openapi);
        $this->info(\sprintf('%s is written: %d routes.', $file->path, \count($described->routes)));

        return self::SUCCESS;
    }

    /**
     * @throws InvalidArgumentException a version OpenAPI does not have
     */
    private static function version(string $version): Version
    {
        // "3.1" is the first of its feature set, 3.1.0
        return Version::tryFrom(substr_count($version, '.') === 1 ? $version . '.0' : $version) ?? throw new InvalidArgumentException(\sprintf(
            '%s is no version of OpenAPI: "3.0", "3.1" or "3.2".',
            $version,
        ));
    }

    private static function string(mixed $value, string $default): string
    {
        return \is_string($value) && $value !== '' ? $value : $default;
    }

    /**
     * The schemes of the guards.
     *
     * @return array<string, string>
     *
     * @throws InvalidArgumentException not a scheme by a guard
     */
    private static function guards(mixed $value): array
    {
        $guards = [];
        $refused = new InvalidArgumentException('assert.openapi.guards is the security scheme of each guard: "sanctum" => "bearer".');

        foreach (\is_array($value) ? $value : throw $refused as $guard => $scheme) {
            if (!\is_string($guard) || !\is_string($scheme)) {
                throw $refused;
            }

            $guards[$guard] = $scheme;
        }

        return $guards;
    }

    /**
     * The settings of each security scheme.
     *
     * @return array<string, array<string, mixed>>
     *
     * @throws InvalidArgumentException not the settings of a scheme by its name
     */
    private static function schemes(mixed $value): array
    {
        $schemes = [];

        $refused = new InvalidArgumentException('assert.openapi.security_schemes is the settings of each scheme by its name: "bearer" => ["type" => "bearer"].');

        foreach (\is_array($value) ? $value : throw $refused as $name => $scheme) {
            if (!\is_string($name) || !\is_array($scheme)) {
                throw $refused;
            }

            /** @var array<string, mixed> $settings the keys of settings are names */
            $settings = $scheme;
            $schemes[$name] = $settings;
        }

        return $schemes;
    }

    /**
     * Where the API is served: urls, or an url and a description each.
     *
     * @throws InvalidArgumentException not such a list
     */
    private static function servers(mixed $value): ?Servers
    {
        $servers = [];
        $refused = new InvalidArgumentException('assert.openapi.servers is a list of urls, or of ["url" => …, "description" => …].');

        foreach (\is_array($value) ? $value : throw $refused as $server) {
            $server = \is_string($server) ? ['url' => $server] : $server;
            $url = \is_array($server) ? ($server['url'] ?? null) : null;
            $description = \is_array($server) ? ($server['description'] ?? null) : null;

            if (!\is_string($url) || $url === '' || ($description !== null && !\is_string($description))) {
                throw $refused;
            }

            $servers[] = new Server($url, $description);
        }

        return $servers === [] ? null : new Servers(...$servers);
    }
}
