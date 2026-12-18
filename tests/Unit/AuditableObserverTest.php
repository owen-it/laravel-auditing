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
use OwenIt\Auditing\Tests\Models\ArticleAuditingReviewedOnly;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

class AuditableObserverTest extends AuditingTestCase
{
    /**
     * @test
     *
     * @dataProvider auditableObserverDispatchTestProvider
     */
    public function it_will_cancel_the_audit_dispatching_from_an_event_listener($eventMethod)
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
        $model = factory(Article::class)->create();

        $observer->$eventMethod($model);

        $this->assertNull(Audit::first());

        Event::assertNotDispatched(DispatchAudit::class);
    }

    /**
     * @test
     *
     * @dataProvider auditableObserverDispatchTestProvider
     */
    public function it_dispatches_the_correct_events(string $eventMethod)
    {
        Event::fake();

        $observer = new AuditableObserver;
        $model = factory(Article::class)->create();

        $observer->$eventMethod($model);

        Event::assertDispatched(DispatchingAudit::class, function ($event) use ($model) {
            return $event->model->is($model);
        });

        Event::assertDispatched(DispatchAudit::class, function ($event) use ($model) {
            return $event->model->is($model);
        });
    }

    /**
     * @group AuditableObserver::retrieved
     * @group AuditableObserver::created
     * @group AuditableObserver::updated
     * @group AuditableObserver::deleted
     * @group AuditableObserver::restoring
     * @group AuditableObserver::restored
     *
     * @test
     *
     * @dataProvider auditableObserverTestProvider
     */
    public function it_executes_the_auditor_successfully(string $eventMethod, array $expectedBefore, array $expectedAfter)
    {
        $observer = new AuditableObserver;
        $model = factory(Article::class)->create(['id' => 1]);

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

    /**
     * @test
     */
    public function test_it_does_not_listen_to_undeclared_event_when_undeclared_are_skipped(): void
    {
        $this->app['config']->set('audit.skip_undeclared_events', true);
        $article = factory(Article::class)->create();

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

    /**
     * @test
     *
     * @dataProvider retrievedAuditEventsProvider
     */
    public function test_it_listens_to_declared_event_when_undeclared_are_skipped(array $auditEvents, array $undeclaredAuditEvents): void
    {
        $this->app['config']->set('audit.skip_undeclared_events', true);
        $this->app['config']->set('audit.events', $auditEvents);

        factory(Article::class)->create();
        $dispatcher = Article::getEventDispatcher();

        $this->assertTrue($dispatcher->hasListeners(\sprintf('eloquent.retrieved: %s', Article::class)));

        foreach ($undeclaredAuditEvents as $event) {
            $this->assertFalse($dispatcher->hasListeners(\sprintf('eloquent.%s: %s', $event, Article::class)), $event);
        }

        Article::first();

        $this->assertSame(1, Audit::query()->where('event', 'retrieved')->count());
    }

    public static function retrievedAuditEventsProvider(): array
    {
        return [
            'event name' => [['created', 'retrieved'], ['updated', 'deleted', 'restored']],
            'event with attribute getter' => [['retrieved' => 'getRetrievedEventAttributes'], ['created', 'updated', 'deleted', 'restored']],
            'wildcard' => [['*'], []],
            'partial wildcard' => [['retr*'], ['created', 'updated', 'deleted', 'restored']],
        ];
    }

    /**
     * @test
     */
    public function test_skipped_undeclared_events_doesnt_affect_other_auditables(): void
    {
        $this->app['config']->set('audit.skip_undeclared_events', true);
        $this->app['config']->set('audit.events', ['created', 'updated']);

        factory(Article::class)->create();

        $this->assertFalse(Article::getEventDispatcher()->hasListeners(\sprintf('eloquent.retrieved: %s', Article::class)));
        $this->assertFalse(Article::getEventDispatcher()->hasListeners(\sprintf('eloquent.deleted: %s', Article::class)));

        $this->assertNotNull(ArticleAuditingRetrieved::first());

        $this->assertTrue(ArticleAuditingRetrieved::getEventDispatcher()->hasListeners(\sprintf('eloquent.retrieved: %s', ArticleAuditingRetrieved::class)));
        $this->assertSame(1, Audit::query()->where('event', 'retrieved')->count());
    }

    /**
     * @test
     */
    public function test_it_audits_events_added_after_boot_by_default(): void
    {
        $this->app['config']->set('audit.events', ['created']);
        $article = factory(Article::class)->create();

        $this->app['config']->set('audit.events', ['created', 'updated', 'retrieved']);
        $article->update(['title' => 'changed']);
        Article::query()->whereKey($article->getKey())->first();

        $this->assertSame(
            ['created', 'updated', 'retrieved'],
            Audit::query()->orderBy('id')->pluck('event')->all()
        );
    }

    /**
     * @test
     */
    public function test_it_does_not_audit_events_added_after_boot_when_undeclared_are_skipped(): void
    {
        $this->app['config']->set('audit.skip_undeclared_events', true);
        $this->app['config']->set('audit.events', ['created']);
        $article = factory(Article::class)->create();

        $this->app['config']->set('audit.events', ['created', 'updated', 'retrieved']);
        $article->update(['title' => 'changed']);
        Article::query()->whereKey($article->getKey())->first();

        $this->assertSame(['created'], Audit::query()->orderBy('id')->pluck('event')->all());
    }

    /**
     * @test
     */
    public function test_it_audits_models_that_decide_by_their_attributes_by_default(): void
    {
        $article = ArticleAuditingReviewedOnly::create([
            'title' => 'title',
            'content' => 'content',
            'reviewed' => true,
        ]);
        $article->update(['title' => 'changed']);

        $this->assertSame(
            ['created', 'updated'],
            Audit::query()->orderBy('id')->pluck('event')->all()
        );
    }

    /**
     * @test
     */
    public function test_it_does_not_audit_models_that_decide_by_their_attributes_when_undeclared_are_skipped(): void
    {
        $this->app['config']->set('audit.skip_undeclared_events', true);

        $article = ArticleAuditingReviewedOnly::create([
            'title' => 'title',
            'content' => 'content',
            'reviewed' => true,
        ]);
        $article->update(['title' => 'changed']);

        $this->assertSame(0, Audit::query()->count());
    }

    /**
     * @test
     */
    public function test_restoring_does_not_audit_an_update_when_only_updated_is_enabled(): void
    {
        $this->app['config']->set('audit.skip_undeclared_events', true);
        $this->app['config']->set('audit.events', ['updated']);

        $article = factory(Article::class)->create();
        $article->delete();
        $article->restore();

        $this->assertSame([], Audit::query()->orderBy('id')->pluck('event')->all());

        $article->update(['title' => 'Updated after restore']);

        $this->assertSame(
            ['updated'],
            Audit::query()->orderBy('id')->pluck('event')->all()
        );
    }
}
