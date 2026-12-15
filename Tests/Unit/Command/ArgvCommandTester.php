<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Runs a command with an `ArgvInput`, as the console application of TYPO3
 * does (`CommandTester` passes an `ArrayInput`, as the scheduler does)
 */
final class ArgvCommandTester
{
    private string $display = '';

    public function __construct(private readonly Command $command) {}

    /**
     * @param array<string, string|list<string>> $input arguments by name
     *                                                  (in their order) and
     *                                                  options with `--`
     * @param array{verbosity?: OutputInterface::VERBOSITY_*} $options
     */
    public function execute(array $input, array $options = []): int
    {
        $argv = ['typo3'];
        foreach ($input as $name => $value) {
            if (str_starts_with($name, '--')) {
                foreach ((array)$value as $optionValue) {
                    $argv[] = $name . '=' . $optionValue;
                }
                continue;
            }
            $argv[] = (string)$value;
        }
        $argvInput = new ArgvInput($argv);
        $argvInput->setInteractive(false);
        $output = new BufferedOutput($options['verbosity'] ?? OutputInterface::VERBOSITY_NORMAL);

        $exitCode = $this->command->run($argvInput, $output);
        $this->display = $output->fetch();

        return $exitCode;
    }

    public function getDisplay(): string
    {
        return $this->display;
    }
}
