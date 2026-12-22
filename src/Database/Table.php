<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Database;

use EugeneErg\Assert\Attributes\Field;
use EugeneErg\Assert\Expressions\Ref;
use Illuminate\Container\Container;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use LogicException;

/**
 * The rows of a table a question of #[Exists] or #[Unique] is about: which of the values given are in it.
 *
 * @internal
 */
final readonly class Table
{
    /** how many values go in one query: databases limit them */
    private const int VALUES = 500;

    /** what goes with a value, by the name of its column */
    private const string WITH = 'with ';

    private const string EXCEPT = 'except';

    /**
     * @param string                                    $table      its name, or the class of its model
     * @param array<string, null|bool|Field|int|string> $with       other columns of the row, with what they hold
     * @param null|string                               $connection of the configuration; null for that of the model, or the default
     * @param string                                    $key        the column that tells the row left out
     * @param null|Field                                $except     the key of the row left out
     */
    public function __construct(
        private string $table,
        private string $column,
        private array $with,
        private ?string $connection,
        private string $key = 'id',
        private ?Field $except = null,
    ) {}

    /**
     * What Assert::known() takes to give with a value.
     *
     * @return array<string, null|bool|int|Ref|string>
     */
    public function operands(): array
    {
        $operands = [];

        foreach ($this->with as $column => $value) {
            $operands[self::WITH . $column] = $value instanceof Field ? $value->ref() : $value;
        }

        return $this->except === null ? $operands : [...$operands, self::EXCEPT => $this->except->ref()];
    }

    /**
     * Those of the items that have a row.
     *
     * @param list<mixed> $items the values; arrays of "value" and the operands when there are any
     *
     * @return list<mixed>
     */
    public function find(array $items): array
    {
        $found = [];

        foreach (array_chunk($items, self::VALUES) as $chunk) {
            array_push($found, ...$this->among($chunk));
        }

        return $found;
    }

    /**
     * One query tells the rows written as the items are. A row found that is written as none of them equals one to the
     * database, which may not tell "Ann" from "ann": then it is asked about each item left.
     *
     * @param non-empty-list<mixed> $items
     *
     * @return list<mixed>
     */
    private function among(array $items): array
    {
        $keys = $this->keys($items);
        $found = [];
        $left = [];
        $asked = [];

        foreach ($items as $item) {
            $row = serialize($this->row($item));

            $except = $this->except($item);

            if (array_filter($keys[$row] ?? [], static fn(?string $key): bool => $key !== $except) !== []) {
                $found[] = $item;
            } else {
                $left[] = $item;
            }

            $asked[] = $row;
        }

        if (array_diff_key($keys, array_flip($asked)) === []) {
            return $found;
        }

        foreach ($left as $item) {
            if ($this->has($item)) {
                $found[] = $item;
            }
        }

        return $found;
    }

    /**
     * The keys of the rows that may be those of the items, by how each row is written.
     *
     * @param non-empty-list<mixed> $items
     *
     * @return array<string, non-empty-list<null|string>>
     */
    private function keys(array $items): array
    {
        $columns = [$this->column, ...array_keys($this->with)];
        $query = $this->query()->distinct()->select($this->except === null ? $columns : [...$columns, $this->key . ' as except']);
        $rows = array_map($this->row(...), $items);

        foreach ($columns as $index => $column) {
            $values = array_unique(array_column($rows, $index));
            $given = array_filter($values, is_string(...));
            $query->where(static function (Builder $query) use ($column, $values, $given): void {
                $query->whereIn($column, $given);

                if (\count($given) < \count($values)) {
                    $query->orWhereNull($column);
                }
            });
        }

        $keys = [];

        foreach ($query->get() as $row) {
            $row = array_map(self::text(...), array_values((array) $row));
            // no row is left out: any key will do
            $key = $this->except === null ? '' : array_pop($row);
            $keys[serialize($row)][] = $key;
        }

        return $keys;
    }

    /**
     * Whether the item has a row, as the database compares.
     */
    private function has(mixed $item): bool
    {
        $query = $this->query();
        $row = $this->row($item);

        foreach ([$this->column, ...array_keys($this->with)] as $index => $column) {
            // where() of null is whereNull()
            $query->where($column, $row[$index] ?? null);
        }

        $except = $this->except($item);

        return ($except === null ? $query : $query->where($this->key, '!=', $except))->exists();
    }

    /**
     * What the columns of a row of the item hold.
     *
     * @return non-empty-list<null|string>
     */
    private function row(mixed $item): array
    {
        $row = [self::text(\is_array($item) ? $item['value'] ?? null : $item)];

        foreach (array_keys($this->with) as $column) {
            $row[] = self::text(\is_array($item) ? $item[self::WITH . $column] ?? null : null);
        }

        return $row;
    }

    private function except(mixed $item): ?string
    {
        return self::text(\is_array($item) ? $item[self::EXCEPT] ?? null : null);
    }

    /**
     * A value as a string: a number compared with a column of strings would equal "abc" to MySQL.
     */
    private static function text(mixed $value): ?string
    {
        return \is_scalar($value) ? (string) (\is_bool($value) ? (int) $value : $value) : null;
    }

    private function query(): Builder
    {
        $model = is_subclass_of($this->table, Model::class) ? new ($this->table)() : null;

        try {
            $connections = Container::getInstance()->make(ConnectionResolverInterface::class);
        } catch (BindingResolutionException $exception) {
            throw new LogicException('#[Exists] and #[Unique] ask the database of the application: the container has none.', previous: $exception);
        }

        return $connections
            ->connection($this->connection ?? $model?->getConnectionName())
            ->table($model?->getTable() ?? $this->table)
        ;
    }
}
