<?php
// /models/MesaController.php
require_once __DIR__ . '/../config/database.php';

class MesaController {
    private $db;

    public function __construct() {
        $database = new Database();
        $this->db = $database->getConnection();
    }

    public function abrirOIngresarMesa($mesa_id, $usuario_id) {
        try {
            $this->db->beginTransaction();

            // 🔴 FIX: BLOQUEO DE MESA PARA EVITAR APERTURA DOBLE EN EL MISMO MILISEGUNDO
            $stmtMesaLock = $this->db->prepare("SELECT estado FROM mesas WHERE id = ? FOR UPDATE");
            $stmtMesaLock->execute([$mesa_id]);
            $mesa = $stmtMesaLock->fetch(PDO::FETCH_ASSOC);

            if (!$mesa) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'La mesa seleccionada no existe.'];
            }

            // Validar si la mesa ya tiene un pedido en curso
            $stmt = $this->db->prepare("SELECT id FROM pedidos WHERE mesa_id = ? AND estado = 'abierto' LIMIT 1 FOR UPDATE");
            $stmt->execute([$mesa_id]);
            $pedido = $stmt->fetch(PDO::FETCH_ASSOC);

            // Si ya existe el pedido, no insertamos, solo devolvemos el ID para que el mozo ingrese
            if ($pedido) {
                $this->db->commit();
                return ['success' => true, 'pedido_id' => $pedido['id']];
            }

            // Si llegamos acá, la mesa no tiene pedidos. Validamos que su estado sea libre.
            if ($mesa['estado'] !== 'libre') {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'La mesa no está disponible.'];
            }

            // Insertar y crear la nueva comanda con su respectivo mozo
            $stmtInsert = $this->db->prepare("INSERT INTO pedidos (mesa_id, mozo_id, estado, total, fecha_apertura) VALUES (?, ?, 'abierto', 0, NOW())");
            $stmtInsert->execute([$mesa_id, $usuario_id]);
            $nuevo_id = $this->db->lastInsertId();

            // Actualizamos la mesa a ocupada
            $stmtMesa = $this->db->prepare("UPDATE mesas SET estado = 'ocupada' WHERE id = ?");
            $stmtMesa->execute([$mesa_id]);

            $this->db->commit();
            return ['success' => true, 'pedido_id' => $nuevo_id];

        } catch (Exception $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
?>