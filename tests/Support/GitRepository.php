<?php

declare(strict_types=1);

namespace PoliPage\Tests\Support;

/**
 * A throwaway Git repository on the branch `main`, untouched by the developer's
 * Git configuration and by the `GIT_*` variables of a hook the tests run in.
 */
final class GitRepository
{
    public const ENV = [
        'GIT_DIR' => null,
        'GIT_WORK_TREE' => null,
        'GIT_INDEX_FILE' => null,
        'GIT_CONFIG_NOSYSTEM' => '1',
        'GIT_CONFIG_GLOBAL' => __DIR__ . '/gitconfig',
    ];

    public function __construct(public readonly string $directory)
    {
        $this->git('init', '--quiet', '--initial-branch=main');
    }

    /** Commits every file of the directory and returns the commit's hash. */
    public function commit(string $message): string
    {
        $this->git('add', '--all');
        $this->git('commit', '--quiet', '--allow-empty', '--message', $message);

        return trim($this->git('rev-parse', 'HEAD'));
    }

    public function git(string ...$arguments): string
    {
        return Command::succeed(['git', ...array_values($arguments)], $this->directory, self::ENV);
    }
}
