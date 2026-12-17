<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Http;

use Closure;
use EugeneErg\AssertHttp\Attributes\Responds;
use EugeneErg\AssertHttp\Output;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteAction;
use Laravel\SerializableClosure\SerializableClosure;
use Laravel\SerializableClosure\Serializers\Native;
use Laravel\SerializableClosure\Serializers\Signed;
use Laravel\SerializableClosure\Support\SelfReference;
use Laravel\SerializableClosure\UnsignedSerializableClosure;
use LogicException;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;

/**
 * Writes a Reply into its response; when told to check (the service provider tells it so in "app.debug": dev and
 * the tests), first checks it against the #[Responds] of the method or closure of its route, so the document of the
 * route says what it answers.
 */
final readonly class Responder
{
    public function __construct(
        private ResponseWriter $writer = new ResponseWriter(),
        private bool $check = false,
    ) {}

    /**
     * @throws LogicException data the format cannot hold, a Reply the action of its route does not declare
     */
    public function respond(Reply $reply, Request $request): Response
    {
        $route = $request->route();
        $action = $this->check && $route instanceof Route ? self::action($route) : null;

        if ($action !== null) {
            Responds::check(Responds::of($action[1]), $reply->data, $reply->status, $action[0]);
        }

        return $this->writer->write(Output::of($reply->data), $reply->status);
    }

    /**
     * The name and the reflection of what a route calls: a method of a controller, or a closure, cached by
     * route:cache or not; null for anything else.
     *
     * @return null|array{string, ReflectionFunctionAbstract}
     */
    private static function action(Route $route): ?array
    {
        $uses = self::uncached($route->getAction('uses'));
        $parts = \is_string($uses) ? explode('@', $uses) : [];

        return match (true) {
            $uses instanceof Closure => ['The closure of ' . $route->uri(), new ReflectionFunction($uses)], // @phpstan-ignore missingType.checkedException (a closure)
            \count($parts) === 2 && method_exists($parts[0], $parts[1]) => [$parts[0] . '@' . $parts[1], new ReflectionMethod($parts[0], $parts[1])], // @phpstan-ignore missingType.checkedException (a method that exists)
            default => null,
        };
    }

    /**
     * The closure of a route as it is, or as route:cache keeps it.
     */
    private static function uncached(mixed $uses): mixed
    {
        if (!\is_string($uses) || !RouteAction::containsSerializedClosure(['uses' => $uses])) {
            return $uses;
        }

        /** @var SerializableClosure|UnsignedSerializableClosure $closure (the class its beginning names) */
        $closure = unserialize($uses, ['allowed_classes' => [
            SerializableClosure::class,
            UnsignedSerializableClosure::class,
            Native::class,
            Signed::class,
            SelfReference::class,
        ]]);

        return $closure->getClosure();
    }
}
