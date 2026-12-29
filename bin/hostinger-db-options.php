<?php

declare(strict_types=1);

// Write a short-lived mysql option file so passwords never enter process arguments.
if (PHP_SAPI !== 'cli' || count($argv) !== 3) {
    exit(2);
}
require $argv[1] . '/bootstrap/autoload.php';

try {
    $config = \CareOfID\Config\Config::fromEnvironment();
    $quote = static fn (string $value): string => '"' . str_replace(
        ["\\", '"', "\n", "\r", "\t"], ["\\\\", '\\"', '\\n', '\\r', '\\t'], $value
    ) . '"';
    $options = "[client]\n";
    foreach (['host' => 'host', 'username' => 'user', 'password' => 'password'] as $key => $option) {
        $options .= $option . '=' . $quote($config->string('database.' . $key)) . "\n";
    }
    $options .= 'port=' . $config->integer('database.port') . "\ndefault-character-set=utf8mb4\n";
    $database = $config->string('database.database');
    if (preg_match('/^[a-zA-Z0-9_]+$/D', $database) !== 1) {
        throw new RuntimeException('Unsupported database name.');
    }
    $previous = umask(0077);
    try {
        $file = fopen($argv[2], 'x');
        if ($file === false) {
            throw new RuntimeException('Could not create database option file.');
        }
        try {
            if (fwrite($file, $options) !== strlen($options)) {
                throw new RuntimeException('Could not write database option file.');
            }
        } finally {
            fclose($file);
        }
        chmod($argv[2], 0600);
    } finally {
        umask($previous);
    }
    echo $database;
} catch (Throwable $exception) {
    fwrite(STDERR, "Could not prepare private database backup configuration.\n");
    exit(1);
}
