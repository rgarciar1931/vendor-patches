<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Plugin;

use Composer\Composer;
use Composer\EventDispatcher\EventSubscriberInterface;
use Composer\IO\IOInterface;
use Composer\Plugin\PluginInterface;
use Composer\Script\Event;
use Composer\Script\ScriptEvents;
use Rgarciar1931\VendorPatches\Config\ConfigResolver;
use Rgarciar1931\VendorPatches\Container;
use Rgarciar1931\VendorPatches\Exception\VendorPatchesException;
use Rgarciar1931\VendorPatches\Patcher\PatchOperationOutcome;
use Rgarciar1931\VendorPatches\Patcher\PatchOperationResult;

/**
 * Auto-applies pending patches after `composer install`/`update`, unless
 * disabled via VENDOR_PATCHES_AUTO_APPLY or extra.vendor-patches.auto-apply.
 * Manual CLI usage (bin/vendor-patches) never consults this setting.
 */
final class VendorPatchesPlugin implements PluginInterface, EventSubscriberInterface
{
    public function activate(Composer $composer, IOInterface $io): void
    {
        // Nothing to eagerly wire; all work happens in onAutoApply().
    }

    public function deactivate(Composer $composer, IOInterface $io): void
    {
    }

    public function uninstall(Composer $composer, IOInterface $io): void
    {
    }

    /**
     * @return array<string, string>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            ScriptEvents::POST_INSTALL_CMD => 'onAutoApply',
            ScriptEvents::POST_UPDATE_CMD => 'onAutoApply',
        ];
    }

    public function onAutoApply(Event $event): void
    {
        $composer = $event->getComposer();
        $io = $event->getIO();

        $projectRoot = dirname($composer->getConfig()->get('vendor-dir'));
        $extra = $composer->getPackage()->getExtra();

        $config = (new ConfigResolver())->resolve($extra, getenv() ?: [], $projectRoot);

        if (!$config->autoApply) {
            return;
        }

        if (!is_file($config->manifestPath)) {
            // No manifest in this project; nothing for vendor-patches to do.
            return;
        }

        $io->write('<info>vendor-patches: applying pending patches...</info>');

        try {
            $container = Container::create($config->projectRoot, $config->manifestPath);
            $patches = $container->loadPatches();
            $graph = $container->getDependencyGraph($patches);
            $applier = $container->getPatchApplier($graph);

            $results = $applier->apply(targetIds: null, cascade: true, confirm: null);

            foreach ($results as $result) {
                $suffix = $result->message !== null ? " ({$result->message})" : '';
                $io->write(sprintf('  - %s: %s%s', $result->patchId, $result->outcome->value, $suffix));
            }

            $failed = array_filter(
                $results,
                static fn (PatchOperationResult $r): bool => $r->outcome === PatchOperationOutcome::Failed
            );

            if ($failed !== []) {
                $this->handleFailure($io, $config->strict, sprintf('%d patch(es) failed to apply.', count($failed)));
            }
        } catch (VendorPatchesException $e) {
            $this->handleFailure($io, $config->strict, $e->getMessage());
        }
    }

    private function handleFailure(IOInterface $io, bool $strict, string $message): void
    {
        if ($strict) {
            throw new \RuntimeException('vendor-patches: ' . $message);
        }

        $io->writeError('<comment>vendor-patches: ' . $message . ' Continuing (strict mode is disabled).</comment>');
    }
}
