<?php

declare(strict_types=1);

namespace Yageo\JwtAuthBundle;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use Yageo\JwtAuthBundle\DependencyInjection\Compiler\ForwardedClientLoginThrottlingPass;

class YageoJwtAuthBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new ForwardedClientLoginThrottlingPass());
    }
}
