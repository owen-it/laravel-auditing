<?php

namespace OwenIt\Auditing\Tests\Models;

class ArticleAuditingRetrieved extends Article
{
    protected $table = 'articles';

    protected $auditEvents = [
        'retrieved',
    ];
}
