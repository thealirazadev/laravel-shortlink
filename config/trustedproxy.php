<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | Read by Laravel's TrustProxies middleware (in the global middleware stack).
    | Behind a reverse proxy or load balancer, list its addresses or CIDR ranges,
    | comma separated, so that $request->ip() is the visitor from
    | X-Forwarded-For rather than the proxy. Without it every visitor shares the
    | proxy's address: one redirect rate limit (120 a minute) for everyone, and
    | one hash in unique_ips. "*" trusts whichever address connects; use it only
    | when the app cannot be reached except through the proxy, or visitors can
    | forge their address. Unset or empty (the default) trusts no proxy, and
    | X-Forwarded-For is ignored.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
