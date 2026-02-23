<?php
//Conexta la base de datos con MySQL
class Conexion {
    public static function conectar() {
        try {
            $cn = new PDO("mysql:host=localhost;dbname=basedatospokemon", "root", "");
            return $cn;
        } catch (PDOException $e) {
            die("Error de conexión: " . $e->getMessage());
        }
    }
}