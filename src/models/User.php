<?php
class User {

    public static function register($db, $nombre, $usuario, $password) {
        if (strlen($nombre) < 2 || strlen($nombre) > 20) {
            throw new Exception("El nombre debe tener entre 2 y 20 caracteres.");
        }

        $erroresUsuario = [];

        if (strlen($usuario) < 6  || strlen($usuario) > 20) {
            $erroresUsuario[] = "El usuario debe tener entre 6 y 20 caracteres.";
        }

        if (!preg_match('/^[a-zA-Z0-9]+$/', $usuario)) {
            $erroresUsuario[] = "El usuario solo puede contener letras y numeros.";
        }

        if (!empty($erroresUsuario)) {
            throw new Exception(implode(" ", $erroresUsuario));
        }
        
        $stmt = $db->prepare("SELECT id FROM usuario WHERE usuario = ?");
        $stmt->execute([$usuario]);
        if ($stmt->fetch()) {
            throw new Exception("Usuario existente.");
        }

    $errores = [];

    if (strlen($password) < 8) {
        $errores[] = "La contraseña debe tener al menos 8 caracteres.";
    }
    if (!preg_match('/[a-z]/', $password)) {
        $errores[] = "La contraseña debe contener al menos una letra minúscula.";
    }
    if (!preg_match('/[A-Z]/', $password)) {
        $errores[] = "La contraseña debe contener al menos una letra mayúscula.";
    }
    if (!preg_match('/\d/', $password)) {
        $errores[] = "La contraseña debe contener al menos un número.";
    }
    if (!preg_match('/[\W_]/', $password)) {
        $errores[] = "La contraseña debe contener al menos un carácter especial.";
    }

    if (!empty($errores)) {
        throw new Exception(implode(" ", $errores));
    }


        $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $db->prepare("INSERT INTO usuario (nombre, usuario, password) VALUES (?, ?, ?)");
        $stmt->execute([$nombre, $usuario, $hashedPassword]);
        return $db->lastInsertId();
    }

    public static function verificarCredenciales($db, $usuario, $password) {
        $stmt = $db->prepare("SELECT * FROM usuario WHERE usuario = ?");
        $stmt->execute([$usuario]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$user || !password_verify($password, $user['password'])) {
            throw new Exception("Credenciales inválidas.");
        }
        return $user;
    }

    public static function getAll($db) {
        $stmt = $db->query("SELECT * FROM usuario");
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
}
