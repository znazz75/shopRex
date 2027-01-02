<?php

namespace ShopRex\Cli;

/** One command: what it is called, what it accepts, and the code that runs it. */
final class Command
{
    /**
     * Describes one command: its name, what it accepts, and the function that does the work.
     * Nothing runs yet; that is up to Application::run().
     *
     * @param string                $name        Name of the command, e.g. "product:list"
     * @param string                $description One line about what it does
     * @param string[]              $args        See Input: 'id', 'id?' (optional), 'ids...' (the rest).
     * @param array<string, string> $options     Notation (see Input) => description.
     * @param \Closure              $run         Returns what Output prints.
     * @param string|null           $confirm     Question to ask before running it, null for none
     * @param bool                  $standalone  Whether it works without an installed shop
     * @param string                $help        Further explanation for "help <command>"
     */
    public function __construct(
        public readonly string $name,
        public readonly string $description,
        public readonly array $args,
        public readonly array $options,
        public readonly \Closure $run,
        /**
         * Question to confirm first (or pass --yes); null = nothing is destroyed.
         *
         * @var string|null
         */
        public readonly ?string $confirm = null,
        /**
         * Whether it also works before shopRex is installed.
         *
         * @var bool
         */
        public readonly bool $standalone = false,
        /** @var string */
        public readonly string $help = '',
    ) {
    }

    /**
     * The line that shows how to type this command: <required>, [<optional>].
     *
     * @return string
     */
    public function usage(): string
    {
        $args = array_map(fn ($a) => str_ends_with($a, '?') ? '[<' . rtrim($a, '?') . '>]' : '<' . $a . '>', $this->args);
        return trim('bin/shoprex ' . $this->name . ' ' . implode(' ', $args)) . ($this->options || $this->confirm ? ' [options]' : '');
    }
}
