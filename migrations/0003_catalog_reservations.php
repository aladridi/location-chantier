<?php

return static function (PDO $pdo): void {
    $pdo->exec('CREATE TABLE IF NOT EXISTS equipment_listings (
        equipment_id INT PRIMARY KEY,
        pickup_location VARCHAR(160) NOT NULL,
        description TEXT NOT NULL,
        published TINYINT(1) NOT NULL DEFAULT 0,
        FOREIGN KEY (equipment_id) REFERENCES equipment (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $pdo->exec('CREATE TABLE IF NOT EXISTS equipment_unavailability (
        id INT AUTO_INCREMENT PRIMARY KEY,
        equipment_id INT NOT NULL,
        start_date DATE NOT NULL,
        end_date DATE NOT NULL,
        INDEX idx_equipment_unavailability_dates (equipment_id, start_date, end_date),
        FOREIGN KEY (equipment_id) REFERENCES equipment (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    if (!$pdo->query("SHOW COLUMNS FROM rentals LIKE 'is_scheduled'")->fetchColumn()) {
        $pdo->exec('ALTER TABLE rentals
            ADD is_scheduled TINYINT(1) NOT NULL DEFAULT 0,
            ADD INDEX idx_rentals_equipment_dates (equipment_id, start_date, end_date)');
    }
};
