<?php

namespace OwenIt\Auditing\Tests\Models;

class ArticleAuditingReviewedOnly extends Article
{
    protected $table = 'articles';

    protected function isEventAuditable($event): bool
    {
        return (bool) $this->reviewed && parent::isEventAuditable($event);
    }
}
