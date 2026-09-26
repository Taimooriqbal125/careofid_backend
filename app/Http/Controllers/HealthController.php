<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Database\ConnectionFactory;

final class HealthController
{
    public function __construct(private ConnectionFactory $database)
    {
    }

    public function __invoke(Request $request): Response
    {
        $available = $this->database->connection()->query('SELECT 1')->fetchColumn() === 1;

        return Response::json(
            ['status' => $available ? 'ok' : 'degraded', 'database' => $available ? 'ok' : 'unavailable'],
            $available ? 200 : 503
        );
    }
}

