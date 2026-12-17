<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests\Fixtures;

use EugeneErg\AssertHttp\Attributes\Responds;

final class ProfileController
{
    #[Responds(status: 204)]
    public function upload(string $other, Line $line, Upload $upload): void {}

    /**
     * Answers nothing at all.
     */
    #[Responds(status: 204)]
    public function __invoke(): void {}
}
