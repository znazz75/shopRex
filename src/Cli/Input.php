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
     * Takes apart what was typed after the command, and checks it against what the command allows.
     *
     * For "product:update 5 --price=10 --no-active" this gives the argument "5" and the options
     * price = "10" and active = false. Unknown or incomplete input stops here with a message,
     * before anything in the shop is changed.
     *
     * @param string[] $argSpec    Names; a trailing "?" marks an optional one, "..." the rest.
     * @param string[] $optionSpec Names of the options
     * @param string[] $argv       The words typed in the terminal, without the script name
     */
    public function __construct(array $argSpec, array $optionSpec, array $argv)
    {
        // 1. Note which options exist and what they expect: null = no value (a switch), '' = any
        //    value, '*' = may be given several times, 'a|b' = one of these.
        $spec = [];
        foreach ($optionSpec as $option) {
            [$name, $type] = str_contains($option, '=') ? explode('=', $option, 2) : [$option, null];
            $spec[$name] = $type;
        }
        // 2. Go through the words one by one. What doesn't start with "--" is an argument and is
        //    sorted out in step 3.
        $values = [];
        $onlyArgs = false;
        while ($argv) {
            $token = (string)array_shift($argv);
            if ($onlyArgs || !str_starts_with($token, '--')) {
                $values[] = $token;
                continue;
            }
            // "--" alone means: everything after it is an argument, even if it starts with "--".
            if ($token === '--') {
                $onlyArgs = true;
                continue;
            }
            // "--price=10" becomes the name "price" and the value "10"; without "=" the value is
            // null.
            [$name, $value] = array_pad(explode('=', substr($token, 2), 2), 2, null);
            // "--no-active" switches off the option "active". Only possible for switches.
            if (!array_key_exists($name, $spec) && str_starts_with($name, 'no-') && array_key_exists(substr($name, 3), $spec) && $spec[substr($name, 3)] === null) {
                $this->options[substr($name, 3)] = false;
                continue;
            }
            if (!array_key_exists($name, $spec)) {
                throw CliError::usage("Unknown option --$name.");
            }
            $type = $spec[$name];
            // A switch is either there or not, so it can't have a value.
            if ($type === null) {
                if ($value !== null) {
                    throw CliError::usage("--$name takes no value (use --$name or --no-$name).");
                }
                $this->options[$name] = true;
                continue;
            }
            // "--price 10" is fine too: the value is then the next word.
            if ($value === null) {
                if (!$argv) {
                    throw CliError::usage("--$name needs a value.");
                }
                $value = (string)array_shift($argv);
            }
            // "@file" stands for the content of a file, see expand().
            $value = self::expand($value);
            // May be given several times, so the values are collected in a list.
            if ($type === '*') {
                $this->options[$name][] = $value;
                continue;
            }
            if ($type !== '' && !in_array($value, explode('|', $type), true)) {
                throw CliError::usage("--$name must be one of: " . str_replace('|', ', ', $type) . '.');
            }
            $this->options[$name] = $value;
        }
        // 3. Give the collected words the names the command uses for its arguments.
        foreach ($argSpec as $name) {
            // "ids..." takes all the remaining words, see rest(). The space in " rest" keeps it
            // apart from real options.
            if (str_ends_with($name, '...')) {
                $this->options[' rest'] = $values;
                $values = [];
                break;
            }
            // "id?" may be missing, "id" must not.
            $optional = str_ends_with($name, '?');
            $name = rtrim($name, '?');
            if ($values) {
                $this->args[$name] = array_shift($values);
            } elseif (!$optional) {
                throw CliError::usage("Missing argument <$name>.");
            }
        }
        // Anything left over is probably a typing mistake, e.g. a text with spaces but without
        // quotes.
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
