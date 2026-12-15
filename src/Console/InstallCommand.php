<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Console;

use Closure;
use Illuminate\Console\Command;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\StreamOutput;

/**
 * Artisan command that publishes the SDK's config file and, when a person runs it at a terminal, asks once whether
 * they would like to star the repository on GitHub.
 */
final class InstallCommand extends Command
{
    public const REPOSITORY = 'https://github.com/GiorgiGrdzelidze/laravel-bog-sdk';

    protected $signature = 'bog-sdk:install
        {--force : Overwrite a config file published before}
        {--no-star : Do not ask about starring the repository}';

    protected $description = 'Publish the BOG SDK config file';

    private static ?Closure $openUsing = null;

    private static ?Closure $isTerminalUsing = null;

    /**
     * Replaces the browser launcher.
     *
     * @internal For the SDK's own tests.
     *
     * @param  (Closure(string): void)|null  $opener
     */
    public static function openUrlsUsing(?Closure $opener): void
    {
        self::$openUsing = $opener;
    }

    /**
     * Replaces the check of whether a stream is a terminal, stream by stream; null goes back to stream_isatty().
     *
     * @internal For the SDK's own tests.
     *
     * @param  (Closure(resource): bool)|null  $isTerminal
     */
    public static function detectTerminalsUsing(?Closure $isTerminal): void
    {
        self::$isTerminalUsing = $isTerminal;
    }

    /**
     * The shell command that opens an address in the browser on that operating system family, returning at once.
     */
    public static function openCommand(string $url, string $osFamily): string
    {
        return match ($osFamily) {
            'Darwin' => 'open '.escapeshellarg($url).' > /dev/null 2>&1',
            'Windows' => 'start "" '.escapeshellarg($url).' > NUL 2>&1',
            // xdg-open may run the browser itself in the foreground: detached, the command does not wait for it
            default => 'xdg-open '.escapeshellarg($url).' > /dev/null 2>&1 < /dev/null &',
        };
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $published = file_exists(config_path('bog-sdk.php'));

        $this->call('vendor:publish', array_filter([
            '--tag' => 'bog-sdk-config',
            '--force' => (bool) $this->option('force'),
        ]));

        if ($published && ! $this->option('force')) {
            $this->components->warn('The config file published before was kept; run with --force to replace it with this version\'s.');
        }
        $this->components->info('The BOG SDK is installed. Set the credentials of the APIs you use in your .env file.');

        if ($this->asks() && $this->components->confirm('Would you like to star the repository on GitHub?', false)) {
            $this->line(self::REPOSITORY);
            $this->open(self::REPOSITORY);
            $this->components->info('Thank you!');
        }

        return self::SUCCESS;
    }

    /**
     * Only a person who typed the command at a terminal and reads its output there is asked: never with
     * --no-interaction or --no-star; never when it is called from code (Artisan::call or Artisan::queue, with an
     * array or a string), whose input is not the command line; never when stdin is a pipe, a closed stream or a
     * script fed on it, as in a deploy or a CI run; and never when stdout goes to a file or a pipe, where the
     * question would not be seen.
     */
    private function asks(): bool
    {
        if (! $this->input->isInteractive() || $this->option('no-star')) {
            return false;
        }
        // the command line itself, not a StringInput or an ArrayInput built by code
        if ($this->input::class !== ArgvInput::class) {
            return false;
        }
        $output = $this->output->getOutput();

        return self::isTerminal($this->input->getStream() ?? (defined('STDIN') ? STDIN : null))
            && $output instanceof StreamOutput && self::isTerminal($output->getStream());
    }

    private static function isTerminal(mixed $stream): bool
    {
        if (! is_resource($stream)) {
            return false;
        }
        if (self::$isTerminalUsing !== null) {
            return (bool) (self::$isTerminalUsing)($stream);
        }

        return function_exists('stream_isatty') && @stream_isatty($stream);
    }

    private function open(string $url): void
    {
        if (self::$openUsing !== null) {
            (self::$openUsing)($url);

            return;
        }
        // where exec() is off the address printed above is all there is
        if (PHP_OS_FAMILY === 'Windows') {
            // read through no pipe, so a browser started by it is not waited for
            if (function_exists('popen')) {
                $handle = @popen(self::openCommand($url, PHP_OS_FAMILY), 'r');
                is_resource($handle) && pclose($handle);
            }

            return;
        }
        if (function_exists('exec')) {
            @exec(self::openCommand($url, PHP_OS_FAMILY));
        }
    }
}
