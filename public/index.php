<?php

declare(strict_types=1);

use CareOfID\Http\Request;

$kernel = require dirname(__DIR__) . '/bootstrap/app.php';
$kernel->handle(Request::fromGlobals())->send();
