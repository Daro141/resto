<?php
declare(strict_types=1);

// Producción: no mostrar errores en pantalla.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
date_default_timezone_set('America/Argentina/Buenos_Aires');

class Database
{
    private string $host;
    private string $db;
    private string $user;
    private string $pass;
    private string $charset;

    public function __construct()
    {
        // En hosting, cargá estas variables desde el panel o desde el entorno.
        // En XAMPP conserva los valores locales por defecto.
        $this->host = getenv('DB_HOST') ?: 'localhost';
        $this->db = getenv('DB_NAME') ?: 'resto';
        $this->user = getenv('DB_USER') ?: 'root';
        $this->pass = getenv('DB_PASS') ?: '';
        $this->charset = getenv('DB_CHARSET') ?: 'utf8mb4';
    }

    public function getConnection(): PDO
    {
        $dsn = "mysql:host={$this->host};dbname={$this->db};charset={$this->charset}";

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES {$this->charset}",
        ];

        return new PDO($dsn, $this->user, $this->pass, $options);
    }
}
?>
