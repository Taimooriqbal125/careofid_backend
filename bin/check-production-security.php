<?php

declare(strict_types=1);

use CareOfID\Config\Config;

require dirname(__DIR__) . '/bootstrap/autoload.php';

try {
    $root = dirname(__DIR__);
    $config = Config::fromEnvironment();
    if ($config->string('app.environment') !== 'production' || $config->boolean('app.debug')) {
        throw new RuntimeException('Production requires APP_ENV=production and APP_DEBUG=false.');
    }
    if ($config->string('app.url') !== 'https://careofid.com') {
        throw new RuntimeException('Production APP_URL must be https://careofid.com.');
    }

    $environmentFile = $root . '/.env';
    if (!is_file($environmentFile)) {
        throw new RuntimeException('The production .env file is missing.');
    }
    $permissions = fileperms($environmentFile);
    if ($permissions === false || (($permissions & 0777) & 0077) !== 0) {
        throw new RuntimeException('.env must not grant permissions to group or world; use chmod 600 .env.');
    }

    $public = realpath($root . '/public');
    $log = realpath(dirname($config->string('app.log_path')));
    $uploads = realpath($root . '/storage/uploads-private');
    if ($public === false || $log === false || $uploads === false) {
        throw new RuntimeException('Public, log, or private-upload directories are missing.');
    }
    if (str_starts_with($log, $public . DIRECTORY_SEPARATOR) || str_starts_with($uploads, $public . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('Logs and private uploads must remain outside the public document root.');
    }
    foreach ([$log, $uploads, $root . '/storage/cache'] as $directory) {
        if (!is_dir($directory) || !is_writable($directory)) {
            throw new RuntimeException(sprintf('Required runtime directory is not writable: %s', $directory));
        }
    }

    $forbiddenNames = ['.env', '.git', 'composer.json', 'composer.lock', 'php-settings-check.php'];
    foreach ($forbiddenNames as $name) {
        if (file_exists($root . '/public/' . $name)) {
            throw new RuntimeException(sprintf('Forbidden public artifact found: public/%s', $name));
        }
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/public', FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (!$file instanceof SplFileInfo || !$file->isFile()) {
            continue;
        }
        if (preg_match('/\.(?:env|ini|log|sql|sqlite|bak|md|ya?ml)$/i', $file->getFilename()) === 1 && $file->getFilename() !== '.user.ini' && !str_ends_with($file->getFilename(), '.example')) {
            throw new RuntimeException(sprintf('Potentially sensitive public file found: %s', substr($file->getPathname(), strlen($root) + 1)));
        }
    }

    if (!is_file($root . '/public/.htaccess') || !is_file($root . '/public/.user.ini')) {
        throw new RuntimeException('Production public/.htaccess or public/.user.ini is missing.');
    }
    if (!$config->boolean('app.pilot_invitation_only')) {
        $robots = (string) file_get_contents($root . '/public/robots.txt');
        if (!str_contains($robots, "User-agent: *") || !str_contains($robots, "Allow: /") || !str_contains($robots, 'Sitemap: https://careofid.com/sitemap.xml') || preg_match('/^Disallow:\s*\/\s*$/m', $robots) === 1) {
            throw new RuntimeException('Public launch robots.txt must allow public crawling, avoid a site-wide disallow, and declare the production sitemap.');
        }
    }
    if (trim((string) ini_get('display_errors')) !== '' && ini_get('display_errors') !== '0') {
        throw new RuntimeException('PHP display_errors must be disabled.');
    }
    if (ini_get('log_errors') !== '1') {
        throw new RuntimeException('PHP log_errors must be enabled.');
    }

    fwrite(STDOUT, "Production environment, permissions, private storage, public artifacts, and PHP error policy: OK\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Production security check failed: ' . $exception->getMessage() . "\n");
    exit(1);
}
