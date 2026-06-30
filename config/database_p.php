<?php
class Database {
    private $host;
    private $db_name;
    private $username;
    private $password;
    private $conn;

    public function __construct() {

        // Detect environment based on folder path
        $request_uri = $_SERVER['REQUEST_URI'] ?? '';

		if (strpos($request_uri, '/expenses_system') !== false) {
            // Production Environment
            $session_name = 'EXPENSES_PROD';
            $session_path = '/expenses_system';

            $this->host = 'localhost';
            $this->db_name = 'expenses_system_merge';
            $this->username = 'exp_sys_merge';
            $this->password = 'p6&le8uH?vCskrV9';

        } elseif (strpos($request_uri, '/expenses_system_test') !== false) {
            // Test Environment
            $session_name = 'EXPENSES_TEST';
            $session_path = '/expenses_system_test';

            $this->host = 'localhost';
            $this->db_name = 'expenses_system_test';
            $this->username = 'est_test';
            $this->password = '9^B99qh4c';

        } else {
            // Local
            $session_name = 'EXPENSES_LOCAL';
            $session_path = '/';

            $this->host = 'localhost';
            $this->db_name = 'expenses_system_test';
            $this->username = 'root';
            $this->password = 'root';
        }

        // ตั้งชื่อ session + cookie path **เฉพาะเมื่อ session ยังไม่ active**
        if (session_status() === PHP_SESSION_NONE) {
            session_name($session_name);
            session_set_cookie_params([
                'path' => $session_path,
                'secure' => true,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
            session_start();
        }
    }

    public function getConnection() {
        $this->conn = null;

        try {
            $this->conn = new PDO(
                "mysql:host=" . $this->host . ";dbname=" . $this->db_name,
                $this->username,
                $this->password,
                array(
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8"
                )
            );
        } catch(PDOException $exception) {
            echo "Connection error: " . $exception->getMessage();
        }

        return $this->conn;
    }
}
?>
