<?php

declare(strict_types=1);

namespace App\Services\Security\HttpErrors;

use PDO;
use RuntimeException;

/** Dedicated infrastructure PDOs never resolve or replace the application's active connection. */
class HttpErrorConnectionFactory {

    public function connect(array $settings): PDO {

        $settings = (new \Illuminate\Support\ConfigurationUrlParser)->parseConfiguration($settings);

        if(($settings["driver"] ?? null) !== "mysql") throw new RuntimeException("unsupported_error_database");

        $database = (string) ($settings["database"] ?? "");

        if($database === "" || preg_match("/^[a-zA-Z0-9_]+\$/D", $database) !== 1) throw new RuntimeException("invalid_error_database");

        $socket = $settings["unix_socket"] ?? "";
        $dsn = $socket !== ""
            ? "mysql:unix_socket=".$socket.";dbname=".$database.";charset=utf8mb4"
            : "mysql:host=".($settings["host"] ?? "127.0.0.1").";port=".($settings["port"] ?? "3306").";dbname=".$database.";charset=utf8mb4";

        $options = $settings["options"] ?? [];
        $options[PDO::ATTR_ERRMODE] = PDO::ERRMODE_EXCEPTION;
        $options[PDO::ATTR_PERSISTENT] = false;
        $options[PDO::ATTR_EMULATE_PREPARES] = false;
        $options[PDO::ATTR_TIMEOUT] = max(1, min(5, (int) config("error-persistence.connect_timeout_seconds", 1)));
        $previousReadTimeout = ini_get("mysqlnd.net_read_timeout");

        try {

            // mysqlnd copies the setting into this NEW stream. Restore process state immediately.
            if($previousReadTimeout !== false) {

                $changed = @ini_set("mysqlnd.net_read_timeout", (string) max(1, min(10, (int) config("error-persistence.read_timeout_seconds", 2))));

                if($changed === false) throw new RuntimeException("error_read_timeout_unavailable");

            }

            $pdo = new PDO($dsn, (string) ($settings["username"] ?? ""), (string) ($settings["password"] ?? ""), $options);

        }finally {

            if($previousReadTimeout !== false) @ini_set("mysqlnd.net_read_timeout", $previousReadTimeout);

        }

        $pdo->exec("SET SESSION innodb_lock_wait_timeout=1,lock_wait_timeout=1,time_zone='+00:00'");

        return $pdo;

    }

}
