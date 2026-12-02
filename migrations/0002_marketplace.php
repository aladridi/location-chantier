<?php

return static function (PDO $pdo): void {
    foreach (['users', 'categories', 'clients', 'equipment', 'rentals', 'equipment_images'] as $table) {
        $engine = $pdo->query("SELECT ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table'")->fetchColumn();
        if ($engine !== 'InnoDB') {
            $pdo->exec("ALTER TABLE `$table` ENGINE=InnoDB");
        }
    }

    $hasColumn = static function (string $table, string $column) use ($pdo): bool {
        $statement = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $statement->execute([$table, $column]);
        return (bool) $statement->fetchColumn();
    };

    if (!$hasColumn('equipment', 'serial_number')) {
        $pdo->exec('ALTER TABLE equipment ADD serial_number VARCHAR(100) NULL');
    }
    if (!$hasColumn('equipment', 'owner_id')) {
        $pdo->exec('ALTER TABLE equipment ADD owner_id INT NULL,
            ADD CONSTRAINT fk_equipment_owner FOREIGN KEY (owner_id) REFERENCES users (id)');
    }
    if (!$hasColumn('rentals', 'renter_id')) {
        $pdo->exec('ALTER TABLE rentals MODIFY client_id INT NULL, ADD renter_id INT NULL,
            ADD CONSTRAINT fk_rental_renter FOREIGN KEY (renter_id) REFERENCES users (id)');
    }
};
