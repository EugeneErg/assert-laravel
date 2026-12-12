<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests;

use EugeneErg\Assert\Assert;
use EugeneErg\Assert\Violation;
use EugeneErg\AssertLaravel\Errors;
use EugeneErg\AssertLaravel\Matches;
use EugeneErg\AssertLaravel\Tests\Fixtures\Line;
use EugeneErg\AssertLaravel\Tests\Fixtures\Order;
use EugeneErg\AssertLaravel\Tests\Fixtures\Plain;
use EugeneErg\AssertLaravel\Tests\Fixtures\StoreOrder;
use EugeneErg\AssertLaravel\ValidatesWithAssert;
use EugeneErg\Assert\ValidationException as AssertFailed;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\PotentiallyTranslatedString;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Illuminate\Translation\Translator;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * Violations where Laravel keeps its errors.
 *
 * @internal
 */
#[CoversClass(Errors::class)]
#[CoversClass(Matches::class)]
#[CoversTrait(ValidatesWithAssert::class)]
final class LaravelTest extends TestCase
{
    private const array ORDER = ['email' => 'ann@example.com', 'lines' => [['sku' => 'A', 'qty' => 1]]];

    public function testMessagesByKey(): void
    {
        $violations = [new Violation('a', [], 'whole'), new Violation('b', ['lines', 1, 'qty'], 'qty'), new Violation('c', ['lines', 1, 'qty'], 'again')];

        self::assertSame(['' => ['whole'], 'lines.1.qty' => ['qty', 'again']], Errors::messages($violations));
        self::assertSame(['order' => ['whole'], 'order.lines.1.qty' => ['qty', 'again']], Errors::messages($violations, 'order'));
    }

    public function testTheExceptionOfLaravel(): void
    {
        try {
            Assert::hydrate(Order::class, ['email' => 'no', 'lines' => []], Errors::exception('order'));
            self::fail('No exception');
        } catch (ValidationException $exception) {
            self::assertSame([
                'order.email' => ['email must be an email address'],
                'order.lines' => ['count of lines must be greater than or equal to 1'],
            ], $exception->errors());
        }
    }

    public function testAFieldAmongTheRulesOfLaravel(): void
    {
        $validator = $this->validator(
            ['email' => 'no', 'order' => ['email' => 'ann@example.com', 'lines' => [['sku' => 'a', 'qty' => 0]]], 'ok' => 'a'],
            [
                'email' => ['required', new Matches(Assert::that(Assert::value())->email())],
                'order' => [new Matches(Assert::attributes(Order::class))],
                'ok' => [new Matches(Assert::isString(Assert::value()))],
            ],
        );

        self::assertSame([
            'email' => ['email must be an email address'],
            'order.lines.0.sku' => ['order.lines[0].sku must match "/^[A-Z]+$/"'],
            'order.lines.0.qty' => ['order.lines[0].qty must be greater than 0'],
        ], $validator->errors()->toArray());
    }

    public function testAFieldWithoutAValidator(): void
    {
        $messages = [];

        (new Matches(Assert::key('a')->isString()))->validate('field', ['a' => 1], static function (string $message) use (&$messages): PotentiallyTranslatedString {
            $messages[] = $message;

            return new PotentiallyTranslatedString($message, new Translator(new ArrayLoader(), 'en'));
        });

        self::assertSame(['field.a must be of type string, int given'], $messages);
    }

    /**
     * @throws BadRequestException
     */
    public function testAFormRequest(): void
    {
        $request = StoreOrder::create('/orders', 'POST', ['email' => 'no', 'lines' => [['sku' => 'A', 'qty' => 1]]]);
        $validator = $this->validator($request->all(), ['email' => 'string']);
        $request->withValidator($validator);

        self::assertSame(['email' => ['email must be an email address']], $validator->errors()->toArray());
    }

    /**
     * @throws BadRequestException
     * @throws AssertFailed
     */
    public function testAFormRequestBecomesItsObject(): void
    {
        $request = StoreOrder::create('/orders', 'POST', self::ORDER);
        $validator = $this->validator($request->all(), []);
        $request->withValidator($validator);

        self::assertTrue($validator->passes());
        self::assertEquals(new Order('ann@example.com', [new Line('A', 1)]), $request->toObject());
    }

    /**
     * @throws BadRequestException
     * @throws AssertFailed
     */
    public function testAFormRequestOfARule(): void
    {
        $request = Plain::create('/orders', 'POST', ['name' => 1]);
        $validator = $this->validator($request->all(), []);
        $request->withValidator($validator);

        self::assertSame(['name' => ['name must be of type string, int given']], $validator->errors()->toArray());

        $this->expectExceptionObject(new LogicException(Plain::class . ' overrides dataClass() to become an object, or assertRule() to be checked.'));

        $request->toObject();
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, mixed>    $rules
     */
    private function validator(array $data, array $rules): Validator
    {
        return new Validator(new Translator(new ArrayLoader(), 'en'), $data, $rules);
    }
}
