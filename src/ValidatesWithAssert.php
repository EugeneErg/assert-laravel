<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel;

use EugeneErg\Assert\Assert;
use EugeneErg\Assert\Rule;
use EugeneErg\Assert\ValidationException;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Request;
use LogicException;

/**
 * A form request checked by a rule of eugene-erg/assert, or by the attributes of a class that it then becomes:
 *
 *     final class StoreOrder extends FormRequest
 *     {
 *         use ValidatesWithAssert;
 *
 *         protected function dataClass(): string
 *         {
 *             return Order::class;
 *         }
 *     }
 *
 *     public function store(StoreOrder $request) { $order = $request->toObject(); ... }
 *
 * The errors go where Laravel puts its own: back to the form, or a 422 with them. rules() may add rules of Laravel.
 *
 * @template T of object
 *
 * @phpstan-require-extends Request
 */
trait ValidatesWithAssert
{
    /**
     * Called by FormRequest with its validator: the rule runs after the rules of Laravel.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            Errors::add($validator->errors(), $this->assertRule()->violations($this->all()));
        });
    }

    /**
     * The request as the object of dataClass(), once it has passed.
     *
     * @return T
     *
     * @throws ValidationException when the data does not pass: only when the request was not validated before
     */
    public function toObject(): object
    {
        return Assert::hydrate($this->dataClass(), $this->all());
    }

    /**
     * The rule of the request: the attributes of dataClass(), unless overridden.
     */
    protected function assertRule(): Rule
    {
        return Assert::attributes($this->dataClass());
    }

    /**
     * The class the request becomes.
     *
     * @return class-string<T>
     */
    protected function dataClass(): string
    {
        throw new LogicException(\sprintf('%s overrides dataClass() to become an object, or assertRule() to be checked.', static::class));
    }
}
