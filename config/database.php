<?php
// Override with SECRET_DRAW_DB (tests use this). Default lives outside public/.
return [
    'path'   => getenv('SECRET_DRAW_DB') ?: __DIR__ . '/../storage/secret-draw.sqlite',
    'schema' => __DIR__ . '/../database/schema.sql',
];
