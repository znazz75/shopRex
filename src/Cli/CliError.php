<?php

namespace ShopRex\Cli;

/** An expected failure: printed as a plain message (no stack trace). Code 1 = the action failed, 2 = the command was typed wrong. */
final class CliError extends \RuntimeException
{
    /**
     * For a command that was typed wrongly. Exit code 2 (instead of 1) lets
     * scripts tell this from a command that failed.
     *
     * @param string $message What is wrong, and how to do it right
     * @return self
     */
    public static function usage(string $message): self
    {
        return new self($message, 2);
    }
}
