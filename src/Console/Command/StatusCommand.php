<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Console\Command;

use Rgarciar1931\VendorPatches\Console\PatchTableRenderer;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class StatusCommand extends AbstractPatchCommand
{
    protected function configure(): void
    {
        $this->setName('patch:status')
            ->setDescription('Show the live apply/revert status of every patch declared in the manifest.')
            ->addOption('type', null, InputOption::VALUE_REQUIRED, 'Only show patches of this type');

        $this->configureCommonOptions();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $container = $this->buildContainer($input);
        $patches = $container->loadPatches();
        // Validates the dependency graph (missing ids / cycles) even though
        // status doesn't need an ordering, so a broken manifest is caught here too.
        $container->getDependencyGraph($patches);
        $statuses = $container->getStatusChecker()->checkAll($patches);

        $typeFilter = $input->getOption('type');

        $rows = [];
        foreach ($patches as $patch) {
            if ($typeFilter !== null && $patch->type !== $typeFilter) {
                continue;
            }

            $rows[] = [
                $patch->id,
                $patch->name,
                $patch->type,
                (string) $patch->sortOrder,
                $patch->dependencies === [] ? '-' : implode(', ', $patch->dependencies),
                $statuses[$patch->id]->value,
            ];
        }

        if ($rows === []) {
            $output->writeln('No patches match.');

            return Command::SUCCESS;
        }

        (new PatchTableRenderer($output))->render(
            ['ID', 'Name', 'Type', 'Sort', 'Dependencies', 'Status'],
            $rows
        );

        return Command::SUCCESS;
    }
}
