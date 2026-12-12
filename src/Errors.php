<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel;

use Closure;
use EugeneErg\Assert\Violation;
use Illuminate\Support\MessageBag;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * Violations as Laravel takes errors: messages by keys in dots, "items.1.qty".
 *
 *     $order = Assert::hydrate(Order::class, $request->all(), Errors::exception());
 *     // a failure is Laravel's ValidationException: 422 with the errors, or back to the form with them
 */
final class Errors
{
    private function __construct() {}

    /**
     * The messages by key; a violation of the whole data goes under the prefix, "" without one.
     *
     * @param list<Violation> $violations
     * @param string          $prefix     the key the data stands at, "order" for "order.items.1.qty"
     *
     * @return array<string, non-empty-list<string>>
     */
    public static function messages(array $violations, string $prefix = ''): array
    {
        $messages = [];

        foreach ($violations as $violation) {
            $messages[self::key($violation->path, $prefix)][] = $violation->message;
        }

        return $messages;
    }

    /**
     * Adds the violations to the errors of a validator.
     *
     * @param list<Violation> $violations
     */
    public static function add(MessageBag $errors, array $violations, string $prefix = ''): void
    {
        foreach (self::messages($violations, $prefix) as $key => $messages) {
            foreach ($messages as $message) {
                $errors->add($key, $message);
            }
        }
    }

    /**
     * What assert() and Assert::hydrate() take to throw Laravel's ValidationException.
     *
     * @return Closure(non-empty-list<Violation>): ValidationException
     */
    public static function exception(string $prefix = ''): Closure
    {
        return static function (array $violations) use ($prefix): ValidationException {
            // a validator of its own, as ValidationException::withMessages() makes one but through a facade
            $validator = new Validator(new Translator(new ArrayLoader(), 'en'), [], []);
            self::add($validator->errors(), $violations, $prefix);

            return new ValidationException($validator);
        };
    }

    /**
     * @param list<int|string> $path
     */
    public static function key(array $path, string $prefix = ''): string
    {
        return implode('.', $prefix === '' ? $path : [$prefix, ...$path]);
    }
}
