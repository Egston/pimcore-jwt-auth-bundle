<?php

declare(strict_types=1);

namespace Yageo\JwtAuthBundle\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Exposes the RSA public key in JWKS format so that downstream services
 * (e.g. pimcore-cache Rust proxy) can verify JWT signatures locally
 * without a round-trip to Pimcore on every request.
 */
class JwksController extends AbstractController
{
    public function __construct(
        #[Autowire(env: 'resolve:JWT_PUBLIC_KEY')]
        private readonly string $publicKeyPath,
    ) {
    }

    #[Route('/.well-known/jwks.json', name: 'yageo_jwt_jwks', methods: ['GET'])]
    public function jwks(): JsonResponse
    {
        $pem = @file_get_contents($this->publicKeyPath);
        if ($pem === false) {
            throw new \RuntimeException(sprintf('JWT public key not readable at "%s". Run key-gen first.', $this->publicKeyPath));
        }

        $key = openssl_pkey_get_public($pem);
        if ($key === false) {
            throw new \RuntimeException('JWT public key file is not a valid PEM public key.');
        }

        $details = openssl_pkey_get_details($key);
        if ($details === false || !isset($details['rsa'])) {
            throw new \RuntimeException('JWT public key is not an RSA key — only RS256 is supported.');
        }

        // base64url-encode the modulus and exponent (RFC 7518 §6.3)
        $n = rtrim(strtr(base64_encode($details['rsa']['n']), '+/', '-_'), '=');
        $e = rtrim(strtr(base64_encode($details['rsa']['e']), '+/', '-_'), '=');

        return new JsonResponse(
            [
                'keys' => [
                    [
                        'kty' => 'RSA',
                        'use' => 'sig',
                        'alg' => 'RS256',
                        'kid' => '1',
                        'n' => $n,
                        'e' => $e,
                    ],
                ],
            ],
            Response::HTTP_OK,
            ['Cache-Control' => 'public, max-age=3600'],
        );
    }
}
