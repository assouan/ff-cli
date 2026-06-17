<?php

namespace FFCli;

use FF\CGenerator;
use FF\Driver\CTwigDriver;
use FF\Snowflake;
use RuntimeException;
use Throwable;

class Application
{
    public function __construct(
        protected ?string $root_dir = null,
    )
    {
    }

    public function run(array $argv) : int
    {
        $command = $argv[1] ?? 'help';

        try
        {
            return match ($command) {
                'generate' => $this->generate($argv),
                'snowflake' => $this->snowflake($argv),
                'help', '--help', '-h' => $this->help(),
                default => $this->unknown($command),
            };
        }
        catch (Throwable $exception)
        {
            fwrite(STDERR, 'ERROR: ' . $exception->getMessage() . PHP_EOL);

            return 1;
        }
    }

    private function generate(array $argv) : int
    {
        $blueprint = $argv[2] ?? null;

        if ($blueprint === null)
        {
            return $this->generate_application();
        }

        $outputs = $this->application_outputs();
        $generator = $this->generator($outputs[$blueprint] ?? 'tests-output');
        $schemas = array_slice($argv, 3);
        $files = $schemas === []
            ? $generator->generate_all($blueprint)
            : $generator->generate($blueprint, array_shift($schemas), ...$schemas);

        foreach ($files as $file) {
            echo $file . PHP_EOL;
        }

        echo count($files) . " file(s) generated.\n";

        return 0;
    }

    private function generate_application() : int
    {
        $outputs = $this->application_outputs();

        if ($outputs === [])
        {
            fwrite(STDERR, "application.json must contain a non-empty ff blueprint output map.\n");

            return 1;
        }

        $all_files = [];

        foreach ($outputs as $blueprint => $output_dir)
        {
            echo "Blueprint {$blueprint} -> {$output_dir}" . PHP_EOL;

            $files = $this->generator($output_dir)->generate_all($blueprint);

            foreach ($files as $file)
            {
                echo $file . PHP_EOL;
            }

            $all_files = [...$all_files, ...$files];
        }

        echo count($all_files) . " file(s) generated.\n";

        return 0;
    }

    private function snowflake(array $argv) : int
    {
        $timestamp = isset($argv[2]) ? (int) $argv[2] : null;
        $configuration = isset($argv[3]) ? (int) $argv[3] : 0;
        $id = Snowflake::generate($timestamp, $configuration);

        echo $id . PHP_EOL;

        return 0;
    }

    private function help() : int
    {
        echo <<<TXT
FF code generator

Usage:
  php bin/ff.php generate
  php bin/ff.php generate <blueprint> [schema-path ...]
  php bin/ff.php snowflake [timestamp-ms] [configuration]
  php bin/ff.php help

Examples:
  php bin/ff.php generate
  php bin/ff.php generate sql
  php bin/ff.php generate php-orm account/account
  php bin/ff.php generate php-orm 7285765729329154
  php bin/ff.php snowflake 64536 7

Notes:
  generate without arguments uses application.json ff mapping.
  generate <blueprint> without schema generates every class schema.

TXT;

        return 0;
    }

    private function unknown(string $command) : int
    {
        fwrite(STDERR, "Unknown command '{$command}'. Run php bin/ff.php help.\n");

        return 1;
    }

    private function generator(?string $outputs_dir = null) : CGenerator
    {
        $root = $this->root_dir();

        return new CGenerator(
            new CTwigDriver(),
            $root . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'blueprint',
            $root . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'schema',
            $this->absolute_output_dir($outputs_dir ?? 'tests-output'),
        );
    }

    /**
     * @return array<string, string>
     */
    private function application_outputs() : array
    {
        $path = $this->root_dir() . DIRECTORY_SEPARATOR . 'application.json';

        if (!is_file($path))
        {
            return [];
        }

        $data = $this->read_json($path);
        $outputs = [];

        foreach (($data['ff'] ?? []) as $blueprint => $output_dir)
        {
            if (!is_string($blueprint) || !is_string($output_dir) || trim($output_dir) === '')
            {
                continue;
            }

            $outputs[$blueprint] = trim($output_dir);
        }

        return $outputs;
    }

    private function read_json(string $path) : array
    {
        $content = file_get_contents($path);

        if ($content === false)
        {
            throw new RuntimeException("Cannot read JSON file: {$path}");
        }

        try
        {
            $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        }
        catch (\JsonException $exception)
        {
            throw new RuntimeException("Invalid JSON file '{$path}': {$exception->getMessage()}", 0, $exception);
        }

        if (!is_array($data))
        {
            throw new RuntimeException("JSON file must contain an object: {$path}");
        }

        return $data;
    }

    private function absolute_output_dir(string $path) : string
    {
        if ($this->is_absolute_path($path))
        {
            return $path;
        }

        return $this->root_dir() . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
    }

    private function is_absolute_path(string $path) : bool
    {
        return preg_match('/^[A-Za-z]:[\/\\\\]/', $path) === 1 || str_starts_with($path, DIRECTORY_SEPARATOR);
    }

    private function root_dir() : string
    {
        return $this->root_dir ?? (getcwd() ?: dirname(__DIR__, 2));
    }
}
