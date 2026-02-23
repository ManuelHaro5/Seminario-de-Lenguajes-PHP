<?php  
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Factory\AppFactory;

require __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../controllers/UserController.php';
require_once __DIR__ . '/../controllers/MazoController.php';
require_once __DIR__ . '/../controllers/PartidaController.php';
require_once __DIR__ . '/../controllers/JugadaController.php';
require_once __DIR__ . '/../app/Conexion.php';

// Crear la app
$app = AppFactory::create();

// Middleware CORS funcional con Authorization
$app->add(function ($request, $handler) {
    $origin = $request->getHeaderLine('Origin');
    $allowedOrigin = 'http://localhost:5173';

  
    if ($request->getMethod() === 'OPTIONS') {
        $response = new \Slim\Psr7\Response();
        return $response
            ->withHeader('Access-Control-Allow-Origin', $allowedOrigin)
            ->withHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization')
            ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS')
            ->withHeader('Access-Control-Allow-Credentials', 'true')
            ->withStatus(200);
    }

    // Para peticiones normales
    $response = $handler->handle($request);
    return $response
        ->withHeader('Access-Control-Allow-Origin', $allowedOrigin)
        ->withHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization')
        ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS')
        ->withHeader('Access-Control-Allow-Credentials', 'true');
});

// Middleware para parsear JSON
$app->addBodyParsingMiddleware();

// Hora local de Argentina
date_default_timezone_set('America/Argentina/Buenos_Aires');

// Conexión manual a la base de datos
$db = (new Conexion())->conectar();

// Variables globales
$GLOBALS['app'] = $app;
$GLOBALS['db'] = $db;

// Cargar rutas
require __DIR__ . '/../app/routes.php';

// Ejecutar la app
$app->run();
