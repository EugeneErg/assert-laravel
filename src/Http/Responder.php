<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Http;

use EugeneErg\AssertHttp\Answers;
use EugeneErg\AssertHttp\Attributes\Responds;
use EugeneErg\AssertHttp\Output;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use LogicException;

/**
 * Writes a Reply into its response; when told to check (the service provider tells it so in "app.debug": dev and
 * the tests), first checks it against the #[Responds] of the method or closure of its route, so the document of the
 * route says what it answers. Writes as well what an action of a return type returned.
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

    /**
     * What an action of a return type returned, as its answer: an object of a class it returns by the #[Status] of
     * it, null of a void by its status without a body. Anything else (a Response, a model, a view) is Laravel's.
     *
     * @throws LogicException data the format cannot hold, an action of its data that may return null
     */
    public function answer(Route $route, mixed $result): mixed
    {
        $action = Action::of($route);

        if ($action === null || Responds::of($action[1]) !== []) {
            return $result;
        }

        foreach (Answers::of($action[1], Action::REPLIES) as $answer) {
            if ($answer->class === null ? $result === null : $result instanceof $answer->class) {
                return \is_object($result) ? $this->writer->write(Output::of($result), $answer->status) : new Response('', $answer->status);
            }
        }

        return $result;
    }
}
