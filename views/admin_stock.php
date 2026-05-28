<?php
// /views/admin_stock.php
require_once '../includes/auth.php';
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();

// 🛡️ GUARDIÁN: Solo Admin o Cajero/Encargado gestionan stock
requirePermission('caja_operativa', $conn);
require_once '../includes/funciones.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'])) {
    validarCSRF();

    if ($_POST['accion'] == 'cargar_stock') {
        $prod_id = intval($_POST['producto_id']);
        $cantidad = intval($_POST['cantidad']);

        try {
            $conn->beginTransaction();

            $stmtProd = $conn->prepare("SELECT nombre FROM productos WHERE id = ? FOR UPDATE");
            $stmtProd->execute([$prod_id]);
            $pNombre = $stmtProd->fetchColumn();

            if (!$pNombre || $cantidad < 1) {
                throw new Exception("Datos inválidos para cargar stock.");
            }

            $stmt = $conn->prepare("UPDATE productos SET stock = stock + ? WHERE id = ?");
            $stmt->execute([$cantidad, $prod_id]);

            if(function_exists('registrarEvento')) registrarEvento($conn, $_SESSION['usuario_id'], 'CARGA_STOCK', "Sumó $cantidad unidades a: $pNombre");

            $conn->commit();
            header("Location: admin_stock.php?msg=ok");
            exit;
        } catch (Exception $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            die("Error de base de datos.");
        }
    }

    if ($_POST['accion'] == 'ajustar_stock') {
        $prod_id = intval($_POST['producto_id']);
        $stock_nuevo = intval($_POST['stock_nuevo']);

        try {
            $conn->beginTransaction();

            $stmtProd = $conn->prepare("SELECT nombre, stock FROM productos WHERE id = ? FOR UPDATE");
            $stmtProd->execute([$prod_id]);
            $productoActual = $stmtProd->fetch(PDO::FETCH_ASSOC);

            if (!$productoActual || $stock_nuevo < 0) {
                throw new Exception("Datos inválidos para ajustar stock.");
            }

            $stock_anterior = (int)$productoActual['stock'];
            $pNombre = $productoActual['nombre'];

            $stmt = $conn->prepare("UPDATE productos SET stock = ? WHERE id = ?");
            $stmt->execute([$stock_nuevo, $prod_id]);

            if(function_exists('registrarEvento')) registrarEvento($conn, $_SESSION['usuario_id'], 'AJUSTE_STOCK', "Ajustó stock de $pNombre: de $stock_anterior a $stock_nuevo unidades");

            $conn->commit();
            header("Location: admin_stock.php?msg=ajuste");
            exit;
        } catch (Exception $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            die("Error de base de datos.");
        }
    }
}

// OBTENER TODOS LOS PRODUCTOS ACTIVOS
$productos = $conn->query("SELECT * FROM productos WHERE estado = 'activo' ORDER BY categoria ASC, nombre ASC")->fetchAll(PDO::FETCH_ASSOC);

// AGRUPAR PRODUCTOS POR CATEGORÍA
$productos_por_categoria = [];
foreach($productos as $p) {
    $cat = empty($p['categoria']) ? 'Sin Categoría' : $p['categoria'];
    $productos_por_categoria[$cat][] = $p;
}

// MÉTRICAS DEL DASHBOARD
$total_productos = count($productos);
$stock_critico = 0;
$valor_inventario = 0;

foreach($productos as $p) {
    if($p['stock'] <= 5) $stock_critico++;
    $precio = isset($p['precio']) ? (float)$p['precio'] : 0;
    $valor_inventario += ($p['stock'] * $precio);
}

require_once '../includes/header.php';
?>

<style>
    /* --- FONDO NEGRO PURO Y TEXTO NÍTIDO --- */
    body, html, main, .bg-light, .bg-white {
        background-color: #000000 !important; 
        color: #ffffff !important;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
    }

    .panel-oscuro {
        background-color: #111111; 
        border-radius: 10px;
        border: 1px solid #2a2a2a;
        padding: 20px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.5);
    }

    /* Widgets de Métricas */
    .widget-dash {
        padding: 20px;
        border-radius: 10px;
        border: 2px solid transparent;
        text-align: center;
        background-color: #0a0a0a;
        height: 100%;
        display: flex;
        flex-direction: column;
        justify-content: center;
    }

    /* Buscador Inteligente (Escáner) */
    .scanner-input {
        background-color: #000000 !important;
        color: #00ffff !important;
        border: 3px solid #0d6efd !important;
        font-size: 1.8rem;
        font-weight: 900;
        padding: 20px;
        text-align: left;
        border-radius: 10px;
        letter-spacing: 2px;
        transition: all 0.3s ease;
    }
    .scanner-input:focus { box-shadow: 0 0 25px rgba(13, 110, 253, 0.5); outline: none; }
    .scanner-input::placeholder { color: #333333; font-weight: bold; }

    /* Botones de Acceso Rápido */
    .btn-atajo {
        font-weight: 900;
        font-size: 1.1rem;
        border-radius: 8px;
        text-transform: uppercase;
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 2px solid transparent;
    }
    .btn-atajo:hover { opacity: 0.8; }

    /* --- CAJAS DE CATEGORÍAS TÁCTILES (MODIFICADO PARA MÚLTIPLES FILAS) --- */
    .caja-filtro {
        background-color: #1a1a1a;
        border: 2px solid #333;
        color: #888;
        font-weight: 900;
        text-transform: uppercase;
        padding: 15px 25px;
        border-radius: 10px;
        min-width: 140px;
        transition: all 0.2s ease;
        text-align: center;
        /* Hacemos que los botones puedan crecer un poquito si sobra espacio, pero sin deformarse */
        flex-grow: 1;
        max-width: 250px; 
    }
    .caja-filtro:hover {
        border-color: #00ffff;
        color: #fff;
    }
    .caja-filtro.active {
        background-color: #002222;
        border-color: #00ffff;
        color: #00ffff;
        box-shadow: 0 0 15px rgba(0, 255, 255, 0.3);
    }

    /* Tabla Táctica */
    .table-dark-custom { width: 100%; color: #ffffff; border-collapse: collapse; }
    .table-dark-custom thead th { 
        background-color: #1a1a1a !important; 
        color: #00ffff !important; 
        border-bottom: 2px solid #333333 !important; 
        font-size: 0.95rem; 
        font-weight: 900; 
        text-transform: uppercase; 
        padding: 15px 10px; 
        position: sticky; 
        top: 0; 
        z-index: 10; 
    }
    .table-dark-custom tbody tr.fila-producto:nth-of-type(odd) td { background-color: #0a0a0a !important; }
    .table-dark-custom tbody tr.fila-producto:nth-of-type(even) td { background-color: #111111 !important; }
    .table-dark-custom tbody td { border-bottom: 1px solid #222222 !important; vertical-align: middle; padding: 15px 10px; }
    
    .fila-producto:hover td { background-color: #1a1a1a !important; }
    .fila-restaurada td { outline: 2px solid #00ffff; outline-offset: -2px; }

    /* Cabecera de Categoría dentro de la tabla */
    .fila-categoria-header td {
        background-color: #000000 !important;
        color: #ffcc00 !important;
        font-size: 1.2rem;
        font-weight: 900;
        text-transform: uppercase;
        border-bottom: 2px solid #ffcc00 !important;
        padding: 15px 20px !important;
        letter-spacing: 2px;
    }

    /* Estados de Stock */
    .badge-critico { background-color: #ff3333; color: #fff; font-weight: 900; font-size: 0.9rem; padding: 6px 12px; border-radius: 4px; box-shadow: 0 0 10px rgba(255,51,51,0.4); }
    .badge-ok { background-color: #00cc66; color: #000; font-weight: 900; font-size: 0.9rem; padding: 6px 12px; border-radius: 4px; }
    .stock-numero { font-size: 1.5rem; font-weight: 900; }

    /* Colores Flúor */
    .text-danger-fluor { color: #ff3333 !important; text-shadow: 0 0 10px rgba(255, 51, 51, 0.3); }
    .text-success-fluor { color: #00ff66 !important; text-shadow: 0 0 10px rgba(0, 255, 102, 0.3); }

    /* Modales Oscuros */
    .modal-content.dark { background-color: #111111 !important; color: #ffffff !important; border: 2px solid #555555 !important; }
    .modal-content.dark .modal-header { border-bottom: 2px solid #333333 !important; background-color: #1a1a1a !important; }
    .modal-content.dark .modal-footer { border-top: 2px solid #333333 !important; background-color: #1a1a1a !important; }
    .modal-content.dark .form-control { background-color: #000000 !important; color: #ffcc00 !important; border: 2px solid #444 !important; font-size: 2rem; font-weight: 900; text-align: center; padding: 15px; }
    .modal-content.dark .form-control:focus { border-color: #ffcc00 !important; box-shadow: none; }
</style>

<div class="container-fluid px-4 mt-4 mb-5">
    
    <div class="d-flex justify-content-between align-items-center mb-4 panel-oscuro py-3 px-4 border-secondary">
        <h2 class="fw-bold m-0 text-white"><i class="fas fa-boxes text-info me-3"></i> CONTROL DE INVENTARIO Y STOCK</h2>
        <a href="<?php echo htmlspecialchars(roleHomePath(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" class="btn btn-outline-secondary fw-bold text-white px-4">⬅ VOLVER AL INICIO</a>
    </div>

    <?php if(isset($_GET['msg']) && in_array($_GET['msg'], ['ok', 'ajuste'])): ?>
        <div class="alert bg-black border border-success text-success-fluor fw-bold p-3 rounded mb-4 text-center fs-5">
            <i class="fas fa-check-circle me-2"></i>
            <?php echo ($_GET['msg'] == 'ajuste') ? 'STOCK AJUSTADO CORRECTAMENTE.' : 'STOCK ACTUALIZADO CORRECTAMENTE.'; ?>
            <button type="button" class="btn-close btn-close-white float-end" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4 mb-4">
        <div class="col-md-4">
            <div class="widget-dash border-info" style="box-shadow: 0 0 15px rgba(0, 255, 255, 0.1);">
                <h6 class="text-secondary fw-bold text-uppercase tracking-wider mb-2">PRODUCTOS EN CATÁLOGO</h6>
                <div class="text-info fw-bold" style="font-size: 2.5rem; line-height: 1;"><?php echo $total_productos; ?> <span class="fs-5 text-secondary">Items</span></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="widget-dash border-danger" style="box-shadow: 0 0 15px rgba(255, 51, 51, 0.1);">
                <h6 class="text-secondary fw-bold text-uppercase tracking-wider mb-2">ALERTAS DE STOCK CRÍTICO</h6>
                <div class="text-danger-fluor fw-bold" style="font-size: 2.5rem; line-height: 1;"><?php echo $stock_critico; ?> <span class="fs-5 text-secondary">Agotándose</span></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="widget-dash border-success" style="box-shadow: 0 0 15px rgba(0, 255, 102, 0.1);">
                <h6 class="text-secondary fw-bold text-uppercase tracking-wider mb-2">VALOR DEL INVENTARIO (COSTO)</h6>
                <div class="text-success-fluor fw-bold" style="font-size: 2.5rem; line-height: 1;">$<?php echo number_format($valor_inventario, 0, ',', '.'); ?></div>
            </div>
        </div>
    </div>

    <div class="panel-oscuro mb-4 p-4 border-primary" style="box-shadow: 0 0 20px rgba(13, 110, 253, 0.1);">
        <div class="row g-3">
            <div class="col-lg-8">
                <label class="text-secondary fw-bold text-uppercase mb-2 d-block tracking-wider"><i class="fas fa-barcode me-2"></i> PISTOLEÁ EL CÓDIGO O TIPEÁ EL NOMBRE</label>
                <input type="text" id="buscadorScanner" class="form-control scanner-input" placeholder="ESCANEAR PRODUCTO..." autofocus autocomplete="off">
            </div>
            <?php if (hasPermission('admin_total')): ?>
            <div class="col-lg-4 d-flex flex-column gap-2 mt-4 mt-lg-0 justify-content-end">
                <a href="admin_productos.php" class="btn btn-outline-primary btn-atajo text-white border-2">
                    <i class="fas fa-plus-circle me-2"></i> NUEVO PRODUCTO
                </a>
                <a href="admin_categorias.php" class="btn btn-outline-warning btn-atajo text-white border-2">
                    <i class="fas fa-tags me-2"></i> NUEVA CATEGORÍA
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-3 pb-3 mb-3 justify-content-start">
        <button type="button" class="btn caja-filtro active" data-cat="todas">
            <i class="fas fa-th-large d-block fs-3 mb-2 text-white"></i> TODAS
        </button>
        <?php foreach(array_keys($productos_por_categoria) as $cat_nombre): ?>
            <button type="button" class="btn caja-filtro" data-cat="<?php echo htmlspecialchars($cat_nombre); ?>">
                <i class="fas fa-folder d-block fs-3 mb-2 text-white"></i> <?php echo htmlspecialchars($cat_nombre); ?>
            </button>
        <?php endforeach; ?>
    </div>

    <div class="panel-oscuro p-0 overflow-hidden h-100">
        <div id="contenedorTablaStock" style="max-height: 650px; overflow-y: auto; scrollbar-width: thin;">
            <table class="table-dark-custom" id="tablaProductos">
                <thead>
                    <tr>
                        <th class="ps-4">CÓDIGO</th>
                        <th>PRODUCTO</th>
                        <th class="text-center">PRECIO</th>
                        <th class="text-center">STOCK ACTUAL</th>
                        <th class="text-center">ESTADO</th>
                        <th class="text-end pe-4">ACCIÓN RÁPIDA</th>
                    </tr>
                </thead>
                
                <?php if(empty($productos_por_categoria)): ?>
                    <tbody><tr><td colspan="6" class="text-center py-5 text-secondary fw-bold fs-5">NO HAY PRODUCTOS CARGADOS.</td></tr></tbody>
                <?php endif; ?>

                <?php foreach($productos_por_categoria as $cat_nombre => $prods_cat): ?>
                <tbody class="grupo-categoria" data-categoria-nombre="<?php echo htmlspecialchars($cat_nombre); ?>">
                    
                    <tr class="fila-categoria-header">
                        <td colspan="6"><i class="fas fa-folder-open me-2"></i> <?php echo htmlspecialchars($cat_nombre); ?></td>
                    </tr>

                    <?php foreach($prods_cat as $p): 
                        $critico = ($p['stock'] <= 5);
                        $clase_texto = $critico ? 'text-danger-fluor' : 'text-white';
                        $precio_formateado = isset($p['precio']) ? number_format($p['precio'], 0, ',', '.') : '0';
                    ?>
                    <tr class="fila-producto" data-id="<?php echo $p['id']; ?>" data-nombre="<?php echo strtolower(htmlspecialchars($p['nombre'])); ?>">
                        <td class="ps-4 text-info fw-bold fs-5">
                            #<span class="codigo-txt"><?php echo $p['id']; ?></span>
                        </td>
                        <td>
                            <strong class="text-white fs-5 d-block mb-1 nombre-txt"><?php echo htmlspecialchars($p['nombre']); ?></strong>
                        </td>
                        <td class="text-center text-success fw-bold fs-5">
                            $<?php echo $precio_formateado; ?>
                        </td>
                        <td class="text-center">
                            <span class="stock-numero <?php echo $clase_texto; ?>"><?php echo $p['stock']; ?></span>
                        </td>
                        <td class="text-center">
                            <?php if($critico): ?>
                                <span class="badge-critico"><i class="fas fa-exclamation-triangle me-1"></i> CRÍTICO</span>
                            <?php else: ?>
                                <span class="badge-ok"><i class="fas fa-check-circle me-1"></i> OK</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end pe-4">
                            <div class="d-flex justify-content-end gap-2 flex-wrap">
                                <button type="button" class="btn btn-warning text-dark fw-bold text-uppercase shadow-sm px-4 py-2 btn-sumar-stock" 
                                    onclick='abrirCargaStock(<?php echo (int)$p["id"]; ?>, <?php echo js($p["nombre"]); ?>, <?php echo (int)$p["stock"]; ?>)'>
                                    <i class="fas fa-plus me-1"></i> SUMAR
                                </button>
                                <button type="button" class="btn btn-outline-info text-info fw-bold text-uppercase shadow-sm px-4 py-2 btn-ajustar-stock"
                                    onclick='abrirAjusteStock(<?php echo (int)$p["id"]; ?>, <?php echo js($p["nombre"]); ?>, <?php echo (int)$p["stock"]; ?>)'>
                                    <i class="fas fa-edit me-1"></i> AJUSTAR
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php endforeach; ?>
                
                <tbody id="fila_sin_resultados" class="d-none">
                    <tr><td colspan="6" class="text-center py-5 text-danger fw-bold fs-4"><i class="fas fa-search-minus d-block fs-1 mb-3"></i> NO SE ENCONTRÓ NINGÚN PRODUCTO.</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalCargaStock" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form action="admin_stock.php" method="POST" class="modal-content dark shadow-lg border-warning">
            <div class="modal-header border-0 py-3 bg-warning bg-opacity-10">
                <h5 class="modal-title fw-bold text-warning m-0"><i class="fas fa-box-open me-2"></i> INGRESAR MERCADERÍA</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center bg-black">
                <input type="hidden" name="accion" value="cargar_stock">
                <input type="hidden" name="producto_id" id="input_producto_id">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                
                <h4 class="text-white fw-bold mb-1" id="txt_nombre_producto">NOMBRE DEL PRODUCTO</h4>
                <p class="text-secondary fw-bold mb-4">Stock actual en sistema: <span id="txt_stock_actual" class="text-info fs-5">0</span></p>

                <label class="form-label text-warning fw-bold text-uppercase tracking-wider mb-2">¿CUÁNTAS UNIDADES ENTRARON?</label>
                <div class="d-flex justify-content-center">
                    <input type="number" name="cantidad" id="input_cantidad_stock" class="form-control text-warning-fluor" required min="1" value="1" style="max-width: 150px;">
                </div>
            </div>
            <div class="modal-footer border-0 bg-warning bg-opacity-10">
                <button type="button" class="btn btn-secondary fw-bold w-100 mb-2" data-bs-dismiss="modal">CANCELAR</button>
                <button type="submit" class="btn btn-warning text-dark fw-bold w-100 fs-5 py-2 shadow-sm text-uppercase">✔ GUARDAR EN SISTEMA</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalAjusteStock" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form action="admin_stock.php" method="POST" class="modal-content dark shadow-lg border-info">
            <div class="modal-header border-0 py-3 bg-info bg-opacity-10">
                <h5 class="modal-title fw-bold text-info m-0"><i class="fas fa-edit me-2"></i> AJUSTAR STOCK REAL</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center bg-black">
                <input type="hidden" name="accion" value="ajustar_stock">
                <input type="hidden" name="producto_id" id="input_ajuste_producto_id">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

                <h4 class="text-white fw-bold mb-1" id="txt_ajuste_nombre_producto">NOMBRE DEL PRODUCTO</h4>
                <p class="text-secondary fw-bold mb-3">Stock actual en sistema: <span id="txt_ajuste_stock_actual" class="text-info fs-5">0</span></p>

                <div class="alert bg-black border border-info text-info fw-bold small mb-3">
                    Este ajuste REEMPLAZA el stock actual. Usalo solo para corregir un error o cargar el conteo real.
                </div>

                <label class="form-label text-info fw-bold text-uppercase tracking-wider mb-2">STOCK REAL CORRECTO</label>
                <div class="d-flex justify-content-center">
                    <input type="number" name="stock_nuevo" id="input_stock_nuevo" class="form-control text-info" required min="0" value="0" style="max-width: 150px;">
                </div>
            </div>
            <div class="modal-footer border-0 bg-info bg-opacity-10">
                <button type="button" class="btn btn-secondary fw-bold w-100 mb-2" data-bs-dismiss="modal">CANCELAR</button>
                <button type="submit" class="btn btn-info text-dark fw-bold w-100 fs-5 py-2 shadow-sm text-uppercase">✔ AJUSTAR STOCK</button>
            </div>
        </form>
    </div>
</div>

<script>
let ultimoProductoAbierto = null;
const STOCK_UI_STATE_KEY = 'admin_stock_estado_ui';

function guardarEstadoUI(productoId = null) {
    const contenedorTabla = document.getElementById('contenedorTablaStock');
    const estado = {
        categoria: categoriaActual || 'todas',
        busqueda: buscador ? buscador.value : '',
        scrollTop: contenedorTabla ? contenedorTabla.scrollTop : 0,
        productoId: productoId || ultimoProductoAbierto || null,
        fecha: Date.now()
    };

    try {
        sessionStorage.setItem(STOCK_UI_STATE_KEY, JSON.stringify(estado));
    } catch (e) {
        // Si el navegador bloquea sessionStorage, el sistema sigue funcionando igual.
    }
}

function activarBotonCategoria(cat) {
    let encontrado = false;

    botonesFiltro.forEach(b => {
        if (b.getAttribute('data-cat') === cat) {
            b.classList.add('active');
            encontrado = true;
        } else {
            b.classList.remove('active');
        }
    });

    if (!encontrado) {
        categoriaActual = 'todas';
        botonesFiltro.forEach(b => b.classList.remove('active'));
        const btnTodas = document.querySelector('.caja-filtro[data-cat="todas"]');
        if (btnTodas) btnTodas.classList.add('active');
    }
}

function abrirCargaStock(id, nombre, stock_actual) {
    ultimoProductoAbierto = String(id);
    guardarEstadoUI(ultimoProductoAbierto);

    document.getElementById('input_producto_id').value = id;
    document.getElementById('txt_nombre_producto').innerText = nombre.toUpperCase();
    document.getElementById('txt_stock_actual').innerText = stock_actual;
    document.getElementById('input_cantidad_stock').value = 1;
    
    let myModal = new bootstrap.Modal(document.getElementById('modalCargaStock'));
    myModal.show();

    setTimeout(() => { document.getElementById('input_cantidad_stock').focus(); document.getElementById('input_cantidad_stock').select(); }, 500);
}

function abrirAjusteStock(id, nombre, stock_actual) {
    ultimoProductoAbierto = String(id);
    guardarEstadoUI(ultimoProductoAbierto);

    document.getElementById('input_ajuste_producto_id').value = id;
    document.getElementById('txt_ajuste_nombre_producto').innerText = nombre.toUpperCase();
    document.getElementById('txt_ajuste_stock_actual').innerText = stock_actual;
    document.getElementById('input_stock_nuevo').value = stock_actual;

    let myModal = new bootstrap.Modal(document.getElementById('modalAjusteStock'));
    myModal.show();

    setTimeout(() => { document.getElementById('input_stock_nuevo').focus(); document.getElementById('input_stock_nuevo').select(); }, 500);
}

// -------------------------------------------------------------
// 🧠 CEREBRO DEL FILTRO: CATEGORÍAS + ESCÁNER MULTIFUNCIÓN
// -------------------------------------------------------------
let categoriaActual = 'todas';
const buscador = document.getElementById('buscadorScanner');
const gruposCat = document.querySelectorAll('.grupo-categoria');
const msgVacio = document.getElementById('fila_sin_resultados');
const botonesFiltro = document.querySelectorAll('.caja-filtro');

function filtrarTabla() {
    let filtroTexto = buscador.value.toLowerCase().trim();
    let totalVisibles = 0;

    gruposCat.forEach(grupo => {
        let catNombre = grupo.getAttribute('data-categoria-nombre');
        
        // 1. Verificamos si este bloque pertenece a la categoría que tocaste arriba
        let matchCategoria = (categoriaActual === 'todas' || categoriaActual === catNombre);
        
        if (!matchCategoria) {
            grupo.style.display = 'none'; 
            return; 
        } else {
            grupo.style.display = '';
        }

        let filasProd = grupo.querySelectorAll('.fila-producto');
        let headerCat = grupo.querySelector('.fila-categoria-header');
        let visiblesEnGrupo = 0;

        // 2. Filtramos los productos
        filasProd.forEach(fila => {
            let id = fila.getAttribute('data-id');
            let nombre = fila.getAttribute('data-nombre');
            
            if (id === filtroTexto || nombre.includes(filtroTexto)) {
                fila.style.display = '';
                visiblesEnGrupo++;
                totalVisibles++;
            } else {
                fila.style.display = 'none';
            }
        });

        // 3. Ocultamos la etiqueta amarilla de la categoría si no quedó ningún producto visible
        if (headerCat) {
            if (filtroTexto === '') {
                headerCat.style.display = ''; 
            } else {
                headerCat.style.display = (visiblesEnGrupo > 0) ? '' : 'none';
            }
        }
    });

    if (totalVisibles === 0) { msgVacio.classList.remove('d-none'); } 
    else { msgVacio.classList.add('d-none'); }
}

function restaurarEstadoUI() {
    let estado = null;

    try {
        estado = JSON.parse(sessionStorage.getItem(STOCK_UI_STATE_KEY) || 'null');
    } catch (e) {
        estado = null;
    }

    if (!estado) return;

    // Evita restaurar una posición vieja si la pestaña quedó abierta durante horas.
    if (estado.fecha && (Date.now() - estado.fecha > 4 * 60 * 60 * 1000)) {
        try { sessionStorage.removeItem(STOCK_UI_STATE_KEY); } catch (e) {}
        return;
    }

    categoriaActual = estado.categoria || 'todas';
    activarBotonCategoria(categoriaActual);
    buscador.value = estado.busqueda || '';
    filtrarTabla();

    setTimeout(() => {
        const contenedorTabla = document.getElementById('contenedorTablaStock');
        let filaRestaurada = null;

        if (estado.productoId) {
            const idProducto = String(parseInt(estado.productoId, 10));
            if (idProducto !== 'NaN') {
                filaRestaurada = document.querySelector('.fila-producto[data-id="' + idProducto + '"]');
            }
        }

        if (filaRestaurada && filaRestaurada.offsetParent !== null) {
            filaRestaurada.scrollIntoView({ block: 'center', behavior: 'auto' });
            filaRestaurada.classList.add('fila-restaurada');
            setTimeout(() => filaRestaurada.classList.remove('fila-restaurada'), 1800);
        } else if (contenedorTabla && typeof estado.scrollTop === 'number') {
            contenedorTabla.scrollTop = estado.scrollTop;
        }
    }, 120);

    const params = new URLSearchParams(window.location.search);
    if (params.has('msg')) {
        window.history.replaceState(null, '', window.location.pathname);
    }
}

// EVENTO 1: Al tocar una caja de categoría
botonesFiltro.forEach(btn => {
    btn.addEventListener('click', function() {
        botonesFiltro.forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        
        categoriaActual = this.getAttribute('data-cat');
        
        buscador.value = '';
        filtrarTabla();
        guardarEstadoUI();
    });
});

// EVENTO 2: Al tipear o pistolear en el buscador
buscador.addEventListener('input', function() {
    if (this.value.trim() !== '') {
        botonesFiltro.forEach(b => b.classList.remove('active'));
        document.querySelector('.caja-filtro[data-cat="todas"]').classList.add('active');
        categoriaActual = 'todas';
    }
    filtrarTabla();
    guardarEstadoUI();
});

// EVENTO 3: Ejecución automática al apretar ENTER con el escáner
buscador.addEventListener('keypress', function(e) {
    if (e.key === 'Enter') {
        e.preventDefault(); 
        
        let productosVisibles = document.querySelectorAll('.fila-producto:not([style*="display: none"])');
        
        if (productosVisibles.length === 1) {
            let btnSumar = productosVisibles[0].querySelector('.btn-sumar-stock');
            if (btnSumar) {
                btnSumar.click();
                this.value = ''; 
                this.dispatchEvent(new Event('input')); 
            }
        }
    }
});

const formCargaStock = document.querySelector('#modalCargaStock form');
if (formCargaStock) {
    formCargaStock.addEventListener('submit', function() {
        guardarEstadoUI(document.getElementById('input_producto_id').value);
    });
}

const formAjusteStock = document.querySelector('#modalAjusteStock form');
if (formAjusteStock) {
    formAjusteStock.addEventListener('submit', function() {
        guardarEstadoUI(document.getElementById('input_ajuste_producto_id').value);
    });
}

const contenedorTablaStock = document.getElementById('contenedorTablaStock');
if (contenedorTablaStock) {
    contenedorTablaStock.addEventListener('scroll', function() {
        guardarEstadoUI();
    });
}

document.getElementById('modalCargaStock').addEventListener('hidden.bs.modal', function () {
    buscador.focus();
});

document.getElementById('modalAjusteStock').addEventListener('hidden.bs.modal', function () {
    buscador.focus();
});

restaurarEstadoUI();
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
  // 1. Bloquear el clic derecho
  document.addEventListener('contextmenu', function(e) {
    e.preventDefault();
  });

  // 2. Bloquear atajos de teclado de las herramientas de desarrollador
  document.addEventListener('keydown', function(e) {
    
    // Bloquear F12
    if (e.key === 'F12') {
      e.preventDefault();
      return false;
    }

    // Bloquear Ctrl + Shift + I (Inspeccionar)
    // Bloquear Ctrl + Shift + J (Consola)
    // Bloquear Ctrl + Shift + C (Selector de elementos)
    if (e.ctrlKey && e.shiftKey && (e.key === 'I' || e.key === 'J' || e.key === 'C' || e.key === 'i' || e.key === 'j' || e.key === 'c')) {
      e.preventDefault();
      return false;
    }

    // Bloquear Ctrl + U (Ver código fuente de la página)
    if (e.ctrlKey && (e.key === 'U' || e.key === 'u')) {
      e.preventDefault();
      return false;
    }
  });
</script>
</body>
</html>