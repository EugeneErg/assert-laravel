<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\OpenApi;

use EugeneErg\AssertOpenApi\Http\RouteDescription;

/**
 * The routes described for the document, and what of the others could not be: a warning each.
 */
final readonly class Described
{
    /**
     * @param list<RouteDescription> $routes
     * @param list<string>           $warnings
     */
    public function __construct(
        public array $routes,
        public array $warnings,
    ) {}
}
