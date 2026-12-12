<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests\Fixtures;

use EugeneErg\AssertHttp\Decoder;
use Override;

final readonly class Csv implements Decoder
{
    /**
     * @return list<string>
     */
    #[Override]
    public function decode(string $text): array
    {
        return explode(';', $text);
    }

    #[Override]
    public function textual(): bool
    {
        return true;
    }
}
