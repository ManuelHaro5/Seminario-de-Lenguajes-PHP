<?php
class Partidas
{
    private $db;

    
    public function __construct(PDO $db)
    {
        $this->db = $db;
    }


    public function crearPartida($usuarioId, $mazoId)
    {
        try {
            // Recibe un Id de usuario, un Id de mazo, y pone el estado "en curso"
            $stmt = $this->db->prepare("INSERT INTO partida (usuario_id, el_usuario, mazo_id, fecha, estado) VALUES (?, NULL, ?, NOW(), 'en_curso')");
            $stmt->execute([$usuarioId, $mazoId]);
   
            // Id de la partida creada
            $partidaId = $this->db->lastInsertId();
   
            // Pone las cartas de mazo_carta que coincidan con el id del mazo a "en mano"
            $stmtUpdate = $this->db->prepare("UPDATE mazo_carta SET estado = 'en_mano' WHERE mazo_id = ?");
            $stmtUpdate->execute([$mazoId]);

            //pone las cartas del servidor a en mano
            $stmtUpdate = $this->db->prepare("UPDATE mazo_carta SET estado = 'en_mano' WHERE mazo_id = ?");
            $stmtUpdate->execute([1]);
   
            // Selecciona de la tabla de cartas aquellas que coincidan con los id de las cartas del mazo (join entre las dos tablas)
            $stmtCartas = $this->db->prepare("SELECT 
                c.id, 
                c.nombre, 
                c.ataque, 
                c.ataque_nombre, 
                a.nombre AS atributo
                FROM 
                carta c
                JOIN 
                mazo_carta mc ON c.id = mc.carta_id
                JOIN 
                atributo a ON c.atributo_id = a.id
                WHERE 
                mc.mazo_id = ?
            ");
            $stmtCartas->execute([$mazoId]);

            $cartas = $stmtCartas->fetchAll(PDO::FETCH_ASSOC);
        
            //Devuelve id de partida y array con la información de las cartas
            return ['partida_id' => $partidaId, 'cartas' => $cartas];
        } catch (PDOException $e) {
            throw new \Exception("Error al crear la partida: " . $e->getMessage());
        }
    }


    // Verifica si el id del mazo coincide con el usuario
    public function verificarMazo($usuarioId, $mazoId)
    {
        $stmt = $this->db->prepare("SELECT 1 FROM mazo WHERE id = ? AND usuario_id = ?");
        $stmt->execute([$mazoId, $usuarioId]);
        return $stmt->fetch() !== false;
    }
}