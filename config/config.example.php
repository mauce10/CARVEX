<?php
declare(strict_types=1);

/*
 * Copia este archivo como config.php y completa las credenciales.
 * Mantén config.php fuera de public/ y nunca lo publiques en Git.
 */
return [
    'db' => [
        'host' => '127.0.0.1',
        'name' => 'carvex',
        'user' => 'root',
        'pass' => '',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'name' => 'CARVEX',
        'base_url' => 'http://localhost/CARVEX/public',
        'timezone' => 'America/Bogota',
    ],
];
