<?php
// /views/agregar_item.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();
asegurarTrazabilidadOperativaRuntime($conn);

requirePermission('salon_operativo', $conn);
requirePost();
validarCSRF();

$pid = isset($_POST['pedido_id']) ? (int)$_POST['pedido_id'] : 0;
$prid = isset($_POST['producto_id']) ? (int)$_POST['producto_id'] : 0;
$precio = isset($_POST['precio']) ? (float)$_POST['precio'] : 0;
$notas = isset($_POST['notas']) ? limpiarDato($_POST['notas']) : '';
$cantidad = isset($_POST['cantidad']) ? max(1, (int)$_POST['cantidad']) : 1;
$cat = isset($_GET['cat']) ? '&cat=' . urlencode((string)$_GET['cat']) : '';

if ($pid <= 0 || $prid <= 0 || $precio < 0) {
    header('Location: salon.php');
    exit;
}

try {
    $conn->beginTransaction();

    $stmtPedido = $conn->prepare("SELECT id, estado FROM pedidos WHERE id = ? FOR UPDATE");
    $stmtPedido->execute([$pid]);
    $pedido = $stmtPedido->fetch(PDO::FETCH_ASSOC);
    if (!$pedido || $pedido['estado'] !== 'abierto') {
        throw new RuntimeException('Pedido no disponible.');
    }

    $stmtProd = $conn->prepare("SELECT nombre, precio, stock FROM productos WHERE id = ? AND estado = 'activo' FOR UPDATE");
    $stmtProd->execute([$prid]);
    $producto = $stmtProd->fetch(PDO::FETCH_ASSOC);
    if (!$producto) {
        throw new RuntimeException('Producto no disponible.');
    }

    $stock_actual = (int)$producto['stock'];
    if ($stock_actual < $cantidad) {
        $conn->rollBack();
        header('Location: comanda.php?pedido_id=' . $pid . '&error=stock_insuficiente' . $cat);
        exit;
    }

    // El precio confiable sale de la base, no del navegador.
    $precio_unitario = (float)$producto['precio'];
    $subtotal = $precio_unitario * $cantidad;

    if ($notas === '') {
        $stmtCheck = $conn->prepare("SELECT id, cantidad FROM detalle_pedidos WHERE pedido_id = ? AND producto_id = ? AND estado_cocina = 'pendiente' AND (notas_cocina = '' OR notas_cocina IS NULL) LIMIT 1 FOR UPDATE");
        $stmtCheck->execute([$pid, $prid]);
    } else {
        $stmtCheck = $conn->prepare("SELECT id, cantidad FROM detalle_pedidos WHERE pedido_id = ? AND producto_id = ? AND estado_cocina = 'pendiente' AND notas_cocina = ? LIMIT 1 FOR UPDATE");
        $stmtCheck->execute([$pid, $prid, $notas]);
    }

    $existente = $stmtCheck->fetch(PDO::FETCH_ASSOC);
    $detalle_evento_id = null;
    if ($existente) {
        $stmtUpdItem = $conn->prepare('UPDATE detalle_pedidos SET cantidad = cantidad + ? WHERE id = ?');
        $stmtUpdItem->execute([$cantidad, $existente['id']]);
        $detalle_evento_id = (int)$existente['id'];
    } else {
        $stmt = $conn->prepare("INSERT INTO detalle_pedidos (pedido_id, producto_id, cantidad, precio_unitario, estado_cocina, notas_cocina) VALUES (?, ?, ?, ?, 'pendiente', ?)");
        $stmt->execute([$pid, $prid, $cantidad, $precio_unitario, $notas]);
        $detalle_evento_id = (int)$conn->lastInsertId();
    }

    $upd = $conn->prepare('UPDATE pedidos SET total = total + ? WHERE id = ?');
    $upd->execute([$subtotal, $pid]);

    $updStock = $conn->prepare('UPDATE productos SET stock = stock - ? WHERE id = ?');
    $updStock->execute([$cantidad, $prid]);

    $descripcion = 'Agregó ' . $cantidad . ' x ' . ($producto['nombre'] ?? ('Producto #' . $prid));
    if ($notas !== '') {
        $descripcion .= ' | Nota: ' . $notas;
    }
    registrarEventoPedido($conn, $pid, (int)$_SESSION['usuario_id'], 'AGREGAR_ITEM', $descripcion, $detalle_evento_id);
    registrarEvento($conn, (int)$_SESSION['usuario_id'], 'AGREGAR_ITEM', 'Pedido #' . $pid . ': ' . $descripcion);

    $conn->commit();
    header('Location: comanda.php?pedido_id=' . $pid . $cat);
    exit;
} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('Error crítico en agregar_item: ' . $e->getMessage());
    die('Error: Ocurrió un problema al procesar el pedido. Intente nuevamente.');
}
?>
