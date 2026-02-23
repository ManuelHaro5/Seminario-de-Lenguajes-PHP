<?php
//verifica si el token es valido o no
namespace App;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;


class Middleware
{
    private $db;




    public function __construct($db) {
        $this->db = $db;
    }
   


    //Verifica si el token de la solicitud es válido.
    public function verificarToken(Request $request, RequestHandler $handler): Response
    {
       
        $headers = $request->getHeader('Authorization');
   
        if (!$headers || !preg_match('/Bearer\s+(.*)$/i', $headers[0], $matches)) {
            $response = new \Slim\Psr7\Response();
            $response->getBody()->write(json_encode(['error' => 'Token no enviado']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(401);
        }
   
        $token = $matches[1];
   
        $stmt = $this->db->prepare("SELECT * FROM usuario WHERE token = ? AND vencimiento_token > NOW()");
        $stmt->execute([$token]);
        $usuario = $stmt->fetch(\PDO::FETCH_ASSOC); //  importante
   
        if (!$usuario) {
            $response = new \Slim\Psr7\Response();
            $response->getBody()->write(json_encode(['error' => 'Debes iniciar sesión']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(401);
        }


        $request = $request->withAttribute('usuario', $usuario);
   
        return $handler->handle($request);
    }
}        
