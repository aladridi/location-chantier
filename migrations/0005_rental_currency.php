<?php

return static function (PDO $pdo): void {
    if (!$pdo->query("SHOW COLUMNS FROM equipment LIKE 'currency'")->fetchColumn()) {
        $pdo->exec("ALTER TABLE equipment ADD currency CHAR(3) NOT NULL DEFAULT 'EUR',
            MODIFY daily_rate DECIMAL(11, 3) NOT NULL");
    }
    if (!$pdo->query("SHOW COLUMNS FROM rentals LIKE 'currency'")->fetchColumn()) {
        $pdo->exec("ALTER TABLE rentals ADD currency CHAR(3) NOT NULL DEFAULT 'EUR',
            MODIFY total_price DECIMAL(11, 3) NOT NULL,
            MODIFY penalty_amount DECIMAL(11, 3) DEFAULT 0.000");
    }
};
