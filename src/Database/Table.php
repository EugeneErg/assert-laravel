<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Database;

use EugeneErg\Assert\Lookup\Rows;
use Illuminate\Container\Container;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use LogicException;
use Override;

/**
 * The rows of a table of the application, for #[Exists] and #[Unique].
 *
 * @internal
 */
final readonly class Table implements Rows
{
    /**
     * @param string      $table      its name, or the class of its model
     * @param null|string $connection of the configuration; null for that of the model, or the default
     * @param string      $key        the column that tells the row that does not count
     */
    public function __construct(private string $table, private ?string $connection, private string $key = 'id') {}

    #[Override]
    public function among(array $values, bool $keys): iterable
    {
        $columns = array_keys($values);
        // under a name of its own: the key may be a column searched for
        $query = $this->query()->distinct()->select($keys ? [...$columns, $this->key . ' as except'] : $columns);

        foreach ($values as $column => $wanted) {
            $given = array_filter($wanted, is_string(...));
            $query->where(static function (Builder $query) use ($column, $wanted, $given): void {
                $query->whereIn($column, $given);

                if (\count($given) < \count($wanted)) {
                    $query->orWhereNull($column);
                }
            });
        }

        foreach ($query->get() as $row) {
            yield array_values((array) $row);
        }
    }

    #[Override]
    public function has(array $row, ?string $except): bool
    {
        // where() of null is whereNull()
        $query = $this->query()->where($row);

        return ($except === null ? $query : $query->where($this->key, '!=', $except))->exists();
    }

    private function query(): Builder
    {
        try {
            $connections = Container::getInstance()->make(ConnectionResolverInterface::class);
        } catch (BindingResolutionException $exception) {
            throw new LogicException('#[Exists] and #[Unique] ask the database of the application: the container has none.', previous: $exception);
        }

        $model = is_subclass_of($this->table, Model::class) ? new ($this->table)() : null;

        return $connections
            ->connection($this->connection ?? $model?->getConnectionName())
            ->table($model?->getTable() ?? $this->table)
        ;
    }
}
