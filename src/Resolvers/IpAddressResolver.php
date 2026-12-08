<?php

namespace OwenIt\Auditing\Resolvers;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Request;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Contracts\Resolver;

class IpAddressResolver implements Resolver
{
    /** @var string|false */
    public static $resolved = false;

    public static function resolve(Auditable $auditable): string
    {
        if (array_key_exists('ip_address', $auditable->preloadedResolverData ?? [])) {
            return $auditable->preloadedResolverData['ip_address'];
        }

        if (self::$resolved !== false && Config::get('audit.cache_resolvers')) {
            return self::$resolved;
        }

        return static::$resolved = (string) Request::ip();
    }
}
