<?php

declare(strict_types=1);

namespace Partitura\Support;

/**
 * What must not be read off the disk — the secret of an authenticator, an
 * API key — encrypted with the secret of the application.
 */
final class Crypt
{
    private const CIPHER = 'aes-256-gcm';

    public static function encryptString(string $value): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $encrypted = openssl_encrypt($value, self::CIPHER, self::key(), \OPENSSL_RAW_DATA, $iv, $tag);

        if ($encrypted === false) {
            throw new \RuntimeException('The value could not be encrypted.');
        }

        return base64_encode($iv.$tag.$encrypted);
    }

    public static function decryptString(string $payload): string
    {
        $raw = base64_decode($payload, true);

        if ($raw === false || strlen($raw) < 28) {
            throw new DecryptException('The payload is not one of ours.');
        }

        $value = openssl_decrypt(substr($raw, 28), self::CIPHER, self::key(), \OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));

        if ($value === false) {
            throw new DecryptException('The payload was encrypted with another secret (APP_SECRET).');
        }

        return $value;
    }

    /**
     * From `APP_SECRET`. A project that has none — the skeleton leaves it
     * empty — gets one of its own under `var/`, for this machine.
     */
    private static function key(): string
    {
        $secret = App::secret();

        if ($secret === '') {
            $file = App::varPath('partitura/secret');

            if (!is_file($file)) {
                AtomicFile::write($file, bin2hex(random_bytes(32)));
                @chmod($file, 0600);
            }

            $secret = trim((string) file_get_contents($file));
        }

        return hash_hkdf('sha256', $secret, 32, 'partitura');
    }
}
