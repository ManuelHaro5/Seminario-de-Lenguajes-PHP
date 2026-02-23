<?php


namespace App\controllers;

use App\models\JugadasModel;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PDO;
Use Exception;

class JugadaController{

private $db;
private JugadasModel $model;


    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->model = new JugadasModel($db);
    }

    
    public function procesarJugada(Request $request, Response $response, $args)
    {
        // Obtener el usuario que hizo la solicitud
        $usuario = $request->getAttribute('usuario');

        // Obtener los datos de la solicitud (id de la carta jugada y la partida)
        $data = $request->getParsedBody();

        if (!isset($data['carta_id_usuario']) || !isset($data['partida_id'])) {
            $response->getBody()->write(json_encode(['error' => 'Datos faltantes. Se requiere carta_id_usuario y partida_id.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        }
        
        $cartaIdUsuario = $data['carta_id_usuario'];
        $partidaId = $data['partida_id'];
        
        try {
            // Verificamos que la partida sea válida primero y si lo es verificamos la carta
            $partida = $this->model->partidaValida($partidaId);

            if (!$partida) {
                $response->getBody()->write(json_encode([
                    'error' => 'La partida no es válida.'
                ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
            }
            // Si la partida es valida, ahora revisamos la carta
            $carta = $this->model->cartaValida($partidaId, $cartaIdUsuario);

            if (!$carta) {
                $response->getBody()->write(json_encode([
                    'error' => 'La carta ya fue utilizada o no es válida.'
                 ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
            }
  
            // Obtener la carta jugada por el servidor
            $cartaIdServidor = $this->model->jugadaServidor();
           
            // Instanciar el controller de cartas
            $cartaController = new CartaController($this->db);
   
            $cartaServidor = $cartaController->buscarCarta($cartaIdServidor);
          
             $this->model->actualizarEstadoCarta($cartaIdUsuario, $partidaId);

            // Analizar la jugada y determinar el ganador
            $puntosServidorFinal = 0;
            $puntosUsuarioFinal = 0;
            $resultado = $this->model->analizarGanador($cartaIdUsuario, $cartaIdServidor, $partidaId, $puntosServidorFinal, $puntosUsuarioFinal);

            $responseData = [
                'carta_servidor' => $cartaServidor,
                'puntos_usuario' => $puntosUsuarioFinal,
                'puntos_servidor' => $puntosServidorFinal,
                'resultado_jugada' => $resultado['ganador_jugada']
            ];
           
            // solo si termino la partida, se añade el ganador final
            if ($resultado['ganador_partida'] !== null) {
                $responseData['resultado_partida'] = $resultado['ganador_partida'];
                $this->model->resetearMazoServidor(); // reseteo solo si termino
                $this->model->resetearMazoUsuario($partidaId);
            }
            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);

        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['error' => 'Error procesando la jugada: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    }
   
}