<?php

declare(strict_types=1);

namespace Pimcore\Model;

/**
 * Minimal stub of Pimcore\Model\User for use in unit tests.
 * Only the methods referenced by the bundle's production classes are declared.
 */
class User
{
    public function getName(): ?string
    {
        return null;
    }

    public function getPassword(): ?string
    {
        return null;
    }

    public function isAdmin(): bool
    {
        return false;
    }

    public function isActive(): bool
    {
        return true;
    }

    public static function getByName(string $name): ?static
    {
        return null;
    }
}
