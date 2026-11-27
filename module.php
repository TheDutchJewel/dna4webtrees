<?php

/**
 * dna4webtrees: entry point. webtrees loads this file from modules_v4/dna4webtrees/.
 */

declare(strict_types=1);

use Dna4Webtrees\Dna4WebtreesModule;

spl_autoload_register(static function (string $class): void {
    $prefix = 'Dna4Webtrees\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $path = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

    if (is_file($path)) {
        require_once $path;
    }
});

return new Dna4WebtreesModule();
