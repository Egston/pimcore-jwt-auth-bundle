<?php

declare(strict_types=1);

namespace Yageo\JwtAuthBundle\Tests\Stub;

use Symfony\Component\HttpFoundation\RateLimiter\PeekableRequestRateLimiterInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimit;

/** A request rate limiter that accepts every request and records each call's client address. */
final class RecordingRequestRateLimiter implements PeekableRequestRateLimiterInterface
{
    /**
     * @param \ArrayObject<int, array{string, string|null}> $journal Receives one entry per
     *                                                               call.
     */
    public function __construct(private readonly \ArrayObject $journal = new \ArrayObject())
    {
    }

    /** @return list<array{string, string|null}> */
    public function calls(): array
    {
        return array_values($this->journal->getArrayCopy());
    }

    public function consume(Request $request): RateLimit
    {
        $this->journal[] = ['consume', $request->getClientIp()];

        return new RateLimit(1, new \DateTimeImmutable(), true, 1);
    }

    public function peek(Request $request): RateLimit
    {
        $this->journal[] = ['peek', $request->getClientIp()];

        return new RateLimit(1, new \DateTimeImmutable(), true, 1);
    }

    public function reset(Request $request): void
    {
        $this->journal[] = ['reset', $request->getClientIp()];
    }
}
