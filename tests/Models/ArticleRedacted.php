<?php

namespace OwenIt\Auditing\Tests\Models;

use OwenIt\Auditing\Redactors\LeftRedactor;
use OwenIt\Auditing\Redactors\RightRedactor;

class ArticleRedacted extends Article
{
    protected $table = 'articles';

    public array $attributeModifiers = [
        'title' => LeftRedactor::class,
        'content' => RightRedactor::class,
    ];
}
