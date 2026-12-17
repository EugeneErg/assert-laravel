<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Http;

use EugeneErg\AssertHttp\Attributes\Responds;
use EugeneErg\AssertHttp\Output;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use LogicException;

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
        $action = $this->check && $route instanceof Route ? Action::of($route) : null;

        if ($action !== null) {
            Responds::check(Responds::of($action[1]), $reply->data, $reply->status, $action[0]);
        }

        return $this->writer->write(Output::of($reply->data), $reply->status);
    }
}
