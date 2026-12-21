<?php

declare(strict_types=1);

namespace Yageo\JwtAuthBundle\Tests\DependencyInjection;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;
use Yageo\JwtAuthBundle\DependencyInjection\Compiler\ForwardedClientLoginThrottlingPass;
use Yageo\JwtAuthBundle\RateLimiter\ForwardedClientLoginRateLimiter;
use Yageo\JwtAuthBundle\Tests\Stub\RecordingRequestRateLimiter;
use Yageo\JwtAuthBundle\YageoJwtAuthBundle;

class ForwardedClientLoginThrottlingPassTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['JWT_LOGIN_TRUSTED_PROXIES']);
    }

    /**
     * With login throttling on the `jwt_login` firewall, the firewall's limiter counts a
     * relayed login against the client that `JWT_LOGIN_TRUSTED_PROXIES` trusts the proxy to
     * name.
     *
     * Without the wrapper, setting the variable on a host would change nothing.
     */
    public function testTheJwtLoginLimiterReadsTheTrustedProxiesFromTheEnvironment(): void
    {
        $_SERVER['JWT_LOGIN_TRUSTED_PROXIES'] = '192.0.2.10';
        $container = $this->containerWithBundle(withThrottling: true);
        $container->compile(true);

        $limiter = $container->get('login_limiter');
        self::assertInstanceOf(ForwardedClientLoginRateLimiter::class, $limiter);

        $limiter->consume(Request::create('/api/login_check', 'POST', server: [
            'REMOTE_ADDR' => '192.0.2.10',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.7, 192.0.2.10, 192.0.2.20',
        ]));
        $journal = $container->get('journal');
        self::assertInstanceOf(\ArrayObject::class, $journal);
        self::assertSame([['consume', '203.0.113.7']], $journal->getArrayCopy());
    }

    /**
     * A host that leaves `JWT_LOGIN_TRUSTED_PROXIES` unset still builds its container,
     * because an upgrade of the bundle must not require the setting.
     */
    public function testTheContainerBuildsWithoutTheVariable(): void
    {
        $container = $this->containerWithBundle(withThrottling: true);
        $container->compile(true);

        self::assertInstanceOf(ForwardedClientLoginRateLimiter::class, $container->get('login_limiter'));
    }

    /**
     * A host without login throttling on `jwt_login` gets no limiter and no reference to
     * the variable.
     *
     * Symfony refuses to dump a container that names an environment variable no service
     * reads, so such a reference would break every cache warmup.
     */
    public function testAHostWithoutThrottlingGetsNoLimiterAndStillDumps(): void
    {
        $container = $this->containerWithBundle(withThrottling: false);
        $container->compile();

        self::assertFalse($container->has(ForwardedClientLoginThrottlingPass::LIMITER_ID));
        self::assertStringNotContainsString(
            'JWT_LOGIN_TRUSTED_PROXIES',
            (new PhpDumper($container))->dump(),
        );
    }

    /**
     * Builds a container with the bundle registered and optionally with login throttling.
     *
     * @return ContainerBuilder The not compiled container with the service aliased to
     *                          `login_limiter` when `$withThrottling` is true.
     */
    private function containerWithBundle(bool $withThrottling): ContainerBuilder
    {
        $container = new ContainerBuilder();
        (new YageoJwtAuthBundle())->build($container);
        if ($withThrottling) {
            // Symfony inlines the decorated limiter, so its calls are read from a journal.
            $container->register('journal', \ArrayObject::class)->setPublic(true);
            $container->register(ForwardedClientLoginThrottlingPass::LIMITER_ID, RecordingRequestRateLimiter::class)
                ->setArguments([new Reference('journal')]);
            $container->setAlias('login_limiter', ForwardedClientLoginThrottlingPass::LIMITER_ID)->setPublic(true);
        }

        return $container;
    }
}
