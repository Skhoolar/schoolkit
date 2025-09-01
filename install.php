<?php

require_once 'schoolkit.php';

// For quick testing - use test database
$config = [
    'db' => [
        'dsn' => 'mysql:host=localhost;dbname=schoolkit;charset=utf8mb4',
        'user' => 'your_username',
        'pass' => 'your_password'
    ],
    'storage_path' => __DIR__ . '/storage'
];

// For local development
/*
$config = [
    'db' => [
        'dsn' => 'mysql:host=localhost;dbname=schoolkit_dev;charset=utf8mb4',
        'user' => 'your_username',
        'pass' => 'your_password'
    ],
    'storage_path' => __DIR__ . '/storage'
];
*/

try {
    $schoolkit = SchoolKit::start($config);
    echo "✅ SchoolKit initialized successfully!\n";
    
    // Test database connection
    $db = $schoolkit->db();
    $result = $db->query("SELECT 1 as test")->fetch();
    if ($result['test'] === 1) {
        echo "✅ Database connection working!\n";
    }
    
    echo "🎉 Installation completed successfully!\n";
} catch (Exception $e) {
    echo "❌ Installation failed: " . $e->getMessage() . "\n";
    exit(1);
}