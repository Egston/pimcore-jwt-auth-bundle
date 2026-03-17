<?php

declare(strict_types=1);

namespace Yageo\JwtAuthBundle\Tests\Security;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\UserInterface;
use Yageo\JwtAuthBundle\Security\PimcoreAdminUser;
use Yageo\JwtAuthBundle\Security\PimcoreAdminUserProvider;

class PimcoreAdminUserProviderTest extends TestCase
{
    private PimcoreAdminUserProvider $provider;

    protected function setUp(): void
    {
        $this->provider = new PimcoreAdminUserProvider();
    }

    public function testSupportsClassForPimcoreAdminUser(): void
    {
        self::assertTrue($this->provider->supportsClass(PimcoreAdminUser::class));
    }

    public function testSupportsClassReturnsFalseForUnrelatedClass(): void
    {
        self::assertFalse($this->provider->supportsClass(\stdClass::class));
    }

    public function testRefreshUserThrowsForUnsupportedClass(): void
    {
        $this->expectException(UnsupportedUserException::class);

        $unsupported = $this->createMock(UserInterface::class);
        $this->provider->refreshUser($unsupported);
    }
}
