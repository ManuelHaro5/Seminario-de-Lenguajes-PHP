<?php
namespace App\Controllers;
require_once __DIR__ . '/../models/User.php';
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PDO;

class UserController {

    private $db;

    public function __construct($db) {
        $this->db = $db;
    }

    private function respondWithJson(Response $response, array $data, int $status = 200): Response {
        $response->getBody()->write(json_encode($data));
        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }

    // Registro de usuario
    public function register(Request $request, Response $response): Response {
        $data = json_decode($request->getBody()->getContents(), true);

        if (empty($data['nombre']) || empty($data['usuario']) || empty($data['password'])) {
            return $this->respondWithJson($response, ['error' => 'Se necesitan nombre, usuario y password'], 400);
        }

        try {
            \User::register($this->db, $data['nombre'], $data['usuario'], $data['password']);
            return $this->respondWithJson($response, ['mensaje' => 'Usuario creado'], 201);
        } catch (\Exception $e) {
            $status = ($e->getMessage() === "Usuario existente.") ? 409 : 400;
            return $this->respondWithJson($response, ['error' => $e->getMessage()], $status);
        }
    }

    // Login de usuario
    public function login(Request $request, Response $response): Response {
        $data = json_decode($request->getBody()->getContents(), true);

        if (empty($data['usuario']) || empty($data['password'])) {
            return $this->respondWithJson($response, ['error' => 'Se necesitan usuario y password'], 400);
        }

        try {
            $usuario = \User::verificarCredenciales($this->db, $data['usuario'], $data['password']);
            $token = bin2hex(random_bytes(16));
            $vencimiento = date('Y-m-d H:i:s', strtotime('+1 hour'));

            $stmt = $this->db->prepare("UPDATE usuario SET token = ?, vencimiento_token = ? WHERE id = ?");
            $stmt->execute([$token, $vencimiento, $usuario['id']]);

            return $this->respondWithJson($response, [
                'token' => $token
            ]);
        } catch (\Exception $e) {
            return $this->respondWithJson($response, ['error' => $e->getMessage()], 401);
        }
    }



    public function obtenerUsuario(Request $request, Response $response, array $args)
{
    // Obtenemos el usuario autenticado desde el middleware
    $usuarioAutenticado = $request->getAttribute('usuario');

    // ID del usuario autenticado
    $usuarioIdMid =  $usuarioAutenticado['id'];

    $usuarioParam = (int) $args['idusuario'];

    $stmt = $this->db->prepare("SELECT id, usuario, nombre FROM usuario WHERE id = ?");
    $stmt->execute([$usuarioParam]);
    $usuario = $stmt->fetch(\PDO::FETCH_ASSOC);

    if (!$usuario) {
        $response->getBody()->write(json_encode(['error' => 'Usuario no encontrado']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
    }

    // Si el usuario autenticado no coincide con el que intenta consultar
    if ($usuarioIdMid !== $usuarioParam) {
        $response->getBody()->write(json_encode(['error' => 'No autorizado']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(403);
    }


    $response->getBody()->write(json_encode($usuario));
    return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
}





public function modificarUsuario(Request $request, Response $response, array $args) {
    $usuarioAutenticado = $request->getAttribute('usuario');
    $usuarioIdMid = $usuarioAutenticado['id'];
    $usuarioParam = (int) $args['idusuario'];

    if ($usuarioIdMid !== $usuarioParam) {
        return $this->respondWithJson($response, ['error' => 'No autorizado'], 403);
    }

    $data = json_decode($request->getBody()->getContents(), true);
    $nuevoUsuario = $data['usuario  '] ?? null;
    $nuevaPassword = $data['password'] ?? null;

    // Validar que haya datos para actualizar
    if (!$nuevoUsuario && !$nuevaPassword) {
        return $this->respondWithJson($response, ['error' => 'No se proporcionaron datos para actualizar'], 400);
    }

    $errores = [];
    $updates = [];
    $params = [];

    // Validación de nombre de usuario
    if ($nuevoUsuario) {
        if (strlen($nuevoUsuario) < 6 || strlen($nuevoUsuario) > 20) {
            $errores[] = 'El nombre de usuario debe tener entre 6 y 20 caracteres';
        }
        
            $updates[] = 'nombre = ?';
            $params[] = $nuevoUsuario;
        
    }

    // Validación de contraseña 
    if ($nuevaPassword) {
        if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).{8,}$/', $nuevaPassword)) {
            $errores[] = 'La contraseña debe tener al menos 8 caracteres, una mayúscula, una minúscula, un número y un símbolo';
        }
           $updates[] = 'password = ?';
           $params[] = password_hash($nuevaPassword, PASSWORD_BCRYPT);
        
    }

    // Si hubo errores de validación, responderlos
    if (!empty($errores)) {
        return $this->respondWithJson($response, ['errores' => $errores], 400);
    }

    $params[] = $usuarioIdMid;
    $sql = "UPDATE usuario SET " . implode(', ', $updates) . " WHERE id = ?";

    try {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $this->respondWithJson($response, ['mensaje' => 'Datos actualizados correctamente']);
    } catch (\Exception $e) {
        return $this->respondWithJson($response, ['error' => 'Error al actualizar los datos: ' . $e->getMessage()], 500);
    }
}

    
    
    
    public function obtenerEstadisticas(Request $request, Response $response): Response {
        try{
            $stmt = $this->db->prepare("SELECT u.usuario AS id_usuario,
       SUM(CASE WHEN p.el_usuario = 'gano' THEN 1 ELSE 0 END) AS ganadas,
       SUM(CASE WHEN p.el_usuario = 'perdio' THEN 1 ELSE 0 END) AS perdidas,
       SUM(CASE WHEN p.el_usuario = 'empato' THEN 1 ELSE 0 END) AS empatadas
            FROM partida p
            JOIN usuario u ON p.usuario_id = u.id
            GROUP BY u.usuario
        ");

            $stmt->execute();
            $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return $this->respondWithJson($response, ['estadisticas' => $resultados]);
        } catch (\Exception $e) {
            return $this->respondWithJson($response, ['error' => 'Error obteniendo las estadísticas: ' . $e->getMessage()], 500);
        }
    }


public function obtenerIdUsuario(Request $request, Response $response, array $args): Response {
    $nombreUsuario = $args['nombreusuario'];

    try {
        $stmt = $this->db->prepare("SELECT id, nombre FROM usuario WHERE usuario = ?");
        $stmt->execute([$nombreUsuario]);
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$usuario) {
            return $this->respondWithJson($response, ['error' => 'Usuario no encontrado'], 404);
        }

        return $this->respondWithJson($response, ['id' => $usuario['id']]);
    } catch (\Exception $e) {
        return $this->respondWithJson($response, ['error' => 'Error obteniendo el ID del usuario: ' . $e->getMessage()], 500);
    }
}

}
