<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

App\Support\Env::load(__DIR__ . '/.env');
// Written by the GitHub deploy from repository secrets; .env values win.
App\Support\Env::load(__DIR__ . '/.env.deploy');

function app_db(): PDO
{
    static $connection;

    if (!$connection instanceof PDO) {
        $connection = App\Database\Connection::connect();
    }

    return $connection;
}
