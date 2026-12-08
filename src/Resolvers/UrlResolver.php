<?php

namespace OwenIt\Auditing\Resolvers;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Request;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Contracts\Resolver;

class UrlResolver implements Resolver
{
    /** @var string|false */
    public static $resolved = false;

    public static function resolve(Auditable $auditable): string
    {
        if (array_key_exists('url', $auditable->preloadedResolverData ?? [])) {
            return $auditable->preloadedResolverData['url'];
        }

        if (self::$resolved !== false && Config::get('audit.cache_resolvers')) {
            return self::$resolved;
        }

        if (App::runningInConsole()) {
            return self::$resolved = self::resolveCommandLine();
        }

        return self::$resolved = Request::fullUrl();
    }

    public static function resolveCommandLine(): string
    {
        $command = Request::server('argv', null);
        if (is_array($command)) {
            return implode(' ', $command);
        }

        return 'console';
    }
}
