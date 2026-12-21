<?php

declare(strict_types=1);

namespace Yageo\JwtAuthBundle\Tests\RateLimiter;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Security\Http\RateLimiter\DefaultLoginRateLimiter;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Yageo\JwtAuthBundle\RateLimiter\ForwardedClientLoginRateLimiter;
use Yageo\JwtAuthBundle\Tests\Stub\RecordingRequestRateLimiter;

class ForwardedClientLoginRateLimiterTest extends TestCase
{
    private const PROXY = '192.0.2.10';
    private const LOAD_BALANCER = '192.0.2.20';

    /**
     * Logins relayed by a trusted proxy for two clients are counted apart.
     *
     * Without that, a few failed attempts by one client would lock every client of the
     * proxy out.
     */
    public function testLoginsRelayedForTwoClientsAreCountedApart(): void
    {
        // create the requests
        $alice = $this->relayed('203.0.113.7');
        $bob = $this->relayed('203.0.113.8');

        // Premise: Symfony's own limiter counts both against the proxy's address.
        $plain = $this->defaultLimiter(); // allows two attempts per address
        $plain->consume($alice);
        $plain->consume($alice);
        self::assertFalse($plain->consume($bob)->isAccepted(), 'one counter for the proxy');

        $limiter = new ForwardedClientLoginRateLimiter($this->defaultLimiter(), self::PROXY);
        $limiter->consume($alice);
        $limiter->consume($alice);

        self::assertFalse($limiter->consume($alice)->isAccepted());
        self::assertTrue($limiter->consume($bob)->isAccepted());
    }

    /**
     * A login from an address that is not a trusted proxy is counted against that address,
     * whatever X-Forwarded-For it sends.
     *
     * Otherwise a caller could name a new client on every attempt.
     */
    public function testALoginFromAnUntrustedAddressIsCountedAgainstThatAddress(): void
    {
        $limiter = new ForwardedClientLoginRateLimiter($this->defaultLimiter(), self::PROXY);
        $attempt = fn (string $named): Request => $this->request(
            '192.0.2.50',
            // missing the trusted proxy in the middle makes the client untrusted
            $named . ', 192.0.2.50, ' . self::LOAD_BALANCER,
        );

        $limiter->consume($attempt('203.0.113.1'));
        $limiter->consume($attempt('203.0.113.2'));

        self::assertFalse($limiter->consume($attempt('203.0.113.3'))->isAccepted());
    }

    /**
     * The client is the entry left of the proxy's rightmost entry, which nginx resolved the
     * proxy from.
     *
     * An entry the client wrote further left never counts.
     */
    public function testTheClientIsTheEntryLeftOfTheProxysRightmostEntry(): void
    {
        $inner = new RecordingRequestRateLimiter();
        $limiter = new ForwardedClientLoginRateLimiter($inner, ' 10.0.0.0/8 , ' . self::PROXY);

        $limiter->consume($this->request(
            self::PROXY,
            '198.51.100.1, ' . self::PROXY . ', 203.0.113.7, ' . self::PROXY . ', ' . self::LOAD_BALANCER,
        ));
        $limiter->consume($this->request('10.1.2.3', '203.0.113.9, 10.1.2.3'));

        self::assertSame([['consume', '203.0.113.7'], ['consume', '203.0.113.9']], $inner->calls());
    }

    /**
     * A trusted proxy that names no usable client is counted as itself, so a login it
     * relays without the header keeps the throttling it had before.
     */
    public function testATrustedProxyThatNamesNoClientIsCountedAsItself(): void
    {
        $inner = new RecordingRequestRateLimiter();
        $limiter = new ForwardedClientLoginRateLimiter($inner, self::PROXY);

        $limiter->consume($this->request(self::PROXY, null));
        $limiter->consume($this->request(self::PROXY, self::PROXY . ', ' . self::LOAD_BALANCER));
        $limiter->consume($this->request(self::PROXY, 'not-an-ip, ' . self::PROXY));

        self::assertSame(
            [['consume', self::PROXY], ['consume', self::PROXY], ['consume', self::PROXY]],
            $inner->calls(),
        );
    }

    /**
     * Without a proxy list, every login is counted against its own address, so the
     * bundle changes nothing on a host that has not set one.
     */
    public function testWithoutAProxyListEveryLoginIsCountedAgainstItsOwnAddress(): void
    {
        foreach ([null, '', ' , '] as $trustedProxies) {
            $inner = new RecordingRequestRateLimiter();
            (new ForwardedClientLoginRateLimiter($inner, $trustedProxies))
                ->consume($this->relayed('203.0.113.7'));

            self::assertSame([['consume', self::PROXY]], $inner->calls());
        }
    }

    /**
     * Peeking, consuming and resetting all address the forwarded client.
     *
     * A reset after a successful login must clear the counter the failed attempts filled.
     */
    public function testPeekConsumeAndResetAllAddressTheForwardedClient(): void
    {
        $inner = new RecordingRequestRateLimiter();
        $limiter = new ForwardedClientLoginRateLimiter($inner, self::PROXY);
        $request = $this->relayed('203.0.113.7');

        $limiter->peek($request);
        $limiter->consume($request);
        $limiter->reset($request);

        self::assertSame(
            [['peek', '203.0.113.7'], ['consume', '203.0.113.7'], ['reset', '203.0.113.7']],
            $inner->calls(),
        );
        self::assertSame(self::PROXY, $request->getClientIp(), 'the caller\'s request is unchanged');
    }

    /** Builds Symfony's login limiter, which allows two attempts per address. */
    private function defaultLimiter(): DefaultLoginRateLimiter
    {
        $factory = static fn (string $id, int $limit): RateLimiterFactory => new RateLimiterFactory(
            ['id' => $id, 'policy' => 'fixed_window', 'limit' => $limit, 'interval' => '5 minutes'],
            new InMemoryStorage(),
        );

        return new DefaultLoginRateLimiter($factory('global', 2), $factory('local', 10), 'secret');
    }

    /** Builds a login that the proxy relays for `$client` through the load balancer. */
    private function relayed(string $client): Request
    {
        return $this->request(self::PROXY, $client . ', ' . self::PROXY . ', ' . self::LOAD_BALANCER);
    }

    /** Builds a login request for user `u` from `$remoteAddr`. */
    private function request(string $remoteAddr, ?string $forwardedFor): Request
    {
        $server = ['REMOTE_ADDR' => $remoteAddr];
        if ($forwardedFor !== null) {
            $server['HTTP_X_FORWARDED_FOR'] = $forwardedFor;
        }
        $request = Request::create('/api/login_check', 'POST', server: $server);
        $request->attributes->set(SecurityRequestAttributes::LAST_USERNAME, 'u');

        return $request;
    }
}
