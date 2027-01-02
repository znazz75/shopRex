<?php

namespace ShopRex\Cli;

/**
 * Arguments and options of one command, checked against its definition.
 *
 * Option notation in a command definition:
 *   'yes'            a switch: --yes / --no-yes
 *   'name='          takes a value: --name=X or --name X
 *   'status=a|b'     only these values are accepted
 *   'item=*'         may be given several times
 *
 * A value "@file" is read from that file and "-" from standard input
 * (long texts; passwords that shouldn't show up in the process list).
 * "@@x" stands for the literal text "@x".
 */
final class Input
{
    /** @var array<string, string> */
    private array $args = [];
    /** @var array<string, mixed> */
    private array $options = [];

    /**
     * @param string[] $argSpec    Names; a trailing "?" marks an optional one, "..." the rest.
     * @param string[] $optionSpec Names of the options
     * @param string[] $argv       The words typed in the terminal, without the script name
     */
    public function __construct(array $argSpec, array $optionSpec, array $argv)
    {
        $spec = [];
        foreach ($optionSpec as $option) {
            [$name, $type] = str_contains($option, '=') ? explode('=', $option, 2) : [$option, null];
            $spec[$name] = $type;
        }
        $values = [];
        $onlyArgs = false;
        while ($argv) {
            $token = (string)array_shift($argv);
            if ($onlyArgs || !str_starts_with($token, '--')) {
                $values[] = $token;
                continue;
            }
            if ($token === '--') {
                $onlyArgs = true;
                continue;
            }
            [$name, $value] = array_pad(explode('=', substr($token, 2), 2), 2, null);
            if (!array_key_exists($name, $spec) && str_starts_with($name, 'no-') && array_key_exists(substr($name, 3), $spec) && $spec[substr($name, 3)] === null) {
                $this->options[substr($name, 3)] = false;
                continue;
            }
            if (!array_key_exists($name, $spec)) {
                throw CliError::usage("Unknown option --$name.");
            }
            $type = $spec[$name];
            if ($type === null) {
                if ($value !== null) {
                    throw CliError::usage("--$name takes no value (use --$name or --no-$name).");
                }
                $this->options[$name] = true;
                continue;
            }
            if ($value === null) {
                if (!$argv) {
                    throw CliError::usage("--$name needs a value.");
                }
                $value = (string)array_shift($argv);
            }
            $value = self::expand($value);
            if ($type === '*') {
                $this->options[$name][] = $value;
                continue;
            }
            if ($type !== '' && !in_array($value, explode('|', $type), true)) {
                throw CliError::usage("--$name must be one of: " . str_replace('|', ', ', $type) . '.');
            }
            $this->options[$name] = $value;
        }
        foreach ($argSpec as $name) {
            if (str_ends_with($name, '...')) {
                $this->options[' rest'] = $values;
                $values = [];
                break;
            }
            $optional = str_ends_with($name, '?');
            $name = rtrim($name, '?');
            if ($values) {
                $this->args[$name] = array_shift($values);
            } elseif (!$optional) {
                throw CliError::usage("Missing argument <$name>.");
            }
        }
        if ($values) {
            throw CliError::usage('Too many arguments: ' . implode(' ', $values));
        }
    }

    /**
     * Resolves the short forms described above: "-" reads standard input, "@file" a file.
     *
     * @param string $value The value as typed in
     * @return string
     * @throws CliError
     */
    private static function expand(string $value): string
    {
        if ($value === '-') {
            return rtrim((string)stream_get_contents(STDIN), "\r\n");
        }
        if (str_starts_with($value, '@@')) {
            return substr($value, 1);
        }
        if (str_starts_with($value, '@') && strlen($value) > 1) {
            $file = substr($value, 1);
            if (!is_file($file) || !is_readable($file)) {
                throw new CliError("Cannot read file: $file (write @@ for a value that starts with @)");
            }
            return (string)file_get_contents($file);
        }
        return $value;
    }

    /**
     * An argument by its name, e.g. "product" in "product:show <product>".
     *
     * @param string      $name    Name of the argument
     * @param string|null $default Used if there is no such value
     * @return string|null
     */
    public function arg(string $name, ?string $default = null): ?string
    {
        return $this->args[$name] ?? $default;
    }

    /**
     * All remaining arguments of a "name..." definition.
     *
     * @return string[]
     */
    public function rest(): array
    {
        return $this->options[' rest'] ?? [];
    }

    /**
     * Was this option given at all? An empty value (--name="") counts, since it
     * may be meant to clear a field.
     *
     * @param string $option Name of the option, without the dashes
     * @return bool
     */
    public function has(string $option): bool
    {
        return array_key_exists($option, $this->options);
    }

    /**
     * The value of an option, or $default if it wasn't given.
     *
     * @param string $option  Name of the option, without the dashes
     * @param mixed  $default Used if there is no such value
     * @return mixed
     */
    public function get(string $option, mixed $default = null): mixed
    {
        return $this->options[$option] ?? $default;
    }

    /**
     * The value of an option the command can't do without.
     *
     * @param string $option Name of the option, without the dashes
     * @return string
     */
    public function need(string $option): string
    {
        return (string)($this->options[$option] ?? throw CliError::usage("--$option is required."));
    }

    /**
     * Was at least one of these options given?
     *
     * @param string ...$options Names of the options, without the dashes
     * @return bool
     */
    public function anyOf(string ...$options): bool
    {
        return (bool)array_intersect($options, array_keys($this->options));
    }

    /**
     * Overwrites form fields with the options that were actually given,
     * leaving everything else as it is.
     *
     * @param array<string, mixed>  $fields Form fields with their values
     * @param array<string, string> $map    option => form field
     * @return array<string, mixed>
     */
    public function apply(array $fields, array $map): array
    {
        foreach ($map as $option => $field) {
            if ($this->has($option)) {
                $value = $this->get($option);
                // Forms treat a checkbox as "on" if the field has any truthy value
                $fields[$field] = is_bool($value) ? ($value ? '1' : '') : $value;
            }
        }
        return $fields;
    }

    /**
     * A number, or null for "" (= clear the field). Accepts no other text, which PHP would silently turn into 0.
     *
     * @param string $value   The number as typed in
     * @param string $what    Name of the option, for the error message
     * @param bool   $integer Whether only whole numbers are allowed
     * @return string
     */
    public static function number(string $value, string $what, bool $integer = false): string
    {
        $value = trim($value);
        if ($value !== '' && (!is_numeric($value) || ($integer && !preg_match('/^-?\d+$/', $value)))) {
            throw CliError::usage("$what must be " . ($integer ? 'a whole number' : 'a number like 12.90') . ", not \"$value\".");
        }
        return $value;
    }
}
