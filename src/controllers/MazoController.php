<?php
 namespace App\controllers;
   
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PDO;
   
class MazoController{
   
    private $db;
    public function __construct($db) {
        $this->db = $db;
    }

    public function crearMazo(Request $request, Response $response, array $args): Response
    {
        // Obtener usuario desde el atributo del middleware
        $usuario = $request->getAttribute('usuario');
        $usuario_id = $usuario['id'];


        $data = $request->getParsedBody();

        $nombre = $data['nombre'] ?? '';
        $cartas = $data['cartas'] ?? [];

        if (empty($nombre)) {
            return $this->json($response, ['error' => 'El nombre del mazo es obligatorio'], 400);
        }
        if (empty($cartas)) {
            return $this->json($response, ['error' => 'Las cartas son obligatorias'], 400);
        }

        //  Validar que el nombre del mazo no supere los 20 caracteres
        if (strlen($nombre) > 20) {
            return $this->json($response, ['error' => 'El nombre del mazo no puede superar los 20 caracteres'], 400);
        }
        
        //  Validar 5 cartas distintas
        if (count($cartas) !== 5 || count(array_unique($cartas)) !== 5) {
            return $this->json($response, ['error' => 'Debes enviar exactamente 5 cartas distintas'], 400);
        }

        //  Validar que las cartas existan
        $in = str_repeat('?,', count($cartas) - 1) . '?';
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM carta WHERE id IN ($in)");
        $stmt->execute($cartas);
        $cantidad = $stmt->fetchColumn();

        if ($cantidad != 5) {
            return $this->json($response, ['error' => 'Una o más cartas no existen'], 400);
        }

        //  Validar que el usuario no tenga más de 3 mazos
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM mazo WHERE usuario_id = ?");
        $stmt->execute([$usuario_id]);
        if ($stmt->fetchColumn() >= 3) {
            return $this->json($response, ['error' => 'Ya tienes 3 mazos creados'], 400);
        }

        //  Insertar el mazo
        $stmt = $this->db->prepare("INSERT INTO mazo (usuario_id, nombre) VALUES (?, ?)");
        $stmt->execute([$usuario_id, $nombre]);
        $mazo_id = $this->db->lastInsertId();

        //  Insertar las cartas en el mazo
        $stmt = $this->db->prepare("INSERT INTO mazo_carta (carta_id, mazo_id, estado) VALUES (?, ?, 'en_mazo')");
        foreach ($cartas as $carta_id) {
            $stmt->execute([$carta_id, $mazo_id]);
        }

        return $this->json($response, ['Id del mazo' => $mazo_id, 'Nombre del mazo' => $nombre], 201);
    }


    private function json(Response $response, $data, $status = 200): Response
    {
        $response->getBody()->write(json_encode($data));
        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }


    public function eliminarMazo(Request $request, Response $response, array $args): Response
    {
        $mazoId = $args['mazo'];
    
        $usuario = $request->getAttribute('usuario');
        $usuarioId = $usuario['id'];
        
        // Verificar que el mazo pertenezca al usuario
        $query = "SELECT * FROM mazo WHERE id = :id AND usuario_id = :usuario_id";
        $stmt = $this->db->prepare($query);
        $stmt->execute(['id' => $mazoId, 'usuario_id' => $usuarioId]);
        $mazo = $stmt->fetch();
        if (!$mazo) {
            $response->getBody()->write(json_encode(['error' => 'El mazo no pertenece al usuario o no existe']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(403);
        }
        // Verificar si el mazo está en una partida
        $query = "SELECT COUNT(*) FROM partida WHERE mazo_id = :mazo_id";
        $stmt = $this->db->prepare($query);
        $stmt->execute(['mazo_id' => $mazoId]);
        $enPartida = $stmt->fetchColumn() > 0;
        if ($enPartida) {
            $response->getBody()->write(json_encode(['error' => 'El mazo ya fue utilizado en una partida y no puede eliminarse']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(409);
        }
        // Eliminar cartas del mazo
        $query = "DELETE FROM mazo_carta WHERE mazo_id = :mazo_id";
        $stmt = $this->db->prepare($query);
        $stmt->execute(['mazo_id' => $mazoId]);

        // Eliminar el mazo
        $query = "DELETE FROM mazo WHERE id = :mazo_id";
        $stmt = $this->db->prepare($query);
        $stmt->execute(['mazo_id' => $mazoId]);
        $response->getBody()->write(json_encode(['mensaje' => 'Mazo eliminado correctamente']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    }   

    public function obtenerMazosDeUsuario(Request $request, Response $response, array $args): Response
    {

    try {
        // verifica el usuario con el middleware
        $usuario = $request->getAttribute('usuario');
        
        // compara el id de usuario
        $usuarioId = (int)$args['id'];
        if ($usuarioId !== (int)$usuario['id']) {
            throw new \RuntimeException('No autorizado para acceder a los mazos de otro usuario', 401);
        }

        // busca todos los mazos del usuario en la base de datos
        $query = $this->db->prepare("SELECT * FROM mazo WHERE usuario_id = ?");
        $query->execute([$usuarioId]);
        $mazos = $query->fetchAll(PDO::FETCH_ASSOC);

        $response->getBody()->write(json_encode($mazos));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);

    } catch (\RuntimeException $e) {
        $response->getBody()->write(json_encode(['error' => $e->getMessage()]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus($e->getCode() ?: 401);
    } catch (\PDOException $e) {
        $response->getBody()->write(json_encode(['error' => 'Error en la base de datos: ' . $e->getMessage()]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    } catch (\Exception $e) {
        $response->getBody()->write(json_encode(['error' => 'Error inesperado: ' . $e->getMessage()]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
    }



    public function actualizarNombre(Request $request, Response $response, array $args): Response {
        $mazoId = $args['id'];
        $data = $request->getParsedBody();
        $nuevoNombre = $data['nombre'] ?? null;


        // Obtener el usuario autenticado desde el middleware
        $usuario = $request->getAttribute('usuario');
        $usuarioId = $usuario['id'] ?? null;


        if (!$nuevoNombre) {
            $response->getBody()->write(json_encode(['error' => 'Nombre requerido']));
            return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
        }

        $stmt = $this->db->prepare("SELECT * FROM mazo WHERE id = ? AND usuario_id = ?");
        $stmt->execute([$mazoId, $usuarioId]);
        $mazo = $stmt->fetch();


        if (!$mazo) {
            $response->getBody()->write(json_encode(['error' => 'Mazo no encontrado o no es tuyo']));
            return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
        }


        $stmt = $this->db->prepare("UPDATE mazo SET nombre = ? WHERE id = ?");
        $stmt->execute([$nuevoNombre, $mazoId]);


        $response->getBody()->write(json_encode(['mensaje' => 'Nombre del mazo actualizado']));
        return $response->withHeader('Content-Type', 'application/json');
    }

}