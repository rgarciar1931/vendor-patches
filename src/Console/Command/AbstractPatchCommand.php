<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Console\Command;

use Rgarciar1931\VendorPatches\Container;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

abstract class AbstractPatchCommand extends Command
{
    protected function configureCommonOptions(): void
    {
        $this->addOption(
            'manifest',
            null,
            InputOption::VALUE_REQUIRED,
            'Path to the patches.json manifest, absolute or relative to --project-root',
            'patches/patches.json'
        );

        $this->addOption(
            'project-root',
            null,
            InputOption::VALUE_REQUIRED,
            'Project root used as the base directory for patch targets (defaults to the current working directory)'
        );
    }

    protected function buildContainer(InputInterface $input): Container
    {
        $projectRoot = (string) ($input->getOption('project-root') ?? getcwd());
        $projectRoot = rtrim(str_replace('\\', '/', $projectRoot), '/');

        $manifestOption = str_replace('\\', '/', (string) $input->getOption('manifest'));
        $manifestPath = $this->isAbsolute($manifestOption)
            ? $manifestOption
            : $projectRoot . '/' . ltrim($manifestOption, '/');

        return Container::create($projectRoot, $manifestPath);
    }

    private function isAbsolute(string $path): bool
    {
        return str_starts_with($path, '/') || (bool) preg_match('#^[A-Za-z]:/#', $path);
    }
}
