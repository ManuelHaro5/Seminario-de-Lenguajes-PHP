<?php
require __DIR__ . '/vendor/autoload.php';

use Slim\Factory\AppFactory;

echo "Slim cargado correctamente: " . (class_exists(AppFactory::class) ? "✅ Sí" : "❌ No");
