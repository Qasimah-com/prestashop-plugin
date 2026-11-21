<?php

/**
 * Copyright since 2026 Qasimha
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0 (AFL-3.0)
 * that is bundled with this module in the file LICENSE.
 *
 * @author    Qasimha
 * @copyright Since 2026 Qasimha
 * @license   AFL-3.0
 */

declare(strict_types=1);

namespace Qasimha\PrestaShop;

use RuntimeException;
use SodiumException;

/**
 * Encrypts secrets with libsodium (AES-256-GCM through OpenSSL as the fallback) under a key
 * derived from the shop's cookie key. Ciphertexts are versioned; plaintext never decrypts.
 */
final class SecretStore
{
    private const PREFIX_SODIUM = '$qs1$';
    private const PREFIX_OPENSSL = '$qo1$';
    private const OPENSSL_CIPHER = 'aes-256-gcm';
    private const OPENSSL_IV = 12;
    private const OPENSSL_TAG = 16;

    public function __construct(private readonly string $key, private readonly bool $useSodium)
    {
        if (strlen($key) !== 32) {
            throw new RuntimeException('The secret store key must be 32 bytes');
        }
    }

    public static function fromMaterial(string $material, ?bool $useSodium = null): self
    {
        return new self(hash('sha256', $material, true), $useSodium ?? function_exists('sodium_crypto_secretbox'));
    }

    public function encrypt(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        if ($this->useSodium) {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

            return self::PREFIX_SODIUM . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $this->key));
        }

        $iv = random_bytes(self::OPENSSL_IV);
        $tag = '';
        $cipher = openssl_encrypt(
            $plain,
            self::OPENSSL_CIPHER,
            $this->key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            self::OPENSSL_TAG
        );
        if ($cipher === false) {
            throw new RuntimeException('OpenSSL could not encrypt the secret');
        }

        return self::PREFIX_OPENSSL . base64_encode($iv . $tag . $cipher);
    }

    public function decrypt(string $stored): ?string
    {
        if (str_starts_with($stored, self::PREFIX_SODIUM)) {
            return $this->decryptSodium(substr($stored, strlen(self::PREFIX_SODIUM)));
        }
        if (str_starts_with($stored, self::PREFIX_OPENSSL)) {
            return $this->decryptOpenssl(substr($stored, strlen(self::PREFIX_OPENSSL)));
        }

        return null;
    }

    public static function isEncrypted(string $value): bool
    {
        return str_starts_with($value, self::PREFIX_SODIUM) || str_starts_with($value, self::PREFIX_OPENSSL);
    }

    public static function mask(string $secret): string
    {
        if ($secret === '') {
            return '';
        }
        if (preg_match('/^((?:sk|pk)_(?:test|live)_|whsec_)/', $secret, $match) === 1) {
            $tail = substr($secret, strlen($match[1]));

            return $match[1] . '…' . substr($tail, -min(4, strlen($tail)));
        }

        return '…' . substr($secret, -min(4, strlen($secret)));
    }

    private function decryptSodium(string $encoded): ?string
    {
        if (!function_exists('sodium_crypto_secretbox_open')) {
            return null;
        }
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        try {
            $plain = sodium_crypto_secretbox_open($cipher, $nonce, $this->key);
        } catch (SodiumException) {
            return null;
        }

        return $plain === false ? null : $plain;
    }

    private function decryptOpenssl(string $encoded): ?string
    {
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) <= self::OPENSSL_IV + self::OPENSSL_TAG) {
            return null;
        }
        $iv = substr($raw, 0, self::OPENSSL_IV);
        $tag = substr($raw, self::OPENSSL_IV, self::OPENSSL_TAG);
        $cipher = substr($raw, self::OPENSSL_IV + self::OPENSSL_TAG);
        $plain = openssl_decrypt($cipher, self::OPENSSL_CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag);

        return $plain === false ? null : $plain;
    }
}
