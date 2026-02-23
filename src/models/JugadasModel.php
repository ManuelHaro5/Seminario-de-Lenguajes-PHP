<?php
namespace App\Models;
use PDO;
use Exception;


class JugadasModel {

    private $db;

    public function __construct(PDO $db) {
        $this->db = $db;
    }

    public function cartaValida($partidaId, $cartaId)
    {
        // Verificar si la carta está en el mazo del jugador
        $stmt = $this->db->prepare("
            SELECT 1 FROM mazo_carta
            WHERE mazo_id = (SELECT mazo_id FROM partida WHERE  id = :partida_id)
            AND carta_id = :carta_id
            AND estado = 'en_mano'
        ");
        $stmt->execute([':partida_id' => $partidaId, ':carta_id' => $cartaId]);
        if ($stmt->rowCount() === 0) {
            return false;  // Carta no está en   el mazo
        }
        // Verificar si la carta ya fue jugada en la partida
        $stmt = $this->db->prepare("
            SELECT 1 FROM jugada
            WHERE partida_id = :partida_id
            AND (carta_id_a = :carta_id)
        ");
        $stmt->execute([':partida_id' => $partidaId, ':carta_id' => $cartaId]);
        if ($stmt->rowCount() > 0) {
            return false;  // Carta ya fue jugada
        }

        return true;
    }

    public function partidaValida(int $partidaId): bool
    {
        $stmt = $this->db->prepare("
            SELECT COUNT(*) FROM partida 
            WHERE id = ? AND estado = 'en_curso'
        ");
        $stmt->execute([$partidaId]);
        return $stmt->fetchColumn() > 0;
    }
    
    public function actualizarEstadoCarta($cartaId, $partidaId)
    {
    $stmt = $this->db->prepare("
        UPDATE mazo_carta
        SET estado = 'descartado'
        WHERE carta_id = :carta_id
        AND mazo_id = (
            SELECT mazo_id FROM partida WHERE id = :partida_id
        )
    ");
    $stmt->execute([
        ':carta_id' => $cartaId,
        ':partida_id' => $partidaId
    ]);
    }

    // Función para guardar el resultado de la jugada en la tabla "jugada"
     public function guardarResultadoJugada($partidaId, $cartaIdUsuario, $cartaIdServidor, $resultado)
    {
        // Determinar el estado final de la jugada para el usuario
        $estadoUsuario = '';
        if ($resultado == 'usuario') {
            $estadoUsuario = 'gano';
        } elseif ($resultado == 'servidor') {
            $estadoUsuario = 'perdio';
        } else {
            $estadoUsuario = 'empato';
        }
         
        $stmt = $this->db->prepare("
            INSERT INTO jugada (partida_id, carta_id_a, carta_id_b, el_usuario)
            VALUES (:partida_id, :carta_id_usuario, :carta_id_servidor, :estado_usuario)
        ");
        $stmt->execute([
            ':partida_id' => $partidaId,
            ':carta_id_usuario' => $cartaIdUsuario,
            ':carta_id_servidor' => $cartaIdServidor,
            ':estado_usuario' => $estadoUsuario
        ]);
    }        

    public function analizarGanador($cartaIdUsuario, $cartaIdServidor, $partidaId, &$puntosServidor, &$puntosUsuario)
    {
        // Obtener los atributos de ambas cartas
        $stmt = $this->db->prepare("SELECT atributo_id, ataque FROM carta WHERE id = :carta_id");

        // Obtener carta del usuario
        $stmt->execute([':carta_id' => $cartaIdUsuario]);
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

        // Obtener carta del servidor
        $stmt->execute([':carta_id' => $cartaIdServidor]);
        $servidor = $stmt->fetch(PDO::FETCH_ASSOC);

        // Verificamos la ventaja del atributo del usuario sobre el servidor
        $stmt = $this->db->prepare("
            SELECT 1 FROM gana_a
            WHERE atributo_id = :atributo_usuario
            AND atributo_id2 = :atributo_servidor
        ");
        
        $stmt->execute([
            ':atributo_usuario' => $usuario['atributo_id'],
            ':atributo_servidor' => $servidor['atributo_id']
        ]);
        $ventajaUsuario = $stmt->rowCount() > 0;

        // Verificamos la ventaja del atributo del servidor sobre el usuario
        $stmt->execute([
            ':atributo_usuario' => $servidor['atributo_id'],
            ':atributo_servidor' => $usuario['atributo_id']
        ]);
        $ventajaServidor = $stmt->rowCount() > 0;

        // Aplicar bonus si hay ventaja de atributo (agrega un 30% extra al ataque)
        if ($ventajaUsuario) {
            $usuario['ataque'] *= 1.30;
        }
        if ($ventajaServidor) {
            $servidor['ataque'] *= 1.30; 
        }

        // Asignar los puntos a las variables pasadas por referencia
        $puntosServidor = $servidor['ataque'];
        $puntosUsuario = $usuario['ataque'];

        // Comparar los ataques
        $ganador = '';
        if ($usuario['ataque'] > $servidor['ataque']) {
            $ganador = 'usuario'; 
        } elseif ($servidor['ataque'] > $usuario['ataque']) {
            $ganador = 'servidor'; 
        } else {
            $ganador = 'empate'; 
        }

        
        $this->actualizarEstadoCarta($cartaIdUsuario,$partidaId);

        $this->guardarResultadoJugada($partidaId, $cartaIdUsuario, $cartaIdServidor, $ganador);

        $ganadorPartida = $this->cerrarPartidaSiEsQuintaJugada($partidaId);

        return [
            'ganador_jugada' => $ganador,
            'ganador_partida' => $ganadorPartida 
        ];

        return $ganador;
    }

    private function cerrarPartidaSiEsQuintaJugada($partidaId)
    {
        // Verificar cuántas jugadas se han hecho en la partida
         $stmt = $this->db->prepare("SELECT COUNT(*) as total_jugadas FROM jugada WHERE partida_id = :partida_id");
        $stmt->execute([':partida_id' => $partidaId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result['total_jugadas'] >= 5) {
            // Obtener los conteos de resultados
            $stmt = $this->db->prepare("
                SELECT el_usuario, COUNT(*) as total
                FROM jugada
                WHERE partida_id = :partida_id
                GROUP BY el_usuario
            ");
            $stmt->execute([':partida_id' => $partidaId]);
            $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $conteo = ['gano' => 0, 'perdio' => 0, 'empato' => 0];
            foreach ($resultados as $row) {
                $conteo[$row['el_usuario']] = $row['total'];
            }

        // Determinar el ganador global
            $ganador = 'empate';
            $el_usuario = 'empato';
            if ($conteo['gano'] > $conteo['perdio']) {
                $el_usuario = 'gano';
                $ganador = 'usuario';
            } elseif ($conteo['perdio'] > $conteo['gano']) {
                $el_usuario = 'perdio';
                $ganador = 'servidor';
            }


            // Actualizar el estado de la partida
            $stmt = $this->db->prepare("UPDATE partida SET estado = 'finalizada', el_usuario = :el_usuario  WHERE id = :partida_id");
            $stmt->execute([
                ':el_usuario' => $el_usuario,
                ':partida_id' => $partidaId
            ]);


            return $ganador;
        }   

    return null;
    }

    public function resetearMazoUsuario($partidaId): void {
        // Obtener el mazo_id del usuario para esa partida
        $stmt = $this->db->prepare("SELECT mazo_id FROM partida WHERE id = :partida_id");
        $stmt->execute([':partida_id' => $partidaId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);


        if ($result && isset($result['mazo_id'])) {
            $mazoIdUsuario = $result['mazo_id'];


            $stmt = $this->db->prepare("
                UPDATE mazo_carta
                SET estado = 'en_mazo'
                WHERE mazo_id = :mazo_id
            ");
            $stmt->execute([':mazo_id' => $mazoIdUsuario]);
        }
    }

    public function resetearMazoServidor(): void {
        $db = $GLOBALS['db'];
        $mazo_id = 1;

        $stmt = $db->prepare("
            UPDATE mazo_carta
            SET estado = 'en_mazo'
            WHERE mazo_id = :mazo_id
        ");
        $stmt->execute([':mazo_id' => $mazo_id]);
    }

     public function jugadaServidor(): int {
        $db=$GLOBALS['db'];
        $mazo_id = 1; // El mazo del servidor es fijo
        
        // Buscar una carta disponible
         $stmt = $db->prepare("
            SELECT carta_id
            FROM mazo_carta
            WHERE mazo_id = :mazo_id AND estado != 'descartado'
            ORDER BY RAND()        
            LIMIT 1
        ");
        $stmt->execute([':mazo_id' => $mazo_id]);
        $carta = $stmt->fetch(PDO::FETCH_ASSOC);    
        if (!$carta) {
            $this->resetearMazoServidor();
            throw new \Exception("No hay mas cartas disponibles en el mazo del servidor.");
        }
        // Si hay carta, jugarla
        $carta_id = $carta['carta_id'];

        
        $update = $db->prepare("
            UPDATE mazo_carta
            SET estado = 'descartado'
            WHERE mazo_id = :mazo_id AND carta_id = :carta_id
        ");
        $update->execute([':mazo_id' => $mazo_id, ':carta_id' => $carta_id]);

        return $carta_id;
    }
}