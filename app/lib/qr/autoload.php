<?php
declare(strict_types=1);
/*
 * Loads chillerlan/php-qrcode 6.0.1 and its settings container 3.2.1 (MIT / Apache-2.0) without Composer.
 * Source copied from the upstream GitHub tags; see the LICENSE files in this folder.
 */
spl_autoload_register(static function (string $class): void {
    foreach (['chillerlan\\QRCode\\' => __DIR__ . '/qrcode/', 'chillerlan\\Settings\\' => __DIR__ . '/settings/'] as $prefix => $dir) {
        if (strncmp($class, $prefix, strlen($prefix)) === 0) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) { require $file; }
            return;
        }
    }
});
