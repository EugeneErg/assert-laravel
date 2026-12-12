<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests\Fixtures;

use EugeneErg\Assert\Attributes as A;
use EugeneErg\AssertHttp\Attributes\Cookie;
use EugeneErg\AssertHttp\Attributes\FromRequest;
use EugeneErg\AssertHttp\Attributes\Header;
use EugeneErg\AssertHttp\Attributes\Path;
use EugeneErg\AssertHttp\Attributes\Query;

#[FromRequest]
final readonly class ShowOrder
{
    public function __construct(
        #[Path]
        #[A\Positive]
        public int $id,
        #[Header('X-Request-Id')]
        public string $requestId,
        #[Query]
        public int $page = 1,
        #[Cookie]
        public ?string $session = null,
        public ?string $note = null,
    ) {}
}
