<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Http;

use EugeneErg\AssertHttp\Encoder;
use EugeneErg\AssertHttp\Formats\Json;
use EugeneErg\AssertHttp\Output;
use EugeneErg\AssertHttp\WritesResponses;
use Illuminate\Http\Response;
use Override;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * An Output of eugene-erg/assert-http as a response of Laravel; the cookies set as Laravel sets its own.
 *
 * @implements WritesResponses<Response>
 */
final readonly class ResponseWriter implements WritesResponses
{
    public function __construct(private Encoder $encoder = new Json()) {}

    #[Override]
    public function write(Output $output, int $status = 200): Response
    {
        $headers = $output->headers;
        $content = $output->content($this->encoder);

        if ($content !== null) {
            $headers['Content-Type'] = [$this->encoder->type()];
        }

        $response = new Response($content ?? '', $status, $headers);

        foreach ($output->cookies as $name => $value) {
            $response->withCookie(Cookie::create($name, $value));
        }

        return $response;
    }

    #[Override]
    public function produces(): string
    {
        return $this->encoder->type();
    }
}
