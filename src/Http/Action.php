<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Http;

use Closure;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteAction;
use Laravel\SerializableClosure\SerializableClosure;
use Laravel\SerializableClosure\Serializers\Native;
use Laravel\SerializableClosure\Serializers\Signed;
use Laravel\SerializableClosure\Support\SelfReference;
use Laravel\SerializableClosure\UnsignedSerializableClosure;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\Support\Jsonable;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Contracts\Support\Responsable;
use Symfony\Component\HttpFoundation\Response;
use ArrayObject;
use JsonSerializable;
use Stringable;

/**
 * What a route calls, for the check of its replies and the description of the route.
 *
 * @internal
 */
final class Action
{
    /**
     * What Laravel answers with by itself (a response, a model, a collection, a view), and the Reply: an action of
     * one of them declares its answers by #[Responds].
     */
    public const array REPLIES = [
        Response::class,
        Responsable::class,
        Arrayable::class,
        Jsonable::class,
        Renderable::class,
        Htmlable::class,
        JsonSerializable::class,
        ArrayObject::class,
        Stringable::class,
        'Psr\Http\Message\ResponseInterface',
    ];

    /**
     * The name and the reflection of what a route calls: a method of a controller, or a closure, cached by
     * route:cache or not; null for anything else.
     *
     * @return null|array{string, ReflectionFunctionAbstract}
     */
    public static function of(Route $route): ?array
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
