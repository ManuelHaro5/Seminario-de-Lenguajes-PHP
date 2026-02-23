<?php

namespace App\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PDO;

class CartaController{
    private $db;


    public function __construct($db) {
        $this->db = $db;
    }


    public function buscarCarta($id) {
        $stmt = $this->db->prepare("
    SELECT carta.*, atributo.nombre AS atributo
    FROM carta
    JOIN atributo ON carta.atributo_id = atributo.id
    WHERE carta.id = ?
");
        $stmt->execute([$id]);
        return $stmt->fetch(\PDO::FETCH_ASSOC);
    }   
        
//Filtra cartas por atributos y nombre
   public function buscarCartas(Request $request, Response $response, array $args): Response
    {
        $params = $request->getQueryParams();
        $atributo = $params['atributo'] ?? null;
        $nombre = $params['nombre'] ?? null;

        $db = $GLOBALS['db'];

        $sql = "SELECT c.id, c.nombre, c.ataque, c.ataque_nombre, a.nombre AS atributo
                FROM carta c
                JOIN atributo a ON c.atributo_id = a.id
                WHERE 1=1";
        $values = [];

        if ($atributo) {
            $sql .= " AND a.nombre LIKE :atributo";
            $values[':atributo'] = "%$atributo%";
        }

        if ($nombre) {
            $sql .= " AND c.nombre LIKE :nombre";
            $values[':nombre'] = "%$nombre%";
        }

        $stmt = $db->prepare($sql);
        $stmt->execute($values);
        $cartas = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $response->getBody()->write(json_encode($cartas));
        return $response->withHeader('Content-Type', 'application/json');
    }
    
public function obtenerCartas(Request $request, Response $response, array $args): Response
    {

        $mazoId = $args['mazo'] ?? null;
        $usuario = $request->getAttribute('usuario');
        $usuarioId = $usuario['id'];
       
        try {
             $query = "SELECT * FROM mazo WHERE id = :id AND usuario_id = :usuario_id";
            $stmt = $this->db->prepare($query);
            $stmt->execute(['id' => $mazoId, 'usuario_id' => $usuarioId]);
            $mazo = $stmt->fetch();
             if (!$mazo) {
                  $response->getBody()->write(json_encode(['error' => 'El mazo no pertenece al usuario o no existe']));
                     return $response->withHeader('Content-Type', 'application/json')->withStatus(403);
           }
            $stmt = $this->db->prepare("
            SELECT 
                c.id,
                c.nombre AS nombre,
                c.ataque,
                c.ataque_nombre,
                c.imagen,
                a.nombre AS atributo
                FROM 
                mazo_carta mc
                JOIN 
                carta c ON mc.carta_id = c.id
                JOIN 
                atributo a ON c.atributo_id = a.id
                WHERE 
                mc.mazo_id = :mazo_id
 
        ");
        $stmt->execute([
            ':mazo_id' => $mazoId
        ]);
            $cartas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (empty($cartas)) {
                $response->getBody()->write(json_encode(['mensaje' => 'No hay cartas disponibles.']));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
            }

            $response->getBody()->write(json_encode($cartas));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        } catch (\Exception $e) {
            $response->getBody()->write(json_encode(['error' => 'Error al obtener las cartas: ' . $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    }

    public function obtenerCartasEnMano(Request $request, Response $response, $args){
    try {
        // Obtener los parámetros de la URL
        $usuarioId =(int) $args['idusuario']; // id del usuario
        $partidaId = $args['partida']; // id de la partida

        if($usuarioId == null){
            $response->getBody()->write(json_encode(['error' => 'Falta ingresar el usuario.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(401);
        }

       if($partidaId == null){
            $response->getBody()->write(json_encode(['error' => 'Falta ingresar el id de la partida.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(401);
        }


        // Obtenemos el usuario autenticado desde el middleware
        $usuarioAutenticado = $request->getAttribute('usuario');
        $usuarioIdMid =  $usuarioAutenticado['id'];

        if($usuarioId == 1) {

            $stmt = $this->db->prepare("SELECT estado FROM partida WHERE id = :partida_id");
                $stmt->execute([':partida_id' => $partidaId]);
                $partidaEnCurso = $stmt->fetch(PDO::FETCH_ASSOC);

               if(!$partidaEnCurso){
                   $response->getBody()->write(json_encode(['error' => 'Partida finalizada. No hay cartas en el servidor.']));
                   return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
               }
               // Obtener las cartas que están en mano del servidor
               $stmt = $this->db->prepare("
               SELECT a.nombre AS atributo
               FROM mazo_carta mc
               JOIN carta c ON mc.carta_id = c.id
               JOIN atributo a ON c.atributo_id = a.id
               WHERE mc.mazo_id = 1
               AND mc.estado = 'en_mano'
               ");
               $stmt->execute();
               $atributos = $stmt->fetchAll(PDO::FETCH_COLUMN);

               // Si no hay cartas en mano, devolver un mensaje
               if (empty($atributos)) {
                   $response->getBody()->write(json_encode(['mensaje' => 'No hay cartas en mano.']));
               return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
           }

            // Devolver las cartas y sus atributos
            $response->getBody()->write(json_encode($atributos));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
            }
        
    
        //si no coincide el id de la URL con el token enviado no esta autorizado
        if ($usuarioIdMid !== $usuarioId) {
            $response->getBody()->write(json_encode(['error' => 'No autorizado']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(403);
        }


        // Verificar si la partida existe y pertenece al usuario
        $stmt = $this->db->prepare("SELECT * FROM partida WHERE id = :partida_id AND usuario_id = :usuario_id");
        $stmt->execute([
            ':partida_id' => $partidaId,
            ':usuario_id' => $usuarioId
        ]);
        $partida = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$partida) {
            $response->getBody()->write(json_encode(['error' => 'Partida no encontrada o no pertenece al usuario.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
        }


        // Obtener las cartas que están en mano del usuario para esa partida
        $stmt = $this->db->prepare("
        SELECT a.nombre AS atributo
        FROM mazo_carta mc
        JOIN carta c ON mc.carta_id = c.id
        JOIN atributo a ON c.atributo_id = a.id
        WHERE mc.mazo_id = (
            SELECT mazo_id
            FROM partida
            WHERE id = :partida_id AND usuario_id = :usuario_id
        )
        AND mc.estado = 'en_mano'
        ");
        $stmt->execute([
            ':partida_id' => $partidaId,
            ':usuario_id' => $usuarioId
        ]);


        $atributos = $stmt->fetchAll(PDO::FETCH_COLUMN);



        // Si no hay cartas en mano, devolver un mensaje
        if (empty($atributos)) {
            $response->getBody()->write(json_encode(['mensaje' => 'No hay cartas en mano.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        }

        // Devolver las cartas y sus atributos
        $response->getBody()->write(json_encode($atributos));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (\Exception $e) {
        // Manejo de errores
        $response->getBody()->write(json_encode(['error' => 'Error al obtener las cartas: ' . $e->getMessage()]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
}


    public function obtenerCartasEnManoCompletas(Request $request, Response $response, $args){
       try {
        // Obtener los parámetros de la URL
        $usuarioId =(int) $args['idusuario']; // id del usuario
        $partidaId = $args['partida']; // id de la partida

        if($usuarioId == null){
            $response->getBody()->write(json_encode(['error' => 'Falta ingresar el usuario.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(401);
        }

       if($partidaId == null){
            $response->getBody()->write(json_encode(['error' => 'Falta ingresar el id de la partida.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(401);
        }


        // Obtenemos el usuario autenticado desde el middleware
        $usuarioAutenticado = $request->getAttribute('usuario');
        $usuarioIdMid =  $usuarioAutenticado['id'];

        if($usuarioId == 1) {

            $stmt = $this->db->prepare("SELECT estado FROM partida WHERE id = :partida_id");
                $stmt->execute([':partida_id' => $partidaId]);
                $partidaEnCurso = $stmt->fetch(PDO::FETCH_ASSOC);

               if(!$partidaEnCurso){
                   $response->getBody()->write(json_encode(['error' => 'Partida finalizada. No hay cartas en el servidor.']));
                   return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
               }
               // Obtener las cartas que están en mano del servidor
               $stmt = $this->db->prepare("
               SELECT a.nombre AS atributo
               FROM mazo_carta mc
               JOIN carta c ON mc.carta_id = c.id
               JOIN atributo a ON c.atributo_id = a.id
               WHERE mc.mazo_id = 1
               AND mc.estado = 'en_mano'
               ");
               $stmt->execute();
               $atributos = $stmt->fetchAll(PDO::FETCH_ASSOC);

               // Si no hay cartas en mano, devolver un mensaje
               if (empty($atributos)) {
                   $response->getBody()->write(json_encode(['mensaje' => 'No hay cartas en mano.']));
               return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
           }

            // Devolver las cartas y sus atributos
            $response->getBody()->write(json_encode($atributos));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
            }
        
    
        //si no coincide el id de la URL con el token enviado no esta autorizado
        if ($usuarioIdMid !== $usuarioId) {
            $response->getBody()->write(json_encode(['error' => 'No autorizado']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(403);
        }


        // Verificar si la partida existe y pertenece al usuario
        $stmt = $this->db->prepare("SELECT * FROM partida WHERE id = :partida_id AND usuario_id = :usuario_id");
        $stmt->execute([
            ':partida_id' => $partidaId,
            ':usuario_id' => $usuarioId
        ]);
        $partida = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$partida) {
            $response->getBody()->write(json_encode(['error' => 'Partida no encontrada o no pertenece al usuario.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
        }


        // Obtener las cartas que están en mano del usuario para esa partida
        $stmt = $this->db->prepare("
        SELECT 
        c.id,
        c.nombre,
        c.ataque,
        c.ataque_nombre,
        a.nombre AS atributo
        FROM mazo_carta mc
        JOIN carta c ON mc.carta_id = c.id
        JOIN atributo a ON c.atributo_id = a.id
        WHERE mc.mazo_id = (
            SELECT mazo_id
            FROM partida
            WHERE id = :partida_id AND usuario_id = :usuario_id
        )
        AND mc.estado = 'en_mano'
        ");
        $stmt->execute([
            ':partida_id' => $partidaId,
            ':usuario_id' => $usuarioId
        ]);


        $atributos = $stmt->fetchAll(PDO::FETCH_ASSOC);



        // Si no hay cartas en mano, devolver un mensaje
        if (empty($atributos)) {
            $response->getBody()->write(json_encode(['mensaje' => 'No hay cartas en mano.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        }

        // Devolver las cartas y sus atributos
        $response->getBody()->write(json_encode($atributos));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (\Exception $e) {
        // Manejo de errores
        $response->getBody()->write(json_encode(['error' => 'Error al obtener las cartas: ' . $e->getMessage()]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
}
 
}
   
   