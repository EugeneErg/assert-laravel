<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests\Fixtures;

use Illuminate\Routing\Controller;

/**
 * A controller of the old way: its middleware set in its constructor.
 */
final class LegacyController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth.basic:api');
    }

    public function show(): void {}
}
