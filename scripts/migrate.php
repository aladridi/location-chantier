<?php

require_once __DIR__ . '/../vendor/autoload.php';

try {
    Dotenv\Dotenv::createImmutable(__DIR__ . '/..')->safeLoad();
    $config = require __DIR__ . '/../config/database.php';
    $location = !empty($config['socket']) && file_exists($config['socket'])
        ? "unix_socket={$config['socket']}"
        : "host={$config['host']};port={$config['port']}";
    $pdo = new PDO(
        "mysql:$location;dbname={$config['database']};charset=utf8mb4",
        $config['username'],
        $config['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $lockName = 'location_migrate_' . sha1($config['database']);
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('Une autre migration est en cours.');
    }

    $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
        version VARCHAR(100) PRIMARY KEY,
        applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB');

    $applied = $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
    $record = $pdo->prepare('INSERT INTO schema_migrations (version) VALUES (?)');
    $files = glob(__DIR__ . '/../migrations/[0-9][0-9][0-9][0-9]_*.{sql,php}', GLOB_BRACE);
    sort($files);

    foreach ($files as $file) {
        $version = basename($file);
        if (in_array($version, $applied, true)) {
            continue;
        }
        if (str_ends_with($file, '.php')) {
            (require $file)($pdo);
        } else {
            $sql = file_get_contents($file);
            if ($sql === false) {
                throw new RuntimeException("Impossible de lire $version.");
            }
            if ($version === '0001_schema.sql'
                && !$pdo->query("SHOW COLLATION WHERE Collation = 'utf8mb4_0900_ai_ci'")->fetchColumn()
            ) {
                $sql = str_replace('utf8mb4_0900_ai_ci', 'utf8mb4_unicode_ci', $sql);
            }
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
                $pdo->exec($statement);
            }
        }
        $record->execute([$version]);
        echo "$version appliquée\n";
    }

    echo "Base à jour.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "Migration impossible : {$error->getMessage()}\n");
    exit(1);
}
