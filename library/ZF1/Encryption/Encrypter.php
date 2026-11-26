<?php

declare(strict_types=1);

namespace ZF1\Encryption;

use RuntimeException;

/**
 * Modern OpenSSL Encrypter for Zend Framework 1.
 *
 * Implements Laravel-compatible AES-256-CBC / AES-128-CBC encryption with SHA-256 HMAC
 * authentication, as well as AES-GCM authenticated encryption.
 */
class Encrypter
{
    /**
     * The encryption key.
     */
    protected string $key;

    /**
     * The algorithm used for encryption.
     */
    protected string $cipher;

    /**
     * Create a new encrypter instance.
     *
     * @throws RuntimeException
     */
    public function __construct(string $key, string $cipher = 'AES-256-CBC')
    {
        $key = (string) $key;

        if (! static::supported($key, $cipher)) {
            $ciphers = 'AES-128-CBC, AES-256-CBC, AES-128-GCM, or AES-256-GCM';
            throw new RuntimeException("Unsupported cipher [{$cipher}] or incorrect key length. Supported ciphers are: {$ciphers}.");
        }

        $this->key = $key;
        $this->cipher = $cipher;
    }

    /**
     * Determine if the given key and cipher combination is valid.
     */
    public static function supported(string $key, string $cipher): bool
    {
        if (! in_array($cipher, openssl_get_cipher_methods(), true)) {
            return false;
        }

        $length = mb_strlen($key, '8bit');

        return match ($cipher) {
            'AES-128-CBC', 'AES-128-GCM' => $length === 16,
            'AES-256-CBC', 'AES-256-GCM' => $length === 32,
            default => false,
        };
    }

    /**
     * Generate a new random encryption key string for the given cipher.
     */
    public static function generateKey(string $cipher = 'AES-256-CBC'): string
    {
        $bytes = match ($cipher) {
            'AES-128-CBC', 'AES-128-GCM' => 16,
            default => 32,
        };

        return 'base64:'.base64_encode(random_bytes($bytes));
    }

    /**
     * Encrypt the given value.
     *
     * When $serialize is null, strings are encrypted directly without PHP serialization,
     * while non-string values (arrays, objects, numbers, booleans, null) are serialized.
     *
     * @throws EncryptException
     */
    public function encrypt(mixed $value, ?bool $serialize = null): string
    {
        $iv = random_bytes(openssl_cipher_iv_length($this->cipher));

        $shouldSerialize = $serialize ?? ! is_string($value);
        $formattedValue = $shouldSerialize ? serialize($value) : (string) $value;

        $tag = '';
        if ($this->isGcm()) {
            $value = openssl_encrypt($formattedValue, $this->cipher, $this->key, 0, $iv, $tag);
        } else {
            $value = openssl_encrypt($formattedValue, $this->cipher, $this->key, 0, $iv);
        }

        if ($value === false) {
            throw new EncryptException('Could not encrypt the data.');
        }

        $ivBase64 = base64_encode($iv);
        $tagBase64 = $tag !== '' ? base64_encode($tag) : '';
        $mac = $this->isGcm() ? '' : $this->hash($ivBase64, $value);

        $json = json_encode([
            'iv' => $ivBase64,
            'value' => $value,
            'mac' => $mac,
            'tag' => $tagBase64,
            's' => $shouldSerialize,
        ], JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            throw new EncryptException('Could not encrypt the data.');
        }

        return base64_encode($json);
    }

    /**
     * Encrypt a string without serialization.
     *
     * @throws EncryptException
     */
    public function encryptString(string $value): string
    {
        return $this->encrypt($value, false);
    }

    /**
     * Decrypt the given payload.
     *
     * When $unserialize is null, it automatically detects whether the payload
     * was serialized and returns the original type (string, array, int, bool, etc.).
     *
     * @throws DecryptException
     */
    public function decrypt(string $payload, ?bool $unserialize = null): mixed
    {
        $payload = $this->getJsonPayload($payload);

        $iv = base64_decode((string) $payload['iv'], true);
        if ($iv === false) {
            throw new DecryptException('The payload is invalid.');
        }

        $this->ensureTagIsValid($payload);

        if (! $this->isGcm()) {
            if (! hash_equals($this->hash($payload['iv'], $payload['value']), (string) $payload['mac'])) {
                throw new DecryptException('The MAC is invalid.');
            }
        }

        if ($this->isGcm()) {
            $tag = base64_decode((string) $payload['tag'], true);
            $decrypted = openssl_decrypt($payload['value'], $this->cipher, $this->key, 0, $iv, (string) $tag);
        } else {
            $decrypted = openssl_decrypt($payload['value'], $this->cipher, $this->key, 0, $iv);
        }

        if ($decrypted === false) {
            throw new DecryptException('Could not decrypt the data.');
        }

        if ($unserialize === false) {
            return $decrypted;
        }

        if ($unserialize === true) {
            return unserialize($decrypted);
        }

        if (array_key_exists('s', $payload)) {
            return $payload['s'] ? unserialize($decrypted) : $decrypted;
        }

        return $this->maybeUnserialize($decrypted);
    }

    /**
     * Attempt to unserialize a decrypted string when no explicit flag is present (e.g. external payloads).
     */
    protected function maybeUnserialize(string $value): mixed
    {
        if ($value === 'N;') {
            return null;
        }

        if ($value === 'b:0;') {
            return false;
        }

        if ($value === 'b:1;') {
            return true;
        }

        if (preg_match('/^(i|d|s|a|O|C):/', $value) === 1) {
            $unserialized = @unserialize($value);
            if ($unserialized !== false) {
                return $unserialized;
            }
        }

        return $value;
    }

    /**
     * Decrypt the given string payload without unserialization.
     *
     * @throws DecryptException
     */
    public function decryptString(string $payload): string
    {
        return (string) $this->decrypt($payload, false);
    }

    /**
     * Calculate the HMAC hash for the given IV and ciphertext value.
     */
    protected function hash(string $iv, string $value): string
    {
        return hash_hmac('sha256', $iv.$value, $this->key);
    }

    /**
     * Get the JSON array from the given raw base64 payload.
     *
     *
     * @return array<string, mixed>
     *
     * @throws DecryptException
     */
    protected function getJsonPayload(string $payload): array
    {
        $decoded = base64_decode($payload, true);
        if ($decoded === false) {
            throw new DecryptException('The payload is invalid.');
        }

        $payload = json_decode($decoded, true);

        if (! $this->validPayload($payload)) {
            throw new DecryptException('The payload is invalid.');
        }

        return (array) $payload;
    }

    /**
     * Verify that the encryption payload is valid.
     */
    protected function validPayload(mixed $payload): bool
    {
        if (! is_array($payload) || ! isset($payload['iv'], $payload['value'])) {
            return false;
        }

        if (! is_string($payload['iv']) || ! is_string($payload['value'])) {
            return false;
        }

        if (! $this->isGcm() && (! isset($payload['mac']) || ! is_string($payload['mac']))) {
            return false;
        }

        $rawIv = base64_decode($payload['iv'], true);
        if ($rawIv === false || strlen($rawIv) !== openssl_cipher_iv_length($this->cipher)) {
            return false;
        }

        return true;
    }

    /**
     * Ensure the GCM tag is present and valid if required.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws DecryptException
     */
    protected function ensureTagIsValid(array $payload): void
    {
        if ($this->isGcm()) {
            if (empty($payload['tag']) || ! is_string($payload['tag'])) {
                throw new DecryptException('The GCM tag is missing.');
            }

            $tag = base64_decode($payload['tag'], true);
            if ($tag === false || strlen($tag) !== 16) {
                throw new DecryptException('The GCM tag is invalid.');
            }
        }
    }

    /**
     * Determine if the active cipher is AES-GCM.
     */
    protected function isGcm(): bool
    {
        return str_ends_with($this->cipher, '-GCM');
    }

    /**
     * Get the encryption key.
     */
    public function getKey(): string
    {
        return $this->key;
    }

    /**
     * Get the cipher method.
     */
    public function getCipher(): string
    {
        return $this->cipher;
    }
}
