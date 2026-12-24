<?php

declare(strict_types=1);

namespace PoliPage\Tests\Contract;

use PoliPage\Tests\Support\Command;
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

    private const URL = 'https://raw.githubusercontent.com/poli-page/api-contract/%s/census/%s';

    /** What the census of a PHP SDK reads of `census/`. */
    private const FILES = ['census.py', 'requirements.txt', 'queries/php.scm'];

    private const DOWNLOAD_ATTEMPTS = 4;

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

            [$status, $output, $errors] = Command::run(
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
        if (preg_match('/^([0-9a-f]{40}) v/', self::read(self::ROOT . '/api-contract.pin'), $pin) !== 1) {
            throw new ContractException("api-contract.pin: the first line must be '<40-hex commit> vX.Y.Z'");
        }
        $directory = TemporaryDirectory::create('poli-page-census-');
        register_shutdown_function(static fn () => TemporaryDirectory::remove($directory));
        mkdir($directory . '/queries');
        foreach (self::FILES as $file) {
            file_put_contents($directory . '/' . $file, self::download(sprintf(self::URL, $pin[1], $file)));
        }
        Command::succeed([self::systemPython(), '-m', 'venv', $directory . '/venv'], $directory);
        Command::succeed(
            [
                self::venvPython($directory), '-m', 'pip', 'install', '--quiet', '--disable-pip-version-check',
                '--require-hashes', '-r', $directory . '/requirements.txt',
            ],
            $directory,
        );

        return $directory;
    }

    private static function download(string $url): string
    {
        $context = stream_context_create(['http' => ['timeout' => 30]]);
        for ($attempt = 1; $attempt <= self::DOWNLOAD_ATTEMPTS; $attempt++) {
            $body = @file_get_contents($url, false, $context);
            if ($body !== false) {
                return $body;
            }
            sleep($attempt);
        }
        throw new ContractException('Cannot download ' . $url);
    }

    private static function systemPython(): string
    {
        // Windows has `python`, and may answer `python3` with a store stub.
        foreach (['python3', 'python'] as $python) {
            $check = [$python, '-c', 'import sys; sys.exit(sys.version_info < (3, 9))'];
            if (Command::run($check, self::ROOT)[0] === 0) {
                return $python;
            }
        }
        throw new ContractException('The census needs Python 3.9 or newer: no python3 or python runs it');
    }

    private static function venvPython(string $census): string
    {
        return $census . (PHP_OS_FAMILY === 'Windows' ? '/venv/Scripts/python.exe' : '/venv/bin/python');
    }

    private static function copySources(string $copy): void
    {
        copy(self::ROOT . '/surface.map', $copy . '/surface.map');
        TemporaryDirectory::copy(self::ROOT . '/src', $copy . '/src');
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
