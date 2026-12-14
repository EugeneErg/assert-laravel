<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests\Fixtures;

use EugeneErg\AssertHttp\Attributes\Responds;

final class OrderController
{
    #[Responds(ShowOrder::class, 201)]
    #[Responds(status: 404)]
    public function show(): void {}

    public function bare(): void {}
}
