<?php

declare(strict_types=1);

namespace Yageo\JwtAuthBundle\Security;

use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/**
 * Verifies Pimcore admin user passwords.
 *
 * Pimcore pre-processes plain-text passwords as md5("$username:pimcore:$password")
 * before bcrypt-hashing them (see Pimcore\Tool\Authentication::preparePlainTextPassword).
 * The stored hash returned by PimcoreAdminUser::getPassword() is prefixed with the
 * username and a NUL separator so this hasher can reconstruct the pre-processed value.
 */
class PimcoreAdminPasswordHasher implements PasswordHasherInterface
{
    /**
     * Separator between username and bcrypt hash in the value returned by
     * PimcoreAdminUser::getPassword(). NUL is safe: it cannot appear in
     * Pimcore usernames or in bcrypt hash strings.
     */
    private const SEP = "\0";

    /**
     * Encode username + stored hash into a single string for Symfony's hasher layer.
     * Called by PimcoreAdminUser::getPassword() to produce the value Symfony stores.
     */
    public static function encode(string $username, string $storedHash): string
    {
        return $username . self::SEP . $storedHash;
    }

    public function hash(string $plainPassword, ?string $salt = null): string
    {
        throw new \LogicException('Hashing is not supported; use Pimcore Admin UI to set passwords.');
    }

    public function verify(string $hashedPassword, string $plainPassword, ?string $salt = null): bool
    {
        $parts = explode(self::SEP, $hashedPassword, 2);
        if (count($parts) !== 2) {
            return false;
        }

        [$username, $storedHash] = $parts;

        // Replicate Pimcore\Tool\Authentication::preparePlainTextPassword
        $prepared = md5($username . ':pimcore:' . $plainPassword);

        return password_verify($prepared, $storedHash);
    }

    public function needsRehash(string $hashedPassword): bool
    {
        return false;
    }
}
