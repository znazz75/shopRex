<?php

namespace ShopRex\Cli;

/** An expected failure: printed as a plain message (no stack trace). Code 1 = the action failed, 2 = the command was typed wrong. */
final class CliError extends \RuntimeException
{
    public static function usage(string $message): self
    {
        return new self($message, 2);
    }
}
