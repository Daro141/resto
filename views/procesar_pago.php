<?php
// /views/procesar_pago.php
// --- FIX SEGURIDAD: Inyectamos auth y conectamos a la BD primero ---
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/ArcaFacturacion.php';

$db = new Database();
$conn = $db->getConnection();

// 🛡️ EL GUARDIÁN: Solo Administradores y Cajeros procesan pagos
requirePermission('caja_operativa', $conn);
requirePost();
validarCSRF(); // Frena ataques de peticiones falsificadas
// -------------------------------------------------------------------

require_once '../includes/funciones.php';

// 🛠️ AUTO-PARCHE PORTABLE PARA SOPORTE DE CAJAS INDEPENDIENTES Y FISCAL
// Compatible con MySQL/MariaDB de hosting compartido sin depender de ADD COLUMN IF NOT EXISTS.
asegurarEsquemaFiscalRuntime($conn);
asegurarTrazabilidadOperativaRuntime($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pedido_id = intval($_POST['pedido_id']);
    $metodos_validos = ['efectivo', 'transferencia', 'mercadopago', 'tarjeta'];
    $metodo_pago = in_array($_POST['metodo_pago'] ?? '', $metodos_validos, true) ? $_POST['metodo_pago'] : 'efectivo';
    
    $propina = isset($_POST['propina']) ? max(0, normalizarMonto($_POST['propina'])) : 0;
    $descuento = isset($_POST['descuento']) ? max(0, normalizarMonto($_POST['descuento'])) : 0;
    $propina_para = isset($_POST['propina_para']) && !empty($_POST['propina_para']) ? textoPlano($_POST['propina_para'], 50) : 'comun';

    if ($pedido_id <= 0) {
        http_response_code(400);
        die('Pedido inválido.');
    }

    // Regla operativa profesional: nadie cobra sin turno de caja abierto propio.
    $stmtTurnoActivo = $conn->prepare("SELECT id FROM turnos_caja WHERE usuario_id = ? AND estado = 'abierto' ORDER BY id DESC LIMIT 1");
    $stmtTurnoActivo->execute([(int)$_SESSION['usuario_id']]);
    $turnoActivoId = (int)($stmtTurnoActivo->fetchColumn() ?: 0);
    if ($turnoActivoId <= 0) {
        http_response_code(409);
        die('Debe abrir una caja antes de registrar cobros.');
    }

    try {
        // 1. INICIAMOS LA TRANSACCIÓN (ACID Compliance)
        $conn->beginTransaction();

        // 2. BLOQUEO DE CONCURRENCIA (FOR UPDATE)
        $stmtCheck = $conn->prepare("SELECT estado FROM pedidos WHERE id = ? FOR UPDATE");
        $stmtCheck->execute([$pedido_id]);
        $pedidoActual = $stmtCheck->fetch(PDO::FETCH_ASSOC);

        if (!$pedidoActual || in_array($pedidoActual['estado'], ['cerrado', 'pagado', 'cancelado'])) {
            $conn->rollBack();
            header("Location: caja.php?error=ya_cobrado");
            exit;
        }

        // 3. Calculamos el total exacto excluyendo las mermas/cancelados
        $stmtDetalle = $conn->prepare("SELECT COALESCE(SUM(cantidad * precio_unitario), 0) FROM detalle_pedidos WHERE pedido_id = ? AND estado_cocina != 'cancelado'");
        $stmtDetalle->execute([$pedido_id]);
        $consumo_base = (float)$stmtDetalle->fetchColumn();

        if ($descuento > $consumo_base) {
            $descuento = $consumo_base;
        }

        $consumo_neto = $consumo_base - $descuento;
        $total_final = $consumo_neto + $propina;
        $cajero_id = $_SESSION['usuario_id']; // Cajera/cajero que cerró el cobro

        // 4. Fiscal ARCA: se factura el consumo neto. La propina no se incluye en el comprobante fiscal.
        $fiscal = new ArcaFacturacion($conn);
        $fiscalResultado = ['emitida' => false, 'estado' => 'desactivado'];
        try {
            if ($fiscal->isEnabled()) {
                $fiscalResultado = $fiscal->autorizarPedido($pedido_id, $consumo_neto, $metodo_pago, $descuento);
            }
        } catch (ArcaFiscalException $fe) {
            error_log('ARCA fiscal pedido #' . $pedido_id . ': ' . $fe->getMessage());
            if ($fiscal->getFailMode() === 'bloquear') {
                $conn->rollBack();
                die('No se pudo emitir comprobante fiscal ARCA. Cobro bloqueado: ' . htmlspecialchars($fe->getMessage(), ENT_QUOTES, 'UTF-8'));
            }
            $fiscalResultado = ['emitida' => false, 'estado' => 'error', 'mensaje' => $fe->getMessage()];
        }

        // 5. Actualizamos el Pedido asignándolo a la cajera activa y guardando datos fiscales si existen
        $stmt = $conn->prepare("UPDATE pedidos SET
            estado = 'cerrado', metodo_pago = ?, total = ?, propina = ?, propina_para = ?, cajero_id = ?, fecha_cierre = NOW(),
            factura_arca_id = ?, fiscal_estado = ?, fiscal_error = ?, cae = ?, vto_cae = ?, nro_factura = ?, tipo_factura = ?,
            fiscal_cbte_tipo = ?, fiscal_pto_venta = ?, fiscal_imp_neto = ?, fiscal_imp_iva = ?, fiscal_imp_total = ?, fiscal_qr_url = ?
            WHERE id = ?");
        $tipoFacturaLetra = '';
        if (!empty($fiscalResultado['cbte_tipo'])) {
            $tipoFacturaLetra = ((int)$fiscalResultado['cbte_tipo'] === 1) ? 'A' : (((int)$fiscalResultado['cbte_tipo'] === 11) ? 'C' : 'B');
        }
        $stmt->execute([
            $metodo_pago,
            $total_final,
            $propina,
            $propina_para,
            $cajero_id,
            $fiscalResultado['factura_id'] ?? null,
            $fiscalResultado['estado'] ?? ($fiscal->isEnabled() ? 'pendiente' : 'desactivado'),
            $fiscalResultado['mensaje'] ?? null,
            $fiscalResultado['cae'] ?? null,
            $fiscalResultado['vto_cae'] ?? null,
            $fiscalResultado['cbte_nro'] ?? null,
            $tipoFacturaLetra,
            $fiscalResultado['cbte_tipo'] ?? null,
            $fiscalResultado['pto_vta'] ?? null,
            $fiscalResultado['imp_neto'] ?? null,
            $fiscalResultado['imp_iva'] ?? null,
            $fiscalResultado['imp_total'] ?? null,
            $fiscalResultado['qr_url'] ?? null,
            $pedido_id
        ]);

        $stmtMesa = $conn->prepare("UPDATE mesas SET estado = 'libre' WHERE id = (SELECT mesa_id FROM pedidos WHERE id = ?)");
        $stmtMesa->execute([$pedido_id]);
        // 📦 Stock: NO se descuenta acá para evitar doble descuento.
        // El stock se descuenta al agregar ítems a la comanda y se devuelve al cancelar/quitar.

        // 🛡️ REGISTRO EN EL LEDGER FINANCIERO INMUTABLE
        $stmtLedger = $conn->prepare("INSERT INTO movimientos_financieros (usuario_id, tipo_movimiento, metodo_pago, monto, referencia_id, referencia_tipo, descripcion) VALUES (?, ?, ?, ?, ?, ?, ?)");
        
        if ($consumo_neto > 0) {
            $descripcionVenta = "Venta Ticket #$pedido_id";
            if ($descuento > 0) {
                $descripcionVenta .= " con descuento $" . number_format($descuento, 0, ',', '.');
            }
            $stmtLedger->execute([$_SESSION['usuario_id'], 'ingreso', $metodo_pago, $consumo_neto, $pedido_id, 'pedido', $descripcionVenta]);
        }
        
        if ($propina > 0) {
            $stmtLedger->execute([$_SESSION['usuario_id'], 'propina', $metodo_pago, $propina, $pedido_id, 'pedido', "Propina Ticket #$pedido_id (Para: $propina_para)"]);
        }

        // 7. Registro de Auditoría Visual (Caja Negra)
        if(function_exists('registrarEvento')) {
            registrarEvento($conn, $_SESSION['usuario_id'], 'COBRO_MESA', "Cobró ticket #$pedido_id ($metodo_pago). Total: $" . number_format($total_final, 0, ',', '.') . " (Desc: $" . number_format($descuento, 0, ',', '.') . ", Prop: $" . number_format($propina, 0, ',', '.') . ")");
        }
        registrarEventoPedido($conn, $pedido_id, (int)$_SESSION['usuario_id'], 'COBRO_PEDIDO', 'Registró el cobro por ' . $metodo_pago . '. Total final: $' . number_format($total_final, 0, ',', '.') . '.');

        // SI TODO ESTÁ PERFECTO, GUARDAMOS DEFINITIVAMENTE
        $conn->commit();

        header("Location: caja.php?cobro=exitoso");
        exit;

    } catch (Exception $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log("Error crítico en procesar_pago: " . $e->getMessage());
        die("Ocurrió un error interno al procesar el cobro. La caja no fue afectada. Por favor, intente nuevamente.");
    }
} else {
    header("Location: salon.php");
    exit;
}
?>