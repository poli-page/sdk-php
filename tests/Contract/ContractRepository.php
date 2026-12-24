<?php

declare(strict_types=1);

namespace PoliPage\Tests\Contract;

use PoliPage\Tests\Support\TemporaryDirectory;

/**
 * The contract repository at the commit `api-contract.pin` names, and the
 * Python its checks run with. Used by the contract tests and by the docs
 * extractor (`scripts/extract-api/extract.php`).
 */
final class ContractRepository
{
    private const ROOT = __DIR__ . '/../..';

    private const URL = 'https://raw.githubusercontent.com/poli-page/api-contract/%s/%s';

    private const DOWNLOAD_ATTEMPTS = 4;

    private static ?string $contract = null;

    /** The text of a file of the pinned commit. */
    public static function download(string $file): string
    {
        $pin = @file_get_contents(self::ROOT . '/api-contract.pin');
        if ($pin === false || preg_match('/^([0-9a-f]{40}) v/', $pin, $commit) !== 1) {
            throw new ContractException("api-contract.pin: the first line must be '<40-hex commit> vX.Y.Z'");
        }
        $url = sprintf(self::URL, $commit[1], $file);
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

    /**
     * The path of `contract.json`: `POLI_CONTRACT` when set, else a download
     * of the pinned one, removed when the process ends.
     */
    public static function contractPath(): string
    {
        $path = getenv('POLI_CONTRACT');
        if (is_string($path) && $path !== '') {
            $real = realpath($path);

            return $real === false ? $path : $real;
        }
        if (self::$contract === null) {
            $directory = TemporaryDirectory::create('poli-page-contract-');
            register_shutdown_function(static fn () => TemporaryDirectory::remove($directory));
            file_put_contents($directory . '/contract.json', self::download('contract.json'));
            self::$contract = $directory . '/contract.json';
        }

        return self::$contract;
    }

    public static function python(): string
    {
        // Windows has `python`, and may answer `python3` with a store stub.
        foreach (['python3', 'python'] as $python) {
            $check = [$python, '-c', 'import sys; sys.exit(sys.version_info < (3, 9))'];
            if (self::execute($check, self::ROOT)[0] === 0) {
                return $python;
            }
        }
        throw new ContractException('The contract checks need Python 3.9 or newer: no python3 or python runs it');
    }

    /**
     * @param list<string>          $command
     * @param array<string, string> $env     added to this process's environment
     *
     * @return array{int, string, string} exit status, stdout, stderr
     */
    public static function execute(array $command, string $directory, array $env = []): array
    {
        $logs = TemporaryDirectory::create('poli-page-contract-');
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

            return [$status, (string) file_get_contents($logs . '/out'), (string) file_get_contents($logs . '/err')];
        } finally {
            TemporaryDirectory::remove($logs);
        }
    }
}
