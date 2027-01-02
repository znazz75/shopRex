<?php

namespace ShopRex\Cli;

/** The command line itself: finds the command, parses its input, runs it and prints the outcome. */
final class Application
{
    /** Accepted by every command. */
    private const GLOBAL = [
        'json'    => 'Print the result as JSON (for scripts)',
        'locale=' => 'Language of messages and of newly created orders/customers (default: the shop\'s)',
        'yes'     => 'Do not ask before deleting or cancelling',
        'help'    => 'Show help for the command',
    ];

    /** @var array<string, Command> */
    private array $commands = [];

    /**
     * @param Kernel|null $kernel Runs requests against the shop, null for commands that work without one
     */
    public function __construct(private readonly ?Kernel $kernel)
    {
        foreach ([
            Commands\SystemCommands::class, Commands\CatalogCommands::class, Commands\OrderCommands::class,
            Commands\CustomerCommands::class, Commands\ContentCommands::class, Commands\SettingCommands::class,
        ] as $group) {
            foreach ($group::all() as $command) {
                $this->commands[$command->name] = $command;
            }
        }
        ksort($this->commands);
    }

    /**
     * @param string[] $argv Without the script name.
     * @return int
     */
    public function run(array $argv): int
    {
        $output = new Output(in_array('--json', $argv, true));
        $command = null;
        try {
            $name = (string)array_shift($argv);
            if (in_array($name, ['', 'help', '--help', '-h', 'list'], true)) {
                $topic = $argv[0] ?? '';
                echo $topic !== '' && !str_starts_with($topic, '-') ? $this->commandHelp($this->command($topic)) : $this->overview();
                return 0;
            }
            if ($name === '--version') {
                $name = 'version';
            }
            $command = $this->command($name);
            if (in_array('--help', $argv, true) || in_array('-h', $argv, true)) {
                echo $this->commandHelp($command);
                return 0;
            }
            $input = new Input($command->args, [...array_keys($command->options), ...array_keys(self::GLOBAL)], $argv);
            if (!$this->kernel && !$command->standalone) {
                throw new CliError('shopRex is not installed yet - run "bin/shoprex install" or open install.php in a browser.');
            }
            if (!$command->standalone && !$this->kernel->container()->make(\ShopRex\Services\Migrator::class)->ready()) {
                throw new CliError('The database does not fit these program files: back it up, then run "bin/shoprex db:update".');
            }
            if ($this->kernel && $input->has('locale')) {
                $this->kernel->useLanguage((string)$input->get('locale'));
            }
            if ($command->confirm !== null && !$input->get('yes')) {
                $this->confirm($command->confirm . ($command->args ? ' (' . implode(' ', array_filter(array_map(fn ($a) => $input->arg(rtrim($a, '?')), $command->args))) . ')' : ''));
            }
            $output->print(($command->run)($input, $this->kernel));
            return 0;
        } catch (CliError $e) {
            $output->error($e->getMessage() . ($e->getCode() === 2 && $command ? "\nUsage: " . $command->usage() . "\nMore:  bin/shoprex help " . $command->name : ''));
            return $e->getCode() ?: 1;
        } catch (\Throwable $e) {
            $output->error(getenv('SHOPREX_DEBUG') ? (string)$e : $e->getMessage() . "\n(SHOPREX_DEBUG=1 shows details)");
            return 1;
        }
    }

    /**
     * Finds a command by its name, or stops with suggestions: levenshtein() counts
     * how many letters differ, so "product:lst" still finds "product:list".
     *
     * @param string $name Name of the command, e.g. "product:list"
     * @return Command
     */
    private function command(string $name): Command
    {
        if (isset($this->commands[$name])) {
            return $this->commands[$name];
        }
        $similar = array_filter(array_keys($this->commands), fn ($c) => str_starts_with($c, $name) || levenshtein($c, $name) <= 3);
        throw CliError::usage("Unknown command \"$name\"." . ($similar ? "\nDid you mean: " . implode(', ', $similar) : "\nSee: bin/shoprex help"));
    }

    /**
     * Asks a yes/no question before something that can't be undone. Without a
     * keyboard (a cron job, a pipe) nobody can answer, so --yes is needed there.
     *
     * @param string $question The question
     * @return void
     * @throws CliError
     */
    private function confirm(string $question): void
    {
        if (!stream_isatty(STDIN)) {
            throw new CliError("$question - add --yes to confirm.");
        }
        fwrite(STDERR, $question . '? [y/N] ');
        if (!in_array(strtolower(trim((string)fgets(STDIN))), ['y', 'yes', 'j', 'ja', 'o', 'oui'], true)) {
            throw new CliError('Cancelled, nothing was changed.');
        }
    }

    /**
     * The text of "bin/shoprex help": all commands, grouped by what stands in front of the colon.
     *
     * @return string
     */
    private function overview(): string
    {
        $text = 'shopRex ' . SHOPREX_VERSION . " command line\n\nUsage: bin/shoprex <command> [arguments] [options]\n       bin/shoprex help <command>\n";
        $width = max(array_map('strlen', array_keys($this->commands)));
        $group = null;
        foreach ($this->commands as $name => $command) {
            $next = str_contains($name, ':') ? strtok($name, ':') : '';
            if ($next !== $group) {
                $text .= "\n";
                $group = $next;
            }
            $text .= '  ' . str_pad($name, $width) . '  ' . $command->description . "\n";
        }
        return $text . "\nEvery command:\n" . self::optionList(self::GLOBAL)
            . "\nA value of @file is read from that file, - from standard input.\n";
    }

    /**
     * The text of "bin/shoprex help <command>": description, usage and options of one command.
     *
     * @param Command $command The command
     * @return string
     */
    private function commandHelp(Command $command): string
    {
        return $command->description . "\n\nUsage: " . $command->usage() . "\n"
            . ($command->help !== '' ? "\n" . trim($command->help) . "\n" : '')
            . ($command->options ? "\nOptions:\n" . self::optionList($command->options) : '')
            . "\nEvery command:\n" . self::optionList(self::GLOBAL);
    }

    /**
     * @param array<string, string> $options Notation (see Input) => description
     * @return string
     */
    private static function optionList(array $options): string
    {
        $rows = [];
        foreach ($options as $spec => $description) {
            [$name, $type] = array_pad(explode('=', $spec, 2), 2, null);
            $label = '--' . $name . match (true) {
                $type === null => '',
                $type === '' => ' <value>',
                $type === '*' => ' <value> ...',
                default => ' <' . $type . '>',
            };
            $rows[$label] = $description;
        }
        $width = min(34, max(array_map('strlen', array_keys($rows))));
        $text = '';
        foreach ($rows as $label => $description) {
            $text .= '  ' . (strlen($label) > $width ? $label . "\n  " . str_repeat(' ', $width) : str_pad($label, $width)) . '  ' . $description . "\n";
        }
        return $text;
    }
}
