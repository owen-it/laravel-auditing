<?php

namespace OwenIt\Auditing\Tests\Unit;

use Illuminate\Auth\RequestGuard;
use Illuminate\Support\Facades\Auth;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Contracts\Resolver;
use OwenIt\Auditing\Events\DispatchAudit;
use OwenIt\Auditing\Resolvers\IpAddressResolver;
use OwenIt\Auditing\Resolvers\UrlResolver;
use OwenIt\Auditing\Resolvers\UserAgentResolver;
use OwenIt\Auditing\Resolvers\UserResolver;
use OwenIt\Auditing\Tests\AuditingTestCase;
use OwenIt\Auditing\Tests\Models\Article;
use OwenIt\Auditing\Tests\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;

class ResolverCacheTest extends AuditingTestCase
{
    private bool $auditingWasDisabled;

    protected function setUp(): void
    {
        parent::setUp();

        $this->auditingWasDisabled = Article::$auditingDisabled;
        Article::enableAuditing();
    }

    protected function tearDown(): void
    {
        Article::$auditingDisabled = $this->auditingWasDisabled;

        parent::tearDown();
    }

    public static function cacheSettings(): array
    {
        return [
            'disabled' => [false],
            'enabled' => [true],
        ];
    }

    #[DataProvider('cacheSettings')]
    public function test_event_mappings_are_resolved_per_instance_and_refresh_when_changed(bool $cache): void
    {
        config()->set('audit.cache_event_resolvers', $cache);
        $first = new Article(['title' => 'First']);
        $second = new Article(['title' => 'Second']);
        $first->auditEvents = ['updated' => 'getCreatedEventAttributes'];
        $second->auditEvents = ['updated' => 'getDeletedEventAttributes'];

        $first->setAuditEvent('updated');
        $second->setAuditEvent('updated');
        $this->assertSame(['title' => 'First'], $first->toAudit()['new_values']);
        $this->assertSame(['title' => 'Second'], $second->toAudit()['old_values']);

        $first->auditEvents = [];
        $first->setAuditEvent('updated');
        $this->assertNull($first->getAuditEvent());

        $first->auditEvents = ['updated' => 'getDeletedEventAttributes'];
        $first->setAuditEvent('updated');
        $this->assertSame(['title' => 'First'], $first->toAudit()['old_values']);
    }

    #[DataProvider('cacheSettings')]
    public function test_new_preload_refreshes_custom_resolvers_and_queued_snapshot_is_preserved(bool $cache): void
    {
        config()->set('audit.cache_resolvers', $cache);
        config()->set('audit.resolvers', ['custom' => MutableTestResolver::class]);
        $model = new Article;
        $model->setAuditEvent('created');

        MutableTestResolver::$value = 'first';
        $model->preloadResolverData();
        $this->assertSame('first', $model->toAudit()['custom']);

        MutableTestResolver::$value = 'second';
        $model->preloadResolverData();
        $event = unserialize(serialize(new DispatchAudit($model)));
        MutableTestResolver::$value = 'worker';

        $this->assertSame('second', $event->model->toAudit()['custom']);
    }

    #[DataProvider('cacheSettings')]
    public function test_null_resolver_results_are_preserved_in_queued_snapshots(bool $cache): void
    {
        config()->set('audit.cache_resolvers', $cache);
        config()->set('audit.resolvers', ['custom' => MutableTestResolver::class]);
        $model = new Article;
        $model->setAuditEvent('created');
        MutableTestResolver::$value = null;
        $model->preloadResolverData();
        $event = unserialize(serialize(new DispatchAudit($model)));

        MutableTestResolver::$value = 'worker';
        $this->assertNull($event->model->toAudit()['custom']);
    }

    public function test_partial_preload_resolves_missing_values(): void
    {
        config()->set('audit.resolvers', [
            'preloaded' => MutableTestResolver::class,
            'missing' => MutableTestResolver::class,
        ]);
        MutableTestResolver::$value = 'resolved';
        $model = new Article;
        $model->preloadedResolverData = ['preloaded' => 'snapshot'];
        $model->setAuditEvent('created');

        $audit = $model->toAudit();
        $this->assertSame('snapshot', $audit['preloaded']);
        $this->assertSame('resolved', $audit['missing']);
    }

    public function test_request_metadata_is_cached_only_when_enabled(): void
    {
        $request = $this->app['request'];
        $request->headers->set('User-Agent', 'first');
        config()->set('audit.cache_resolvers', true);
        $this->assertSame('first', UserAgentResolver::resolve(new Article));

        $request->headers->set('User-Agent', 'second');
        $this->assertSame('first', UserAgentResolver::resolve(new Article));

        config()->set('audit.cache_resolvers', false);
        $this->assertSame('second', UserAgentResolver::resolve(new Article));
    }

    public function test_user_resolution_follows_login_and_logout(): void
    {
        $first = new User;
        $first->id = 1;
        $second = new User;
        $second->id = 2;

        Auth::guard('web')->setUser($first);
        $this->assertSame($first, UserResolver::resolve());
        Auth::guard('web')->setUser($second);
        $this->assertSame($second, UserResolver::resolve());
        Auth::guard('web')->logout();
        $this->assertNull(UserResolver::resolve());
    }

    public function test_user_resolution_follows_request_guard_identity_changes(): void
    {
        Auth::extend('test-request', fn ($app) => new RequestGuard(fn () => null, $app['request']));
        config()->set('auth.guards.test-request', ['driver' => 'test-request']);
        config()->set('audit.user.guards', ['test-request']);
        $first = new User;
        $first->id = 1;
        $second = new User;
        $second->id = 2;

        Auth::guard('test-request')->setUser($first);
        $this->assertSame($first, UserResolver::resolve());
        Auth::guard('test-request')->setUser($second);
        // The user is cached here; the guard lacks events to clear the cache,
        // in this case, it would be better not to use a cache.
        // or run UserResolver::$resolved = false; to clean it
        $this->assertNotSame($second, UserResolver::resolve());

        config()->set('audit.cache_resolvers', false);
        $this->assertSame($second, UserResolver::resolve());
    }

    public static function builtInResolvers(): array
    {
        return [
            'ip address' => [IpAddressResolver::class, 'ip_address', '192.0.2.1'],
            'url' => [UrlResolver::class, 'url', 'https://example.test/previous'],
            'user agent' => [UserAgentResolver::class, 'user_agent', 'previous-agent'],
        ];
    }

    #[DataProvider('builtInResolvers')]
    public function test_model_honor_cached_values_when_run_resolvers_called(string $resolver, string $key, string $value): void
    {
        $resolver::$resolved = $value;
        $model = new Article;
        $method = new \ReflectionMethod(Article::class, 'runResolvers');
        $resolvers = $method->invoke($model);

        $this->assertSame([], $model->preloadedResolverData);
        $this->assertSame($value, $resolvers[$key]);
        $this->assertSame($value, $resolver::resolve($model));
    }

    #[DataProvider('builtInResolvers')]
    public function test_model_honor_preloaded_values_when_run_resolvers_called(string $resolver, string $key, string $value): void
    {
        $model = new Article;
        $model->preloadedResolverData = [$key => $value];
        $method = new \ReflectionMethod(Article::class, 'runResolvers');
        $resolvers = $method->invoke($model);

        $this->assertSame($value, $resolvers[$key]);
        $this->assertSame($value, $resolver::resolve($model));
    }
}

class MutableTestResolver implements Resolver
{
    public static $value;

    public static function resolve(Auditable $auditable)
    {
        return self::$value;
    }
}
