<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests\Fixtures;

use EugeneErg\Assert\Attributes as A;

final readonly class Order
{
    /**
     * @param list<Line> $lines
     */
    public function __construct(
        #[A\Email]
        public string $email,
        #[A\Count(min: 1)]
        #[A\Each(Line::class)]
        public array $lines,
    ) {}
}
