<?php

declare(strict_types=1);

namespace CareOfID\Infrastructure\Database;

use CareOfID\Config\Config;
use PDO;

final class ConnectionFactory
{
    private ?PDO $connection = null;

    public function __construct(private Config $config)
    {
    }

    public function connection(?string $database = null): PDO
    {
        if ($database === null && $this->connection instanceof PDO) {
            return $this->connection;
        }

        $database ??= $this->config->string('database.database');
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $this->config->string('database.host'),
            $this->config->integer('database.port'),
            $database
        );

        $pdo = new PDO(
            $dsn,
            $this->config->string('database.username'),
            $this->config->string('database.password'),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]
        );

        $pdo->exec("SET SESSION time_zone = '+00:00'");

        if ($database === $this->config->string('database.database')) {
            $this->connection = $pdo;
        }

        return $pdo;
    }
}

