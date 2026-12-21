<?php

declare(strict_types=1);

namespace Yageo\JwtAuthBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Yageo\JwtAuthBundle\RateLimiter\ForwardedClientLoginRateLimiter;

/**
 * Wraps the `jwt_login` firewall's login rate limiter in a
 * `ForwardedClientLoginRateLimiter` that reads `JWT_LOGIN_TRUSTED_PROXIES`.
 *
 * A host whose `jwt_login` firewall has no `login_throttling` gets no wrapper and no
 * reference to the variable.
 */
final class ForwardedClientLoginThrottlingPass implements CompilerPassInterface
{
    public const LIMITER_ID = 'security.login_throttling.jwt_login.limiter';

    private const DECORATOR_ID = 'yageo_jwt_auth.forwarded_client_login_rate_limiter';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->has(self::LIMITER_ID)) {
            return;
        }

        $container->setDefinition(
            self::DECORATOR_ID,
            (new Definition(ForwardedClientLoginRateLimiter::class))
                ->setDecoratedService(self::LIMITER_ID)
                ->setArguments([
                    new Reference(self::DECORATOR_ID . '.inner'),
                    '%env(default::JWT_LOGIN_TRUSTED_PROXIES)%',
                ]),
        );
    }
}
