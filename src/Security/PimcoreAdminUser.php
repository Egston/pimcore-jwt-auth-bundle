<?php

declare(strict_types=1);

namespace Yageo\JwtAuthBundle\Security;

use Pimcore\Model\User as PimcoreUser;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Symfony UserInterface wrapper around Pimcore\Model\User.
 * Used exclusively by the JWT authentication firewalls.
 */
class PimcoreAdminUser implements UserInterface, PasswordAuthenticatedUserInterface
{
    public function __construct(private readonly PimcoreUser $pimcoreUser)
    {
    }

    public function getPimcoreUser(): PimcoreUser
    {
        return $this->pimcoreUser;
    }

    public function getUserIdentifier(): string
    {
        return (string) $this->pimcoreUser->getName();
    }

    /**
     * @return string[]
     */
    public function getRoles(): array
    {
        $roles = ['ROLE_USER'];

        if ($this->pimcoreUser->isAdmin()) {
            $roles[] = 'ROLE_ADMIN';
        }

        return $roles;
    }

    public function getPassword(): ?string
    {
        $stored = $this->pimcoreUser->getPassword();
        if ($stored === null) {
            return null;
        }

        return PimcoreAdminPasswordHasher::encode($this->pimcoreUser->getName(), $stored);
    }

    public function eraseCredentials(): void
    {
    }
}
