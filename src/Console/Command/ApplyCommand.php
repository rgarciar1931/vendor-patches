<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Console\Command;

use Rgarciar1931\VendorPatches\Console\PatchTableRenderer;
use Rgarciar1931\VendorPatches\Exception\VendorPatchesException;
use Rgarciar1931\VendorPatches\Patcher\PatchOperationOutcome;
use Rgarciar1931\VendorPatches\Patcher\PatchOperationResult;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;

final class ApplyCommand extends AbstractPatchCommand
{
    protected function configure(): void
    {
        $this->setName('patch:apply')
            ->setDescription('Apply one, several, or all patches in dependency order. Rolls back this run if any patch fails.')
            ->addArgument('ids', InputArgument::IS_ARRAY, 'Patch ids to apply (omit and pass --all to apply everything)')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Apply every patch declared in the manifest')
            ->addOption('no-cascade', null, InputOption::VALUE_NONE, 'Fail instead of auto-applying unapplied dependencies')
            ->addOption('yes', 'y', InputOption::VALUE_NONE, 'Do not prompt for confirmation');

        $this->configureCommonOptions();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var string[] $ids */
        $ids = $input->getArgument('ids');
        $all = (bool) $input->getOption('all');

        if (!$all && $ids === []) {
            $output->writeln('<error>Specify one or more patch ids, or pass --all.</error>');

            return Command::INVALID;
        }

        $targetIds = $all ? null : $ids;
        $cascade = !$input->getOption('no-cascade');

        $container = $this->buildContainer($input);

        try {
            $patches = $container->loadPatches();
            $graph = $container->getDependencyGraph($patches);
            $applier = $container->getPatchApplier($graph);

            $skipConfirmation = $input->getOption('yes') || !$input->isInteractive();
            $confirm = $skipConfirmation ? null : function (array $plan) use ($input, $output): bool {
                $output->writeln('The following patches will be applied:');
                foreach ($plan as $patch) {
                    $output->writeln("  - {$patch->id} ({$patch->name})");
                }

                $helper = $this->getHelper('question');
                assert($helper instanceof \Symfony\Component\Console\Helper\QuestionHelper);

                return (bool) $helper->ask($input, $output, new ConfirmationQuestion('Proceed? [y/N] ', false));
            };

            $results = $applier->apply($targetIds, $cascade, $confirm);
        } catch (VendorPatchesException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }

        if ($results === []) {
            $output->writeln('Aborted, nothing changed.');

            return Command::SUCCESS;
        }

        (new PatchTableRenderer($output))->render(
            ['ID', 'Outcome', 'Message'],
            array_map(
                static fn (PatchOperationResult $r): array => [$r->patchId, $r->outcome->value, $r->message ?? '-'],
                $results
            )
        );

        $failed = array_filter($results, static fn (PatchOperationResult $r): bool => $r->outcome === PatchOperationOutcome::Failed);

        if ($failed !== []) {
            $output->writeln('<error>Apply failed; any patches applied earlier in this run were rolled back.</error>');

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
