<?php

declare(strict_types=1);

namespace EugeneErg\AssertLaravel\Tests\Fixtures\Database;

use EugeneErg\Assert\Attributes as A;
use EugeneErg\AssertLaravel\Attributes\Exists;
use EugeneErg\AssertLaravel\Attributes\Unique;

final readonly class PageForm
{
    /**
     * @param list<int> $tags
     */
    public function __construct(
        #[Unique(Page::class, 'slug', except: new A\Field('id'), with: ['site_id' => new A\Field('site')])]
        #[A\Length(max: 10)]
        public string $slug,
        public ?int $site = null,
        public ?int $id = null,
        #[A\Each(new Exists('tags', with: ['hidden' => false]))]
        public array $tags = [],
    ) {}
}
