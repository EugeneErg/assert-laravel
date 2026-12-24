<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests;

use ReflectionException;
use ReflectionFunction;
use EugeneErg\Assert\Assert;
use EugeneErg\Assert\Attributes\Constraint;
use EugeneErg\Assert\Attributes\Field;
use EugeneErg\Assert\Violation;
use EugeneErg\AssertLaravel\Attributes\Exists;
use EugeneErg\AssertLaravel\Attributes\Unique;
use EugeneErg\AssertLaravel\Database\Table;
use EugeneErg\AssertLaravel\Tests\Fixtures\Database\Page;
use EugeneErg\AssertLaravel\Tests\Fixtures\Database\PageForm;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\ConnectionResolverInterface;
use LogicException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A real database, SQLite in memory: what is asked of it, and how often.
 *
 * @internal
 */
#[CoversClass(Exists::class)]
#[CoversClass(Unique::class)]
#[CoversClass(Table::class)]
final class DatabaseTest extends TestCase
{
    private Manager $database;

    #[Override]
    protected function setUp(): void
    {
        $container = new Container();
        Container::setInstance($container);
        $this->database = new Manager($container);
        $this->database->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->database->addConnection(['driver' => 'sqlite', 'database' => ':memory:'], 'site');
        $container->instance(ConnectionResolverInterface::class, $this->database->getDatabaseManager());

        $main = $this->database->getConnection();
        $main->statement('CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT COLLATE NOCASE, name TEXT)');
        $main->statement('CREATE TABLE tags (id INTEGER PRIMARY KEY, hidden INTEGER)');
        $main->table('users')->insert([['id' => 1, 'email' => 'ann@example.com', 'name' => 'ann'], ['id' => 2, 'email' => 'bob@example.com', 'name' => null]]);
        $main->table('tags')->insert([['id' => 1, 'hidden' => 0], ['id' => 2, 'hidden' => 1], ['id' => 3, 'hidden' => 0]]);
        $site = $this->database->getConnection('site');
        $site->statement('CREATE TABLE pages (id INTEGER PRIMARY KEY, site_id INTEGER, slug TEXT)');
        $site->table('pages')->insert([['id' => 1, 'site_id' => 1, 'slug' => 'about'], ['id' => 2, 'site_id' => null, 'slug' => 'home'], ['id' => 3, 'site_id' => 2, 'slug' => 'news']]);

        foreach ([$main, $site] as $connection) {
            $connection->enableQueryLog();
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        Container::setInstance(null);
    }

    /**
     * @param list<mixed>  $values
     * @param list<string> $messages
     */
    #[DataProvider('provideValuesCases')]
    public function testValues(Constraint $attribute, array $values, array $messages, int $queries): void
    {
        self::assertSame($messages, self::messages(Assert::each(Assert::value(), $attribute->rule(Assert::value()))->violations($values)));
        self::assertCount($queries, $this->database->getConnection()->getQueryLog());
    }

    /**
     * @return iterable<string, array{Constraint, list<mixed>, list<string>, int}>
     */
    public static function provideValuesCases(): iterable
    {
        yield 'exist' => [new Exists('users'), [1, '2', 1], [], 1];

        yield 'one does not' => [new Exists('users'), [1, 5], ['[1] must refer to an existing record'], 1];

        yield 'another column' => [new Exists('users', 'name'), ['ann', 'Ann'], ['[1] must refer to an existing record'], 1];

        yield 'as the database compares' => [new Exists('users', 'email'), ['ANN@example.com', 'bob@example.com', 'eve@example.com'], ['[2] must refer to an existing record'], 3];

        yield 'free' => [new Unique('users', 'email'), ['eve@example.com', 'zoe@example.com'], [], 1];

        yield 'taken' => [new Unique('users', 'email'), ['eve@example.com', 'bob@example.com'], ['[1] must not be taken'], 1];

        yield 'taken in another case' => [new Unique('users', 'email'), ['Bob@example.com'], ['[0] must not be taken'], 2];

        yield 'a number among strings' => [new Unique('users', 'name'), [0], [], 1];

        yield 'more than a query takes' => [new Exists('users'), [...range(3, 1002), 1], array_map(static fn(int $index): string => "[{$index}] must refer to an existing record", range(0, 999)), 3];

        yield 'another connection' => [new Exists('pages', connection: 'site'), [1, 2], [], 0];

        yield 'a constant beside it' => [new Exists('users', with: ['name' => null]), [1, 2], ['[0] must refer to an existing record'], 1];
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string>         $messages
     */
    #[DataProvider('provideAClassCases')]
    public function testAClass(array $data, array $messages, int $queries): void
    {
        self::assertSame($messages, self::messages(Assert::attributes(PageForm::class)->violations($data)));
        self::assertCount($queries, [...$this->database->getConnection()->getQueryLog(), ...$this->database->getConnection('site')->getQueryLog()]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<string>, int}>
     */
    public static function provideAClassCases(): iterable
    {
        yield 'free on this site' => [['slug' => 'about', 'site' => 2], [], 1];

        yield 'taken on this site' => [['slug' => 'about', 'site' => 1], ['slug must not be taken'], 1];

        yield 'taken with null' => [['slug' => 'home'], ['slug must not be taken'], 1];

        yield 'the page being changed' => [['slug' => 'about', 'site' => 1, 'id' => 1], [], 1];

        yield 'another page being changed' => [['slug' => 'about', 'site' => 1, 'id' => 2], ['slug must not be taken'], 1];

        yield 'a list' => [['slug' => 'new', 'tags' => [1, 2, 3, 4]], ['tags[1] must refer to an existing record', 'tags[3] must refer to an existing record'], 2];

        yield 'data that fail' => [['slug' => 'much too long', 'tags' => [4]], ['length of slug must be less than or equal to 10'], 0];
    }

    /**
     * The database finds the row of another item, "ann@example.com" of ann: it is not that of ANN of bob.
     */
    public function testRowsOfNoItemInAnotherCase(): void
    {
        $rule = Assert::each(Assert::value(), (new Exists('users', 'email', ['name' => new Field('name')]))->rule(Assert::ref('email')));

        self::assertSame(['[0].email must refer to an existing record', '[1].email must refer to an existing record'], self::messages($rule->violations([
            ['email' => 'ANN@example.com', 'name' => 'bob'],
            ['email' => 'bob@example.com', 'name' => 'ann'],
        ])));
        self::assertSame([], $rule->violations([['email' => 'ANN@example.com', 'name' => 'ann']]));
    }

    public function testTheKeyIsTheColumnItself(): void
    {
        $rule = (new Unique('users', 'id', new Field('old')))->rule(Assert::ref('id'));

        self::assertSame([], $rule->violations(['id' => 1, 'old' => 1]));
        self::assertSame(['id must not be taken'], self::messages($rule->violations(['id' => 1, 'old' => 2])));
        self::assertCount(2, $this->database->getConnection()->getQueryLog());
    }

    public function testAnotherConnectionThanThatOfTheModel(): void
    {
        $main = $this->database->getConnection();
        $main->statement('CREATE TABLE pages (id INTEGER PRIMARY KEY)');
        $main->table('pages')->insert(['id' => 9]);

        self::assertTrue((new Exists(Page::class, connection: 'default'))->rule(Assert::value())->validate(9));
        self::assertFalse((new Exists(Page::class))->rule(Assert::value())->validate(9));
    }

    public function testAnApplicationWithoutADatabase(): void
    {
        Container::setInstance(new Container());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('#[Exists] and #[Unique] ask the database of the application: the container has none.');

        (new Exists('users'))->rule(Assert::value())->validate(1);
    }

    /**
     * Rows of two items that are the row of neither: each is asked about, and the answer is right.
     */
    public function testRowsOfNoItem(): void
    {
        $site = $this->database->getConnection('site');
        $site->table('pages')->insert(['id' => 4, 'site_id' => 2, 'slug' => 'about']);
        $site->flushQueryLog();
        $rule = Assert::each(Assert::value(), (new Unique('pages', 'slug', new Field('id'), with: ['site_id' => new Field('site')], connection: 'site'))->rule(Assert::ref('slug')));

        self::assertSame(['[0].slug must not be taken'], self::messages($rule->violations([
            ['slug' => 'about', 'site' => 1, 'id' => null],
            ['slug' => 'news', 'site' => 2, 'id' => 3],
            ['slug' => 'home', 'site' => 1, 'id' => 7],
        ])));
        self::assertCount(3, $site->getQueryLog());
        // each value once: three slugs, two sites
        self::assertSame(['about', 'news', 'home', '1', '2'], $site->getQueryLog()[0]['bindings'] ?? null);
    }

    /**
     * @param list<Violation> $violations
     *
     * @return list<string>
     */
    private static function messages(array $violations): array
    {
        return array_map(static fn(Violation $violation): string => $violation->message, $violations);
    }

    /**
     * A plain parameter, of a constructor or of a method that reads a value, has rules too.
     *
     * @throws ReflectionException
     */
    public function testTheAttributesOnAParameter(): void
    {
        $function = new ReflectionFunction(static fn(#[Exists('tags')] int $tag, #[Unique('pages', 'slug')] string $slug): bool => true);

        foreach ($function->getParameters() as $parameter) {
            foreach ($parameter->getAttributes() as $attribute) {
                self::assertInstanceOf(Constraint::class, $attribute->newInstance());
            }
        }
    }
}
