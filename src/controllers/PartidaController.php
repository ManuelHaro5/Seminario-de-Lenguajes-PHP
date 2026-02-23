<?php
namespace App\Controllers;

require_once __DIR__ . '/../models/Partidas.php';
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;


class PartidaController{

private $partidasModel;

    public function __construct(\Partidas $partidasModel)
    {
        $this->partidasModel = $partidasModel;
    }


    public function crearPartida(Request $request, Response $response): Response
    {
        try {
            $usuario = $request->getAttribute('usuario');
            
            $data = $request->getParsedBody();
            $mazoId = $data['mazo_id'] ?? null;
            if (empty($mazoId)) {
                throw new \InvalidArgumentException('El ID del mazo es obligatorio', 400);
            }
           
            //Usa la función verificar mazo de Partidas para asegurarse de que coincida con el usuario
            if (!$this->partidasModel->verificarMazo($usuario['id'], $mazoId)) {
                throw new \RuntimeException('El mazo no pertenece al usuario logueado', 403);
            }
            //Crea la partida
            $partidaData = $this->partidasModel->crearPartida($usuario['id'], $mazoId);
            if (!$partidaData) {
                throw new \RuntimeException('Error al crear la partida', 500);
            }
   
            // Devuelve el id de la partida creada, las cartas, y status 200
            $response->getBody()->write(json_encode([
                'partida_id' => $partidaData['partida_id'],
                'cartas' => $partidaData['cartas']
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
   
        } catch (\InvalidArgumentException $e) {
            // Error de argumento inválido
            $response->getBody()->write(json_encode(['error' => $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        } catch (\RuntimeException $e) {
            // Error de runtime exception
            $response->getBody()->write(json_encode(['error' => $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus($e->getCode() ?: 500);
        } catch (\Exception $e) {
            // Error general
            $response->getBody()->write(json_encode(['error' => $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    }
}


