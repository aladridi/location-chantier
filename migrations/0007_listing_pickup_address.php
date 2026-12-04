<?php

return static function (PDO $pdo): void {
    if (!$pdo->query("SHOW COLUMNS FROM equipment_listings LIKE 'pickup_address'")->fetchColumn()) {
        $pdo->exec("ALTER TABLE equipment_listings
            ADD pickup_address VARCHAR(255) NOT NULL DEFAULT '',
            ADD pickup_latitude DECIMAL(9,7) NULL,
            ADD pickup_longitude DECIMAL(10,7) NULL");
    }
};
