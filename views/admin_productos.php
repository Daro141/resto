<?php
// /views/admin_productos.php

// --- FIX SEGURIDAD: Inyectamos auth y conectamos a la BD primero ---
require_once '../includes/auth.php';
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();

// 🛡️ EL GUARDIÁN: Solo el Administrador accede a Productos
requirePermission('admin_total', $conn);
// -------------------------------------------------------------------

// 🛠️ AUTO-PARCHE: Agregamos columnas de costo y margen automáticamente
try {
    $conn->exec("ALTER TABLE productos ADD COLUMN IF NOT EXISTS costo_produccion DECIMAL(10,2) DEFAULT 0.00");
    $conn->exec("ALTER TABLE productos ADD COLUMN IF NOT EXISTS margen_ganancia DECIMAL(5,2) DEFAULT 0.00");
    $conn->exec("ALTER TABLE productos ADD COLUMN IF NOT EXISTS va_a_cocina TINYINT(1) DEFAULT 1");
} catch(Exception $e) {}

require_once '../includes/header.php';

try {
    $stmt = $conn->query("SELECT * FROM productos WHERE estado = 'activo' ORDER BY categoria, nombre");
    $productos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $categorias_db = $conn->query("SELECT nombre FROM categorias ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
    
    // AGRUPAMOS LOS PRODUCTOS POR CATEGORÍA
    $productos_agrupados = [];
    foreach ($productos as $p) {
        $cat = empty($p['categoria']) ? 'Sin Categoría' : $p['categoria'];
        $productos_agrupados[$cat][] = $p;
    }
} catch (PDOException $e) { error_log("Error: " . $e->getMessage()); }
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
        border-radius: 12px;
        border: 1px solid #2a2a2a;
        padding: 20px;
        box-shadow: 0 8px 25px rgba(0,0,0,0.6);
    }

    /* Buscador Táctico */
    .buscador-dark {
        background-color: #050505 !important;
        color: #00ffff !important;
        border: 2px solid #333 !important;
        font-size: 1.1rem;
        font-weight: 900;
        padding: 12px 20px;
        border-radius: 8px;
        letter-spacing: 1px;
        width: 100%;
        max-width: 400px;
    }
    .buscador-dark:focus { border-color: #0d6efd !important; box-shadow: 0 0 15px rgba(13, 110, 253, 0.4); outline: none; }

    /* Tabla Táctica (Premium) */
    .table-dark-custom { width: 100%; color: #ffffff; border-collapse: collapse; }
    .table-dark-custom thead th { 
        background-color: #1a1a1a !important; 
        color: #00ffff !important; 
        border-bottom: 2px solid #333333 !important; 
        font-size: 0.95rem; 
        font-weight: 900; 
        text-transform: uppercase; 
        padding: 18px 15px; 
        position: sticky; top: 0; z-index: 10; 
    }
    .table-dark-custom tbody tr.fila-producto:nth-of-type(odd) td { background-color: #0a0a0a !important; }
    .table-dark-custom tbody tr.fila-producto:nth-of-type(even) td { background-color: #111111 !important; }
    .table-dark-custom tbody td { border-bottom: 1px solid #222222 !important; vertical-align: middle; padding: 15px; }
    .table-dark-custom tbody tr.fila-producto:hover td { background-color: #1f1f1f !important; }

    .fila-categoria-header td {
        background-color: #000000 !important;
        color: #ffcc00 !important;
        font-size: 1.15rem;
        font-weight: 900;
        text-transform: uppercase;
        border-bottom: 2px solid #ffcc00 !important;
        padding: 20px 20px 15px 20px !important;
    }

    /* Colores Flúor */
    .text-fluor-green { color: #00ff66 !important; text-shadow: 0 0 10px rgba(0, 255, 102, 0.2); }
    .text-fluor-cyan { color: #00ffff !important; }
    .text-fluor-orange { color: #ff9900 !important; }

    /* Modales Oscuros Premium */
    .modal-content.dark { background-color: #151515 !important; border: 1px solid #444 !important; border-radius: 12px; }
    .modal-content.dark .modal-header { border-bottom: 1px solid #333333 !important; background-color: #111111 !important; }
    .modal-content.dark .modal-footer { border-top: 1px solid #333333 !important; background-color: #111111 !important; }
    
    .form-control.dark-input, .form-select.dark-input {
        background-color: #000000 !important;
        color: #ffffff !important;
        border: 2px solid #333333 !important;
        font-size: 1.1rem; font-weight: 900; padding: 12px; border-radius: 8px;
    }
    .form-control.dark-input:focus { border-color: #0d6efd !important; box-shadow: 0 0 15px rgba(13, 110, 253, 0.3); }
    
    .dark-label { color: #aaaaaa; font-weight: 900; text-transform: uppercase; font-size: 0.85rem; letter-spacing: 1px; margin-bottom: 8px; }

    /* Botones de acción tabla macizos */
    .btn-action-solid {
        font-weight: 900; text-transform: uppercase; border-radius: 6px; padding: 8px 15px; font-size: 0.9rem; border: none; transition: all 0.2s;
    }
    .btn-action-solid:hover { filter: brightness(1.2); transform: translateY(-1px); }
</style>

<div class="container-fluid px-4 mt-4 mb-5">
    
    <div class="d-flex justify-content-between align-items-center mb-4 panel-oscuro py-3 px-4 border-secondary flex-wrap gap-3">
        <h2 class="fw-bold m-0 text-white"><i class="fas fa-utensils text-info me-3"></i> GESTIÓN DE MENÚ Y COSTOS</h2>
        
        <div class="d-flex flex-wrap gap-3 align-items-center">
            <input type="text" id="buscadorProductos" class="form-control buscador-dark ps-4" placeholder="Buscar plato o bebida..." autocomplete="off">
            <a href="admin_categorias.php" class="btn btn-outline-info fw-bold fs-6 px-4 py-2 border-2"><i class="fas fa-tags me-2"></i> CATEGORÍAS</a>
            <button class="btn btn-success fw-bold fs-6 px-4 py-2 shadow-sm border-0" data-bs-toggle="modal" data-bs-target="#modalProducto" style="background-color: #00cc66; color: #000;"><i class="fas fa-plus-circle me-2 fs-5"></i> NUEVO PRODUCTO</button>
            <a href="salon.php" class="btn btn-outline-secondary text-white fw-bold fs-6 px-4 py-2 border-2">⬅ VOLVER</a>
        </div>
    </div>

    <div class="panel-oscuro p-0 overflow-hidden h-100">
        <div style="max-height: 700px; overflow-y: auto; scrollbar-width: thin;">
            <table class="table-dark-custom" id="tablaProductos">
                <thead>
                    <tr>
                        <th class="ps-4">PRODUCTO / BEBIDA</th>
                        <th class="text-center">STOCK</th>
                        <th class="text-center">COSTO BASE</th>
                        <th class="text-end">PRECIO VENTA</th>
                        <th class="text-center pe-4" style="width: 250px;">ACCIONES</th>
                    </tr>
                </thead>
                
                <?php if(empty($productos_agrupados)): ?>
                    <tbody><tr><td colspan="5" class="text-center py-5 text-secondary fw-bold fs-5">NO HAY PRODUCTOS CARGADOS EN EL MENÚ.</td></tr></tbody>
                <?php endif; ?>

                <?php foreach($productos_agrupados as $categoria => $prods): ?>
                <tbody class="grupo-categoria">
                    <tr class="fila-categoria-header"><td colspan="5"><i class="fas fa-folder-open me-2"></i> <?php echo htmlspecialchars($categoria); ?></td></tr>

                    <?php foreach($prods as $p): 
                        $va_cocina = isset($p['va_a_cocina']) ? $p['va_a_cocina'] : 1;
                        $critico = ($p['stock'] <= 5);
                        $costo = isset($p['costo_produccion']) ? (float)$p['costo_produccion'] : 0;
                        $margen = isset($p['margen_ganancia']) ? (float)$p['margen_ganancia'] : 0;
                    ?>
                    <tr class="fila-producto">
                        <td class="ps-4 fw-bold text-white fs-5 nombre-prod">
                            <?php echo htmlspecialchars($p['nombre']); ?>
                            <?php if(!$va_cocina): ?>
                                <i class="fas fa-glass-martini-alt text-secondary ms-2" title="Directo de barra"></i>
                            <?php endif; ?>
                        </td>
                        
                        <td class="text-center">
                            <span class="badge <?php echo $critico ? 'bg-danger' : 'bg-success text-dark'; ?> fs-6 px-3 py-2 rounded-3 shadow-sm">
                                <?php echo $p['stock']; ?> un.
                            </span>
                        </td>

                        <td class="text-center fw-bold" style="color: #ff9900;">
                            $<?php echo number_format($costo, 0, ',', '.'); ?>
                            <small class="d-block text-secondary" style="font-size: 0.7rem;">Margen: <?php echo $margen; ?>%</small>
                        </td>
                        
                        <td class="text-end fw-bold text-fluor-green fs-4">
                            $<?php echo number_format((float)$p['precio'], 0, ',', '.'); ?>
                        </td>
                        
                        <td class="text-center pe-4">
                            <div class="d-flex justify-content-center gap-2">
                                <button class="btn btn-warning text-dark btn-action-solid" 
                                    onclick='abrirEdicion(<?php echo (int)$p["id"]; ?>, <?php echo js($p["nombre"]); ?>, <?php echo js($p["categoria"]); ?>, <?php echo (float)$p["precio"]; ?>, <?php echo (int)$p["stock"]; ?>, <?php echo (int)$va_cocina; ?>, <?php echo (float)$costo; ?>, <?php echo (float)$margen; ?>)'>
                                    <i class="fas fa-edit me-2"></i> EDITAR
                                </button>
                                
                                <form action="eliminar_producto.php" method="POST" class="m-0" onsubmit="return confirm('¿SEGURO QUE QUERÉS BORRAR ESTE PRODUCTO?');">
                                    <input type="hidden" name="producto_id" value="<?php echo $p['id']; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                                    <button type="submit" class="btn btn-danger text-white btn-action-solid"><i class="fas fa-trash-alt"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php endforeach; ?>
                <tbody id="fila_sin_resultados" class="d-none"><tr><td colspan="5" class="text-center py-5 text-danger fw-bold fs-4">NO SE ENCONTRÓ NINGÚN PRODUCTO.</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalProducto" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form action="guardar_producto.php" method="POST" class="modal-content dark shadow-lg">
            <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
            <div class="modal-header border-0 py-3">
                <h5 class="modal-title fw-bold text-success-fluor m-0"><i class="fas fa-plus-circle me-2"></i> CREAR PLATO / BEBIDA</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 bg-black">
                <div class="row g-3 mb-4">
                    <div class="col-md-8">
                        <label class="form-label dark-label text-info">NOMBRE</label>
                        <input type="text" name="nombre" class="form-control dark-input" required autocomplete="off">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label dark-label">CATEGORÍA</label>
                        <select name="categoria" class="form-select dark-input" required>
                            <?php foreach($categorias_db as $c): ?>
                                <option value="<?php echo htmlspecialchars($c['nombre']); ?>"><?php echo htmlspecialchars($c['nombre']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="p-3 border border-secondary rounded mb-4" style="background-color: #1a1a1a;">
                    <h6 class="fw-bold text-fluor-orange mb-3"><i class="fas fa-calculator me-2"></i> CALCULADORA DE RENTABILIDAD</h6>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label dark-label text-fluor-orange">Costo Elaboración ($)</label>
                            <input type="number" name="costo_produccion" id="add_costo" step="0.01" class="form-control dark-input" value="0" oninput="calcularVenta('add')">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label dark-label text-info">Margen Esperado (%)</label>
                            <input type="number" name="margen_ganancia" id="add_margen" step="0.01" class="form-control dark-input" value="100" oninput="calcularVenta('add')">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label dark-label text-success-fluor">PRECIO VENTA ($)</label>
                            <input type="number" name="precio" id="add_precio" step="0.01" class="form-control dark-input text-success-fluor border-success" required oninput="calcularMargen('add')">
                        </div>
                    </div>
                    <small class="text-secondary mt-2 d-block"><em>* Podés tipear el costo y el margen para que calcule el precio solo, o tipear el costo y el precio para ver qué margen te queda.</em></small>
                </div>
                
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label dark-label">STOCK INICIAL FÍSICO</label>
                        <input type="number" name="stock" class="form-control dark-input text-white" value="100" min="0" required>
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="form-check form-switch bg-dark p-3 rounded border border-secondary d-flex align-items-center w-100 mb-1">
                            <input class="form-check-input ms-0 me-3" type="checkbox" name="va_a_cocina" value="1" checked id="switchCocina" style="width: 3rem; height: 1.5rem; cursor: pointer;">
                            <label class="form-check-label fw-bold text-white mt-1" for="switchCocina" style="cursor: pointer;">SE HACE EN COCINA</label>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-secondary fw-bold fs-6 px-4 py-2" data-bs-dismiss="modal">CANCELAR</button>
                <button type="submit" class="btn btn-success fw-bold fs-6 px-4 py-2 text-dark shadow" style="background-color: #00ff66;">✔ GUARDAR PRODUCTO</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalEditarProducto" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form action="actualizar_producto.php" method="POST" class="modal-content dark shadow-lg border-warning">
            <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
            <div class="modal-header border-0 py-3 bg-warning bg-opacity-10">
                <h5 class="modal-title fw-bold text-warning m-0"><i class="fas fa-edit me-2"></i> EDITAR PRODUCTO Y COSTOS</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 bg-black">
                <input type="hidden" name="producto_id" id="edit_id">
                
                <div class="row g-3 mb-4">
                    <div class="col-md-8">
                        <label class="form-label dark-label text-info">NOMBRE</label>
                        <input type="text" name="nombre" id="edit_nombre" class="form-control dark-input" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label dark-label">CATEGORÍA</label>
                        <select name="categoria" id="edit_categoria" class="form-select dark-input" required>
                            <?php foreach($categorias_db as $c): ?>
                                <option value="<?php echo htmlspecialchars($c['nombre']); ?>"><?php echo htmlspecialchars($c['nombre']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="p-3 border border-warning rounded mb-4" style="background-color: #1a1a1a;">
                    <h6 class="fw-bold text-fluor-orange mb-3"><i class="fas fa-calculator me-2"></i> RENTABILIDAD ACTUAL</h6>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label dark-label text-fluor-orange">Costo ($)</label>
                            <input type="number" name="costo_produccion" id="edit_costo" step="0.01" class="form-control dark-input text-warning" oninput="calcularVenta('edit')">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label dark-label text-info">Margen (%)</label>
                            <input type="number" name="margen_ganancia" id="edit_margen" step="0.01" class="form-control dark-input" oninput="calcularVenta('edit')">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label dark-label text-success-fluor">PRECIO VENTA ($)</label>
                            <input type="number" name="precio" id="edit_precio" step="0.01" class="form-control dark-input text-success-fluor border-success" required oninput="calcularMargen('edit')">
                        </div>
                    </div>
                </div>
                
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label dark-label">STOCK FÍSICO</label>
                        <input type="number" name="stock" id="edit_stock" class="form-control dark-input text-white" min="0" required>
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="form-check form-switch bg-dark p-3 rounded border border-secondary d-flex align-items-center w-100 mb-1">
                            <input class="form-check-input ms-0 me-3" type="checkbox" name="va_a_cocina" id="edit_va_a_cocina" value="1" style="width: 3rem; height: 1.5rem; cursor: pointer;">
                            <label class="form-check-label fw-bold text-white mt-1" for="edit_va_a_cocina" style="cursor: pointer;">SE HACE EN COCINA</label>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="modal-footer border-0 bg-warning bg-opacity-10">
                <button type="button" class="btn btn-secondary fw-bold fs-6 px-4 py-2" data-bs-dismiss="modal">CANCELAR</button>
                <button type="submit" class="btn btn-warning fw-bold fs-6 px-4 py-2 text-dark shadow">✔ GUARDAR CAMBIOS</button>
            </div>
        </form>
    </div>
</div>

<script>
// --- LÓGICA DE LA CALCULADORA DE RENTABILIDAD ---
function calcularVenta(prefijo) {
    let costo = parseFloat(document.getElementById(prefijo + '_costo').value) || 0;
    let margen = parseFloat(document.getElementById(prefijo + '_margen').value) || 0;
    
    // Fórmula: Precio = Costo + (Costo * (Margen / 100))
    let precio_venta = costo + (costo * (margen / 100));
    document.getElementById(prefijo + '_precio').value = precio_venta.toFixed(2);
}

function calcularMargen(prefijo) {
    let costo = parseFloat(document.getElementById(prefijo + '_costo').value) || 0;
    let precio = parseFloat(document.getElementById(prefijo + '_precio').value) || 0;
    
    if(costo > 0 && precio >= costo) {
        // Fórmula: Margen = ((Precio - Costo) / Costo) * 100
        let margen = ((precio - costo) / costo) * 100;
        document.getElementById(prefijo + '_margen').value = margen.toFixed(2);
    } else {
        document.getElementById(prefijo + '_margen').value = 0;
    }
}

// Cargar modal de edición
function abrirEdicion(id, nombre, categoria, precio, stock, vaCocina, costo, margen) {
    document.getElementById('edit_id').value = id;
    document.getElementById('edit_nombre').value = nombre;
    document.getElementById('edit_categoria').value = categoria;
    document.getElementById('edit_precio').value = precio;
    document.getElementById('edit_stock').value = stock;
    document.getElementById('edit_costo').value = costo;
    document.getElementById('edit_margen').value = margen;
    document.getElementById('edit_va_a_cocina').checked = (vaCocina == 1);
    
    new bootstrap.Modal(document.getElementById('modalEditarProducto')).show();
}

// BUSCADOR EN TIEMPO REAL
document.getElementById('buscadorProductos').addEventListener('input', function() {
    let filtro = this.value.toLowerCase().trim();
    let gruposCat = document.querySelectorAll('.grupo-categoria');
    let totalVisibles = 0;
    const msgVacio = document.getElementById('fila_sin_resultados');

    gruposCat.forEach(grupo => {
        let filasProd = grupo.querySelectorAll('.fila-producto');
        let headerCat = grupo.querySelector('.fila-categoria-header');
        let visiblesEnGrupo = 0;

        filasProd.forEach(fila => {
            let nombreProd = fila.querySelector('.nombre-prod').innerText.toLowerCase();
            if (nombreProd.includes(filtro)) {
                fila.style.display = '';
                visiblesEnGrupo++;
                totalVisibles++;
            } else {
                fila.style.display = 'none';
            }
        });
        if (headerCat) { headerCat.style.display = (visiblesEnGrupo > 0) ? '' : 'none'; }
    });
    if (totalVisibles === 0) { msgVacio.classList.remove('d-none'); } else { msgVacio.classList.add('d-none'); }
});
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