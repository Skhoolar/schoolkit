<?php

// Reset the database completely
try {
    $dsn = 'mysql:host=localhost;dbname=schoolkit;charset=utf8mb4';
    $user = 'your_username';
    $pass = 'your_password';
    
    echo "Resetting database...\n";
    
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
    
    // Disable foreign key checks
    $pdo->query("SET FOREIGN_KEY_CHECKS = 0");
    
    // Get all tables
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    
    echo "Dropping " . count($tables) . " existing tables...\n";
    foreach ($tables as $table) {
        echo "  Dropping table: $table\n";
        $pdo->query("DROP TABLE IF EXISTS `$table`");
    }
    
    // Re-enable foreign key checks
    $pdo->query("SET FOREIGN_KEY_CHECKS = 1");
    
    echo "✅ Database reset complete!\n";
    
} catch (Exception $e) {
    echo "❌ Reset failed: " . $e->getMessage() . "\n";
    exit(1);
}