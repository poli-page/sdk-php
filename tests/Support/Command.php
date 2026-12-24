<?php

declare(strict_types=1);

namespace PoliPage\Tests\Support;

/**
 * Runs a command to its end. The output goes to files, so a talkative command
 * cannot block on a full pipe.
 */
final class Command
{
    /**
     * @param list<string>|string        $command a list runs without a shell
     * @param array<string, string|null> $env     added to this process's environment; null removes
     *
     * @return array{int, string, string} exit status, stdout, stderr
     */
    public static function run(array|string $command, string $directory, array $env = []): array
    {
        $logs = TemporaryDirectory::create('poli-page-command-');
        try {
            $process = @proc_open(
                $command,
                [1 => ['file', $logs . '/out', 'w'], 2 => ['file', $logs . '/err', 'w']],
                $pipes,
                $directory,
                array_filter(array_merge(getenv(), $env), static fn (?string $value): bool => $value !== null),
            );
            if (!is_resource($process)) {
                return [127, '', 'cannot start ' . (is_array($command) ? $command[0] : $command)];
            }
            $status = proc_close($process);

            return [$status, (string) file_get_contents($logs . '/out'), (string) file_get_contents($logs . '/err')];
        } finally {
            TemporaryDirectory::remove($logs);
        }
    }

    /**
     * Runs a command that has to succeed.
     *
     * @param list<string>|string        $command
     * @param array<string, string|null> $env
     *
     * @return string its stdout
     */
    public static function succeed(array|string $command, string $directory, array $env = []): string
    {
        [$status, $output, $errors] = self::run($command, $directory, $env);
        if ($status !== 0) {
            throw new \RuntimeException(sprintf(
                '%s exited with %d: %s%s',
                is_array($command) ? implode(' ', $command) : $command,
                $status,
                $output,
                $errors,
            ));
        }

        return $output;
    }
}
