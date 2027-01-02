<?php

namespace ShopRex\Cli;

/** The command line itself: finds the command, parses its input, runs it and prints the outcome. */
final class Application
{
    /** Accepted by every command. */
    private const GLOBAL = [
        'json'    => 'Print the result as JSON (for scripts)',
        'locale=' => 'Language of messages and of newly created orders/customers (default: the shop\'s)',
        'shop='   => 'Only this shop: its id, name or address (see shop:list)',
        'yes'     => 'Do not ask before deleting or cancelling',
        'help'    => 'Show help for the command',
    ];

    /** @var array<string, Command> */
    private array $commands = [];

    /**
     * Collects the commands of all groups in one list, sorted by name, so that run() and the
     * overview can find them.
     *
     * @param Kernel|null $kernel Runs requests against the shop, null for commands that work without one
     */
    public function __construct(private readonly ?Kernel $kernel)
    {
        foreach ([
            Commands\SystemCommands::class, Commands\CatalogCommands::class, Commands\OrderCommands::class,
            Commands\CustomerCommands::class, Commands\ContentCommands::class, Commands\SettingCommands::class, Commands\ShopCommands::class,
        ] as $group) {
            foreach ($group::all() as $command) {
                $this->commands[$command->name] = $command;
            }
        }
        ksort($this->commands);
    }

    /**
     * Runs one command from start to finish: bin/shoprex hands over what was typed, and this finds
     * the command, checks the input, runs it and prints the result.
     *
     * It is also the only place that catches errors. Whatever goes wrong becomes a short message
     * and an exit code other than 0, so that scripts notice it.
     *
     * @param string[] $argv Without the script name.
     * @return int
     */
    public function run(array $argv): int
    {
        // --json is read first, because even an error about a wrong option has to be printed in
        // that format.
        $output = new Output(in_array('--json', $argv, true));
        $command = null;
        try {
            $name = (string)array_shift($argv);
            // Help works without a database, so it comes before everything that needs one.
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
            // The global options (like --json) are allowed for every command.
            $input = new Input($command->args, [...array_keys($command->options), ...array_keys(self::GLOBAL)], $argv);
            // Most commands need a shop. "Standalone" ones, like install, do not.
            if (!$this->kernel && !$command->standalone) {
                throw new CliError('shopRex is not installed yet - run "bin/shoprex install" or open install.php in a browser.');
            }
            // After an update of the files the database may still be the old one. Working on with
            // it could damage data.
            if (!$command->standalone && !$this->kernel->container()->make(\ShopRex\Services\Migrator::class)->ready()) {
                throw new CliError('The database does not fit these program files: back it up, then run "bin/shoprex db:update".');
            }
            if ($this->kernel && $input->has('shop')) {
                $this->kernel->useShop((string)$input->get('shop'));
            }
            if ($this->kernel && $input->has('locale')) {
                $this->kernel->useLanguage((string)$input->get('locale'));
            }
            // Ask before something is deleted for good; --yes answers in advance.
            if ($command->confirm !== null && !$input->get('yes')) {
                $this->confirm($command->confirm . ($command->args ? ' (' . implode(' ', array_filter(array_map(fn ($a) => $input->arg(rtrim($a, '?')), $command->args))) . ')' : ''));
            }
            // $command->run is a closure from one of the Commands classes. It returns data, and
            // Output decides how to print it.
            $output->print(($command->run)($input, $this->kernel));
            return 0;
        } catch (CliError $e) {
            // An expected problem, such as a wrong option. Code 2 means "used wrongly", so the
            // correct usage is shown as well.
            $output->error($e->getMessage() . ($e->getCode() === 2 && $command ? "\nUsage: " . $command->usage() . "\nMore:  bin/shoprex help " . $command->name : ''));
            return $e->getCode() ?: 1;
        } catch (\Throwable $e) {
            if (IS_INSTALLED && get_class($e) !== \RuntimeException::class) { // those are messages for people
                \ShopRex\Support\ErrorLog::write('The command broke off', $e);
            }
            // Anything else is unexpected. The full details would only confuse, so they are shown
            // on request.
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
     * Writes the options of a command as two columns, name and explanation, for the help pages.
     *
     * @param array<string, string> $options Notation (see Input) => description
     * @return string
     */
    private static function optionList(array $options): string
    {
        // Turn the short notation into readable text: "name=" becomes "--name <value>".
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
        // The first column is as wide as the longest option, but at most 34 characters. Longer ones
        // get a line of their own.
        $width = min(34, max(array_map('strlen', array_keys($rows))));
        $text = '';
        foreach ($rows as $label => $description) {
            $text .= '  ' . (strlen($label) > $width ? $label . "\n  " . str_repeat(' ', $width) : str_pad($label, $width)) . '  ' . $description . "\n";
        }
        return $text;
    }
}
