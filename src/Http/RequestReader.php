<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Http;

use EugeneErg\AssertHttp\Decoders;
use EugeneErg\AssertHttp\Input;
use EugeneErg\AssertHttp\ReadsRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Override;

/**
 * A request of Laravel as an Input of eugene-erg/assert-http: the parameters of its route, as they were in the
 * URL and not the models bound to them, are the segments of the path; a form is as Laravel parsed it with its files,
 * any other body is read by its decoder.
 *
 * @implements ReadsRequests<Request>
 */
final readonly class RequestReader implements ReadsRequests
{
    public function __construct(private Decoders $decoders = new Decoders()) {}

    /**
     * @param Request                  $request
     * @param array<array-key, string> $path    the segments of the path; the parameters of the route when none are given
     */
    #[Override]
    public function read(object $request, array $path = []): Input
    {
        $type = $request->headers->get('Content-Type') ?? '';
        $files = $request->allFiles();
        $content = Decoders::parsed($type) ? null : $this->decoders->read($request->getContent(), $type);
        $route = $request->route();
        $headers = [];

        foreach ($request->headers->all() as $name => $values) {
            $headers[$name] = array_filter($values, \is_string(...));
        }

        return new Input(
            $path === [] && $route instanceof Route ? self::parameters($route) : $path,
            $request->server->getString('QUERY_STRING'),
            $headers,
            array_filter($request->cookies->all(), \is_string(...)),
            $content === null ? array_replace_recursive($request->request->all(), $files) : $content->data,
            $content === null || $content->textual,
            $files,
        );
    }

    #[Override]
    public function consumes(): array
    {
        return $this->decoders->consumed();
    }

    /**
     * @return array<string, string> the parameters as they were in the URL
     */
    private static function parameters(Route $route): array
    {
        // strings of the URL: a missing optional one is not there
        return $route->originalParameters(); // @phpstan-ignore return.type
    }
}
