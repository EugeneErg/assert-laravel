<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Http;

use EugeneErg\AssertHttp\Decoders;
use EugeneErg\AssertHttp\Input;
use EugeneErg\AssertHttp\ReadsResponses;
use Illuminate\Http\Client\Response;
use Override;

/**
 * A response of the HTTP client of Laravel as an Input of eugene-erg/assert-http, whatever its status: the rules
 * tell what is wrong with it.
 *
 * @implements ReadsResponses<Response>
 */
final readonly class ClientResponseReader implements ReadsResponses
{
    public function __construct(private Decoders $decoders = new Decoders()) {}

    /**
     * @param Response $response
     */
    #[Override]
    public function read(object $response): Input
    {
        $content = $this->decoders->read($response->body(), $response->header('Content-Type'));

        /** @var array<string, list<string>> $headers as Guzzle gives them */
        $headers = $response->headers();

        return new Input(headers: $headers, body: $content->data, textual: $content->textual);
    }
}
