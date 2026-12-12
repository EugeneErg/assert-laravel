# eugene-erg/assert-laravel

Rules of [eugene-erg/assert](https://github.com/EugeneErg/Assert) in Laravel: among its validation rules, in form requests, and as its `ValidationException`. The errors go where Laravel puts its own: back to the form, or a 422 with them, under keys in dots (`lines.1.qty`).

```bash
composer require eugene-erg/assert-laravel
```

## A request that becomes an object

```php
use EugeneErg\AssertLaravel\ValidatesWithAssert;
use Illuminate\Foundation\Http\FormRequest;

final class StoreOrder extends FormRequest
{
    /** @use ValidatesWithAssert<Order> */
    use ValidatesWithAssert;

    protected function dataClass(): string
    {
        return Order::class;   // checked by its attributes
    }
}

public function store(StoreOrder $request): Response
{
    $order = $request->toObject();   // Order, built by Assert::hydrate()
}
```

The attributes run after `rules()`, which may still hold rules of Laravel. Override `assertRule()` to check the request by a rule of your own instead.

## In a controller or a service

```php
use EugeneErg\AssertLaravel\Errors;

$order = Assert::hydrate(Order::class, $request->all(), Errors::exception());
$rule->assert($data, Errors::exception('order'));   // keys under "order."
```

A failure is Laravel's `ValidationException`: its handler turns it into a 422 or a redirect, as for any validation.

## One field among the rules of Laravel

```php
use EugeneErg\AssertLaravel\Matches;

$request->validate([
    'email' => ['required', new Matches(Assert::that(Assert::value())->email())],
    'order' => [new Matches(Assert::attributes(Order::class))],   // order.lines.0.qty: order.lines[0].qty must be greater than 0
]);
```

The messages name the field; a violation inside it lies at its own key.

## Messages

The messages are those of Assert, in English. For other languages, translate the violations with [eugene-erg/assert-icu-i18n-translator](https://github.com/EugeneErg/assert-icu-i18n-translator) before `Errors::messages()`.

## Development

```bash
composer check   # code style, PHPStan at max, tests, 100% of mutants killed
```
