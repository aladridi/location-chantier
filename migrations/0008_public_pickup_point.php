<?php

return static function (PDO $pdo): void {
    if (!$pdo->query("SHOW COLUMNS FROM equipment_listings LIKE 'publish_pickup_point'")->fetchColumn()) {
        $pdo->exec('ALTER TABLE equipment_listings ADD publish_pickup_point BOOLEAN NOT NULL DEFAULT FALSE');
    }
};
