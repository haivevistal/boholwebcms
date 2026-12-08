<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Updates;

use RuntimeException;

/**
 * Ed25519 signatures for release packages (libsodium).
 *
 * The release script signs "BoholwebCMS release / <version> / <sha256 of zip>"
 * with the publisher's secret key. Sites hold only the public key(s) in
 * config('cms.updates.public_keys'), so a package is installed only when it
 * was signed by the publisher — even if the download server is compromised.
 * Signing the version together with the hash also stops an attacker from
 * re-labelling an older (signed) release as a newer one.
 *
 * Plain PHP on purpose: it is shared by the CMS and tools/release.php.
 */
class ReleaseSignature
{
    public const CONTEXT = 'BoholwebCMS release';

    public static function message(string $version, string $sha256): string
    {
        return self::CONTEXT."\n".trim($version)."\n".strtolower(trim($sha256))."\n";
    }

    /**
     * The "version" signed for an extension/template package. The type and
     * slug are part of the signed message (and a core version never contains
     * ":"), so a signature can't be reused for another package or for core.
     */
    public static function packageVersion(string $type, string $slug, string $version): string
    {
        return $type.':'.$slug.':'.trim($version);
    }

    public static function available(): bool
    {
        return function_exists('sodium_crypto_sign_verify_detached');
    }

    /** @return array{public:string,secret:string} base64 encoded */
    public static function generateKeyPair(): array
    {
        self::requireSodium();
        $pair = sodium_crypto_sign_keypair();

        return [
            'public' => base64_encode(sodium_crypto_sign_publickey($pair)),
            'secret' => base64_encode(sodium_crypto_sign_secretkey($pair)),
        ];
    }

    public static function publicKeyFromSecret(string $secretB64): string
    {
        self::requireSodium();

        return base64_encode(sodium_crypto_sign_publickey_from_secretkey(self::decode($secretB64, SODIUM_CRYPTO_SIGN_SECRETKEYBYTES, 'secret key')));
    }

    public static function sign(string $version, string $sha256, string $secretB64): string
    {
        self::requireSodium();
        $secret = self::decode($secretB64, SODIUM_CRYPTO_SIGN_SECRETKEYBYTES, 'secret key');

        return base64_encode(sodium_crypto_sign_detached(self::message($version, $sha256), $secret));
    }

    /**
     * True when $signatureB64 was made by any of the given public keys.
     *
     * @param  array<int,string>  $publicKeysB64
     */
    public static function verify(string $version, string $sha256, string $signatureB64, array $publicKeysB64): bool
    {
        self::requireSodium();
        $signature = base64_decode(trim($signatureB64), true);
        if ($signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return false;
        }
        $message = self::message($version, $sha256);

        foreach ($publicKeysB64 as $key) {
            $raw = base64_decode(trim((string) $key), true);
            if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                continue;
            }
            if (sodium_crypto_sign_verify_detached($signature, $message, $raw)) {
                return true;
            }
        }

        return false;
    }

    protected static function decode(string $b64, int $length, string $what): string
    {
        $raw = base64_decode(trim($b64), true);
        if ($raw === false || strlen($raw) !== $length) {
            throw new RuntimeException("Invalid {$what}.");
        }

        return $raw;
    }

    protected static function requireSodium(): void
    {
        if (! self::available()) {
            throw new RuntimeException('The PHP sodium extension is required to sign or verify updates.');
        }
    }
}
