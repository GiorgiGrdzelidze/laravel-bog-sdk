<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Support;

use GiorgiGrdzelidze\BogSdk\Exceptions\BogConfigurationException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogInvalidSignatureException;

/**
 * Verifies BOG callback signatures using RSA-SHA256 with the BOG public key.
 */
final class SignatureVerifier
{
    /** text of the file versions before 1.3.0 published in place of a key */
    private const PLACEHOLDER = 'REPLACE_WITH_ACTUAL';

    /** where versions before 1.3.0 looked for the key by default; a config file published then still names it */
    private const LEGACY_DEFAULT_PATH = 'app/bog-sdk/bog-payments-callback.pem';

    /**
     * @param  string|null  $publicKeyPath  A key file of your own. Without one the bank's key shipped with the SDK is used.
     * @param  bool  $sandbox  Whether callbacks come from the bank's sandbox, which signs with a key of its own.
     */
    public function __construct(
        private readonly ?string $publicKeyPath = null,
        private readonly bool $sandbox = false,
    ) {}

    /**
     * The public key callbacks are checked against, in PEM form. Never more than the public part of a key file.
     *
     * @throws BogConfigurationException
     */
    public function publicKeyPem(): string
    {
        $pem = $this->ownKeyFile();

        if ($pem === null) {
            return BogPublicKeys::payments($this->sandbox);
        }

        $key = openssl_pkey_get_public($pem);

        if ($key === false) {
            // the placeholder earlier versions published holds no key: the bank's own is used
            if (str_contains($pem, self::PLACEHOLDER)) {
                return BogPublicKeys::payments($this->sandbox);
            }

            throw new BogConfigurationException("Invalid BOG payments callback public key at: {$this->publicKeyPath}. Remove BOG_PAYMENTS_CALLBACK_KEY_PATH to use the key shipped with the SDK.");
        }

        // without the trailing line break, like the shipped keys
        return trim((string) (openssl_pkey_get_details($key)['key'] ?? ''));
    }

    /**
     * Verify a callback signature against the raw request body.
     *
     * @param  string  $rawBody  The raw HTTP request body.
     * @param  string  $signatureBase64  The base64-encoded RSA-SHA256 signature.
     */
    public function verify(string $rawBody, string $signatureBase64): bool
    {
        $publicKey = $this->loadPublicKey();
        $signature = base64_decode($signatureBase64, true);

        if ($signature === false) {
            return false;
        }

        $result = openssl_verify($rawBody, $signature, $publicKey, OPENSSL_ALGO_SHA256);

        return $result === 1;
    }

    /**
     * Verify a callback signature, throwing on failure.
     *
     * @throws BogInvalidSignatureException
     */
    public function verifyOrFail(string $rawBody, string $signatureBase64): void
    {
        if (! $this->verify($rawBody, $signatureBase64)) {
            throw new BogInvalidSignatureException('BOG callback signature verification failed.');
        }
    }

    /**
     * The content of the user's own key file, or null when the shipped key is to be used.
     *
     * @throws BogConfigurationException
     */
    private function ownKeyFile(): ?string
    {
        $path = $this->publicKeyPath;

        if ($path === null || $path === '') {
            return null;
        }

        if (! file_exists($path)) {
            // a config file published before 1.3.0 still names the old default place: nothing was ever put there
            if (str_ends_with(str_replace('\\', '/', $path), '/'.self::LEGACY_DEFAULT_PATH)) {
                return null;
            }

            throw new BogConfigurationException("BOG payments callback public key not found at: {$path}. Remove BOG_PAYMENTS_CALLBACK_KEY_PATH to use the key shipped with the SDK.");
        }

        if (! is_file($path) || ! is_readable($path)) {
            throw new BogConfigurationException("BOG payments callback public key at {$path} is not a readable file.");
        }

        $pem = file_get_contents($path);

        if ($pem === false) {
            throw new BogConfigurationException("Could not read public key at: {$path}");
        }

        return $pem;
    }

    private function loadPublicKey(): \OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_get_public($this->publicKeyPem());

        if ($key === false) {
            throw new BogConfigurationException('Invalid BOG payments callback public key'.($this->publicKeyPath ? " at: {$this->publicKeyPath}" : '.'));
        }

        return $key;
    }
}
