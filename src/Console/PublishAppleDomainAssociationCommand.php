<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Console;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;

/**
 * Artisan command that places the Apple Pay merchant domain association file at
 * public/.well-known/apple-developer-merchantid-domain-association.
 *
 * Bank of Georgia serves the file for its merchants at BANK_FILE_URL and asks them to place it on their own site
 * (https://api.bog.ge/docs/en/payments/external-orders/external-applepay). The command downloads it from there, or
 * copies a local copy named by BOG_APPLE_PAY_DOMAIN_ASSOCIATION_PATH.
 */
final class PublishAppleDomainAssociationCommand extends Command
{
    public const BANK_FILE_URL = 'https://webstatic.bog.ge/apple-developer-merchantid-domain-association';

    protected $signature = 'bog-sdk:publish-apple-domain-association';

    protected $description = 'Place Bank of Georgia\'s Apple Pay domain association file in public/.well-known/';

    /**
     * Execute the console command.
     */
    public function handle(Factory $http): int
    {
        // before 2.0 the path was kept under open_banking: a value set there is still read
        $path = trim((string) (config('bog-sdk.payments.apple_pay_domain_association_source')
            ?: config('bog-sdk.open_banking.apple_pay_domain_association_source')));

        if ($path !== '') {
            if (! is_file($path)) {
                return $this->refuse("No file at {$path}.");
            }
            if (! is_readable($path)) {
                return $this->refuse("The file at {$path} cannot be read.");
            }
            $contents = (string) file_get_contents($path);
            $from = $path;
        } else {
            try {
                $response = $http->timeout(15)->get(self::BANK_FILE_URL);
            } catch (ConnectionException $e) {
                return $this->refuse('The bank\'s file could not be downloaded: '.$e->getMessage());
            }
            if (! $response->successful()) {
                return $this->refuse('The bank answered HTTP '.$response->status().' for '.self::BANK_FILE_URL.'.');
            }
            $contents = $response->body();
            $from = self::BANK_FILE_URL;
        }

        // an empty file, an HTML page (an error or a login page in its place) or a placeholder is not the file
        $body = trim($contents);
        if ($body === '' || str_starts_with($body, '<') || str_contains($body, 'REPLACE_WITH_')) {
            return $this->refuse("What {$from} holds is not an Apple Pay domain association file.");
        }

        $targetDir = public_path('.well-known');
        if (! is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }
        $targetPath = $targetDir.'/apple-developer-merchantid-domain-association';
        file_put_contents($targetPath, $contents);

        $this->components->info("Apple Pay domain association file from {$from} placed at {$targetPath}.");
        $this->line('Then send your API Public Key and the address of the page with the Apple Pay button to ecommercemerchants@bog.ge, as the bank asks.');

        return self::SUCCESS;
    }

    private function refuse(string $why): int
    {
        $this->components->error($why.' Nothing was placed.');

        return self::FAILURE;
    }
}
