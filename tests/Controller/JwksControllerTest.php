<?php

declare(strict_types=1);

namespace Yageo\JwtAuthBundle\Tests\Controller;

use PHPUnit\Framework\TestCase;
use Yageo\JwtAuthBundle\Controller\JwksController;

class JwksControllerTest extends TestCase
{
    private string $publicKeyFile;

    protected function setUp(): void
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        self::assertNotFalse($key, 'openssl_pkey_new() failed — check OpenSSL extension');

        $details = openssl_pkey_get_details($key);
        self::assertNotFalse($details);

        $this->publicKeyFile = tempnam(sys_get_temp_dir(), 'jwks_test_');
        file_put_contents($this->publicKeyFile, $details['key']); // PEM public key
    }

    protected function tearDown(): void
    {
        if (file_exists($this->publicKeyFile)) {
            unlink($this->publicKeyFile);
        }
    }

    public function testJwksReturnsRsaKeySet(): void
    {
        $controller = new JwksController($this->publicKeyFile);
        $response = $controller->jwks();

        self::assertSame(200, $response->getStatusCode());

        $body = json_decode((string) $response->getContent(), true);
        self::assertIsArray($body['keys']);
        self::assertCount(1, $body['keys']);

        $key = $body['keys'][0];
        self::assertSame('RSA', $key['kty']);
        self::assertSame('sig', $key['use']);
        self::assertSame('RS256', $key['alg']);
        self::assertSame('1', $key['kid']);
        self::assertNotEmpty($key['n']);
        self::assertNotEmpty($key['e']);
    }

    public function testJwksModulusAndExponentAreBase64Url(): void
    {
        $controller = new JwksController($this->publicKeyFile);
        $response = $controller->jwks();

        $key = json_decode((string) $response->getContent(), true)['keys'][0];

        // base64url must not contain +, /, or = padding
        self::assertDoesNotMatchRegularExpression('/[+\/=]/', $key['n']);
        self::assertDoesNotMatchRegularExpression('/[+\/=]/', $key['e']);
    }

    public function testJwksCacheControlHeader(): void
    {
        $controller = new JwksController($this->publicKeyFile);
        $response = $controller->jwks();

        $cacheControl = $response->headers->get('Cache-Control');
        // Symfony may reorder directives; check that both are present.
        self::assertStringContainsString('public', $cacheControl);
        self::assertStringContainsString('max-age=3600', $cacheControl);
    }

    public function testJwksThrowsWhenFileDoesNotExist(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/not readable/');

        $controller = new JwksController('/nonexistent/path/public.pem');
        $controller->jwks();
    }

    public function testJwksThrowsForNonPemFile(): void
    {
        $this->expectException(\RuntimeException::class);

        $tmpFile = tempnam(sys_get_temp_dir(), 'jwks_bad_');
        file_put_contents($tmpFile, 'this is not a PEM key');

        try {
            $controller = new JwksController($tmpFile);
            $controller->jwks();
        } finally {
            unlink($tmpFile);
        }
    }
}
