<?php

declare(strict_types=1);

namespace Yageo\JwtAuthBundle\Security;

use Pimcore\Model\User as PimcoreUser;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Loads Pimcore admin users (Pimcore\Model\User) by username.
 * Only active users are returned; inactive accounts are treated as non-existent.
 *
 * @implements UserProviderInterface<PimcoreAdminUser>
 */
class PimcoreAdminUserProvider implements UserProviderInterface
{
    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        $user = PimcoreUser::getByName($identifier);

        if (!$user instanceof PimcoreUser || !$user->isActive()) {
            throw new UserNotFoundException(sprintf('Pimcore user "%s" not found or inactive.', $identifier));
        }

        return new PimcoreAdminUser($user);
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof PimcoreAdminUser) {
            throw new UnsupportedUserException(sprintf('Unsupported user class "%s".', get_class($user)));
        }

        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return $class === PimcoreAdminUser::class || is_subclass_of($class, PimcoreAdminUser::class);
    }
}
