<?php

declare(strict_types=1);

namespace Yageo\JwtAuthBundle\RateLimiter;

use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\RateLimiter\PeekableRequestRateLimiterInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimit;

/**
 * Login rate limiter that counts a login relayed by a trusted proxy against the client
 * that proxy names.
 *
 * A request from any other address is passed to the wrapped limiter unchanged, so the
 * proxy list widens nothing beyond the login throttling.
 */
final class ForwardedClientLoginRateLimiter implements PeekableRequestRateLimiterInterface
{
    /** @var list<string> */
    private readonly array $trustedProxies;

    /**
     * @param string|null $trustedProxies Comma-separated addresses and CIDR ranges of the
     *                                    proxies to trust. Empty or null trusts none.
     */
    public function __construct(
        private readonly PeekableRequestRateLimiterInterface $inner,
        ?string $trustedProxies,
    ) {
        $this->trustedProxies = array_values(array_filter(
            array_map(trim(...), explode(',', $trustedProxies ?? '')),
            static fn (string $proxy): bool => $proxy !== '',
        ));
    }

    public function consume(Request $request): RateLimit
    {
        return $this->inner->consume($this->asSeenByProxy($request));
    }

    public function peek(Request $request): RateLimit
    {
        return $this->inner->peek($this->asSeenByProxy($request));
    }

    public function reset(Request $request): void
    {
        $this->inner->reset($this->asSeenByProxy($request));
    }

    /**
     * Returns a copy of the request whose client address is the one a trusted proxy named,
     * or the request itself when no trusted proxy named one.
     */
    private function asSeenByProxy(Request $request): Request
    {
        $client = $this->forwardedClient($request);
        if ($client === null) {
            return $request;
        }

        $copy = $request->duplicate();
        $copy->server->set('REMOTE_ADDR', $client);

        return $copy;
    }

    private function forwardedClient(Request $request): ?string
    {
        $proxy = $request->server->get('REMOTE_ADDR');
        if (!\is_string($proxy) || !IpUtils::checkIp($proxy, $this->trustedProxies)) {
            return null;
        }

        // nginx took REMOTE_ADDR from X-Forwarded-For, as the rightmost entry it does not
        // trust. The proxy wrote the client into the entry to the left of that one.
        $entries = array_map(trim(...), explode(',', $request->headers->get('X-Forwarded-For', '')));
        $proxyIndex = array_search($proxy, array_reverse($entries, true), true);
        if ($proxyIndex === false || $proxyIndex === 0) {
            return null;
        }

        $client = $entries[$proxyIndex - 1];

        return filter_var($client, \FILTER_VALIDATE_IP) === false ? null : $client;
    }
}
