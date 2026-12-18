<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\OpenApi;

use EugeneErg\AssertHttp\Attributes\FromRequest;
use EugeneErg\AssertHttp\Answers;
use EugeneErg\AssertHttp\Attributes\Responds;
use EugeneErg\AssertHttp\Failures;
use EugeneErg\AssertHttp\Problems\Problem;
use EugeneErg\AssertHttp\Fields;
use EugeneErg\AssertHttp\Files;
use EugeneErg\AssertHttp\ReadsRequests;
use EugeneErg\AssertHttp\WritesResponses;
use EugeneErg\AssertLaravel\Http\Action;
use EugeneErg\AssertLaravel\Http\RequestReader;
use EugeneErg\AssertLaravel\Http\ResponseWriter;
use EugeneErg\AssertOpenApi\Http\Access;
use EugeneErg\AssertOpenApi\Http\Docblock;
use EugeneErg\AssertOpenApi\Http\ErrorFormat;
use EugeneErg\AssertOpenApi\Http\Requirement;
use EugeneErg\AssertOpenApi\Http\ResponseDescription;
use EugeneErg\AssertOpenApi\Http\RouteDescription;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use LogicException;
use ReflectionClass;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use EugeneErg\AssertHttp\Problems\Failure;

/**
 * The routes of Laravel described for the document of OpenAPI. A route is described when its controller or closure
 * declares what it answers by #[Responds], or returns a class of its data (or void); the others are not this
 * package's. The statuses of the failures in its @throws are Problems.
 *
 * A route of optional variables at its end is one path each ("/blog/{page?}" is "/blog/{page}" and "/blog"), of one
 * name; the patterns of where() go to the requirements; HEAD beside GET is left out, a route of any method is left
 * out with a warning. Access comes from the middleware of the route: "auth" in the security scheme of its guard,
 * "can" may deny; a guard of no scheme is an error. The summary and the description of an operation come from the
 * PHPDoc of its controller or closure.
 *
 *     $described = (new RouteDescriber(guards: ['sanctum' => 'bearer']))->describe(Route::getRoutes()->getRoutes());
 */
final readonly class RouteDescriber
{
    /** the methods of Router::any() */
    private const array VERBS = ['get', 'head', 'post', 'put', 'patch', 'delete', 'options'];

    private const string AUTHENTICATE = 'Illuminate\Auth\Middleware\Authenticate';

    private const string AUTHORIZE = 'Illuminate\Auth\Middleware\Authorize';

    /** "auth.basic": a guard by its first argument */
    private const string BASIC = 'Illuminate\Auth\Middleware\AuthenticateWithBasicAuth';

    /**
     * @param array<string, string>     $guards       the security scheme of a guard by its name: "sanctum" => "bearer"
     * @param string                    $defaultGuard the guard of "auth" without one, as config("auth.defaults.guard")
     * @param ErrorFormat               $errors       ErrorFormat::Laravel when "assert.errors" is "laravel"
     * @param ReadsRequests<Request>    $reader       what reads the requests: the media types it consumes
     * @param WritesResponses<Response> $writer       what writes the responses: the media type it produces
     * @param null|Router               $router       the router of the application: the middleware of a route as it
     *                                                runs, its groups and aliases resolved; without it, as the route
     *                                                and its controller name it
     */
    public function __construct(
        private array $guards = [],
        private string $defaultGuard = 'web',
        private ErrorFormat $errors = ErrorFormat::Problem,
        private ReadsRequests $reader = new RequestReader(),
        private WritesResponses $writer = new ResponseWriter(),
        private ?Router $router = null,
    ) {}

    /**
     * @param iterable<Route> $routes
     *
     * @throws LogicException the routes behind a guard no security scheme is given for, all of them
     */
    public function describe(iterable $routes): Described
    {
        $described = [];
        $warnings = [];
        $errors = [];

        foreach ($routes as $route) {
            $found = Action::of($route);
            $answers = $found === null ? [] : Answers::of($found[1], Action::REPLIES);

            if ($found === null || $answers === []) {
                continue;
            }

            [$label, $action] = $found;

            // route:cache names a nameless route "generated::…" anew each time: no name for a document
            $name = str_starts_with($route->getName() ?? 'generated::', 'generated::') ? null : $route->getName();

            /** @var list<string> $verbs Laravel keeps them so */
            $verbs = $route->methods();
            $methods = array_map(strtolower(...), $verbs);

            if (array_diff(self::VERBS, $methods) === []) {
                $warnings[] = \sprintf('The route %s answers any method: give it the methods it answers to describe it.', $name ?? $label);

                continue;
            }

            if (\in_array('get', $methods, true)) {
                $methods = array_values(array_diff($methods, ['head']));
            }

            if ($name === null) {
                $warnings[] = \sprintf('%s has no name, the id of its operation: give it one by ->name().', $label);
            }

            $access = $this->access($route, $name ?? $label, $errors);
            $request = self::request($action);
            $docblock = Docblock::of($action);

            foreach (self::paths($route->uri()) as $path) {
                $described[] = new RouteDescription(
                    $path,
                    $methods,
                    $name,
                    $request,
                    $request !== null && Files::taken($request) ? ['multipart/form-data'] : array_values(array_diff($this->reader->consumes(), ['multipart/form-data'])),
                    self::requirements($route, $path),
                    $this->responses($answers, Failures::of($action)),
                    $access,
                    $this->errors,
                    $action instanceof ReflectionMethod ? [preg_replace('{Controller$}', '', $action->getDeclaringClass()->getShortName()) ?? ''] : [],
                    summary: $docblock->summary,
                    description: $docblock->description,
                );
            }
        }

        if ($errors !== []) {
            throw new LogicException(implode("\n", $errors));
        }

        return new Described($described, $warnings);
    }

    /**
     * The path of the route, then one without each optional variable at its end.
     *
     * @return list<string>
     */
    private static function paths(string $uri): array
    {
        $path = '/' . ltrim($uri, '/');
        $paths = [$path];

        while (preg_match('{/?\{\w+\?\}$}', $path, $match) === 1) {
            $path = substr($path, 0, -\strlen($match[0]));
            $paths[] = $path === '' ? '/' : $path;
        }

        // an optional variable not at the end is not optional: the path has to go on
        return array_map(static fn(string $path): string => preg_replace('{\{(\w+)\?\}}', '{$1}', $path) ?? $path, $paths);
    }

    /**
     * The patterns of where() of the variables of a path.
     *
     * @return array<string, string>
     */
    private static function requirements(Route $route, string $path): array
    {
        $requirements = [];

        /** @var array<string, string> $wheres Laravel keeps them so */
        $wheres = $route->wheres;

        foreach ($wheres as $variable => $pattern) {
            if (str_contains($path, '{' . $variable . '}')) {
                // whole, as the router matches it: Laravel makes every route of Symfony utf8
                $requirements[$variable] = '{^(?:' . $pattern . ')$}sDu';
            }
        }

        return $requirements;
    }

    /**
     * The class of #[FromRequest] the action takes.
     *
     * @return null|class-string
     */
    private static function request(ReflectionFunctionAbstract $action): ?string
    {
        foreach ($action->getParameters() as $parameter) {
            foreach (Fields::names($parameter->getType()) as $name) {
                if (class_exists($name) && (new ReflectionClass($name))->getAttributes(FromRequest::class) !== []) {
                    return $name;
                }
            }
        }

        return null;
    }

    /**
     * The answers of an action, and a Problem for each status its failures have.
     *
     * @param list<Responds>              $answers
     * @param list<class-string<Failure>> $failures
     *
     * @return list<ResponseDescription>
     *
     * @throws LogicException a failure without its status
     */
    private function responses(array $answers, array $failures): array
    {
        $responses = array_map(
            fn(Responds $responds): ResponseDescription => new ResponseDescription($responds->status, $responds->class, $responds->class === null ? null : $this->writer->produces()),
            $answers,
        );

        foreach (array_unique(array_map(Failures::status(...), $failures)) as $status) {
            $responses[] = new ResponseDescription($status, Problem::class, 'application/problem+json');
        }

        return $responses;
    }

    /**
     * Who the route lets in, by its middleware, that of its controller (HasMiddleware, or middleware() of a Controller)
     * and of its groups too: "auth" (Authenticate, or a class of it) and "auth.basic" in the scheme of each guard they
     * name, any of them lets in; "can" (Authorize) may deny. A guard no security scheme is given for is an error: the
     * document would call the route open.
     *
     * @param list<string> $errors
     */
    private function access(Route $route, string $name, array &$errors): ?Access
    {
        $guards = [];
        $mayDeny = false;

        /** @var list<mixed> $middleware names and classes, with their arguments after ":", or closures */
        $middleware = $this->router?->gatherRouteMiddleware($route) ?? $route->gatherMiddleware();

        /** @var list<mixed> $excluded */
        $excluded = $this->router === null ? $route->excludedMiddleware() : [];

        foreach ($middleware as $one) {
            if (!\is_string($one) || \in_array($one, $excluded, true)) {
                continue;
            }

            $parts = explode(':', $one, 2);
            [$alias, $arguments] = [$parts[0], $parts[1] ?? ''];

            if (self::is($alias, 'auth', self::AUTHENTICATE)) {
                array_push($guards, ...($arguments === '' ? [$this->defaultGuard] : explode(',', $arguments)));
            } elseif (self::is($alias, 'auth.basic', self::BASIC)) {
                $guard = explode(',', $arguments)[0];
                $guards[] = $guard === '' ? $this->defaultGuard : $guard;
            } elseif (self::is($alias, 'can', self::AUTHORIZE)) {
                $mayDeny = true;
            }
        }

        $requirements = [];

        foreach (array_unique($guards) as $guard) {
            if (isset($this->guards[$guard])) {
                $requirements[] = new Requirement($this->guards[$guard]);
            } else {
                $errors[] = \sprintf('The route %s is behind the guard %s, which no security scheme is given for: give the guard its scheme.', $name, $guard);
            }
        }

        return $requirements === [] ? null : new Access($requirements, $mayDeny);
    }

    /**
     * A middleware by its alias, its class of Laravel or a class of the application that extends it.
     */
    private static function is(string $middleware, string $alias, string $class): bool
    {
        return $middleware === $alias || $middleware === $class || is_a($middleware, $class, true);
    }
}
