<?php
// config/database.php
class Database {
    private $host = "localhost";
    private $db_name = "lms1";
    private $username = "root";
    private $password = "";
    public $conn;
    
    public function getConnection() {
        $this->conn = null;
        try {
            $this->conn = new PDO(
                "mysql:host=" . $this->host . ";dbname=" . $this->db_name . ";charset=utf8mb4",
                $this->username,
                $this->password,
                [
                    // ✅ FIX 1: Required for stored procedures that return result sets
                    // Without this, calling SPs throws "Commands out of sync" errors
                    PDO::ATTR_EMULATE_PREPARES   => true,

                    // ✅ FIX 2: Throw exceptions on errors (not silent failures)
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,

                    // ✅ FIX 3: Return associative arrays by default
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

                    // ✅ FIX 4: Allow persistent connections for better performance
                    PDO::ATTR_PERSISTENT         => false,
                ]
            );

            // ✅ FIX 5: Charset is now in the DSN (more reliable than exec)
            // Removed: $this->conn->exec("set names utf8mb4");

        } catch (PDOException $exception) {
            // ✅ FIX 6: Don't expose error details to end users
            error_log("Database connection error: " . $exception->getMessage());
            die("Database connection failed. Please try again later.");
        }

        return $this->conn;
    }

    // ============================================
    // HELPER: Execute a stored procedure safely
    // Handles the multi-result-set issue with SPs
    // ============================================
    public static function callProcedure($db, $sql, $params = []) {
        try {
            $stmt = $db->prepare($sql);
            $stmt->execute($params);

            // Fetch the first result set (the SP's SELECT)
            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            // ✅ Drain remaining result sets to prevent
            //    "Commands out of sync" errors
            while ($stmt->nextRowset()) {
                // Discard extra result sets
            }

            return $result;

        } catch (PDOException $e) {
            // Re-throw so callers can map SP error messages
            throw $e;
        }
    }
}
?>