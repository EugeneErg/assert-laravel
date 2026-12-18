<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests\Fixtures;

use Illuminate\Auth\Middleware\Authenticate;

/**
 * The Authenticate of an application, as Laravel 10 made it.
 */
final class AppAuthenticate extends Authenticate {}
