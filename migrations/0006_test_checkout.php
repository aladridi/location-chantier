<?php

return static function (PDO $pdo): void {
    if (!$pdo->query("SHOW COLUMNS FROM rentals LIKE 'test_payment_status'")->fetchColumn()) {
        $pdo->exec("ALTER TABLE rentals
            MODIFY status ENUM('pending','active','overdue','returned','damaged','cancelled') DEFAULT 'pending',
            ADD test_payment_status ENUM('pending','paid','failed') NULL,
            ADD test_payment_expires_at DATETIME NULL");
    }
};
