<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests\Unit;

use GiorgiGrdzelidze\BogSdk\Exceptions\BogConfigurationException;
use GiorgiGrdzelidze\BogSdk\Exceptions\BogInvalidSignatureException;
use GiorgiGrdzelidze\BogSdk\Support\BogPublicKeys;
use GiorgiGrdzelidze\BogSdk\Support\SignatureVerifier;
use PHPUnit\Framework\TestCase;

final class SignatureVerifierTest extends TestCase
{
    private string $privateKeyPath;

    private string $publicKeyPath;

    protected function setUp(): void
    {
        parent::setUp();

        $tempDir = sys_get_temp_dir().'/bog-sdk-test-'.uniqid();
        mkdir($tempDir, 0755, true);

        $this->privateKeyPath = $tempDir.'/test-private.pem';
        $this->publicKeyPath = $tempDir.'/test-public.pem';

        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);

        openssl_pkey_export($key, $privateKeyPem);
        $details = openssl_pkey_get_details($key);

        file_put_contents($this->privateKeyPath, $privateKeyPem);
        file_put_contents($this->publicKeyPath, $details['key']);
    }

    protected function tearDown(): void
    {
        @unlink($this->privateKeyPath);
        @unlink($this->publicKeyPath);
        @rmdir(dirname($this->privateKeyPath));
        parent::tearDown();
    }

    public function test_verify_valid_signature(): void
    {
        $body = '{"order_id":"123","status":"completed"}';

        $privateKey = openssl_pkey_get_private(file_get_contents($this->privateKeyPath));
        openssl_sign($body, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        $signatureBase64 = base64_encode($signature);

        $verifier = new SignatureVerifier($this->publicKeyPath);
        $this->assertTrue($verifier->verify($body, $signatureBase64));
    }

    public function test_verify_invalid_signature(): void
    {
        $verifier = new SignatureVerifier($this->publicKeyPath);
        $this->assertFalse($verifier->verify('some body', 'invalid-base64-signature'));
    }

    public function test_verify_tampered_body(): void
    {
        $body = '{"order_id":"123"}';
        $privateKey = openssl_pkey_get_private(file_get_contents($this->privateKeyPath));
        openssl_sign($body, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        $signatureBase64 = base64_encode($signature);

        $verifier = new SignatureVerifier($this->publicKeyPath);
        $this->assertFalse($verifier->verify('{"order_id":"TAMPERED"}', $signatureBase64));
    }

    public function test_verify_or_fail_throws_on_invalid(): void
    {
        $verifier = new SignatureVerifier($this->publicKeyPath);

        $this->expectException(BogInvalidSignatureException::class);
        $verifier->verifyOrFail('body', 'bad-sig');
    }

    public function test_throws_when_key_file_missing(): void
    {
        $verifier = new SignatureVerifier('/nonexistent/path/key.pem');

        $this->expectException(BogConfigurationException::class);
        $this->expectExceptionMessage('public key not found');

        $verifier->verify('body', base64_encode('sig'));
    }

    public function test_the_banks_own_keys_ship_with_the_sdk_and_are_real_rsa_keys(): void
    {
        foreach ([BogPublicKeys::PAYMENTS_LIVE, BogPublicKeys::PAYMENTS_SANDBOX] as $pem) {
            $this->assertStringStartsWith('-----BEGIN PUBLIC KEY-----', $pem);
            $this->assertStringEndsWith('-----END PUBLIC KEY-----', $pem);

            $key = openssl_pkey_get_public($pem);
            $this->assertNotFalse($key);
            $details = openssl_pkey_get_details($key);
            $this->assertSame(OPENSSL_KEYTYPE_RSA, $details['type']);
            $this->assertGreaterThanOrEqual(2048, $details['bits']);
        }

        $this->assertNotSame(BogPublicKeys::PAYMENTS_LIVE, BogPublicKeys::PAYMENTS_SANDBOX);
        $this->assertSame(BogPublicKeys::PAYMENTS_LIVE, BogPublicKeys::payments(false));
        $this->assertSame(BogPublicKeys::PAYMENTS_SANDBOX, BogPublicKeys::payments(true));
    }

    public function test_without_a_key_file_the_banks_key_of_the_environment_is_used(): void
    {
        $this->assertSame(BogPublicKeys::PAYMENTS_LIVE, (new SignatureVerifier)->publicKeyPem());
        $this->assertSame(BogPublicKeys::PAYMENTS_LIVE, (new SignatureVerifier(''))->publicKeyPem());
        $this->assertSame(BogPublicKeys::PAYMENTS_SANDBOX, (new SignatureVerifier(null, true))->publicKeyPem());

        // a signature made by someone else is refused, not reported as a broken setup
        $body = '{"event":"order_payment"}';
        $this->assertFalse((new SignatureVerifier)->verify($body, $this->sign($body)));
        $this->assertFalse((new SignatureVerifier(null, true))->verify($body, $this->sign($body)));
        $this->assertFalse((new SignatureVerifier)->verify($body, 'not base64 !'));
    }

    public function test_a_key_file_of_ones_own_comes_before_the_banks(): void
    {
        $verifier = new SignatureVerifier($this->publicKeyPath, true);
        $body = '{"event":"order_payment"}';

        $this->assertSame(trim(file_get_contents($this->publicKeyPath)), $verifier->publicKeyPem());
        $this->assertTrue($verifier->verify($body, $this->sign($body)));
    }

    public function test_the_placeholder_once_published_is_not_taken_for_a_key(): void
    {
        file_put_contents($this->publicKeyPath, "-----BEGIN PUBLIC KEY-----\nREPLACE_WITH_ACTUAL_BOG_PAYMENTS_CALLBACK_PUBLIC_KEY\n-----END PUBLIC KEY-----\n");

        $this->assertSame(BogPublicKeys::PAYMENTS_LIVE, (new SignatureVerifier($this->publicKeyPath))->publicKeyPem());
        $this->assertSame(BogPublicKeys::PAYMENTS_SANDBOX, (new SignatureVerifier($this->publicKeyPath, true))->publicKeyPem());
        $this->assertFalse((new SignatureVerifier($this->publicKeyPath))->verify('{}', $this->sign('{}')));
    }

    public function test_a_file_that_holds_no_key_is_a_broken_setup(): void
    {
        file_put_contents($this->publicKeyPath, 'this is not a key');

        $this->expectException(BogConfigurationException::class);
        (new SignatureVerifier($this->publicKeyPath))->verify('{}', $this->sign('{}'));
    }

    public function test_the_shipped_keys_are_the_ones_the_bank_prints(): void
    {
        // sha256 of each key's DER, taken from the key blocks of the bank's documentation (Payments › Callback, live and sandbox)
        $fingerprint = static fn (string $pem): string => hash('sha256', (string) base64_decode(implode('', array_slice(explode("\n", trim($pem)), 1, -1)), true));

        $this->assertSame('00ce06ee8db57a339d3ff889bf0d7648f542c66b45fa9954d75d3f5e500fa77d', $fingerprint(BogPublicKeys::PAYMENTS_LIVE));
        $this->assertSame('d51af4cc5ffe450d607356452a7b31ada83a95f9d48ce6054dedddf8fef0c750', $fingerprint(BogPublicKeys::PAYMENTS_SANDBOX));
    }

    public function test_the_key_in_use_is_only_ever_the_public_part(): void
    {
        $public = file_get_contents($this->publicKeyPath);
        file_put_contents($this->publicKeyPath, file_get_contents($this->privateKeyPath)."\n".$public);
        $verifier = new SignatureVerifier($this->publicKeyPath);

        $this->assertSame(trim($public), $verifier->publicKeyPem());
        $this->assertStringNotContainsString('PRIVATE', $verifier->publicKeyPem());
        $this->assertTrue($verifier->verify('{}', $this->sign('{}')));
    }

    public function test_a_key_of_ones_own_that_only_mentions_the_placeholder_is_still_used(): void
    {
        $public = file_get_contents($this->publicKeyPath);
        file_put_contents($this->publicKeyPath, "# was: REPLACE_WITH_ACTUAL_BOG_PAYMENTS_CALLBACK_PUBLIC_KEY\r\n".str_replace("\n", "\r\n", $public));
        $verifier = new SignatureVerifier($this->publicKeyPath);

        $this->assertSame(trim($public), $verifier->publicKeyPem());
        $this->assertTrue($verifier->verify('{}', $this->sign('{}')));
    }

    public function test_the_old_default_place_named_by_a_config_published_earlier_means_no_file_of_ones_own(): void
    {
        $missing = sys_get_temp_dir().'/bog-sdk-none-'.uniqid().'/storage/app/bog-sdk/bog-payments-callback.pem';

        $this->assertSame(BogPublicKeys::PAYMENTS_LIVE, (new SignatureVerifier($missing))->publicKeyPem());
        $this->assertSame(BogPublicKeys::PAYMENTS_SANDBOX, (new SignatureVerifier($missing, true))->publicKeyPem());
        $this->assertSame(BogPublicKeys::PAYMENTS_LIVE, (new SignatureVerifier(str_replace('/', '\\', $missing)))->publicKeyPem());
        $this->assertFalse((new SignatureVerifier($missing))->verify('{}', $this->sign('{}')));
    }

    public function test_a_path_of_ones_own_that_only_ends_like_the_old_default_is_still_reported_missing(): void
    {
        $base = sys_get_temp_dir().'/bog-sdk-none-'.uniqid();

        foreach ([$base.'/keys/myapp/bog-sdk/bog-payments-callback.pem', 'app/bog-sdk/bog-payments-callback.pem', $base.'/storage/app/bog-sdk/bog-payments-callback.pem/', $base.'/storage/APP/bog-sdk/bog-payments-callback.pem'] as $path) {
            try {
                (new SignatureVerifier($path))->publicKeyPem();
                $this->fail($path.' must be reported missing');
            } catch (BogConfigurationException $e) {
                $this->assertStringContainsString('public key not found', $e->getMessage(), $path);
            }
        }
    }

    public function test_a_missing_file_of_ones_own_says_how_to_use_the_shipped_key(): void
    {
        try {
            (new SignatureVerifier(sys_get_temp_dir().'/bog-sdk-none-'.uniqid().'/my-own-key.txt'))->publicKeyPem();
            $this->fail('a missing key file of one\'s own must be reported');
        } catch (BogConfigurationException $e) {
            $this->assertStringContainsString('public key not found', $e->getMessage());
            $this->assertStringContainsString('BOG_PAYMENTS_CALLBACK_KEY_PATH', $e->getMessage());
        }
    }

    public function test_a_directory_or_an_unreadable_file_at_the_key_path_is_a_broken_setup_not_a_php_error(): void
    {
        // as inside a Laravel app, where a PHP notice or warning becomes an exception of another kind
        set_error_handler(static function (int $level, string $message): never {
            throw new \ErrorException($message, 0, $level);
        });

        try {
            $paths = [dirname($this->publicKeyPath)];
            if (function_exists('posix_geteuid') && posix_geteuid() !== 0) {
                chmod($this->publicKeyPath, 0000);
                $paths[] = $this->publicKeyPath;
            }

            foreach ($paths as $path) {
                try {
                    (new SignatureVerifier($path))->verify('{}', 'c2ln');
                    $this->fail($path.' must be reported');
                } catch (BogConfigurationException $e) {
                    $this->assertStringContainsString('is not a readable file', $e->getMessage(), $path);
                    $this->assertStringContainsString($path, $e->getMessage());
                }
            }
        } finally {
            restore_error_handler();
            chmod($this->publicKeyPath, 0644);
        }
    }

    public function test_an_empty_key_file_is_a_broken_setup(): void
    {
        file_put_contents($this->publicKeyPath, '');

        $this->expectException(BogConfigurationException::class);
        $this->expectExceptionMessage('Invalid BOG payments callback public key');
        (new SignatureVerifier($this->publicKeyPath))->verify('{}', $this->sign('{}'));
    }

    private function sign(string $body): string
    {
        openssl_sign($body, $signature, openssl_pkey_get_private(file_get_contents($this->privateKeyPath)), OPENSSL_ALGO_SHA256);

        return base64_encode($signature);
    }
}
