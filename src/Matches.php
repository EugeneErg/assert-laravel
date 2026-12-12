<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel;

use Closure;
use EugeneErg\Assert\Assert;
use EugeneErg\Assert\Rule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Contracts\Validation\ValidatorAwareRule;
use Override;

/**
 * A rule of eugene-erg/assert among the rules of Laravel, about one field: the messages name the field, and a
 * violation inside it lies at its own key.
 *
 *     $request->validate([
 *         'email' => ['required', new Matches(Assert::that(Assert::value())->email())],
 *         'order' => [new Matches(Assert::attributes(Order::class))],   // order.lines.0.qty: ...
 *     ]);
 */
final class Matches implements ValidationRule, ValidatorAwareRule
{
    private ?Validator $validator = null;

    public function __construct(private readonly Rule $rule) {}

    #[Override]
    public function setValidator(Validator $validator): static
    {
        $this->validator = $validator;

        return $this;
    }

    #[Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // checked as the element of an array at the attribute: the messages name it, "email must be ..."
        $violations = Assert::each(Assert::value(), $this->rule)->violations([$attribute => $value]);

        foreach ($violations as $violation) {
            $key = Errors::key($violation->path);

            if ($key === $attribute || $this->validator === null) {
                $fail($violation->message);
            } else {
                $this->validator->errors()->add($key, $violation->message);
            }
        }
    }
}
