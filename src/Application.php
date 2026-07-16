<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches;

use Rgarciar1931\VendorPatches\Console\Command\ApplyCommand;
use Rgarciar1931\VendorPatches\Console\Command\RevertCommand;
use Rgarciar1931\VendorPatches\Console\Command\StatusCommand;
use Symfony\Component\Console\Application as SymfonyApplication;

final class Application extends SymfonyApplication
{
    public const VERSION = '1.0.0';

    public function __construct()
    {
        parent::__construct('vendor-patches', self::VERSION);

        $this->add(new ApplyCommand());
        $this->add(new RevertCommand());
        $this->add(new StatusCommand());
    }
}
