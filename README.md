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

## The database

Two attributes ask it what the data cannot tell, wherever the class is checked: in a form request, a controller, `Assert::hydrate()`.

```php
use EugeneErg\Assert\Attributes as A;
use EugeneErg\AssertLaravel\Attributes\{Exists, Unique};

final readonly class SavePage
{
    public function __construct(
        #[Unique(Page::class, 'slug', except: new A\Field('id'), with: ['site_id' => new A\Field('siteId')])]
        public string $slug,
        #[Exists('sites')]                                              // sites.id
        public int $siteId,
        #[A\Each(new Exists('tags', with: ['deleted_at' => null]))]
        public array $tags = [],
        public ?int $id = null,                                         // the page being changed, or null
    ) {}
}
```

- **One query** for all the values of an attribute, however many lines the data has (`exists` and `unique` of Laravel make one for each line), and none when the rest of the data fails.
- A table by its name or by its model, with the connection of the model; `connection:` names another.
- The database compares: where it does not tell `Ann@x.com` from `ann@x.com`, the address is taken. A value written otherwise than its row takes a query of its own.
- Of two requests at a time both may find a value free: keep the unique index too.

A question of your own, to another service or by a query of your own, is `Assert::known()`.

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

## Controllers

A controller takes a class marked `#[FromRequest]` of eugene-erg/assert-http as an argument, read from the request and checked, and answers with a `Reply`; the service provider is discovered by Laravel:

```php
#[FromRequest]
final readonly class ShowOrder
{
    public function __construct(#[Path] #[A\Positive] public int $id, #[Query] public int $page = 1) {}
}

#[Responds(OrderView::class, 200)]
#[Responds(status: 404)]
public function show(ShowOrder $query): Reply
{
    return new Reply($this->orders->view($query), 200);   // written by the attributes of its class
}
```

A violation is answered with a 422, a body not in its format with a 400, both a `ProblemException` that renders a `Problem` of eugene-erg/assert-http in `application/problem+json` (RFC 9457), with `errors` of `{in, pointer, code, detail}`: `{"in": "path", "pointer": "/id", "code": "greaterThan", "detail": "path.id must be greater than 0"}`. For the errors of Laravel (`{message, errors: {"path.id": [...]}}`, as Precognition and forms of JSON expect), set `assert.errors` to `laravel` in the configuration: a violation is then the `ValidationException` of Laravel, a body not in its format a `BadRequestHttpException`. Bind a `RequestReader` of your own to read your formats, a `ResponseWriter` to write another: a `Reply` is written by the `Responder` of the container, which the service provider builds with it.

`#[Responds]` declares what the method answers, as many as it has. In debug (`app.debug`: dev and the tests) a `Reply` none of them declares is a `LogicException` naming the attribute to add, so the document of the route says what it answers. A closure a route calls declares the same way, and is checked as well, cached by `route:cache` or not:

```php
Route::get('/orders/{id}', #[Responds(OrderView::class)] fn(ShowOrder $query) => new Reply($orders->view($query)))->name('orders.show');
```

A controller may also return the data itself: its return type is what it answers, and `#[Status]` of eugene-erg/assert-http (on the class of the data, or on the method) is the code, 200 by default, 204 for `void`:

```php
/** @throws OrderNotFound */
#[Status(201)]
public function store(NewOrder $order): OrderView
{
    return $this->orders->create($order);
}

#[Status(404)]
final class OrderNotFound extends FailureException {}   // thrown as new OrderNotFound('No order 7')
```

A `Failure` thrown (a `FailureException`, or any exception of the interface) is rendered as its `Problem` in `application/problem+json`, whatever `assert.errors` is, and not reported; the `@throws` of the controller put it in the document. What Laravel answers with itself (a `Response`, a `Responsable`, a model or a collection, a view, `mixed`) is Laravel's as before; a nullable class of its data (`?OrderView`) is a `LogicException`: null answers nothing, return `void` or declare `#[Responds]`. The service provider wraps the dispatchers of controllers and closures of Laravel for it, a dispatcher the application binds inside.

## The routes for the document of OpenAPI

With eugene-erg/assert-open-api, `OpenApi\RouteDescriber` describes the routes whose controllers or closures declare `#[Responds]` or return a class of their data (or `void`), for the bridge to make the operations of the document of:

```php
$described = (new RouteDescriber(
    guards: ['sanctum' => 'bearer'],                          // the security scheme of a guard
    defaultGuard: config('auth.defaults.guard'),
    errors: config('assert.errors') === 'laravel' ? ErrorFormat::Laravel : ErrorFormat::Problem,
))->describe(Route::getRoutes()->getRoutes());
$described->routes;     // list of RouteDescription
$described->warnings;   // a route of any method, without a name, behind a guard of no scheme
```

`blog/{page?}` is two paths, `/blog/{page}` and `/blog`, of one name; the patterns of `where()` go to the requirements, HEAD beside GET is left out, the tag is the controller without `Controller`. The request class is the argument of `#[FromRequest]`; its body is read in what the `RequestReader` consumes, or in multipart/form-data when it takes files. The middleware gives the access, as the router runs it: of the route, of its controller (`HasMiddleware`, or `middleware()` in the constructor of a `Controller`), of its groups, by the aliases of the application, less `withoutMiddleware()`. `auth` (or `auth:sanctum,api`, `Authenticate` or a class of the application extending it) and `auth.basic` are in the schemes of their guards, any of which lets in; `can` may deny. A guard no scheme is given for is an error, not a route described as open: the document would lie. Each status of the failures in the `@throws` of an action is a response of a `Problem` in `application/problem+json`. The summary and the description of an operation are the first paragraph of the PHPDoc of its controller or closure and the paragraphs after it.

### The document in the repository

With illuminate/console (every application has it), `php artisan assert:openapi` writes the document, as `config/assert.php` says:

```php
'openapi' => [
    'path' => base_path('openapi.json'),                          // or .yaml
    'title' => 'Shop',
    'version' => '1.0.0',
    'openapi' => '3.1',                                           // 3.0, 3.1, 3.2
    'security_schemes' => ['bearer' => ['type' => 'bearer', 'format' => 'JWT']],  // basic, apiKey (name, in), openIdConnect (url)
    'guards' => ['sanctum' => 'bearer'],                          // the scheme of each guard
    'servers' => ['https://api.example.com'],                     // or ['url' => …, 'description' => …] each
    'base' => base_path('legacy.json'),                           // an older document, see below; none by default
    'examples' => false,                                          // an example of each pattern: a promise to readers
],
```

A bare `auth` is the guard of `auth.defaults.guard`; with `assert.errors` of `laravel` the document says the errors of Laravel. It prints the warnings of the routes and the rules the document is looser than. Commit the file, so a change of the API shows in the review; in CI, `php artisan assert:openapi --check` fails while the file is behind the code.

An application moving to this package a controller at a time keeps the document of the others: `base` (or `--base=legacy.json`) is an older document, by hand or of another generator (Scramble, L5-Swagger), JSON or YAML, the routes are laid into. What the routes describe replaces it there; what they do not stays as the base has it; the components only the replaced operations needed leave. The command says how many it replaced (`-v` lists them), and refuses what cannot be one document (another schema of the same name, another version of OpenAPI) naming the place and the way out. The base is a file of its own, never the document written. YAML is read by ext-yaml, or by symfony/yaml without it.

## Messages

The messages are those of Assert, in English. For other languages, translate the violations with [eugene-erg/assert-icu-i18n-translator](https://github.com/EugeneErg/assert-icu-i18n-translator) before `Errors::messages()`.

## Development

```bash
composer check   # code style, PHPStan at max, tests, 100% of mutants killed
```

## License

[MIT](LICENSE)
