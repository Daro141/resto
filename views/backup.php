<?php
// /views/backup.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

try {
    $db = new Database();
    $conn = $db->getConnection();
    requirePermission('admin_total', $conn);

    // 1. Obtener todas las tablas
    $tables = [];
    $query = $conn->query('SHOW TABLES');
    while ($row = $query->fetch(PDO::FETCH_NUM)) {
        $tables[] = $row[0];
    }

    $sqlScript = "-- RESTOPOS BACKUP \n";
    $sqlScript .= "-- Generado el: " . date('Y-m-d H:i:s') . "\n\n";
    $sqlScript .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

    // 2. Extraer estructura y datos de cada tabla
    foreach ($tables as $table) {
        $query = $conn->query("SHOW CREATE TABLE `$table`");
        $row = $query->fetch(PDO::FETCH_NUM);
        
        $sqlScript .= "\n-- Estructura de tabla para la tabla `$table`\n";
        $sqlScript .= "DROP TABLE IF EXISTS `$table`;\n";
        $sqlScript .= $row[1] . ";\n\n";
        
        $query = $conn->query("SELECT * FROM `$table`");
        $rowCount = $query->rowCount();
        
        if ($rowCount > 0) {
            $sqlScript .= "-- Datos para la tabla `$table`\n";
            while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
                $keys = array_keys($row);
                $values = array_map(function($val) use ($conn) {
                    return is_null($val) ? "NULL" : $conn->quote($val);
                }, array_values($row));
                
                $sqlScript .= "INSERT INTO `$table` (`" . implode("`, `", $keys) . "`) VALUES (" . implode(", ", $values) . ");\n";
            }
            $sqlScript .= "\n";
        }
    }

    $sqlScript .= "SET FOREIGN_KEY_CHECKS=1;\n";

    // Registrar en auditoría que el dueño descargó la info
    registrarEvento($conn, $_SESSION['usuario_id'], 'BACKUP_DB', "El administrador descargó una copia de seguridad de la base de datos.");

    // 3. Forzar descarga del archivo
    $backup_file_name = 'RestoPOS_Backup_' . date('Y-m-d_H-i-s') . '.sql';
    header('Content-Type: application/x-sql');
    header('Content-Disposition: attachment; filename=' . $backup_file_name);
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    
    echo $sqlScript;
    exit;

} catch (Exception $e) {
    error_log('Error backup: ' . $e->getMessage());
    die('Error al generar el backup.');
}
?>