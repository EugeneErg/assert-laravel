<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests\Fixtures\Database;

use Illuminate\Database\Eloquent\Model;

final class Page extends Model
{
    protected $table = 'pages';

    protected $connection = 'site';
}
