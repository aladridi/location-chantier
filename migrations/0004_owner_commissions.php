<?php

return static function (PDO $pdo): void {
    foreach (['users', 'rentals'] as $table) {
        if (!$pdo->query("SHOW COLUMNS FROM `$table` LIKE 'commission_basis_points'")->fetchColumn()) {
            $pdo->exec("ALTER TABLE `$table` ADD commission_basis_points SMALLINT UNSIGNED NULL");
        }
    }
};
