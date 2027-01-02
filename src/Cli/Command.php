<?php

namespace ShopRex\Cli;

/** One command: what it is called, what it accepts, and the code that runs it. */
final class Command
{
    /**
     * @param string[]              $args    See Input: 'id', 'id?' (optional), 'ids...' (the rest).
     * @param array<string, string> $options Notation (see Input) => description.
     * @param \Closure(Input, ?Kernel): mixed $run Returns what Output prints.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $description,
        public readonly array $args,
        public readonly array $options,
        public readonly \Closure $run,
        /** Question to confirm first (or pass --yes); null = nothing is destroyed. */
        public readonly ?string $confirm = null,
        /** Whether it also works before shopRex is installed. */
        public readonly bool $standalone = false,
        public readonly string $help = '',
    ) {
    }

    /** The line that shows how to type this command: <required>, [<optional>]. */
    public function usage(): string
    {
        $args = array_map(fn ($a) => str_ends_with($a, '?') ? '[<' . rtrim($a, '?') . '>]' : '<' . $a . '>', $this->args);
        return trim('bin/shoprex ' . $this->name . ' ' . implode(' ', $args)) . ($this->options || $this->confirm ? ' [options]' : '');
    }
}
