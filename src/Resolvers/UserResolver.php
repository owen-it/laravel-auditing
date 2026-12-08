<?php

namespace OwenIt\Auditing\Resolvers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use OwenIt\Auditing\Contracts\UserResolver as Resolver;

class UserResolver implements Resolver
{
    /** @var \Illuminate\Contracts\Auth\Authenticatable|null|false */
    public static $resolved = false;

    /**
     * @return \Illuminate\Contracts\Auth\Authenticatable|null
     */
    public static function resolve()
    {
        if (self::$resolved !== false && Config::get('audit.cache_resolvers')) {
            return self::$resolved;
        }

        $guards = Config::get('audit.user.guards', [
            Config::get('auth.defaults.guard'),
        ]);

        foreach ($guards as $guard) {
            try {
                $authenticated = Auth::guard($guard)->check();
            } catch (\Exception $exception) {
                continue;
            }

            if ($authenticated === true) {
                return self::$resolved = Auth::guard($guard)->user();
            }
        }

        return null;
    }
}
