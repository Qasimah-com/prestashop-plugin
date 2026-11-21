<?php

declare(strict_types=1);

namespace Qasimha\PrestaShop\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qasimha\PrestaShop\SecretStore;

final class SecretStoreTest extends TestCase
{
    public function testSodiumRoundTrip(): void
    {
        $store = SecretStore::fromMaterial('cookie-key', true);

        $stored = $store->encrypt('sk_test_Abc123');

        self::assertStringStartsWith('$qs1$', $stored);
        self::assertTrue(SecretStore::isEncrypted($stored));
        self::assertSame('sk_test_Abc123', $store->decrypt($stored));
        self::assertNotSame($stored, $store->encrypt('sk_test_Abc123'));
    }

    public function testOpensslRoundTrip(): void
    {
        $store = SecretStore::fromMaterial('cookie-key', false);

        $stored = $store->encrypt('whsec_test_0123456789abcdef');

        self::assertStringStartsWith('$qo1$', $stored);
        self::assertSame('whsec_test_0123456789abcdef', $store->decrypt($stored));
    }

    public function testEitherStoreReadsTheOtherFormat(): void
    {
        $sodium = SecretStore::fromMaterial('cookie-key', true);
        $openssl = SecretStore::fromMaterial('cookie-key', false);

        self::assertSame('a', $sodium->decrypt($openssl->encrypt('a')));
        self::assertSame('b', $openssl->decrypt($sodium->encrypt('b')));
    }

    public function testDifferentKeyMaterialCannotDecrypt(): void
    {
        $stored = SecretStore::fromMaterial('key-one', true)->encrypt('sk_test_Abc123');

        self::assertNull(SecretStore::fromMaterial('key-two', true)->decrypt($stored));
    }

    public function testTamperedCiphertextIsRejected(): void
    {
        $store = SecretStore::fromMaterial('cookie-key', true);
        $stored = $store->encrypt('sk_test_Abc123');
        $flipped = substr($stored, 0, -3) . ($stored[-3] === 'A' ? 'B' : 'A') . substr($stored, -2);

        self::assertNull($store->decrypt($flipped));
        self::assertNull($store->decrypt('$qs1$not-base64!'));
        self::assertNull($store->decrypt('$qo1$AAAA'));
    }

    public function testPlaintextIsNeverTreatedAsASecret(): void
    {
        $store = SecretStore::fromMaterial('cookie-key', true);

        self::assertNull($store->decrypt('sk_test_plain'));
        self::assertFalse(SecretStore::isEncrypted('sk_test_plain'));
    }

    public function testCiphertextSurvivesTheConfigurationTableFilters(): void
    {
        $stored = SecretStore::fromMaterial('cookie-key', true)->encrypt('sk_test_Abc123');

        self::assertSame($stored, strip_tags($stored));
        self::assertStringNotContainsString("\n", $stored);
    }

    public function testEmptySecretStaysEmpty(): void
    {
        self::assertSame('', SecretStore::fromMaterial('cookie-key', true)->encrypt(''));
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function masks(): iterable
    {
        yield 'live key' => ['sk_live_ABCDEFGHAbCd', 'sk_live_…AbCd'];
        yield 'test key' => ['sk_test_Abc123Xyz9', 'sk_test_…Xyz9'];
        yield 'publishable' => ['pk_test_1234', 'pk_test_…1234'];
        yield 'webhook secret' => ['whsec_test_0123456789abcdef', 'whsec_…cdef'];
        yield 'short tail' => ['sk_test_ab', 'sk_test_…ab'];
        yield 'plain' => ['plain-secret', '…cret'];
        yield 'empty' => ['', ''];
    }

    /** @dataProvider masks */
    public function testMask(string $secret, string $expected): void
    {
        self::assertSame($expected, SecretStore::mask($secret));
    }
}
