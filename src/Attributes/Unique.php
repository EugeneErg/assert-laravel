<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Attributes;

use Attribute;
use EugeneErg\Assert\Assert;
use EugeneErg\Assert\Attributes\Constraint;
use EugeneErg\Assert\Attributes\Field;
use EugeneErg\Assert\Expressions\Expression;
use EugeneErg\Assert\Lookup\Search;
use EugeneErg\Assert\Rule;
use EugeneErg\AssertLaravel\Database\Table;
use Override;

/**
 * No row of the database has the value, as the database compares: asked once about all the values of the data, and
 * only when the rest holds. Of two requests at a time both may find it free: keep the unique index of the table too.
 *
 *     #[Unique('users', 'email')]
 *     #[Unique('users', 'email', except: new A\Field('id'))]                   // but the row of $id, being changed
 *     #[Unique(Page::class, 'slug', with: ['site_id' => new A\Field('siteId')])]
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER | Attribute::IS_REPEATABLE)]
final readonly class Unique extends Constraint
{
    private Search $search;

    /**
     * @param string                                    $table      its name, or the class of its model
     * @param null|Field                                $except     the property with the key of the row being changed; null in it leaves out none
     * @param string                                    $key        the column of that key
     * @param array<string, null|bool|Field|int|string> $with       other columns the value is unique with, and what they hold
     * @param null|string                               $connection of the configuration; null for that of the model, or the default
     */
    public function __construct(string $table, string $column, ?Field $except = null, string $key = 'id', array $with = [], ?string $connection = null)
    {
        $this->search = new Search(new Table($table, $connection, $key), $column, $with, $except);
    }

    #[Override]
    public function rule(Expression $subject): Rule
    {
        return Assert::not($this->search->rule($subject, 'be taken'));
    }
}
