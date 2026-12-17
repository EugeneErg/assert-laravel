<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests\Fixtures;

use ArrayObject;
use EugeneErg\AssertHttp\Attributes\Status;
use Illuminate\Http\Response;

/**
 * A controller of return types: its answers are what it returns.
 */
final class TypedController
{
    /**
     * @throws Missing|Taken
     * @throws Unknown
     */
    public function show(): Line
    {
        return new Line('A', 1);
    }

    #[Status(201)]
    public function create(): Line
    {
        return new Line('A', 1);
    }

    public function delete(): void {}

    /**
     * @throws Missing
     */
    public function missing(): Line
    {
        throw new Missing('No line 7');
    }

    public function legacy(): Response
    {
        return new Response('legacy', 202);
    }

    /**
     * @return ArrayObject<string, int>
     */
    public function model(): ArrayObject
    {
        return new ArrayObject(['a' => 1]);
    }

    public function other(bool $line = false): Line|ShowOrder
    {
        return $line ? new Line('A', 1) : new ShowOrder(1, 'r');
    }

    public function __invoke(): Line
    {
        return new Line('A', 1);
    }
}
