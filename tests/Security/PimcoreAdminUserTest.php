<?php

declare(strict_types=1);

namespace Yageo\JwtAuthBundle\Tests\Security;

use PHPUnit\Framework\TestCase;
use Pimcore\Model\User as PimcoreUser;
use Yageo\JwtAuthBundle\Security\PimcoreAdminUser;

class PimcoreAdminUserTest extends TestCase
{
    /**
     * Pimcore\Model\User is final and requires a Symfony container even for basic
     * construction. Build a usable instance via reflection to avoid both constraints.
     */
    private function makePimcoreUser(string $name, string $password, bool $isAdmin): PimcoreUser
    {
        $user = (new \ReflectionClass(PimcoreUser::class))->newInstanceWithoutConstructor();

        // 'name' is defined on AbstractUser, two levels up
        $this->setReflectionProperty($user, PimcoreUser\AbstractUser::class, 'name', $name);
        // 'password' and 'admin' are defined directly on User
        $this->setReflectionProperty($user, PimcoreUser::class, 'password', $password);
        $this->setReflectionProperty($user, PimcoreUser::class, 'admin', $isAdmin);

        return $user;
    }

    private function setReflectionProperty(object $object, string $class, string $property, mixed $value): void
    {
        (new \ReflectionProperty($class, $property))->setValue($object, $value);
    }

    public function testGetUserIdentifierReturnsName(): void
    {
        $user = new PimcoreAdminUser($this->makePimcoreUser('alice', 'hash', false));

        self::assertSame('alice', $user->getUserIdentifier());
    }

    public function testRolesForRegularUser(): void
    {
        $user = new PimcoreAdminUser($this->makePimcoreUser('alice', 'hash', false));

        self::assertSame(['ROLE_USER'], $user->getRoles());
    }

    public function testRolesForAdminUser(): void
    {
        $user = new PimcoreAdminUser($this->makePimcoreUser('admin', 'hash', true));

        self::assertSame(['ROLE_USER', 'ROLE_ADMIN'], $user->getRoles());
    }

    public function testGetPasswordReturnsHash(): void
    {
        $user = new PimcoreAdminUser($this->makePimcoreUser('alice', 'secret_hash', false));

        self::assertSame("alice\0secret_hash", $user->getPassword());
    }

    public function testEraseCredentialsIsNoOp(): void
    {
        $pimcore = $this->makePimcoreUser('alice', 'hash', false);
        $user = new PimcoreAdminUser($pimcore);

        $user->eraseCredentials();

        self::assertSame("alice\0hash", $user->getPassword());
    }

    public function testGetPimcoreUserReturnsWrappedInstance(): void
    {
        $pimcore = $this->makePimcoreUser('alice', 'hash', false);
        $user = new PimcoreAdminUser($pimcore);

        self::assertSame($pimcore, $user->getPimcoreUser());
    }
}
