<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Http;

use EugeneErg\AssertHttp\Encoder;
use EugeneErg\AssertHttp\Formats\Json;
use EugeneErg\AssertHttp\Output;
use EugeneErg\AssertHttp\WritesRequests;
use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use Override;

/**
 * An Output of eugene-erg/assert-http sent by the HTTP client of Laravel to an API you call; the request is its
 * response, whatever its status.
 *
 * @implements WritesRequests<Response>
 */
final readonly class ClientRequestWriter implements WritesRequests
{
    public function __construct(
        private Factory $http,
        private Encoder $encoder = new Json(),
    ) {}

    /**
     * @throws ConnectionException the API could not be reached
     * @throws Exception           what the client of Laravel declares: it throws for a status only when told to
     */
    #[Override]
    public function write(Output $output, string $method, string $template): Response
    {
        $content = $output->content($this->encoder);

        return $this->http->createPendingRequest()->withHeaders($output->requestHeaders($this->encoder))->send($method, $output->uri($template), $content === null ? [] : ['body' => $content]);
    }
}
