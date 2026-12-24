<?php

declare(strict_types=1);

namespace PoliPage\Tests\Contract;

use PoliPage\Tests\Support\TemporaryDirectory;

/**
 * The contract repository's census (`census/census.py`), which compares the
 * SDK that `surface.map` describes with the contract, both ways: methods,
 * params and error codes. It is downloaded from the commit `api-contract.pin`
 * names and given its grammars in a virtualenv, once per process, under the
 * system temp directory. Needs Python 3.9+ and the network.
 */
final class Census
{
    private const ROOT = __DIR__ . '/../..';

    /** What the census of a PHP SDK reads of `census/`. */
    private const FILES = ['census.py', 'requirements.txt', 'queries/php.scm'];

    private static ?string $installed = null;

    /**
     * Runs the census on a copy of `surface.map` and `src/`.
     *
     * @param array<string, array{string, string}> $edits file to a text it holds and its replacement
     *
     * @return array{status: int, problems: list<string>, errors: string}
     */
    public static function run(string $contractPath, array $edits = []): array
    {
        $census = self::$installed ??= self::install();
        $copy = TemporaryDirectory::create('poli-page-census-');
        try {
            self::copySources($copy);
            foreach ($edits as $file => [$search, $replacement]) {
                $text = self::read($copy . '/' . $file);
                if (!str_contains($text, $search)) {
                    throw new ContractException(sprintf('%s does not hold "%s"', $file, $search));
                }
                file_put_contents($copy . '/' . $file, str_replace($search, $replacement, $text));
            }

            [$status, $output, $errors] = ContractRepository::execute(
                [self::venvPython($census), $census . '/census.py'],
                $copy,
                ['POLI_CONTRACT' => (string) realpath($contractPath)],
            );
        } finally {
            TemporaryDirectory::remove($copy);
        }
        $problems = preg_split('/\R/', $output, -1, PREG_SPLIT_NO_EMPTY);

        return ['status' => $status, 'problems' => $problems === false ? [] : $problems, 'errors' => $errors];
    }

    /**
     * The directory holding the pinned census and its virtualenv.
     */
    private static function install(): string
    {
        $directory = TemporaryDirectory::create('poli-page-census-');
        register_shutdown_function(static fn () => TemporaryDirectory::remove($directory));
        mkdir($directory . '/queries');
        foreach (self::FILES as $file) {
            file_put_contents($directory . '/' . $file, ContractRepository::download('census/' . $file));
        }
        self::succeed([ContractRepository::python(), '-m', 'venv', $directory . '/venv'], $directory);
        self::succeed(
            [
                self::venvPython($directory), '-m', 'pip', 'install', '--quiet', '--disable-pip-version-check',
                '--require-hashes', '-r', $directory . '/requirements.txt',
            ],
            $directory,
        );

        return $directory;
    }

    private static function venvPython(string $census): string
    {
        return $census . (PHP_OS_FAMILY === 'Windows' ? '/venv/Scripts/python.exe' : '/venv/bin/python');
    }

    /**
     * @param list<string> $command
     */
    private static function succeed(array $command, string $directory): void
    {
        [$status, $output, $errors] = ContractRepository::execute($command, $directory);
        if ($status !== 0) {
            throw new ContractException(sprintf(
                '%s exited with %d: %s%s',
                implode(' ', $command),
                $status,
                $output,
                $errors,
            ));
        }
    }

    private static function copySources(string $copy): void
    {
        copy(self::ROOT . '/surface.map', $copy . '/surface.map');
        mkdir($copy . '/src');
        $sources = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(self::ROOT . '/src', \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($sources as $source) {
            \assert($source instanceof \SplFileInfo);
            $target = $copy . '/src' . substr($source->getPathname(), strlen(self::ROOT . '/src'));
            $source->isDir() ? mkdir($target) : copy($source->getPathname(), $target);
        }
    }

    private static function read(string $path): string
    {
        $text = file_get_contents($path);
        if ($text === false) {
            throw new ContractException('Cannot read ' . $path);
        }

        return $text;
    }
}
