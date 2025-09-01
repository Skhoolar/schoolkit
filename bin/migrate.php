#!/usr/bin/env php
<?php

declare(strict_types=1);

use Skhoolar\SchoolKit\SchoolKit;

require_once __DIR__ . '/../vendor/autoload.php';

function printUsage(): void
{
    echo "SchoolKit Migration Tool (MySQL only)\n";
    echo "Usage: php bin/migrate.php [options]\n";
    echo "Options:\n";
    echo "  --config <file>    Configuration file (default: config.php)\n";
    echo "  --up               Run pending migrations (default)\n";
    echo "  --status           Show migration status\n";
    echo "  --create <name>    Create a new migration file\n";
    echo "  --help             Show this help message\n";
}

function loadConfig(string $configFile): array
{
    if (!file_exists($configFile)) {
        throw new RuntimeException("Configuration file not found: {$configFile}");
    }

    $config = require $configFile;
    
    if (!is_array($config)) {
        throw new RuntimeException("Configuration file must return an array");
    }

    return $config;
}

function ensureMigrationsTable(SchoolKit $schoolKit): void
{
    $db = $schoolKit->db();
    
    $sql = "CREATE TABLE IF NOT EXISTS `_migrations` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `migration` VARCHAR(255) NOT NULL UNIQUE,
        `batch` INT UNSIGNED NOT NULL,
        `executed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX `idx_batch` (`batch`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->query($sql);
}

function getExecutedMigrations(SchoolKit $schoolKit): array
{
    $db = $schoolKit->db();
    
    try {
        $result = $db->select('_migrations', [], ['columns' => ['migration'], 'order' => ['id' => 'ASC']]);
        return array_column($result, 'migration');
    } catch (Exception $e) {
        // RELIABILITY FIX: Distinguish between table not existing vs other errors
        $errorMessage = $e->getMessage();
        
        // If migrations table doesn't exist, return empty array (first run)
        if (strpos($errorMessage, "Table") !== false && 
            (strpos($errorMessage, "doesn't exist") !== false || strpos($errorMessage, "not found") !== false)) {
            return [];
        }
        
        // For other database errors, we should fail fast instead of silently continuing
        throw new RuntimeException("Failed to get executed migrations: " . $errorMessage);
    }
}

function getMigrationFiles(): array
{
    $migrationPath = __DIR__ . '/../migrations';
    
    if (!is_dir($migrationPath)) {
        return [];
    }

    $files = glob($migrationPath . '/*.{php,sql}', GLOB_BRACE);
    
    if ($files === false) {
        return [];
    }

    $migrations = [];
    foreach ($files as $file) {
        $filename = basename($file);
        if (preg_match('/^\d{3}_/', $filename) || preg_match('/^\d{4}_\d{2}_\d{2}_\d{6}_/', $filename)) {
            $migrations[] = $filename;
        }
    }

    sort($migrations);
    return $migrations;
}

function getPendingMigrations(array $allMigrations, array $executedMigrations): array
{
    return array_diff($allMigrations, $executedMigrations);
}

function runMigration(string $migrationFile, SchoolKit $schoolKit): void
{
    $migrationPath = __DIR__ . '/../migrations/' . $migrationFile;
    
    if (!file_exists($migrationPath)) {
        throw new RuntimeException("Migration file not found: {$migrationFile}");
    }

    $extension = pathinfo($migrationFile, PATHINFO_EXTENSION);
    
    if ($extension === 'sql') {
        runSqlMigration($migrationPath, $schoolKit);
    } elseif ($extension === 'php') {
        runPhpMigration($migrationPath, $schoolKit);
    } else {
        throw new RuntimeException("Unsupported migration file type: {$extension}");
    }

    recordMigration($migrationFile, $schoolKit);
    echo "Executed: {$migrationFile}\n";
}

function runSqlMigration(string $file, SchoolKit $schoolKit): void
{
    $sql = file_get_contents($file);
    
    if ($sql === false) {
        throw new RuntimeException("Failed to read migration file: {$file}");
    }

    // ROBUSTNESS FIX: Use advanced state machine SQL parser for complex SQL
    $statements = parseSqlStatements($sql, $file);

    $db = $schoolKit->db();
    
    foreach ($statements as $statement) {
        try {
            $db->query($statement);
        } catch (Exception $e) {
            throw new RuntimeException("Failed to execute SQL statement in {$file}: " . $e->getMessage() . "\nStatement: " . substr($statement, 0, 200) . "...");
        }
    }
}

/**
 * ROBUSTNESS FIX: Advanced SQL statement parser using state machine
 * Handles all MySQL constructs including:
 * - String literals with semicolons: 'hello; world'
 * - Backtick identifiers: `table; name`
 * - Block comments with embedded semicolons
 * - Line comments: -- comment; with semicolon
 * - Escaped quotes: 'don\'t break'
 * - Custom delimiters: DELIMITER ;;
 * - Stored procedures and triggers
 */
function parseSqlStatements(string $sql, string $filename = ''): array
{
    $statements = [];
    $current = '';
    $position = 0;
    $length = strlen($sql);
    $lineNumber = 1;
    
    // Parser state
    $state = 'NORMAL';
    $quoteChar = '';
    $delimiter = ';';
    $bracketDepth = 0;
    
    while ($position < $length) {
        $char = $sql[$position];
        $next = ($position + 1 < $length) ? $sql[$position + 1] : '';
        $next2 = ($position + 2 < $length) ? $sql[$position + 2] : '';
        
        // Track line numbers for error reporting
        if ($char === "\n") {
            $lineNumber++;
        }
        
        try {
            switch ($state) {
                case 'NORMAL':
                    if ($char === '\'' || $char === '"') {
                        $state = 'QUOTED';
                        $quoteChar = $char;
                        $current .= $char;
                    } elseif ($char === '`') {
                        $state = 'BACKTICK';
                        $current .= $char;
                    } elseif ($char === '/' && $next === '*') {
                        $state = 'BLOCK_COMMENT';
                        $current .= $char . $next;
                        $position++; // Skip next char
                    } elseif ($char === '-' && $next === '-' && ($next2 === ' ' || $next2 === "\t" || $next2 === "\n" || $next2 === '')) {
                        $state = 'LINE_COMMENT';
                        $current .= $char;
                    } elseif ($char === '#') {
                        $state = 'LINE_COMMENT';
                        $current .= $char;
                    } elseif ($char === '(') {
                        $bracketDepth++;
                        $current .= $char;
                    } elseif ($char === ')') {
                        $bracketDepth--;
                        $current .= $char;
                    } elseif (substr($sql, $position, strlen($delimiter)) === $delimiter && $bracketDepth === 0) {
                        // Found statement delimiter at top level
                        $statement = trim($current);
                        if (!empty($statement) && !isCommentOnlyStatement($statement)) {
                            $statements[] = $statement;
                        }
                        $current = '';
                        $position += strlen($delimiter) - 1; // -1 because we'll increment at end of loop
                    } elseif (strtoupper(substr($sql, $position, 9)) === 'DELIMITER') {
                        // Handle DELIMITER statement
                        $delimiterMatch = [];
                        if (preg_match('/DELIMITER\s+([^\s\r\n]+)/i', substr($sql, $position), $delimiterMatch, 0)) {
                            $delimiter = $delimiterMatch[1];
                            $position += strlen($delimiterMatch[0]) - 1;
                            // Don't add DELIMITER statements to output
                        } else {
                            $current .= $char;
                        }
                    } else {
                        $current .= $char;
                    }
                    break;
                    
                case 'QUOTED':
                    $current .= $char;
                    if ($char === $quoteChar) {
                        if ($next === $quoteChar) {
                            // SQL-style escaped quote (double quote)
                            $current .= $next;
                            $position++; // Skip next char
                        } else {
                            // End of quoted string
                            $state = 'NORMAL';
                            $quoteChar = '';
                        }
                    } elseif ($char === '\\' && ($next === $quoteChar || $next === '\\')) {
                        // Backslash escape
                        $current .= $next;
                        $position++; // Skip next char
                    }
                    break;
                    
                case 'BACKTICK':
                    $current .= $char;
                    if ($char === '`') {
                        if ($next === '`') {
                            // Escaped backtick
                            $current .= $next;
                            $position++; // Skip next char
                        } else {
                            // End of backtick identifier
                            $state = 'NORMAL';
                        }
                    }
                    break;
                    
                case 'BLOCK_COMMENT':
                    $current .= $char;
                    if ($char === '*' && $next === '/') {
                        $current .= $next;
                        $position++; // Skip next char
                        $state = 'NORMAL';
                    }
                    break;
                    
                case 'LINE_COMMENT':
                    $current .= $char;
                    if ($char === "\n" || $char === "\r") {
                        $state = 'NORMAL';
                    }
                    break;
            }
        } catch (Exception $e) {
            throw new RuntimeException("SQL parse error in {$filename} at line {$lineNumber}: " . $e->getMessage());
        }
        
        $position++;
    }
    
    // Add final statement if exists
    $statement = trim($current);
    if (!empty($statement) && !isCommentOnlyStatement($statement)) {
        $statements[] = $statement;
    }
    
    // Filter out empty statements
    $statements = array_filter($statements, function($stmt) {
        $trimmed = trim($stmt);
        return !empty($trimmed) && !isCommentOnlyStatement($trimmed);
    });
    
    return array_values($statements);
}

/**
 * Check if a statement contains only comments and whitespace
 */
function isCommentOnlyStatement(string $statement): bool
{
    $lines = explode("\n", $statement);
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if (!empty($trimmed) && 
            !str_starts_with($trimmed, '--') && 
            !str_starts_with($trimmed, '#') &&
            !preg_match('/^\/\*.*\*\/$/', $trimmed)) {
            return false;
        }
    }
    return true;
}

function runPhpMigration(string $file, SchoolKit $schoolKit): void
{
    $migration = require $file;
    
    if (!is_callable($migration)) {
        throw new RuntimeException("PHP migration must return a callable: {$file}");
    }

    $migration($schoolKit);
}

function recordMigration(string $migrationFile, SchoolKit $schoolKit): void
{
    $db = $schoolKit->db();
    
    $lastBatch = $db->query("SELECT MAX(batch) as max_batch FROM `_migrations`")->fetch();
    $batch = ($lastBatch['max_batch'] ?? 0) + 1;
    
    $db->insert('_migrations', [
        'migration' => $migrationFile,
        'batch' => $batch
    ]);
}

function showMigrationStatus(SchoolKit $schoolKit): void
{
    $allMigrations = getMigrationFiles();
    $executedMigrations = getExecutedMigrations($schoolKit);
    $pendingMigrations = getPendingMigrations($allMigrations, $executedMigrations);

    echo "Migration Status:\n";
    echo "================\n";
    
    if (empty($allMigrations)) {
        echo "No migration files found.\n";
        return;
    }

    foreach ($allMigrations as $migration) {
        $status = in_array($migration, $executedMigrations) ? '✓' : '✗';
        echo "{$status} {$migration}\n";
    }

    echo "\nSummary:\n";
    echo "Total migrations: " . count($allMigrations) . "\n";
    echo "Executed: " . count($executedMigrations) . "\n";
    echo "Pending: " . count($pendingMigrations) . "\n";
}

function createMigration(string $name): void
{
    $migrationDir = __DIR__ . '/../migrations';
    
    if (!is_dir($migrationDir)) {
        if (!mkdir($migrationDir, 0755, true)) {
            throw new RuntimeException("Failed to create migrations directory");
        }
    }

    $timestamp = date('Y_m_d_His');
    $filename = "{$timestamp}_{$name}.php";
    $filepath = $migrationDir . '/' . $filename;

    $template = "<?php

declare(strict_types=1);

use Skhoolar\\SchoolKit\\SchoolKit;

/**
 * Migration: {$name}
 * Created: " . date('Y-m-d H:i:s') . "
 */
return function (SchoolKit \$schoolKit): void {
    \$db = \$schoolKit->db();
    
    // Example: Create a table
    // \$db->createTable('example_table', [
    //     'id' => ['type' => 'pk'],
    //     'name' => ['type' => 'varchar', 'length' => 255, 'null' => false],
    //     'created_at' => ['type' => 'datetime', 'default' => 'CURRENT_TIMESTAMP']
    // ]);
    
    // Example: Execute raw SQL
    // \$db->query(\"INSERT INTO example_table (name) VALUES (?)\", ['Initial Record']);
};
";

    if (file_put_contents($filepath, $template) === false) {
        throw new RuntimeException("Failed to create migration file: {$filepath}");
    }

    echo "Created migration: {$filename}\n";
}

// Parse command line arguments
$options = getopt('', ['config:', 'up', 'status', 'create:', 'help']);

if (isset($options['help'])) {
    printUsage();
    exit(0);
}

try {
    $configFile = $options['config'] ?? 'config.php';
    $config = loadConfig($configFile);
    
    // Test database connection early
    try {
        $schoolKit = SchoolKit::start($config);
        $schoolKit->db()->query('SELECT 1');
    } catch (Exception $e) {
        throw new RuntimeException("Database connection failed: " . $e->getMessage());
    }
    ensureMigrationsTable($schoolKit);

    if (isset($options['create'])) {
        $migrationName = $options['create'];
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $migrationName)) {
            throw new InvalidArgumentException("Migration name can only contain letters, numbers, and underscores");
        }
        createMigration($migrationName);
    } elseif (isset($options['status'])) {
        showMigrationStatus($schoolKit);
    } else {
        // Default action: run migrations
        $allMigrations = getMigrationFiles();
        $executedMigrations = getExecutedMigrations($schoolKit);
        $pendingMigrations = getPendingMigrations($allMigrations, $executedMigrations);

        if (empty($pendingMigrations)) {
            echo "No pending migrations.\n";
        } else {
            echo "Running " . count($pendingMigrations) . " pending migration(s):\n";
            
            foreach ($pendingMigrations as $migration) {
                runMigration($migration, $schoolKit);
            }
            
            echo "All migrations completed successfully.\n";
        }
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}