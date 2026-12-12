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

## Requests and responses

With [eugene-erg/assert-http](https://github.com/EugeneErg/assert-http) (`composer require eugene-erg/assert-http`), a class reads a request of Laravel from its path, its query, its headers, its cookies and its body, and writes a response; the same for an API you call with the HTTP client of Laravel:

```php
use EugeneErg\AssertLaravel\Http\{ClientRequestWriter, ClientResponseReader, RequestReader, ResponseWriter};

// a controller
$order = (new RequestReader())->read($request)->hydrate(ShowOrder::class);   // the parameters of the route, as in the URL
return (new ResponseWriter())->write(Output::of($order), 201);

// an API you call
$response = (new ClientRequestWriter(Http::getFacadeRoot()))->write(Output::of($query), 'GET', 'https://api.test/orders/{id}');
$answer = (new ClientResponseReader())->read($response)->hydrate(OrderView::class);   // whatever the status
```

The path is the parameters of the route as they were in the URL, not the models bound to them. The readers take `Decoders` of your own formats, the writers an `Encoder`; `UploadedFiles::multipart()` sends an uploaded file by the name it came with. Installed, the package tells Assert that name too, so `#[A\Extension('jpg')]` checks it and not the temporary one.

## Messages

The messages are those of Assert, in English. For other languages, translate the violations with [eugene-erg/assert-icu-i18n-translator](https://github.com/EugeneErg/assert-icu-i18n-translator) before `Errors::messages()`.

## Development

```bash
composer check   # code style, PHPStan at max, tests, 100% of mutants killed
```
