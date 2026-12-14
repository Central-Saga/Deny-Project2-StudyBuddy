<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;

class TrustProxies extends Middleware
{
    /**
     * @return array<int, string>|string|null
     */
    protected function proxies(): array|string|null
    {
        if (static::$alwaysTrustProxies) {
            return static::$alwaysTrustProxies;
        }

        $configured = config('trustedproxy.proxies');

        if (is_string($configured) || is_array($configured)) {
            return $configured;
        }

        return null;
    }

    protected function headers(): int
    {
        if (static::$alwaysTrustHeaders) {
            return (int) static::$alwaysTrustHeaders;
        }

        $configured = config('trustedproxy.headers');

        return is_int($configured) ? $configured : $this->headers;
    }
}
