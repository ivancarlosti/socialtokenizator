<?php

namespace App\Http\Middleware;

use App\Support\IpWhitelist;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\Response;

class TrustProxies
{
    /**
     * Headers trusted when a request comes from a trusted proxy.
     */
    private const TRUSTED_HEADERS = SymfonyRequest::HEADER_X_FORWARDED_FOR
        | SymfonyRequest::HEADER_X_FORWARDED_HOST
        | SymfonyRequest::HEADER_X_FORWARDED_PORT
        | SymfonyRequest::HEADER_X_FORWARDED_PROTO
        | SymfonyRequest::HEADER_X_FORWARDED_PREFIX;

    public function handle(Request $request, Closure $next): Response
    {
        $proxies = $this->resolveProxies($request);

        $request::setTrustedProxies($proxies, self::TRUSTED_HEADERS);

        if ($proxies !== []) {
            $this->normalizeRealIpHeader($request);
        }

        return $next($request);
    }

    /**
     * Resolve the proxy addresses that may be trusted for this request.
     *
     * @return string[]
     */
    private function resolveProxies(Request $request): array
    {
        $explicit = config('proxy.trusted_proxies');

        if (is_string($explicit) && trim($explicit) !== '') {
            return $this->explicitProxies($request, $explicit);
        }

        $hops = max(0, (int) config('proxy.trusted_hops', 0));

        return $hops > 0 ? $this->hopProxies($request, $hops) : [];
    }

    /**
     * Trust the configured proxy IPs/CIDRs, but only when the TCP peer matches.
     *
     * @return string[]
     */
    private function explicitProxies(Request $request, string $configured): array
    {
        $entries = array_values(array_filter(
            array_map('trim', explode(',', $configured)),
            fn (string $entry) => $entry !== ''
        ));

        if ($entries === []) {
            return [];
        }

        if (in_array('*', $entries, true)) {
            return $this->remoteAddress($request);
        }

        $remote = $this->remoteAddress($request);

        if ($remote === []) {
            return [];
        }

        $entries = array_map(
            fn (string $entry) => $entry === 'REMOTE_ADDR' ? $remote[0] : $entry,
            $entries
        );

        $entries = array_values(array_filter(
            $entries,
            fn (string $entry) => IpWhitelist::isValidEntry($entry)
        ));

        foreach ($entries as $entry) {
            if (IpUtils::checkIp($remote[0], $entry)) {
                return $entries;
            }
        }

        return [];
    }

    /**
     * Trust the N proxies nearest to the app: the TCP peer plus the rightmost
     * N-1 entries of X-Forwarded-For. Entries further left are client-supplied
     * and are never trusted.
     *
     * @return string[]
     */
    private function hopProxies(Request $request, int $hops): array
    {
        $remote = $this->remoteAddress($request);

        if ($remote === []) {
            return [];
        }

        $proxies = [$remote[0]];
        $needed = $hops - 1;

        if ($needed > 0) {
            $chain = $this->forwardedAddresses($request);

            $proxies = array_merge($proxies, array_slice($chain, -$needed));
        }

        return array_values(array_unique($proxies));
    }

    /**
     * Some proxies send X-Real-IP instead of X-Forwarded-For. Normalise it so
     * Symfony can resolve the client address from a single header.
     */
    private function normalizeRealIpHeader(Request $request): void
    {
        if (trim((string) $request->headers->get('X-Forwarded-For', '')) !== '') {
            return;
        }

        $realIp = trim((string) $request->headers->get('X-Real-IP', ''));

        if (filter_var($realIp, FILTER_VALIDATE_IP)) {
            $request->headers->set('X-Forwarded-For', $realIp);
        }
    }

    /**
     * @return string[]
     */
    private function forwardedAddresses(Request $request): array
    {
        $header = (string) $request->headers->get('X-Forwarded-For', '');

        if (trim($header) === '') {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', explode(',', $header)),
            fn (string $ip) => filter_var($ip, FILTER_VALIDATE_IP) !== false
        ));
    }

    /**
     * @return string[]
     */
    private function remoteAddress(Request $request): array
    {
        $remote = (string) $request->server->get('REMOTE_ADDR', '');

        return filter_var($remote, FILTER_VALIDATE_IP) ? [$remote] : [];
    }
}
