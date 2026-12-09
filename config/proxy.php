<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Trusted reverse-proxy hops
    |--------------------------------------------------------------------------
    |
    | How many reverse proxies sit directly in front of the app and are allowed
    | to supply X-Forwarded-* headers. The default (0) trusts no forwarded
    | header at all and uses the TCP peer address.
    |
    | Set this to 1 for a single nginx/Caddy/Traefik proxy, 2 when a CDN or
    | load balancer sits in front of that proxy, and so on. Only raise it above
    | 0 when the app port cannot be reached directly, otherwise clients can
    | forge the address the app sees.
    |
    */
    'trusted_hops' => max(0, (int) env('TRUSTED_PROXY_HOPS', 0)),

    /*
    |--------------------------------------------------------------------------
    | Explicit trusted proxies
    |--------------------------------------------------------------------------
    |
    | A comma-separated list of proxy IP addresses or CIDR ranges. When set,
    | this takes precedence over TRUSTED_PROXY_HOPS and forwarded headers are
    | honoured only when the TCP peer matches one of these entries.
    |
    | Use "*" to trust the directly connected peer only (equivalent to
    | TRUSTED_PROXY_HOPS=1).
    |
    */
    'trusted_proxies' => env('TRUSTED_PROXIES'),
];
