<?php

declare(strict_types=1);

namespace PoliPage\Tests\Contract;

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
        $copy = self::temporaryDirectory();
        try {
            self::copySources($copy);
            foreach ($edits as $file => [$search, $replacement]) {
                $text = self::read($copy . '/' . $file);
                if (!str_contains($text, $search)) {
                    throw new ContractException(sprintf('%s does not hold "%s"', $file, $search));
                }
                file_put_contents($copy . '/' . $file, str_replace($search, $replacement, $text));
            }

            [$status, $output, $errors] = self::execute(
                [self::venvPython($census), $census . '/census.py'],
                $copy,
                ['POLI_CONTRACT' => (string) realpath($contractPath)],
            );
        } finally {
            self::remove($copy);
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
        $directory = self::temporaryDirectory();
        register_shutdown_function(static fn () => self::remove($directory));
        mkdir($directory . '/queries');
        foreach (self::FILES as $file) {
            file_put_contents($directory . '/' . $file, self::download(sprintf(self::URL, $pin[1], $file)));
        }
        self::succeed([self::systemPython(), '-m', 'venv', $directory . '/venv'], $directory);
        self::succeed(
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
            if (self::execute($check, self::ROOT)[0] === 0) {
                return $python;
            }
        }
        throw new ContractException('The census needs Python 3.9 or newer: no python3 or python runs it');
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
        [$status, $output, $errors] = self::execute($command, $directory);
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

    /**
     * @param list<string>          $command
     * @param array<string, string> $env     added to this process's environment
     *
     * @return array{int, string, string} exit status, stdout, stderr
     */
    private static function execute(array $command, string $directory, array $env = []): array
    {
        $logs = self::temporaryDirectory();
        try {
            $process = @proc_open(
                $command,
                [1 => ['file', $logs . '/out', 'w'], 2 => ['file', $logs . '/err', 'w']],
                $pipes,
                $directory,
                array_merge(getenv(), $env),
            );
            if (!is_resource($process)) {
                return [127, '', 'cannot start ' . $command[0]];
            }
            $status = proc_close($process);

            return [$status, self::read($logs . '/out'), self::read($logs . '/err')];
        } finally {
            self::remove($logs);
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

    private static function temporaryDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/poli-page-census-' . bin2hex(random_bytes(8));
        if (!mkdir($directory, 0700)) {
            throw new ContractException('Cannot create ' . $directory);
        }

        return $directory;
    }

    private static function remove(string $directory): void
    {
        $entries = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($entries as $entry) {
            \assert($entry instanceof \SplFileInfo);
            // A virtualenv holds links, one of them to a directory (lib64).
            $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($directory);
    }
}
