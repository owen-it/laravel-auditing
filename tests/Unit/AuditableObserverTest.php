<?php

namespace OwenIt\Auditing\Tests\Unit;

use Illuminate\Support\Facades\Event;
use OwenIt\Auditing\AuditableObserver;
use OwenIt\Auditing\Events\DispatchAudit;
use OwenIt\Auditing\Events\DispatchingAudit;
use OwenIt\Auditing\Models\Audit;
use OwenIt\Auditing\Tests\AuditingTestCase;
use OwenIt\Auditing\Tests\Models\Article;
use OwenIt\Auditing\Tests\Models\ArticleAuditingRetrieved;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

class AuditableObserverTest extends AuditingTestCase
{
    #[DataProvider('auditableObserverDispatchTestProvider')]
    public function test_it_will_cancel_the_audit_dispatching_from_an_event_listener($eventMethod): void
    {
        Event::fake(
            [
                DispatchAudit::class,
            ]
        );

        Event::listen(DispatchingAudit::class, function () {
            return false;
        });

        $observer = new AuditableObserver;
        $model = Article::factory()->create();

        $observer->$eventMethod($model);

        $this->assertNull(Audit::first());

        Event::assertNotDispatched(DispatchAudit::class);
    }

    #[DataProvider('auditableObserverDispatchTestProvider')]
    public function test_it_dispatches_the_correct_events(string $eventMethod): void
    {
        Event::fake();

        $observer = new AuditableObserver;
        $model = Article::factory()->create();

        $observer->$eventMethod($model);

        Event::assertDispatched(DispatchingAudit::class, function ($event) use ($model) {
            return $event->model->is($model);
        });

        Event::assertDispatched(DispatchAudit::class, function ($event) use ($model) {
            return $event->model->is($model);
        });
    }

    #[Group('AuditableObserver::retrieved')]
    #[Group('AuditableObserver::created')]
    #[Group('AuditableObserver::updated')]
    #[Group('AuditableObserver::deleted')]
    #[Group('AuditableObserver::restoring')]
    #[Group('AuditableObserver::restored')]
    #[DataProvider('auditableObserverTestProvider')]
    public function test_it_executes_the_auditor_successfully(string $eventMethod, array $expectedBefore, array $expectedAfter): void
    {
        $observer = new AuditableObserver;
        $model = Article::factory()->create(['id' => 1]);

        $this->assertSame($expectedBefore, $observer::$restoring);

        $observer->$eventMethod($model);

        $this->assertSame($expectedAfter, $observer::$restoring);
    }

    public static function auditableObserverTestProvider(): array
    {
        return [
            [
                'retrieved',
                [],
                [],
            ],
            [
                'created',
                [],
                [],
            ],
            [
                'updated',
                [],
                [],
            ],
            [
                'deleted',
                [],
                [],
            ],
            [
                'restoring',
                [],
                [Article::class . '_1' => true],
            ],
            [
                'restored',
                [Article::class . '_1' => true],
                [],
            ],
        ];
    }

    public static function auditableObserverDispatchTestProvider(): array
    {
        return [
            [
                'created',
            ],
            [
                'updated',
            ],
            [
                'deleted',
            ],
            [
                'restored',
            ],
        ];
    }

    public function test_it_does_not_listen_to_the_retrieved_event_when_it_is_not_audited(): void
    {
        Article::clearBootedModels();

        $article = Article::factory()->create();

        $dispatcher = Article::getEventDispatcher();
        $this->assertFalse($dispatcher->hasListeners(\sprintf('eloquent.retrieved: %s', Article::class)));

        foreach (['created', 'updated', 'deleted', 'restoring', 'restored'] as $event) {
            $this->assertTrue($dispatcher->hasListeners(\sprintf('eloquent.%s: %s', $event, Article::class)), $event);
        }

        $article->delete();
        $article->restore();

        $this->assertSame(
            ['created', 'deleted', 'restored'],
            Audit::query()->orderBy('id')->pluck('event')->all()
        );
    }

    #[DataProvider('retrievedAuditEventsProvider')]
    public function test_it_listens_to_the_retrieved_event_when_it_is_audited(array $auditEvents): void
    {
        $this->app['config']->set('audit.events', $auditEvents);
        Article::clearBootedModels();

        Article::factory()->create();

        $this->assertTrue(Article::getEventDispatcher()->hasListeners(\sprintf('eloquent.retrieved: %s', Article::class)));

        Article::first();

        $this->assertSame(1, Audit::query()->where('event', 'retrieved')->count());
    }

    public static function retrievedAuditEventsProvider(): array
    {
        return [
            'event name' => [['created', 'retrieved']],
            'event with attribute getter' => [['retrieved' => 'getRetrievedEventAttributes']],
            'wildcard' => [['*']],
            'partial wildcard' => [['retr*']],
        ];
    }

    public function test_it_listens_to_the_retrieved_event_when_the_model_audits_it(): void
    {
        $this->app['config']->set('audit.events', ['created', 'updated']);
        ArticleAuditingRetrieved::clearBootedModels();

        Article::factory()->create();

        $this->assertFalse(Article::getEventDispatcher()->hasListeners(\sprintf('eloquent.retrieved: %s', Article::class)));

        $this->assertNotNull(ArticleAuditingRetrieved::first());

        $this->assertTrue(ArticleAuditingRetrieved::getEventDispatcher()->hasListeners(\sprintf('eloquent.retrieved: %s', ArticleAuditingRetrieved::class)));
        $this->assertSame(1, Audit::query()->where('event', 'retrieved')->count());
    }
}
