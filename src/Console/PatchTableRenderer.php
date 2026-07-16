<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Console;

use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Output\OutputInterface;

final class PatchTableRenderer
{
    public function __construct(private readonly OutputInterface $output)
    {
    }

    /**
     * @param string[] $headers
     * @param array<int, array<int, string>> $rows
     */
    public function render(array $headers, array $rows): void
    {
        $table = new Table($this->output);
        $table->setHeaders($headers);
        $table->setRows($rows);
        $table->render();
    }
}
