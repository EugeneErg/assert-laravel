<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Attributes;

use Attribute;
use EugeneErg\Assert\Attributes\Constraint;
use EugeneErg\Assert\Attributes\Field;
use EugeneErg\Assert\Expressions\Expression;
use EugeneErg\Assert\Lookup\Search;
use EugeneErg\Assert\Rule;
use EugeneErg\AssertLaravel\Database\Table;
use Override;

/**
 * A row of the database has the value: asked once about all the values of the data, and only when the rest holds.
 *
 *     #[Exists('users')]                                                       // users.id
 *     #[Exists(Product::class, 'sku', with: ['shop_id' => new A\Field('shopId'), 'deleted_at' => null])]
 *     #[A\Each(new Exists('tags'))]                                            // each of a list
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER | Attribute::IS_REPEATABLE)]
final readonly class Exists extends Constraint
{
    private Search $search;

    /**
     * @param string                                    $table      its name, or the class of its model
     * @param array<string, null|bool|Field|int|string> $with       other columns of the row, with what they hold
     * @param null|string                               $connection of the configuration; null for that of the model, or the default
     */
    public function __construct(string $table, string $column = 'id', array $with = [], ?string $connection = null)
    {
        $this->search = new Search(new Table($table, $connection), $column, $with);
    }

    #[Override]
    public function rule(Expression $subject): Rule
    {
        return $this->search->rule($subject, 'refer to an existing record');
    }
}
