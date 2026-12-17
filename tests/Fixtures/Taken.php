<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests\Fixtures;

use EugeneErg\AssertHttp\Attributes\Status;
use EugeneErg\AssertHttp\Problems\FailureException;

#[Status(409)]
final class Taken extends FailureException {}
