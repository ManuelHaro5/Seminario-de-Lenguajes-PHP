<?php
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Controllers\UserController;
require_once __DIR__ . '/Middleware.php';
use App\Middleware;
use App\Controllers\CartaController;
use App\Controllers\MazoController;
use App\Controllers\JugadaController;
use App\Controllers\PartidaController;

    // Recuperar $app y $db desde las variables globales
    $app = $GLOBALS['app'];
    $db  = $GLOBALS['db'];

    //crea middleware despues de recuperar db
    $middleware = new \App\Middleware($db);

    // Ruta principal
    $app->get('/', function (Request $request, Response $response) {
        $response->getBody()->write("Hello world");
        return $response;
    });


//_________POST JUGADAS______

    // Ruta que usa JugadaController, por ejemplo:

    $JugadaController = new JugadaController($db);
    
    $app->post('/jugadas', [$JugadaController, 'procesarJugada'])
         ->add(function ($request, $handler) use ($middleware) {
             return $middleware->verificarToken($request, $handler);
         });
    
//_________ GET USUARIO________

    $CartaController = new CartaController($db);
    
    $app->get('/usuarios/{idusuario}/partidas/{partida}/cartas', [$CartaController, 'obtenerCartasEnMano'])
         ->add(function ($request, $handler) use ($middleware) {
             return $middleware->verificarToken($request, $handler);
         });
    


// _________ RUTAS DE USUARIO _________

    // Instancia del controlador de usuario
    $userController = new UserController($db);

    // Registro de nuevo usuario
    $app->post('/registro', [$userController, 'register']);

    // Login de usuario
    $app->post('/login', [$userController, 'login']);

    // Obtener información del usuario autenticado (solo si el token es válido)
    $app->get('/usuarios/{idusuario}', [$userController, 'obtenerUsuario'])
         ->add(function ($request, $handler) use ($middleware) {
             return $middleware->verificarToken($request, $handler);
         });    
    
    $app->get('/buscarId/{nombreusuario}', [$userController, 'obtenerIdUsuario']);        


    // Modificar nombre y password del usuario autenticado
    $app->put('/usuarios/{idusuario}', [$userController, 'modificarUsuario'])
         ->add(function ($request, $handler) use ($middleware) {
             return $middleware->verificarToken($request, $handler);
         });    



//_________PARTIDAS______________

    //Crea el modelo para pasarle por parametro al controlador, que lo usará en el constructor
    $partidasModel = new Partidas($db);
    $partidaController = new PartidaController($partidasModel);


    // Crear una nueva partida
    $app->post('/partidas', [$partidaController, 'crearPartida'])
        ->add(function ($request, $handler) use ($middleware) {
            return $middleware->verificarToken($request, $handler);
        });


//_________ MAZO ______________

    $mazoController = new MazoController($db);
    

    // Rutas relacionadas al mazo de cartas
    $app->post('/mazos', [$mazoController, 'crearMazo'])
         ->add(function ($request, $handler) use ($middleware) {
             return $middleware->verificarToken($request, $handler);
         });

    $app->delete('/mazos/{mazo}', [$mazoController, 'eliminarMazo'])
         ->add(function ($request, $handler) use ($middleware) {
             return $middleware->verificarToken($request, $handler);
         });


   $app->get('/usuarios/{id}/mazos', [$mazoController, 'obtenerMazosDeUsuario'])
        ->add(function ($request, $handler) use ($middleware) {
             return $middleware->verificarToken($request, $handler);
         });

   $app->put('/mazos/{id}', [$mazoController, 'actualizarNombre'])
        ->add(function ($request, $handler) use ($middleware) {
             return $middleware->verificarToken($request, $handler);
         });

    // Buscar cartas por atributos y nombre
    $app->get('/cartas', [$CartaController, 'buscarCartas']);

         // Obtener cartas de un mazo específico
    $app->get('/cartas/{mazo}/mazo', [$CartaController, 'obtenerCartas'])
         ->add(function ($request, $handler) use ($middleware) {
             return $middleware->verificarToken($request, $handler);
         });

//_______ ESTADISTICAS USUARIO _________

    
    $app->get('/estadisticas', [$userController, 'obtenerEstadisticas']);


    $app->get('/usuarios/{idusuario}/partidas/{partida}/cartas-en-mano', [$CartaController, 'obtenerCartasEnManoCompletas'])
         ->add(function ($request, $handler) use ($middleware) {
             return $middleware->verificarToken($request, $handler);
         });