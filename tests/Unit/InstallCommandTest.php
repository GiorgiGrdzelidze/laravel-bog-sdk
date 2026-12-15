<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\BogSdk\Tests\Unit;

use GiorgiGrdzelidze\BogSdk\Console\InstallCommand;
use GiorgiGrdzelidze\BogSdk\Tests\TestCase;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\StreamOutput;

final class InstallCommandTest extends TestCase
{
    /** @var list<string> */
    private array $opened = [];

    protected function setUp(): void
    {
        parent::setUp();

        File::delete(config_path('bog-sdk.php'));
        InstallCommand::openUrlsUsing(function (string $url): void {
            $this->opened[] = $url;
        });
    }

    protected function tearDown(): void
    {
        InstallCommand::openUrlsUsing(null);
        InstallCommand::detectTerminalsUsing(null);
        File::delete(config_path('bog-sdk.php'));

        parent::tearDown();
    }

    /**
     * Runs the command from the command line, with these lines typed in answer, its stdin and its stdout each a
     * terminal or not.
     *
     * @param  list<string>  $arguments
     */
    private function typed(string $answers, array $arguments = [], bool $stdinIsTerminal = true, bool $stdoutIsTerminal = true): string
    {
        $stdin = fopen('php://memory', 'r+');
        fwrite($stdin, $answers);
        rewind($stdin);
        $stdout = fopen('php://memory', 'w+');
        InstallCommand::detectTerminalsUsing(fn ($stream): bool => $stream === $stdin ? $stdinIsTerminal : ($stream === $stdout && $stdoutIsTerminal));
        $input = new ArgvInput(['artisan', 'bog-sdk:install', ...$arguments]);
        $input->setStream($stdin);
        $input->setInteractive(true);

        $this->assertSame(0, $this->app->make(Kernel::class)->all()['bog-sdk:install']->run($input, new StreamOutput($stdout)));
        rewind($stdout);

        return (string) stream_get_contents($stdout);
    }

    public function test_at_a_terminal_it_publishes_and_opens_the_repository_only_on_yes(): void
    {
        $shown = $this->typed("yes\n");

        $this->assertStringContainsString('Would you like to star the repository on GitHub?', $shown);
        $this->assertStringContainsString(InstallCommand::REPOSITORY, $shown);
        $this->assertStringContainsString('Thank you!', $shown);
        // a first install keeps nothing and says nothing of it
        $this->assertStringNotContainsString('was kept', $shown);
        $this->assertSame(file_get_contents(__DIR__.'/../../config/bog-sdk.php'), file_get_contents(config_path('bog-sdk.php')));
        $this->assertSame([InstallCommand::REPOSITORY], $this->opened);
    }

    public function test_a_no_opens_nothing(): void
    {
        $shown = $this->typed("no\n");

        $this->assertStringContainsString('Would you like to star the repository on GitHub?', $shown);
        $this->assertStringNotContainsString('Thank you!', $shown);
        $this->assertSame([], $this->opened);
        $this->assertFileExists(config_path('bog-sdk.php'));
    }

    public function test_the_answer_is_no_unless_yes_is_said(): void
    {
        $shown = $this->typed("\n");

        $this->assertStringContainsString('(yes/no) [no]', $shown);
        $this->assertSame([], $this->opened);
    }

    public function test_nobody_is_asked_unless_both_stdin_and_stdout_are_a_terminal(): void
    {
        // stdout to a file or a pipe: the question would not be seen; stdin from a pipe or a script: it would be read
        foreach ([[true, false], [false, true], [false, false]] as [$stdin, $stdout]) {
            $shown = $this->typed("yes\n", ['--force'], $stdin, $stdout);

            $this->assertStringNotContainsString('star the repository', $shown);
            $this->assertStringContainsString('The BOG SDK is installed', $shown);
        }
        $this->assertSame([], $this->opened);
    }

    public function test_a_terminal_is_asked_nothing_with_no_star(): void
    {
        $shown = $this->typed("yes\n", ['--no-star', '--force']);

        $this->assertStringNotContainsString('star the repository', $shown);
        $this->assertSame([], $this->opened);
    }

    public function test_nobody_is_asked_with_no_interaction(): void
    {
        InstallCommand::detectTerminalsUsing(fn (): bool => true);
        $input = new ArgvInput(['artisan', 'bog-sdk:install', '--no-interaction']);
        $input->setInteractive(false);
        $output = new BufferedOutput;

        $this->assertSame(0, $this->app->make(Kernel::class)->all()['bog-sdk:install']->run($input, $output));
        $this->assertStringNotContainsString('star the repository', $output->fetch());
        $this->assertSame([], $this->opened);
    }

    public function test_nobody_is_asked_when_called_from_code_or_when_stdin_is_no_terminal(): void
    {
        // called from code, as an array or a string, even with a terminal at hand: the question would wait for an
        // answer nobody sees
        InstallCommand::detectTerminalsUsing(fn (): bool => true);
        foreach ([['bog-sdk:install', ['--force' => true]], ['bog-sdk:install --force', []], ['bog-sdk:install', []]] as [$command, $parameters]) {
            $this->assertSame(0, Artisan::call($command, $parameters));
            $this->assertStringNotContainsString('star the repository', Artisan::output(), $command);
        }
        // a string built by code is no command line either, even written to a terminal
        $stdout = fopen('php://memory', 'w+');
        $this->assertSame(0, $this->app->make(Kernel::class)->all()['bog-sdk:install']->run(new StringInput('--force'), new StreamOutput($stdout)));
        rewind($stdout);
        $this->assertStringNotContainsString('star the repository', (string) stream_get_contents($stdout));
        InstallCommand::detectTerminalsUsing(null);

        // a deploy script fed on stdin: its next line is not taken for an answer, and it is not read
        $script = fopen('php://memory', 'r+');
        fwrite($script, "yes\nphp artisan migrate --force\n");
        rewind($script);
        $input = new ArgvInput(['artisan', 'bog-sdk:install', '--force']);
        $input->setStream($script);
        $input->setInteractive(true);
        $stdout = fopen('php://memory', 'w+');

        // the real check: a stream in memory is no terminal, whichever end it is
        $command = $this->app->make(Kernel::class)->all()['bog-sdk:install'];
        $this->assertSame(0, $command->run($input, new StreamOutput($stdout)));

        rewind($stdout);
        $this->assertStringNotContainsString('star the repository', (string) stream_get_contents($stdout));
        $this->assertSame(0, ftell($script));
        $this->assertSame([], $this->opened);
    }

    public function test_a_config_published_before_is_kept_unless_forced_and_the_command_says_so(): void
    {
        File::ensureDirectoryExists(config_path());
        File::put(config_path('bog-sdk.php'), "<?php return ['kept' => true];\n");

        $this->artisan('bog-sdk:install', ['--no-star' => true])
            ->expectsOutputToContain('run with --force to replace it')
            ->assertSuccessful();
        $this->assertSame("<?php return ['kept' => true];\n", file_get_contents(config_path('bog-sdk.php')));

        $this->artisan('bog-sdk:install', ['--no-star' => true, '--force' => true])
            ->doesntExpectOutputToContain('run with --force')
            ->assertSuccessful();
        $this->assertSame(file_get_contents(__DIR__.'/../../config/bog-sdk.php'), file_get_contents(config_path('bog-sdk.php')));
    }

    public function test_the_browser_is_opened_without_waiting_for_it_on_every_system(): void
    {
        $url = InstallCommand::REPOSITORY;

        $this->assertSame("open '{$url}' > /dev/null 2>&1", InstallCommand::openCommand($url, 'Darwin'));
        $this->assertSame("xdg-open '{$url}' > /dev/null 2>&1 < /dev/null &", InstallCommand::openCommand($url, 'Linux'));
        $this->assertSame("xdg-open '{$url}' > /dev/null 2>&1 < /dev/null &", InstallCommand::openCommand($url, 'BSD'));
        $this->assertStringStartsWith('start "" ', InstallCommand::openCommand($url, 'Windows'));
        $this->assertStringEndsWith(' > NUL 2>&1', InstallCommand::openCommand($url, 'Windows'));
        $this->assertStringContainsString($url, InstallCommand::openCommand($url, 'Windows'));
    }
}
