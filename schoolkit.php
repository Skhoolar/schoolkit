<?php

declare(strict_types=1);

/**
 * SchoolKit by Skhoolar - Single File Distribution (MySQL only)
 * Generated: 2025-09-01 09:49:37
 * 
 * SchoolKit is a simple, modular micro-framework for building school applications.
 * Requires: PHP 8.2+, ext-pdo, MySQL/MariaDB
 */

// Simple PSR-4 Autoloader for SchoolKit
if (!class_exists('Skhoolar_SchoolKit_SchoolKit')) {
    spl_autoload_register(function ($class) {
        // Only handle our flattened class names
        if (strpos($class, 'Skhoolar_SchoolKit_') !== 0) {
            return;
        }
        // Classes are already loaded in this file
    });
}

// === src/Core/Validate.php ===

class Skhoolar_SchoolKit_Core_Validate
{
    public static function validate(array $data, array $rules): array
    {
        $errors = [];

        foreach ($rules as $field => $fieldRules) {
            $value = $data[$field] ?? null;
            $fieldErrors = [];

            if (is_string($fieldRules)) {
                $fieldRules = explode('|', $fieldRules);
            }

            foreach ($fieldRules as $rule) {
                $ruleError = self::validateRule($value, $rule, $field);
                if ($ruleError !== null) {
                    $fieldErrors[] = $ruleError;
                }
            }

            if (!empty($fieldErrors)) {
                $errors[$field] = $fieldErrors;
            }
        }

        if (!empty($errors)) {
            throw new InvalidArgumentException('Validation failed: ' . json_encode($errors));
        }

        return $data;
    }

    private static function validateRule(mixed $value, string $rule, string $field): ?string
    {
        $ruleParts = explode(':', $rule, 2);
        $ruleName = $ruleParts[0];
        $ruleParam = $ruleParts[1] ?? null;

        switch ($ruleName) {
            case 'required':
                if ($value === null || $value === '' || $value === []) {
                    return "The {$field} field is required.";
                }
                break;

            case 'email':
                if ($value !== null && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    return "The {$field} field must be a valid email address.";
                }
                break;

            case 'string':
                if ($value !== null && !is_string($value)) {
                    return "The {$field} field must be a string.";
                }
                break;

            case 'int':
                if ($value !== null && filter_var($value, FILTER_VALIDATE_INT) === false) {
                    return "The {$field} field must be an integer.";
                }
                break;

            case 'numeric':
                if ($value !== null && !is_numeric($value)) {
                    return "The {$field} field must be numeric.";
                }
                break;

            case 'bool':
                if ($value !== null && !is_bool($value) && !in_array($value, ['0', '1', 0, 1, 'true', 'false'], true)) {
                    return "The {$field} field must be a boolean.";
                }
                break;

            case 'date':
                if ($value !== null && !self::isValidDate($value)) {
                    return "The {$field} field must be a valid date (YYYY-MM-DD).";
                }
                break;

            case 'datetime':
                if ($value !== null && !self::isValidDateTime($value)) {
                    return "The {$field} field must be a valid datetime (YYYY-MM-DD HH:MM:SS).";
                }
                break;

            case 'min':
                if ($ruleParam === null) {
                    throw new InvalidArgumentException('Min rule requires a parameter');
                }
                $min = (int)$ruleParam;
                if (is_string($value) && strlen($value) < $min) {
                    return "The {$field} field must be at least {$min} characters.";
                } elseif (is_numeric($value) && $value < $min) {
                    return "The {$field} field must be at least {$min}.";
                } elseif (is_array($value) && count($value) < $min) {
                    return "The {$field} field must have at least {$min} items.";
                }
                break;

            case 'max':
                if ($ruleParam === null) {
                    throw new InvalidArgumentException('Max rule requires a parameter');
                }
                $max = (int)$ruleParam;
                if (is_string($value) && strlen($value) > $max) {
                    return "The {$field} field must not exceed {$max} characters.";
                } elseif (is_numeric($value) && $value > $max) {
                    return "The {$field} field must not exceed {$max}.";
                } elseif (is_array($value) && count($value) > $max) {
                    return "The {$field} field must not have more than {$max} items.";
                }
                break;

            case 'in':
                if ($ruleParam === null) {
                    throw new InvalidArgumentException('In rule requires a parameter');
                }
                $allowedValues = explode(',', $ruleParam);
                if ($value !== null && !in_array($value, $allowedValues, true)) {
                    $allowed = implode(', ', $allowedValues);
                    return "The {$field} field must be one of: {$allowed}.";
                }
                break;

            default:
                throw new InvalidArgumentException("Unknown validation rule: {$ruleName}");
        }

        return null;
    }

    private static function isValidDate(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        $date = \DateTime::createFromFormat('Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private static function isValidDateTime(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        $datetime = \DateTime::createFromFormat('Y-m-d H:i:s', $value);
        return $datetime !== false && $datetime->format('Y-m-d H:i:s') === $value;
    }
}

// === src/Core/Events.php ===

class Skhoolar_SchoolKit_Core_Events
{
    private array $listeners = [];

    public function on(string $event, callable $callback): void
    {
        if (!isset($this->listeners[$event])) {
            $this->listeners[$event] = [];
        }

        $this->listeners[$event][] = $callback;
    }

    public function emit(string $event, array $payload = []): void
    {
        if (!isset($this->listeners[$event])) {
            return;
        }

        foreach ($this->listeners[$event] as $callback) {
            call_user_func($callback, $payload);
        }
    }

    public function off(string $event, ?callable $callback = null): void
    {
        if (!isset($this->listeners[$event])) {
            return;
        }

        if ($callback === null) {
            unset($this->listeners[$event]);
            return;
        }

        $this->listeners[$event] = array_filter(
            $this->listeners[$event],
            fn($listener) => $listener !== $callback
        );

        if (empty($this->listeners[$event])) {
            unset($this->listeners[$event]);
        }
    }

    public function getListeners(string $event): array
    {
        return $this->listeners[$event] ?? [];
    }

    public function hasListeners(string $event): bool
    {
        return isset($this->listeners[$event]) && !empty($this->listeners[$event]);
    }
}

// === src/Core/DB.php ===

class Skhoolar_SchoolKit_Core_DB
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function get(string $table, array $where): ?array
    {
        $this->validateTableName($table);
        
        if (empty($where)) {
            throw new InvalidArgumentException('WHERE conditions cannot be empty');
        }

        $whereSql = [];
        $params = [];
        
        foreach ($where as $column => $value) {
            $this->validateColumnName($column);
            if ($value === null) {
                $whereSql[] = "`{$column}` IS NULL";
            } else {
                $whereSql[] = "`{$column}` = ?";
                $params[] = $value;
            }
        }

        $sql = "SELECT * FROM `{$table}` WHERE " . implode(' AND ', $whereSql) . " LIMIT 1";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result === false ? null : $result;
        } catch (PDOException $e) {
            throw new RuntimeException('Database query failed: ' . $e->getMessage());
        }
    }

    public function select(string $table, array $where = [], array $opts = []): array
    {
        $this->validateTableName($table);

        $columns = $opts['columns'] ?? '*';
        if (is_array($columns)) {
            foreach ($columns as $column) {
                $this->validateColumnName($column);
            }
            $columns = '`' . implode('`, `', $columns) . '`';
        } else {
            $columns = '*';
        }

        $sql = "SELECT {$columns} FROM `{$table}`";
        $params = [];

        if (!empty($where)) {
            $whereSql = [];
            foreach ($where as $column => $value) {
                $this->validateColumnName($column);
                if ($value === null) {
                    $whereSql[] = "`{$column}` IS NULL";
                } else {
                    $whereSql[] = "`{$column}` = ?";
                    $params[] = $value;
                }
            }
            $sql .= ' WHERE ' . implode(' AND ', $whereSql);
        }

        if (isset($opts['order'])) {
            $orderSql = [];
            foreach ($opts['order'] as $column => $direction) {
                $this->validateColumnName($column);
                if (!in_array(strtoupper($direction), ['ASC', 'DESC'])) {
                    throw new InvalidArgumentException('Order direction must be ASC or DESC');
                }
                $orderSql[] = "`{$column}` {$direction}";
            }
            $sql .= ' ORDER BY ' . implode(', ', $orderSql);
        }

        if (isset($opts['limit'])) {
            $sql .= ' LIMIT ' . (int)$opts['limit'];
            if (isset($opts['offset'])) {
                $sql .= ' OFFSET ' . (int)$opts['offset'];
            }
        }

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new RuntimeException('Database query failed: ' . $e->getMessage());
        }
    }

    public function insert(string $table, array $data): int
    {
        $this->validateTableName($table);
        
        if (empty($data)) {
            throw new InvalidArgumentException('Insert data cannot be empty');
        }

        $columns = array_keys($data);
        foreach ($columns as $column) {
            $this->validateColumnName($column);
        }

        $columnsSql = '`' . implode('`, `', $columns) . '`';
        $placeholders = str_repeat('?,', count($data) - 1) . '?';
        
        $sql = "INSERT INTO `{$table}` ({$columnsSql}) VALUES ({$placeholders})";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(array_values($data));
            return (int)$this->pdo->lastInsertId();
        } catch (PDOException $e) {
            throw new RuntimeException('Database insert failed: ' . $e->getMessage());
        }
    }

    public function update(string $table, array $data, array $where): bool
    {
        $this->validateTableName($table);
        
        if (empty($data)) {
            throw new InvalidArgumentException('Update data cannot be empty');
        }
        
        if (empty($where)) {
            throw new InvalidArgumentException('WHERE conditions cannot be empty');
        }

        $setSql = [];
        $params = [];
        
        foreach ($data as $column => $value) {
            $this->validateColumnName($column);
            $setSql[] = "`{$column}` = ?";
            $params[] = $value;
        }

        $whereSql = [];
        foreach ($where as $column => $value) {
            $this->validateColumnName($column);
            if ($value === null) {
                $whereSql[] = "`{$column}` IS NULL";
            } else {
                $whereSql[] = "`{$column}` = ?";
                $params[] = $value;
            }
        }

        $sql = "UPDATE `{$table}` SET " . implode(', ', $setSql) . " WHERE " . implode(' AND ', $whereSql);

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            throw new RuntimeException('Database update failed: ' . $e->getMessage());
        }
    }

    public function delete(string $table, array $where): bool
    {
        $this->validateTableName($table);
        
        if (empty($where)) {
            throw new InvalidArgumentException('WHERE conditions cannot be empty');
        }

        $whereSql = [];
        $params = [];
        
        foreach ($where as $column => $value) {
            $this->validateColumnName($column);
            if ($value === null) {
                $whereSql[] = "`{$column}` IS NULL";
            } else {
                $whereSql[] = "`{$column}` = ?";
                $params[] = $value;
            }
        }

        $sql = "DELETE FROM `{$table}` WHERE " . implode(' AND ', $whereSql);

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            throw new RuntimeException('Database delete failed: ' . $e->getMessage());
        }
    }

    /**
     * For static DDL only. Never pass user input here; use prepared statements via query()/select()/insert()/update()/delete().
     */
    public function query(string $sql, array $params = []): PDOStatement
    {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $stmt->setFetchMode(PDO::FETCH_ASSOC);
            return $stmt;
        } catch (PDOException $e) {
            throw new RuntimeException('Database query failed: ' . $e->getMessage());
        }
    }

    public function transaction(callable $fn): mixed
    {
        try {
            $this->pdo->beginTransaction();
            $result = $fn($this);
            $this->pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function createTable(string $name, array $columns, array $indexes = [], array $options = []): void
    {
        $this->validateTableName($name);

        if (empty($columns)) {
            throw new InvalidArgumentException('Table columns cannot be empty');
        }

        $columnsSql = [];
        $primaryKeys = [];
        $foreignKeys = [];

        foreach ($columns as $columnName => $columnDef) {
            $this->validateColumnName($columnName);
            $columnSql = $this->buildColumnDefinition($columnName, $columnDef);
            
            if ($columnDef['type'] === 'pk') {
                $primaryKeys[] = $columnName;
            }
            
            if ($columnDef['type'] === 'fk') {
                $foreignKeys[] = $this->buildForeignKeyConstraint($columnName, $columnDef);
            }

            $columnsSql[] = $columnSql;
        }

        foreach ($indexes as $index) {
            $columnsSql[] = $this->buildIndexDefinition($index);
        }

        $columnsSql = array_merge($columnsSql, $foreignKeys);

        $engine = $options['engine'] ?? 'InnoDB';
        $charset = $options['charset'] ?? 'utf8mb4';
        $collate = $options['collate'] ?? 'utf8mb4_unicode_ci';

        $sql = "CREATE TABLE `{$name}` (\n  " . implode(",\n  ", $columnsSql) . "\n) ENGINE={$engine} DEFAULT CHARSET={$charset} COLLATE={$collate}";

        try {
            $this->pdo->exec($sql);
        } catch (PDOException $e) {
            throw new RuntimeException('Create table failed: ' . $e->getMessage());
        }
    }

    private function buildColumnDefinition(string $name, array $def): string
    {
        $sql = "`{$name}` ";

        switch ($def['type']) {
            case 'pk':
                return $sql . 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
            
            case 'int':
                $sql .= 'INT';
                if (isset($def['length'])) {
                    $sql .= "({$def['length']})";
                }
                break;
            
            case 'tinyint':
                $sql .= 'TINYINT';
                if (isset($def['length'])) {
                    $sql .= "({$def['length']})";
                }
                break;
            
            case 'bool':
                $sql .= 'TINYINT(1)';
                break;
            
            case 'varchar':
                $length = $def['length'] ?? 255;
                $sql .= "VARCHAR({$length})";
                break;
            
            case 'text':
                $sql .= 'TEXT';
                break;
            
            case 'decimal':
                if (!isset($def['precision']) || !isset($def['scale'])) {
                    throw new InvalidArgumentException('Decimal columns require precision and scale');
                }
                $sql .= "DECIMAL({$def['precision']},{$def['scale']})";
                break;
            
            case 'date':
                $sql .= 'DATE';
                break;
            
            case 'time':
                $sql .= 'TIME';
                break;
            
            case 'datetime':
                $sql .= 'DATETIME';
                break;
            
            case 'enum':
                if (!isset($def['values']) || !is_array($def['values'])) {
                    throw new InvalidArgumentException('Enum columns require values array');
                }
                $quotedValues = $this->quoteEnumValues($def['values']);
                $sql .= "ENUM(" . implode(",", $quotedValues) . ")";
                break;
            
            case 'fk':
                if (!isset($def['ref'])) {
                    throw new InvalidArgumentException('Foreign key columns require ref');
                }
                $sql .= 'INT UNSIGNED';
                break;
            
            default:
                throw new InvalidArgumentException("Unknown column type: {$def['type']}");
        }

        if (!($def['null'] ?? false)) {
            $sql .= ' NOT NULL';
        }

        if (isset($def['default'])) {
            if ($def['default'] === 'CURRENT_TIMESTAMP') {
                $sql .= ' DEFAULT CURRENT_TIMESTAMP';
            } elseif ($this->isNumericType($def['type']) && is_numeric($def['default'])) {
                $sql .= ' DEFAULT ' . $def['default'];
            } elseif (($def['type'] === 'bool' || $def['type'] === 'tinyint') && in_array($def['default'], [0, 1, '0', '1'], true)) {
                $sql .= ' DEFAULT ' . (int)$def['default'];
            } else {
                $this->validateDefaultValue((string)$def['default']);
                if ($this->isSqlFunction((string)$def['default'])) {
                    $sql .= ' DEFAULT ' . (string)$def['default'];
                } else {
                    // SECURITY FIX: Use PDO::quote() instead of unsafe string replacement
                    $sql .= ' DEFAULT ' . $this->pdo->quote((string)$def['default']);
                }
            }
        }

        if ($def['unique'] ?? false) {
            $sql .= ' UNIQUE';
        }

        return $sql;
    }

    private function buildIndexDefinition(array $index): string
    {
        if (!isset($index['columns']) || !is_array($index['columns'])) {
            throw new InvalidArgumentException('Index requires columns array');
        }

        $columns = '`' . implode('`, `', $index['columns']) . '`';

        switch ($index['type']) {
            case 'primary':
                return "PRIMARY KEY ({$columns})";
            case 'unique':
                return "UNIQUE KEY ({$columns})";
            case 'index':
                return "KEY ({$columns})";
            default:
                throw new InvalidArgumentException("Unknown index type: {$index['type']}");
        }
    }

    private function buildForeignKeyConstraint(string $columnName, array $def): string
    {
        if (!isset($def['ref'])) {
            throw new InvalidArgumentException('Foreign key requires ref');
        }

        $onDelete = $def['on_delete'] ?? 'RESTRICT';
        if (!in_array($onDelete, ['CASCADE', 'SET NULL', 'RESTRICT'])) {
            throw new InvalidArgumentException('Invalid on_delete value');
        }

        $constraintName = $def['name'] ?? $columnName;
        return "CONSTRAINT `fk_{$constraintName}` FOREIGN KEY (`{$columnName}`) REFERENCES {$def['ref']} ON DELETE {$onDelete}";
    }

    private function quoteEnumValues(array $values): array {
        $out = [];
        foreach ($values as $v) {
            if (!is_string($v) || !preg_match('/^[A-Za-z0-9 _\-]{1,32}$/', $v)) {
                throw new \InvalidArgumentException('Invalid ENUM value');
            }
            $out[] = $this->pdo->quote($v);
        }
        return $out;
    }

    private function validateTableName(string $name): void
    {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name)) {
            throw new InvalidArgumentException('Invalid table name');
        }
    }

    public function validateColumnName(string $name): void
    {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name)) {
            throw new InvalidArgumentException('Invalid column name');
        }
    }

    private function isNumericType(string $type): bool
    {
        return in_array($type, ['int', 'integer', 'decimal', 'float', 'double'], true);
    }

    private function isSqlFunction(string $value): bool
    {
        $sqlFunctions = [
            'CURRENT_TIMESTAMP',
            'CURRENT_DATE', 
            'CURRENT_TIME',
            'NOW()',
            'UTC_TIMESTAMP',
            'UTC_DATE',
            'UTC_TIME',
            'UUID()',
            'RAND()',
            'UNIX_TIMESTAMP()'
        ];
        
        return in_array(strtoupper($value), $sqlFunctions);
    }

    private function validateDefaultValue(string $value): void
    {
        // Use consistent function list with isSqlFunction
        if ($this->isSqlFunction($value)) {
            return;
        }
        
        // Allow alphanumeric characters, spaces, common punctuation, and SQL operators for default values
        // This regex allows: letters, numbers, spaces, hyphens, underscores, periods, parentheses, 
        // single quotes (for string literals), commas (for function parameters), colons (for time)
        if (!preg_match('/^[a-zA-Z0-9\s\-_.(),\':\+\-\*\/]*$/', $value)) {
            throw new InvalidArgumentException('Invalid characters in default value');
        }
        
        // Prevent excessively long default values
        if (strlen($value) > 255) {
            throw new InvalidArgumentException('Default value too long (max 255 chars)');
        }
        
        // Basic SQL injection prevention - no suspicious patterns
        $suspiciousPatterns = ['--', '/*', '*/', ';', 'DROP ', 'DELETE ', 'UPDATE ', 'INSERT '];
        $upperValue = strtoupper($value);
        foreach ($suspiciousPatterns as $pattern) {
            if (strpos($upperValue, $pattern) !== false) {
                throw new InvalidArgumentException('Suspicious pattern detected in default value');
            }
        }
    }
}

// === src/Core/Mail.php ===

class Skhoolar_SchoolKit_Core_Mail
{
    private string $storagePath;
    private string $transport;

    public function __construct(string $storagePath, string $transport = 'log')
    {
        $this->storagePath = $storagePath;
        $this->transport = $transport;

        if (!is_dir($this->storagePath)) {
            if (!mkdir($this->storagePath, 0755, true)) {
                throw new RuntimeException("Failed to create storage directory: {$this->storagePath}");
            }
        }
    }

    public function send(array $message): bool
    {
        $this->validateMessage($message);

        switch ($this->transport) {
            case 'log':
                return $this->sendViaLog($message);
            case 'mail':
                return $this->sendViaMail($message);
            default:
                throw new InvalidArgumentException("Unknown mail transport: {$this->transport}");
        }
    }

    public function setTransport(string $transport): void
    {
        if (!in_array($transport, ['log', 'mail'])) {
            throw new InvalidArgumentException("Invalid mail transport: {$transport}");
        }
        $this->transport = $transport;
    }

    private function validateMessage(array $message): void
    {
        if (empty($message['to'])) {
            throw new InvalidArgumentException('Mail message must have a "to" field');
        }

        if (empty($message['subject'])) {
            throw new InvalidArgumentException('Mail message must have a "subject" field');
        }

        if (empty($message['text']) && empty($message['html'])) {
            throw new InvalidArgumentException('Mail message must have either "text" or "html" content');
        }

        if (is_string($message['to'])) {
            if (!filter_var($message['to'], FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Invalid email address in "to" field');
            }
        } elseif (is_array($message['to'])) {
            foreach ($message['to'] as $email) {
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new InvalidArgumentException("Invalid email address: {$email}");
                }
            }
        } else {
            throw new InvalidArgumentException('"to" field must be string or array');
        }
    }

    private function sendViaLog(array $message): bool
    {
        $logFile = $this->storagePath . '/mail.log';
        
        $logEntry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'to' => $message['to'],
            'subject' => $message['subject'],
            'text' => $message['text'] ?? null,
            'html' => $message['html'] ?? null,
            'attachments' => $message['attachments'] ?? []
        ];

        $logLine = json_encode($logEntry, JSON_UNESCAPED_UNICODE) . "\n";

        if (file_put_contents($logFile, $logLine, FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException("Failed to write to mail log: {$logFile}");
        }

        return true;
    }

    private function sendViaMail(array $message): bool
    {
        $to = is_array($message['to']) ? implode(', ', array_map([$this, 'sanitizeHeader'], $message['to'])) : $this->sanitizeHeader($message['to']);
        $subject = $this->sanitizeHeader($message['subject']);
        $body = $message['html'] ?? $message['text'];

        $headers = [];

        if (isset($message['html'])) {
            $headers[] = 'Content-Type: text/html; charset=UTF-8';
        } else {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        }

        $headers[] = 'From: noreply@schoolkit.local';
        $headers[] = 'X-Mailer: SchoolKit';

        $headersString = implode("\r\n", $headers);

        $result = mail($to, $subject, $body, $headersString);

        if (!$result) {
            throw new RuntimeException('Failed to send mail via PHP mail() function');
        }

        return true;
    }

    public function getLogEntries(int $limit = 100): array
    {
        $logFile = $this->storagePath . '/mail.log';

        if (!file_exists($logFile)) {
            return [];
        }

        $lines = file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            throw new RuntimeException("Failed to read mail log: {$logFile}");
        }

        $entries = array_slice(array_reverse($lines), 0, $limit);
        
        return array_map(function($line) {
            $decoded = json_decode($line, true);
            return $decoded ?? ['error' => 'Invalid log entry'];
        }, $entries);
    }

    private function sanitizeHeader(string $header): string
    {
        // Remove CR/LF characters to prevent header injection
        return str_replace(["\r", "\n"], '', $header);
    }

    public function clearLog(): bool
    {
        $logFile = $this->storagePath . '/mail.log';
        
        if (file_exists($logFile)) {
            return unlink($logFile);
        }

        return true;
    }
}

// === src/Core/CSRF.php ===

class Skhoolar_SchoolKit_Core_CSRF
{
    private const TOKEN_LENGTH = 32;
    private const TOKEN_LIFETIME = 3600; // 1 hour
    private array $config;

    public function __construct(array $config = [])
    {
        $this->config = $config;
        
        // Only start sessions for web requests, not CLI
        if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_NONE) {
            if (headers_sent()) {
                // Headers already sent - skip session for this request
                return;
            }
            if (!session_start()) {
                throw new RuntimeException('Failed to start session for CSRF protection');
            }
        }
    }

    public function token(): string
    {
        // For CLI mode or when sessions aren't available, return a dummy token
        if (php_sapi_name() === 'cli' || session_status() === PHP_SESSION_NONE) {
            return bin2hex(random_bytes(self::TOKEN_LENGTH));
        }
        
        $this->cleanExpiredTokens();

        $token = bin2hex(random_bytes(self::TOKEN_LENGTH));
        $timestamp = time();

        if (!isset($_SESSION['_csrf_tokens'])) {
            $_SESSION['_csrf_tokens'] = [];
        }

        $_SESSION['_csrf_tokens'][$token] = $timestamp;

        return $token;
    }

    public function verify(string $token): bool
    {
        if (!isset($_SESSION['_csrf_tokens'])) {
            return false;
        }

        if (!isset($_SESSION['_csrf_tokens'][$token])) {
            return false;
        }

        $timestamp = $_SESSION['_csrf_tokens'][$token];
        
        if (time() - $timestamp > self::TOKEN_LIFETIME) {
            unset($_SESSION['_csrf_tokens'][$token]);
            return false;
        }

        unset($_SESSION['_csrf_tokens'][$token]);
        return true;
    }

    public function verifyAndKeep(string $token): bool
    {
        if (!isset($_SESSION['_csrf_tokens'])) {
            return false;
        }

        if (!isset($_SESSION['_csrf_tokens'][$token])) {
            return false;
        }

        $timestamp = $_SESSION['_csrf_tokens'][$token];
        
        if (time() - $timestamp > self::TOKEN_LIFETIME) {
            unset($_SESSION['_csrf_tokens'][$token]);
            return false;
        }

        return true;
    }

    public function getTokenFromRequest(): ?string
    {
        if (isset($_POST['_token'])) {
            return $_POST['_token'];
        }

        if (isset($_GET['_token'])) {
            return $_GET['_token'];
        }

        $headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];
        $headers = array_change_key_case($headers, CASE_LOWER);
        
        if (isset($headers['x-csrf-token'])) {
            return $headers['x-csrf-token'];
        }

        if (isset($headers['x-xsrf-token'])) {
            return $headers['x-xsrf-token'];
        }

        return null;
    }

    public function validateRequest(): bool
    {
        $token = $this->getTokenFromRequest();
        
        if ($token === null) {
            return false;
        }

        return $this->verify($token);
    }

    public function generateField(): string
    {
        $token = $this->token();
        return '<input type="hidden" name="_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
    }

    public function generateMetaTag(): string
    {
        $token = $this->token();
        return '<meta name="csrf-token" content="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
    }

    private function cleanExpiredTokens(): void
    {
        if (!isset($_SESSION['_csrf_tokens'])) {
            return;
        }

        $currentTime = time();
        $expiredTokens = [];

        foreach ($_SESSION['_csrf_tokens'] as $token => $timestamp) {
            if ($currentTime - $timestamp > self::TOKEN_LIFETIME) {
                $expiredTokens[] = $token;
            }
        }

        foreach ($expiredTokens as $token) {
            unset($_SESSION['_csrf_tokens'][$token]);
        }
    }

    public function clearTokens(): void
    {
        if (isset($_SESSION['_csrf_tokens'])) {
            unset($_SESSION['_csrf_tokens']);
        }
    }

    public function getActiveTokenCount(): int
    {
        $this->cleanExpiredTokens();
        return isset($_SESSION['_csrf_tokens']) ? count($_SESSION['_csrf_tokens']) : 0;
    }

    public function requireValidFromGlobals(): void
    {
        $headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];
        $headers = array_change_key_case($headers, CASE_LOWER);
        $token = $_POST['csrf_token'] ?? $_POST['_token'] ?? $headers['x-csrf-token'] ?? $headers['x-xsrf-token'] ?? null;
        if (!$this->verifyAndKeep((string)($token ?? ''))) {
            throw new \RuntimeException('Invalid CSRF token');
        }
    }
}

// === src/Core/Files.php ===

class Skhoolar_SchoolKit_Core_Files
{
    private string $storagePath;
    private array $config;
    private array $allowedMimeTypes = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'image/svg+xml',
        'text/plain',
        'text/csv',
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    ];
    private int $maxFileSize = 10485760; // 10MB

    public function __construct(string $storagePath, array $config = [])
    {
        $this->storagePath = rtrim($storagePath, '/');
        $this->config = $config;
        
        if (!is_dir($this->storagePath)) {
            if (!mkdir($this->storagePath, 0755, true)) {
                throw new RuntimeException("Failed to create storage directory: {$this->storagePath}");
            }
        }
    }

    public function store(array $uploadedFile, array $options = []): array
    {
        $this->validateUploadedFile($uploadedFile);

        $targetDir = $options['directory'] ?? 'uploads';
        $preserveOriginalName = $options['preserve_name'] ?? false;
        $allowedMimeTypes = $options['allowed_mime_types'] ?? $this->allowedMimeTypes;
        $maxFileSize = $options['max_file_size'] ?? $this->maxFileSize;

        // SECURITY FIX: Prevent path traversal attacks
        $targetDir = $this->sanitizeDirectory($targetDir);

        if ($uploadedFile['size'] > $maxFileSize) {
            throw new InvalidArgumentException("File size exceeds maximum allowed size of {$maxFileSize} bytes");
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($uploadedFile['tmp_name']);

        if (!in_array($mimeType, $allowedMimeTypes)) {
            throw new InvalidArgumentException("File type '{$mimeType}' is not allowed");
        }

        // Additional defense-in-depth validation
        if (!empty($this->config['max_upload_bytes']) && $uploadedFile['size'] > $this->config['max_upload_bytes']) {
            throw new RuntimeException('Uploaded file too large');
        }
        
        if (!empty($this->config['allowed_extensions'])) {
            $ext = strtolower(pathinfo($uploadedFile['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $this->config['allowed_extensions'], true)) {
                throw new RuntimeException('File type not allowed');
            }
        }

        $uploadDir = $this->storagePath . '/' . $targetDir;
        
        // SECURITY FIX: Validate the final path stays within storage boundaries
        $this->validatePathSecurity($uploadDir);
        
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true)) {
                throw new RuntimeException("Failed to create upload directory: {$uploadDir}");
            }
        }

        $originalName = $uploadedFile['name'];
        $extension = pathinfo($originalName, PATHINFO_EXTENSION);

        if ($preserveOriginalName) {
            $filename = $this->sanitizeFilename($originalName);
            $targetPath = $uploadDir . '/' . $filename;
            
            $counter = 1;
            $baseName = pathinfo($filename, PATHINFO_FILENAME);
            
            while (file_exists($targetPath)) {
                $filename = $baseName . "_{$counter}." . $extension;
                $targetPath = $uploadDir . '/' . $filename;
                $counter++;
            }
        } else {
            $filename = $this->generateUniqueFilename($extension);
            $targetPath = $uploadDir . '/' . $filename;
        }

        if (!move_uploaded_file($uploadedFile['tmp_name'], $targetPath)) {
            throw new RuntimeException('Failed to move uploaded file to storage location');
        }

        chmod($targetPath, 0644);

        $relativePath = trim($targetDir, '/') . '/' . $filename;

        return [
            'path' => $relativePath,
            'filename' => $filename,
            'original_name' => $originalName,
            'size' => $uploadedFile['size'],
            'mime' => $mimeType,
            'extension' => $extension,
            'full_path' => $targetPath
        ];
    }

    public function delete(string $path): bool
    {
        if (strpos($path, '..') !== false) {
            throw new InvalidArgumentException('Path cannot contain ".." for security reasons');
        }

        $fullPath = $this->storagePath . '/' . ltrim($path, '/');

        if (!file_exists($fullPath)) {
            return false;
        }

        if (!is_file($fullPath)) {
            throw new InvalidArgumentException('Path does not point to a file');
        }

        if (!unlink($fullPath)) {
            throw new RuntimeException("Failed to delete file: {$path}");
        }

        return true;
    }

    public function exists(string $path): bool
    {
        if (strpos($path, '..') !== false) {
            throw new InvalidArgumentException('Path cannot contain ".." for security reasons');
        }

        $fullPath = $this->storagePath . '/' . ltrim($path, '/');
        return is_file($fullPath);
    }

    public function getFullPath(string $path): string
    {
        if (strpos($path, '..') !== false) {
            throw new InvalidArgumentException('Path cannot contain ".." for security reasons');
        }

        return $this->storagePath . '/' . ltrim($path, '/');
    }

    public function getFileInfo(string $path): array
    {
        $fullPath = $this->getFullPath($path);

        if (!is_file($fullPath)) {
            throw new InvalidArgumentException('File does not exist');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        
        return [
            'path' => $path,
            'full_path' => $fullPath,
            'filename' => basename($path),
            'size' => filesize($fullPath),
            'mime' => $finfo->file($fullPath),
            'modified' => filemtime($fullPath),
            'extension' => pathinfo($path, PATHINFO_EXTENSION)
        ];
    }

    public function createDirectory(string $path): bool
    {
        if (strpos($path, '..') !== false) {
            throw new InvalidArgumentException('Path cannot contain ".." for security reasons');
        }

        $fullPath = $this->storagePath . '/' . ltrim($path, '/');

        if (is_dir($fullPath)) {
            return true;
        }

        return mkdir($fullPath, 0755, true);
    }

    public function setAllowedMimeTypes(array $mimeTypes): void
    {
        $this->allowedMimeTypes = $mimeTypes;
    }

    public function setMaxFileSize(int $bytes): void
    {
        $this->maxFileSize = $bytes;
    }

    private function validateUploadedFile(array $uploadedFile): void
    {
        $requiredKeys = ['name', 'type', 'tmp_name', 'error', 'size'];
        
        foreach ($requiredKeys as $key) {
            if (!isset($uploadedFile[$key])) {
                throw new InvalidArgumentException("Missing required key '{$key}' in uploaded file array");
            }
        }

        if ($uploadedFile['error'] !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException($this->getUploadErrorMessage($uploadedFile['error']));
        }

        if (!is_uploaded_file($uploadedFile['tmp_name'])) {
            throw new InvalidArgumentException('File was not uploaded via HTTP POST');
        }
    }

    private function getUploadErrorMessage(int $error): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE => 'File exceeds upload_max_filesize directive',
            UPLOAD_ERR_FORM_SIZE => 'File exceeds MAX_FILE_SIZE directive',
            UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
            UPLOAD_ERR_EXTENSION => 'File upload stopped by extension',
            default => 'Unknown upload error'
        };
    }

    private function sanitizeFilename(string $filename): string
    {
        $filename = preg_replace('/[^a-zA-Z0-9\-_\.\s]/', '', $filename);
        $filename = preg_replace('/\s+/', '_', $filename);
        $filename = trim($filename, '.-_');
        
        if (empty($filename)) {
            return 'file_' . uniqid();
        }

        return $filename;
    }

    private function generateUniqueFilename(string $extension): string
    {
        $timestamp = date('Y-m-d_H-i-s');
        $random = bin2hex(random_bytes(8));
        
        return $timestamp . '_' . $random . ($extension ? '.' . $extension : '');
    }

    /**
     * SECURITY: Sanitize directory path to prevent path traversal attacks
     */
    private function sanitizeDirectory(string $directory): string
    {
        // Reject any path containing traversal sequences
        if (strpos($directory, '..') !== false || strpos($directory, '..\\') !== false) {
            throw new InvalidArgumentException('Directory path cannot contain ".." sequences for security reasons');
        }
        
        // Reject absolute paths
        if (str_starts_with($directory, '/') || preg_match('/^[a-zA-Z]:/', $directory)) {
            throw new InvalidArgumentException('Directory path cannot be absolute for security reasons');
        }
        
        // Remove any null bytes or control characters
        $directory = preg_replace('/[\x00-\x1F\x7F]/', '', $directory);
        
        // Normalize path separators and clean up
        $directory = str_replace('\\', '/', $directory);
        $directory = trim($directory, '/');
        
        // Ensure directory is not empty after sanitization
        if (empty($directory)) {
            return 'uploads';
        }
        
        return $directory;
    }

    /**
     * SECURITY: Validate that the final resolved path stays within storage boundaries
     */
    private function validatePathSecurity(string $path): void
    {
        $resolvedPath = realpath($path) ?: $path;
        $storageRealPath = realpath($this->storagePath);
        
        // If storage path doesn't exist yet, use the configured path
        if (!$storageRealPath) {
            $storageRealPath = $this->storagePath;
        }
        
        // Ensure the resolved path starts with the storage path
        if (!str_starts_with($resolvedPath, $storageRealPath)) {
            throw new InvalidArgumentException('Path traversal attempt detected - path must stay within storage directory');
        }
    }
}

// === src/Modules/Directory.php ===

// use Skhoolar\SchoolKit\Core\DB;
// use Skhoolar\SchoolKit\Core\Events;
// use Skhoolar\SchoolKit\Core\Validate;

class Skhoolar_SchoolKit_Modules_Directory
{
    private $db;
    private $events;
    private string $storagePath;

    public function __construct($db, $events, string $storagePath)
    {
        $this->db = $db;
        $this->events = $events;
        $this->storagePath = $storagePath;
    }

    // Students
    public function createStudent(array $data): int
    {
        $validated = Skhoolar_SchoolKit_Core_Validate::validate($data, [
            'first_name' => 'required|string|min:1|max:100',
            'last_name' => 'required|string|min:1|max:100',
            'email' => 'email|max:255',
            'grade_level' => 'required|string|max:10',
            'status' => 'in:active,archived',
            'ext_id' => 'string|max:50'
        ]);

        $studentData = [
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'grade_level' => $validated['grade_level'],
            'status' => $validated['status'] ?? 'active',
            'created_at' => date('Y-m-d H:i:s')
        ];

        if (!empty($validated['email'])) {
            $studentData['email'] = $validated['email'];
        }

        if (!empty($validated['ext_id'])) {
            $studentData['ext_id'] = $validated['ext_id'];
        }

        $studentId = $this->db->insert('students', $studentData);

        $this->events->emit('Directory.StudentCreated', [
            'student_id' => $studentId,
            'data' => $studentData
        ]);

        return $studentId;
    }

    public function updateStudent(int $studentId, array $data): bool
    {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Student ID must be positive');
        }

        $allowedFields = ['first_name', 'last_name', 'email', 'grade_level', 'status', 'ext_id'];
        $updateData = array_intersect_key($data, array_flip($allowedFields));

        if (empty($updateData)) {
            return false;
        }

        if (isset($updateData['first_name'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['first_name' => $updateData['first_name']], ['first_name' => 'required|string|min:1|max:100']);
        }

        if (isset($updateData['last_name'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['last_name' => $updateData['last_name']], ['last_name' => 'required|string|min:1|max:100']);
        }

        if (isset($updateData['email'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['email' => $updateData['email']], ['email' => 'email|max:255']);
        }

        if (isset($updateData['grade_level'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['grade_level' => $updateData['grade_level']], ['grade_level' => 'required|string|max:10']);
        }

        if (isset($updateData['status'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['status' => $updateData['status']], ['status' => 'in:active,archived']);
        }

        if (isset($updateData['ext_id'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['ext_id' => $updateData['ext_id']], ['ext_id' => 'string|max:50']);
        }

        $result = $this->db->update('students', $updateData, ['id' => $studentId]);

        if ($result) {
            $this->events->emit('Directory.StudentUpdated', [
                'student_id' => $studentId,
                'data' => $updateData
            ]);
        }

        return $result;
    }

    public function deleteStudent(int $studentId): bool
    {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Student ID must be positive');
        }

        return $this->db->delete('students', ['id' => $studentId]);
    }

    public function getStudent(int $studentId): ?array
    {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Student ID must be positive');
        }

        return $this->db->get('students', ['id' => $studentId]);
    }

    public function findStudents(array $filters = [], array $opts = []): array
    {
        $where = [];
        $params = [];

        if (isset($filters['grade_level'])) {
            $where[] = 'grade_level = ?';
            $params[] = $filters['grade_level'];
        }

        if (isset($filters['status'])) {
            if (!in_array($filters['status'], ['active', 'archived'])) {
                throw new InvalidArgumentException('Status must be active or archived');
            }
            $where[] = 'status = ?';
            $params[] = $filters['status'];
        }

        if (isset($filters['ext_id'])) {
            $where[] = 'ext_id = ?';
            $params[] = $filters['ext_id'];
        }

        if (isset($filters['q']) && !empty($filters['q'])) {
            $where[] = '(first_name LIKE ? OR last_name LIKE ? OR email LIKE ?)';
            $searchTerm = '%' . $filters['q'] . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        $sql = 'SELECT ';
        
        if (isset($opts['columns'])) {
            if (is_array($opts['columns'])) {
                foreach ($opts['columns'] as $column) {
                    $this->db->validateColumnName($column);
                }
                $sql .= '`' . implode('`, `', $opts['columns']) . '`';
            } else {
                throw new InvalidArgumentException('Columns option must be an array');
            }
        } else {
            $sql .= '*';
        }
        
        $sql .= ' FROM `students`';

        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        if (isset($opts['order'])) {
            $orderSql = [];
            foreach ($opts['order'] as $column => $direction) {
                $this->db->validateColumnName($column);
                if (!in_array(strtoupper($direction), ['ASC', 'DESC'])) {
                    throw new InvalidArgumentException('Order direction must be ASC or DESC');
                }
                $orderSql[] = "`{$column}` {$direction}";
            }
            $sql .= ' ORDER BY ' . implode(', ', $orderSql);
        }

        if (isset($opts['limit'])) {
            $sql .= ' LIMIT ' . (int)$opts['limit'];
        }

        return $this->db->query($sql, $params)->fetchAll();
    }

    public function importStudentsCSV(string $csvPath, array $map): array
    {
        if (!file_exists($csvPath)) {
            throw new InvalidArgumentException('CSV file not found');
        }

        $requiredFields = ['first_name', 'last_name', 'grade_level'];
        foreach ($requiredFields as $field) {
            if (!isset($map[$field])) {
                throw new InvalidArgumentException("Missing required field mapping: {$field}");
            }
        }

        $inserted = 0;
        $updated = 0;
        $errors = 0;
        $errorSamples = [];

        $handle = fopen($csvPath, 'r');
        if (!$handle) {
            throw new RuntimeException('Failed to open CSV file');
        }

        $headers = fgetcsv($handle);
        if (!$headers) {
            fclose($handle);
            throw new RuntimeException('CSV file appears to be empty');
        }

        while (($row = fgetcsv($handle)) !== false) {
            try {
                $data = [];
                foreach ($map as $field => $csvColumn) {
                    $columnIndex = array_search($csvColumn, $headers);
                    if ($columnIndex !== false && isset($row[$columnIndex])) {
                        $data[$field] = trim($row[$columnIndex]);
                    }
                }

                if (empty($data['first_name']) || empty($data['last_name']) || empty($data['grade_level'])) {
                    $errors++;
                    continue;
                }

                $existingStudent = null;
                if (!empty($data['ext_id'])) {
                    $existingStudent = $this->db->get('students', ['ext_id' => $data['ext_id']]);
                } elseif (!empty($data['email'])) {
                    $existingStudent = $this->db->get('students', ['email' => $data['email']]);
                }

                if ($existingStudent) {
                    $this->updateStudent($existingStudent['id'], $data);
                    $updated++;
                } else {
                    $this->createStudent($data);
                    $inserted++;
                }
            } catch (InvalidArgumentException $e) {
                // RELIABILITY FIX: Handle validation errors (bad data in CSV)
                $errors++;
                if (count($errorSamples) < 5) {
                    $errorSamples[] = "Validation error: " . $e->getMessage();
                }
            } catch (RuntimeException $e) {
                // RELIABILITY FIX: Handle database/system errors
                $errorMessage = $e->getMessage();
                
                // Critical database errors should fail the entire import
                if (strpos($errorMessage, 'Database') !== false || 
                    strpos($errorMessage, 'connection') !== false ||
                    strpos($errorMessage, 'timeout') !== false) {
                    fclose($handle);
                    throw new RuntimeException("Critical database error during import: " . $errorMessage);
                }
                
                // Other runtime errors can be logged and continue
                $errors++;
                if (count($errorSamples) < 5) {
                    $errorSamples[] = "Runtime error: " . $errorMessage;
                }
            } catch (\Exception $e) {
                // RELIABILITY FIX: Log unexpected errors but continue processing
                error_log("Unexpected error in student import: " . $e->getMessage());
                $errors++;
                if (count($errorSamples) < 5) {
                    $errorSamples[] = "Unexpected error: " . $e->getMessage();
                }
            }
        }

        fclose($handle);

        return [
            'inserted' => $inserted,
            'updated' => $updated,
            'errors' => $errors,
            'samples' => $errorSamples
        ];
    }

    public function exportStudentsCSV(array $filters = []): string
    {
        $students = $this->findStudents($filters);
        
        $timestamp = date('Y-m-d_H-i-s');
        $filename = "students_export_{$timestamp}.csv";
        $filepath = $this->storagePath . '/' . $filename;

        $handle = fopen($filepath, 'w');
        if (!$handle) {
            throw new RuntimeException('Failed to create export file');
        }

        $headers = ['id', 'first_name', 'last_name', 'email', 'grade_level', 'status', 'ext_id', 'created_at'];
        fputcsv($handle, $headers);

        foreach ($students as $student) {
            fputcsv($handle, [
                $student['id'] ?? '',
                $student['first_name'] ?? '',
                $student['last_name'] ?? '',
                $student['email'] ?? '',
                $student['grade_level'] ?? '',
                $student['status'] ?? '',
                $student['ext_id'] ?? '',
                $student['created_at'] ?? ''
            ]);
        }

        fclose($handle);
        return $filepath;
    }

    public function promoteGrade(string $from, string $to): array
    {
        $count = $this->db->query(
            'UPDATE `students` SET `grade_level` = ? WHERE `grade_level` = ? AND `status` = "active"',
            [$to, $from]
        )->rowCount();

        return ['count' => $count];
    }

    public function archiveStudentsByGrade(string $graduatingGrade): array
    {
        $count = $this->db->query(
            'UPDATE `students` SET `status` = "archived" WHERE `grade_level` = ? AND `status` = "active"',
            [$graduatingGrade]
        )->rowCount();
        
        return ['count' => $count];
    }

    // Guardians
    public function createGuardian(array $data): int
    {
        $validated = Skhoolar_SchoolKit_Core_Validate::validate($data, [
            'first_name' => 'required|string|min:1|max:100',
            'last_name' => 'required|string|min:1|max:100',
            'email' => 'required|email|max:255',
            'phone' => 'string|max:20'
        ]);

        $guardianData = [
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'email' => $validated['email']
        ];

        if (!empty($validated['phone'])) {
            $guardianData['phone'] = $validated['phone'];
        }

        return $this->db->insert('guardians', $guardianData);
    }

    public function updateGuardian(int $guardianId, array $data): bool
    {
        if ($guardianId <= 0) {
            throw new InvalidArgumentException('Guardian ID must be positive');
        }

        $allowedFields = ['first_name', 'last_name', 'email', 'phone'];
        $updateData = array_intersect_key($data, array_flip($allowedFields));

        if (empty($updateData)) {
            return false;
        }

        if (isset($updateData['first_name'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['first_name' => $updateData['first_name']], ['first_name' => 'required|string|min:1|max:100']);
        }

        if (isset($updateData['last_name'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['last_name' => $updateData['last_name']], ['last_name' => 'required|string|min:1|max:100']);
        }

        if (isset($updateData['email'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['email' => $updateData['email']], ['email' => 'required|email|max:255']);
        }

        if (isset($updateData['phone'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['phone' => $updateData['phone']], ['phone' => 'string|max:20']);
        }

        return $this->db->update('guardians', $updateData, ['id' => $guardianId]);
    }

    public function linkGuardian(int $studentId, int $guardianId, string $relationship = 'guardian'): bool
    {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Student ID must be positive');
        }

        if ($guardianId <= 0) {
            throw new InvalidArgumentException('Guardian ID must be positive');
        }

        Skhoolar_SchoolKit_Core_Validate::validate(['relationship' => $relationship], ['relationship' => 'required|string|max:40']);

        try {
            $this->db->insert('student_guardians', [
                'student_id' => $studentId,
                'guardian_id' => $guardianId,
                'relationship' => $relationship
            ]);

            $this->events->emit('Directory.GuardianLinked', [
                'student_id' => $studentId,
                'guardian_id' => $guardianId,
                'relationship' => $relationship
            ]);

            return true;
        } catch (RuntimeException $e) {
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return false;
            }
            throw $e;
        }
    }

    public function unlinkGuardian(int $studentId, int $guardianId): bool
    {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Student ID must be positive');
        }

        if ($guardianId <= 0) {
            throw new InvalidArgumentException('Guardian ID must be positive');
        }

        return $this->db->delete('student_guardians', [
            'student_id' => $studentId,
            'guardian_id' => $guardianId
        ]);
    }

    public function guardianContacts(int $studentId): array
    {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Student ID must be positive');
        }

        $sql = 'SELECT g.id as guardian_id, 
                       CONCAT(g.first_name, " ", g.last_name) as name,
                       g.email, 
                       g.phone, 
                       sg.relationship
                FROM guardians g
                INNER JOIN student_guardians sg ON g.id = sg.guardian_id
                WHERE sg.student_id = ?
                ORDER BY sg.relationship, g.last_name, g.first_name';

        return $this->db->query($sql, [$studentId])->fetchAll();
    }

    public function getGuardians(array $filters = []): array
    {
        $where = [];
        $params = [];

        if (isset($filters['email'])) {
            $where[] = 'email = ?';
            $params[] = $filters['email'];
        }

        if (isset($filters['phone'])) {
            $where[] = 'phone = ?';
            $params[] = $filters['phone'];
        }

        if (isset($filters['q']) && !empty($filters['q'])) {
            $where[] = '(first_name LIKE ? OR last_name LIKE ? OR email LIKE ?)';
            $searchTerm = '%' . $filters['q'] . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        $sql = 'SELECT * FROM guardians';

        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $sql .= ' ORDER BY last_name, first_name';

        return $this->db->query($sql, $params)->fetchAll();
    }

    // Staff
    public function createStaff(array $data): int
    {
        $validated = Skhoolar_SchoolKit_Core_Validate::validate($data, [
            'first_name' => 'required|string|min:1|max:100',
            'last_name' => 'required|string|min:1|max:100',
            'email' => 'required|email|max:255',
            'role' => 'required|string|max:100'
        ]);

        return $this->db->insert('staff', $validated);
    }

    public function updateStaff(int $staffId, array $data): bool
    {
        if ($staffId <= 0) {
            throw new InvalidArgumentException('Staff ID must be positive');
        }

        $allowedFields = ['first_name', 'last_name', 'email', 'role'];
        $updateData = array_intersect_key($data, array_flip($allowedFields));

        if (empty($updateData)) {
            return false;
        }

        if (isset($updateData['first_name'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['first_name' => $updateData['first_name']], ['first_name' => 'required|string|min:1|max:100']);
        }

        if (isset($updateData['last_name'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['last_name' => $updateData['last_name']], ['last_name' => 'required|string|min:1|max:100']);
        }

        if (isset($updateData['email'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['email' => $updateData['email']], ['email' => 'required|email|max:255']);
        }

        if (isset($updateData['role'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['role' => $updateData['role']], ['role' => 'required|string|max:100']);
        }

        return $this->db->update('staff', $updateData, ['id' => $staffId]);
    }

    public function findStaffByEmail(string $email): ?array
    {
        Skhoolar_SchoolKit_Core_Validate::validate(['email' => $email], ['email' => 'required|email']);
        return $this->db->get('staff', ['email' => $email]);
    }

    public function listStaff(array $filters = [], array $opts = []): array
    {
        $where = [];
        $params = [];

        if (isset($filters['role'])) {
            $where[] = 'role = ?';
            $params[] = $filters['role'];
        }

        if (isset($filters['q']) && !empty($filters['q'])) {
            $where[] = '(first_name LIKE ? OR last_name LIKE ? OR email LIKE ?)';
            $searchTerm = '%' . $filters['q'] . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        $sql = 'SELECT * FROM staff';

        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        if (isset($opts['order'])) {
            $orderSql = [];
            foreach ($opts['order'] as $column => $direction) {
                $this->db->validateColumnName($column);
                if (!in_array(strtoupper($direction), ['ASC', 'DESC'])) {
                    throw new InvalidArgumentException('Order direction must be ASC or DESC');
                }
                $orderSql[] = "`{$column}` {$direction}";
            }
            $sql .= ' ORDER BY ' . implode(', ', $orderSql);
        } else {
            $sql .= ' ORDER BY last_name, first_name';
        }

        if (isset($opts['limit'])) {
            $sql .= ' LIMIT ' . (int)$opts['limit'];
        }

        return $this->db->query($sql, $params)->fetchAll();
    }

    // Classes/Enrollments
    public function createClass(array $data): int
    {
        $validated = Skhoolar_SchoolKit_Core_Validate::validate($data, [
            'code' => 'required|string|max:20',
            'name' => 'required|string|max:255',
            'grade' => 'required|string|max:10',
            'homeroom_teacher_id' => 'int',
            'room' => 'string|max:50'
        ]);

        $classData = [
            'code' => $validated['code'],
            'name' => $validated['name'],
            'grade' => $validated['grade']
        ];

        if (!empty($validated['homeroom_teacher_id'])) {
            $classData['homeroom_teacher_id'] = $validated['homeroom_teacher_id'];
        }

        if (!empty($validated['room'])) {
            $classData['room'] = $validated['room'];
        }

        return $this->db->insert('classes', $classData);
    }

    public function updateClass(int $classId, array $data): bool
    {
        if ($classId <= 0) {
            throw new InvalidArgumentException('Class ID must be positive');
        }

        $allowedFields = ['code', 'name', 'grade', 'homeroom_teacher_id', 'room'];
        $updateData = array_intersect_key($data, array_flip($allowedFields));

        if (empty($updateData)) {
            return false;
        }

        if (isset($updateData['code'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['code' => $updateData['code']], ['code' => 'required|string|max:20']);
        }

        if (isset($updateData['name'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['name' => $updateData['name']], ['name' => 'required|string|max:255']);
        }

        if (isset($updateData['grade'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['grade' => $updateData['grade']], ['grade' => 'required|string|max:10']);
        }

        if (isset($updateData['homeroom_teacher_id'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['homeroom_teacher_id' => $updateData['homeroom_teacher_id']], ['homeroom_teacher_id' => 'int']);
        }

        if (isset($updateData['room'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['room' => $updateData['room']], ['room' => 'string|max:50']);
        }

        return $this->db->update('classes', $updateData, ['id' => $classId]);
    }

    public function deleteClass(int $classId): bool
    {
        if ($classId <= 0) {
            throw new InvalidArgumentException('Class ID must be positive');
        }

        $enrollmentCount = $this->db->query(
            'SELECT COUNT(*) as count FROM enrollments WHERE class_id = ?',
            [$classId]
        )->fetch();

        if ($enrollmentCount['count'] > 0) {
            throw new RuntimeException('Cannot delete class with existing enrollments');
        }

        return $this->db->delete('classes', ['id' => $classId]);
    }

    public function getClass(int $classId): ?array
    {
        if ($classId <= 0) {
            throw new InvalidArgumentException('Class ID must be positive');
        }

        return $this->db->get('classes', ['id' => $classId]);
    }

    public function classRoster(int $classId): array
    {
        if ($classId <= 0) {
            throw new InvalidArgumentException('Class ID must be positive');
        }

        $sql = 'SELECT s.id, s.first_name, s.last_name, s.email, s.grade_level, s.status
                FROM students s
                INNER JOIN enrollments e ON s.id = e.student_id
                WHERE e.class_id = ?
                ORDER BY s.last_name, s.first_name';

        return $this->db->query($sql, [$classId])->fetchAll();
    }

    public function assignStudentToClass(int $classId, int $studentId): bool
    {
        if ($classId <= 0) {
            throw new InvalidArgumentException('Class ID must be positive');
        }

        if ($studentId <= 0) {
            throw new InvalidArgumentException('Student ID must be positive');
        }

        try {
            $this->db->insert('enrollments', [
                'class_id' => $classId,
                'student_id' => $studentId
            ]);

            $this->events->emit('Directory.Enrolled', [
                'class_id' => $classId,
                'student_id' => $studentId
            ]);

            return true;
        } catch (RuntimeException $e) {
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return false;
            }
            throw $e;
        }
    }

    public function removeStudentFromClass(int $classId, int $studentId): bool
    {
        if ($classId <= 0) {
            throw new InvalidArgumentException('Class ID must be positive');
        }

        if ($studentId <= 0) {
            throw new InvalidArgumentException('Student ID must be positive');
        }

        return $this->db->delete('enrollments', [
            'class_id' => $classId,
            'student_id' => $studentId
        ]);
    }

    public function classesByGrade(string $grade): array
    {
        return $this->db->select('classes', ['grade' => $grade], ['order' => ['name' => 'ASC']]);
    }

    public function teacherClasses(int $staffId): array
    {
        if ($staffId <= 0) {
            throw new InvalidArgumentException('Staff ID must be positive');
        }

        return $this->db->select('classes', ['homeroom_teacher_id' => $staffId], ['order' => ['name' => 'ASC']]);
    }
}

// === src/Modules/PTC.php ===

// use Skhoolar\SchoolKit\Core\DB;
// use Skhoolar\SchoolKit\Core\Events;
// use Skhoolar\SchoolKit\Core\Validate;

class Skhoolar_SchoolKit_Modules_PTC
{
    private $db;
    private $events;
    private string $storagePath;

    public function __construct($db, $events, string $storagePath)
    {
        $this->db = $db;
        $this->events = $events;
        $this->storagePath = $storagePath;
    }

    public function createSlots(
        int $teacherId, 
        string $date, 
        string $startTime, 
        string $endTime, 
        int $slotMinutes, 
        int $capacity = 1, 
        ?string $location = null
    ): int {
        if ($teacherId <= 0) {
            throw new InvalidArgumentException('Teacher ID must be positive');
        }

        if ($slotMinutes <= 0 || $slotMinutes > 480) {
            throw new InvalidArgumentException('Slot minutes must be between 1 and 480');
        }

        if ($capacity <= 0) {
            throw new InvalidArgumentException('Capacity must be positive');
        }

        Skhoolar_SchoolKit_Core_Validate::validate([
            'date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime
        ], [
            'date' => 'required|date',
            'start_time' => 'required|string',
            'end_time' => 'required|string'
        ]);

        if ($location !== null) {
            Skhoolar_SchoolKit_Core_Validate::validate(['location' => $location], ['location' => 'string|max:120']);
        }

        $startDateTime = new DateTime($date . ' ' . $startTime);
        $endDateTime = new DateTime($date . ' ' . $endTime);

        if ($startDateTime >= $endDateTime) {
            throw new InvalidArgumentException('Start time must be before end time');
        }

        $slotsCreated = 0;
        $currentSlot = clone $startDateTime;

        while ($currentSlot < $endDateTime) {
            $slotEnd = clone $currentSlot;
            $slotEnd->modify("+{$slotMinutes} minutes");

            if ($slotEnd > $endDateTime) {
                break;
            }

            $slotData = [
                'teacher_id' => $teacherId,
                'date' => $date,
                'starts_at' => $currentSlot->format('Y-m-d H:i:s'),
                'ends_at' => $slotEnd->format('Y-m-d H:i:s'),
                'capacity' => $capacity,
                'blocked' => 0
            ];

            if ($location !== null) {
                $slotData['location'] = $location;
            }

            $slotId = $this->db->insert('ptc_slots', $slotData);
            
            $this->events->emit('PTC.SlotCreated', [
                'slot_id' => $slotId,
                'teacher_id' => $teacherId,
                'starts_at' => $currentSlot->format('Y-m-d H:i:s'),
                'ends_at' => $slotEnd->format('Y-m-d H:i:s')
            ]);

            $slotsCreated++;
            $currentSlot = clone $slotEnd;
        }

        return $slotsCreated;
    }

    public function listSlots(array $filters = [], array $opts = []): array
    {
        $where = [];
        $params = [];

        if (isset($filters['teacher_id'])) {
            if ($filters['teacher_id'] <= 0) {
                throw new InvalidArgumentException('Teacher ID must be positive');
            }
            $where[] = 'teacher_id = ?';
            $params[] = $filters['teacher_id'];
        }

        if (isset($filters['date'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['date' => $filters['date']], ['date' => 'required|date']);
            $where[] = 'date = ?';
            $params[] = $filters['date'];
        }

        if (isset($filters['from'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['from' => $filters['from']], ['from' => 'required|datetime']);
            $where[] = 'starts_at >= ?';
            $params[] = $filters['from'];
        }

        if (isset($filters['to'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['to' => $filters['to']], ['to' => 'required|datetime']);
            $where[] = 'ends_at <= ?';
            $params[] = $filters['to'];
        }

        if (isset($filters['blocked'])) {
            if (!in_array($filters['blocked'], [0, 1], true)) {
                throw new InvalidArgumentException('Blocked filter must be 0 or 1');
            }
            $where[] = 'blocked = ?';
            $params[] = $filters['blocked'];
        }

        $sql = 'SELECT * FROM ptc_slots';

        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        if (isset($opts['order'])) {
            $orderSql = [];
            foreach ($opts['order'] as $column => $direction) {
                $this->db->validateColumnName($column);
                if (!in_array(strtoupper($direction), ['ASC', 'DESC'])) {
                    throw new InvalidArgumentException('Order direction must be ASC or DESC');
                }
                $orderSql[] = "`{$column}` {$direction}";
            }
            $sql .= ' ORDER BY ' . implode(', ', $orderSql);
        } else {
            $sql .= ' ORDER BY date ASC, starts_at ASC';
        }

        if (isset($opts['limit'])) {
            $sql .= ' LIMIT ' . (int)$opts['limit'];
        }

        return $this->db->query($sql, $params)->fetchAll();
    }

    public function deleteSlot(int $slotId): bool
    {
        if ($slotId <= 0) {
            throw new InvalidArgumentException('Slot ID must be positive');
        }

        $bookingCount = $this->db->query(
            'SELECT COUNT(*) as count FROM ptc_bookings WHERE slot_id = ? AND status = "confirmed"',
            [$slotId]
        )->fetch();

        if ($bookingCount['count'] > 0) {
            throw new RuntimeException('Cannot delete slot with confirmed bookings');
        }

        return $this->db->delete('ptc_slots', ['id' => $slotId]);
    }

    public function blockSlot(int $slotId): bool
    {
        if ($slotId <= 0) {
            throw new InvalidArgumentException('Slot ID must be positive');
        }

        return $this->db->update('ptc_slots', ['blocked' => 1], ['id' => $slotId]);
    }

    public function unblockSlot(int $slotId): bool
    {
        if ($slotId <= 0) {
            throw new InvalidArgumentException('Slot ID must be positive');
        }

        return $this->db->update('ptc_slots', ['blocked' => 0], ['id' => $slotId]);
    }

    public function createBreak(int $teacherId, string $date, string $startsAt, string $endsAt): int
    {
        if ($teacherId <= 0) {
            throw new InvalidArgumentException('Teacher ID must be positive');
        }

        Skhoolar_SchoolKit_Core_Validate::validate([
            'date' => $date,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt
        ], [
            'date' => 'required|date',
            'starts_at' => 'required|datetime',
            'ends_at' => 'required|datetime'
        ]);

        $startDateTime = new DateTime($startsAt);
        $endDateTime = new DateTime($endsAt);

        if ($startDateTime >= $endDateTime) {
            throw new InvalidArgumentException('Start time must be before end time');
        }

        $overlappingSlots = $this->db->query(
            'SELECT id FROM ptc_slots 
             WHERE teacher_id = ? 
             AND date = ? 
             AND blocked = 0
             AND ((starts_at < ? AND ends_at > ?) OR (starts_at < ? AND ends_at > ?) OR (starts_at >= ? AND ends_at <= ?) OR (starts_at <= ? AND ends_at >= ?))',
            [
                $teacherId,
                $date,
                $endsAt, $startsAt,
                $startsAt, $endsAt,
                $startsAt, $endsAt,
                $startsAt, $endsAt
            ]
        )->fetchAll();

        $affectedCount = count($overlappingSlots);

        foreach ($overlappingSlots as $slot) {
            $this->blockSlot($slot['id']);
        }

        $this->events->emit('PTC.BreakCreated', [
            'teacher_id' => $teacherId,
            'date' => $date,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'affected_slots' => $affectedCount
        ]);

        return $affectedCount;
    }

    public function book(int $slotId, int $studentId, string $guardianName, string $guardianEmail, ?string $notes = null): int
    {
        if ($slotId <= 0) {
            throw new InvalidArgumentException('Slot ID must be positive');
        }

        if ($studentId <= 0) {
            throw new InvalidArgumentException('Student ID must be positive');
        }

        Skhoolar_SchoolKit_Core_Validate::validate([
            'guardian_name' => $guardianName,
            'guardian_email' => $guardianEmail
        ], [
            'guardian_name' => 'required|string|min:1|max:120',
            'guardian_email' => 'required|email|max:190'
        ]);

        if ($notes !== null) {
            Skhoolar_SchoolKit_Core_Validate::validate(['notes' => $notes], ['notes' => 'string']);
        }

        $slot = $this->db->get('ptc_slots', ['id' => $slotId]);
        if (!$slot) {
            throw new InvalidArgumentException('Slot not found');
        }

        if ($slot['blocked']) {
            throw new RuntimeException('Cannot book blocked slot');
        }

        $existingBookings = $this->db->query(
            'SELECT COUNT(*) as count FROM ptc_bookings WHERE slot_id = ? AND status = "confirmed"',
            [$slotId]
        )->fetch();

        if ($existingBookings['count'] >= $slot['capacity']) {
            throw new RuntimeException('Slot is at full capacity');
        }

        $bookingData = [
            'slot_id' => $slotId,
            'student_id' => $studentId,
            'guardian_name' => $guardianName,
            'guardian_email' => $guardianEmail,
            'status' => 'confirmed',
            'created_at' => date('Y-m-d H:i:s')
        ];

        if ($notes !== null) {
            $bookingData['notes'] = $notes;
        }

        $bookingId = $this->db->insert('ptc_bookings', $bookingData);

        $this->events->emit('PTC.Booked', [
            'booking_id' => $bookingId,
            'slot_id' => $slotId,
            'student_id' => $studentId,
            'guardian_email' => $guardianEmail
        ]);

        return $bookingId;
    }

    public function cancel(int $bookingId): bool
    {
        if ($bookingId <= 0) {
            throw new InvalidArgumentException('Booking ID must be positive');
        }

        $booking = $this->db->get('ptc_bookings', ['id' => $bookingId]);
        if (!$booking) {
            return false;
        }

        $result = $this->db->update('ptc_bookings', ['status' => 'cancelled'], ['id' => $bookingId]);

        if ($result) {
            $this->events->emit('PTC.Cancelled', [
                'booking_id' => $bookingId,
                'slot_id' => $booking['slot_id'],
                'student_id' => $booking['student_id']
            ]);
        }

        return $result;
    }

    public function getBooking(int $bookingId): ?array
    {
        if ($bookingId <= 0) {
            throw new InvalidArgumentException('Booking ID must be positive');
        }

        return $this->db->get('ptc_bookings', ['id' => $bookingId]);
    }

    public function bookingsForTeacherDay(int $teacherId, string $date): array
    {
        if ($teacherId <= 0) {
            throw new InvalidArgumentException('Teacher ID must be positive');
        }

        Skhoolar_SchoolKit_Core_Validate::validate(['date' => $date], ['date' => 'required|date']);

        $sql = 'SELECT b.*, s.starts_at, s.ends_at, s.location, st.first_name, st.last_name
                FROM ptc_bookings b
                INNER JOIN ptc_slots s ON b.slot_id = s.id
                LEFT JOIN students st ON b.student_id = st.id
                WHERE s.teacher_id = ? AND s.date = ? AND b.status = "confirmed"
                ORDER BY s.starts_at ASC';

        return $this->db->query($sql, [$teacherId, $date])->fetchAll();
    }

    public function bookingsForGuardian(string $email): array
    {
        Skhoolar_SchoolKit_Core_Validate::validate(['email' => $email], ['email' => 'required|email']);

        $sql = 'SELECT b.*, s.date, s.starts_at, s.ends_at, s.location, s.teacher_id,
                       st.first_name as student_first_name, st.last_name as student_last_name,
                       staff.first_name as teacher_first_name, staff.last_name as teacher_last_name
                FROM ptc_bookings b
                INNER JOIN ptc_slots s ON b.slot_id = s.id
                LEFT JOIN students st ON b.student_id = st.id
                LEFT JOIN staff ON s.teacher_id = staff.id
                WHERE b.guardian_email = ? AND b.status = "confirmed"
                ORDER BY s.date ASC, s.starts_at ASC';

        return $this->db->query($sql, [$email])->fetchAll();
    }

    public function availableSlotsForGuardian(int $guardianId): array
    {
        if ($guardianId <= 0) {
            throw new InvalidArgumentException('Guardian ID must be positive');
        }

        $studentIds = $this->db->query(
            'SELECT student_id FROM student_guardians WHERE guardian_id = ?',
            [$guardianId]
        )->fetchAll();

        if (empty($studentIds)) {
            return [];
        }

        $studentIdArray = array_column($studentIds, 'student_id');
        
        // Validate all student IDs are positive integers
        foreach ($studentIdArray as $studentId) {
            if (!is_int($studentId) || $studentId <= 0) {
                throw new InvalidArgumentException('Invalid student ID');
            }
        }
        
        $placeholders = implode(',', array_fill(0, count($studentIdArray), '?'));

        $sql = "SELECT s.*, staff.first_name as teacher_first_name, staff.last_name as teacher_last_name,
                       COALESCE(booking_counts.booked_count, 0) as booked_count
                FROM ptc_slots s
                LEFT JOIN staff ON s.teacher_id = staff.id
                LEFT JOIN (
                    SELECT slot_id, COUNT(*) as booked_count 
                    FROM ptc_bookings 
                    WHERE status = 'confirmed' 
                    GROUP BY slot_id
                ) booking_counts ON s.id = booking_counts.slot_id
                WHERE s.blocked = 0 
                AND s.starts_at > NOW()
                AND s.id NOT IN (
                    SELECT DISTINCT b.slot_id 
                    FROM ptc_bookings b 
                    WHERE b.student_id IN ({$placeholders}) 
                    AND b.status = 'confirmed'
                )
                AND COALESCE(booking_counts.booked_count, 0) < s.capacity
                ORDER BY s.date ASC, s.starts_at ASC";

        return $this->db->query($sql, $studentIdArray)->fetchAll();
    }

    public function icsForTeacherDay(int $teacherId, string $date): string
    {
        if ($teacherId <= 0) {
            throw new InvalidArgumentException('Teacher ID must be positive');
        }

        Skhoolar_SchoolKit_Core_Validate::validate(['date' => $date], ['date' => 'required|date']);

        $bookings = $this->bookingsForTeacherDay($teacherId, $date);
        $teacher = $this->db->get('staff', ['id' => $teacherId]);

        if (!$teacher) {
            throw new RuntimeException('Teacher not found');
        }

        $icsContent = "BEGIN:VCALENDAR\r\n";
        $icsContent .= "VERSION:2.0\r\n";
        $icsContent .= "PRODID:-//SchoolKit//PTC Scheduler//EN\r\n";
        $icsContent .= "CALSCALE:GREGORIAN\r\n";

        foreach ($bookings as $booking) {
            $startTime = new DateTime($booking['starts_at'], new DateTimeZone('UTC'));
            $endTime = new DateTime($booking['ends_at'], new DateTimeZone('UTC'));

            $icsContent .= "BEGIN:VEVENT\r\n";
            $icsContent .= "UID:" . md5($booking['id'] . $booking['slot_id']) . "@schoolkit.local\r\n";
            $icsContent .= "DTSTART:" . $startTime->format('Ymd\THis\Z') . "\r\n";
            $icsContent .= "DTEND:" . $endTime->format('Ymd\THis\Z') . "\r\n";
            $icsContent .= "SUMMARY:PTC - " . $booking['guardian_name'] . "\r\n";
            
            $description = "Parent-Teacher Conference\\n";
            $description .= "Student: " . ($booking['first_name'] ?? '') . " " . ($booking['last_name'] ?? '') . "\\n";
            $description .= "Guardian: " . $booking['guardian_name'] . "\\n";
            $description .= "Email: " . $booking['guardian_email'] . "\\n";
            
            if (!empty($booking['notes'])) {
                $description .= "Notes: " . str_replace(["\r\n", "\n", "\r"], "\\n", $booking['notes']) . "\\n";
            }
            
            $icsContent .= "DESCRIPTION:" . $description . "\r\n";
            
            if (!empty($booking['location'])) {
                $icsContent .= "LOCATION:" . $booking['location'] . "\r\n";
            }
            
            $icsContent .= "STATUS:CONFIRMED\r\n";
            $icsContent .= "END:VEVENT\r\n";
        }

        $icsContent .= "END:VCALENDAR\r\n";

        $filename = "ptc_schedule_{$teacherId}_{$date}.ics";
        $filepath = $this->storagePath . '/' . $filename;

        if (file_put_contents($filepath, $icsContent) === false) {
            throw new RuntimeException('Failed to create ICS file');
        }

        return $filepath;
    }

    public function teacherDailySchedule(int $teacherId, string $date): array
    {
        if ($teacherId <= 0) {
            throw new InvalidArgumentException('Teacher ID must be positive');
        }

        Skhoolar_SchoolKit_Core_Validate::validate(['date' => $date], ['date' => 'required|date']);

        $sql = 'SELECT s.id as slot_id, s.starts_at, s.ends_at, s.capacity, s.location, s.blocked,
                       (SELECT COUNT(*) FROM ptc_bookings b WHERE b.slot_id = s.id AND b.status = "confirmed") as booked_count,
                       GROUP_CONCAT(
                           CONCAT(b.guardian_name, " (", st.first_name, " ", st.last_name, ")")
                           ORDER BY b.created_at ASC
                           SEPARATOR "; "
                       ) as bookings_summary
                FROM ptc_slots s
                LEFT JOIN ptc_bookings b ON s.id = b.slot_id AND b.status = "confirmed"
                LEFT JOIN students st ON b.student_id = st.id
                WHERE s.teacher_id = ? AND s.date = ?
                GROUP BY s.id, s.starts_at, s.ends_at, s.capacity, s.location, s.blocked
                ORDER BY s.starts_at ASC';

        $slots = $this->db->query($sql, [$teacherId, $date])->fetchAll();

        foreach ($slots as &$slot) {
            $slot['available'] = !$slot['blocked'] && $slot['booked_count'] < $slot['capacity'];
            $slot['status'] = $slot['blocked'] ? 'blocked' : 
                            ($slot['booked_count'] >= $slot['capacity'] ? 'full' : 'available');
        }

        return $slots;
    }
}

// === src/Modules/ASA.php ===

// use Skhoolar\SchoolKit\Core\DB;
// use Skhoolar\SchoolKit\Core\Events;
// use Skhoolar\SchoolKit\Core\Validate;

class Skhoolar_SchoolKit_Modules_ASA
{
    private $db;
    private $events;
    private string $storagePath;

    public function __construct($db, $events, string $storagePath)
    {
        $this->db = $db;
        $this->events = $events;
        $this->storagePath = $storagePath;
    }

    // Activities
    public function createActivity(array $data): int
    {
        $validated = Skhoolar_SchoolKit_Core_Validate::validate($data, [
            'title' => 'required|string|min:1|max:120',
            'season' => 'required|string|min:1|max:40',
            'day_of_week' => 'required|int|min:0|max:6',
            'start_time' => 'required|string',
            'end_time' => 'required|string',
            'location' => 'string|max:120',
            'capacity' => 'required|int|min:1',
            'fee' => 'numeric|min:0',
            'archived' => 'in:0,1'
        ]);

        if (!preg_match('/^\d{2}:\d{2}:\d{2}$/', $validated['start_time'])) {
            throw new InvalidArgumentException('Start time must be in HH:MM:SS format');
        }

        if (!preg_match('/^\d{2}:\d{2}:\d{2}$/', $validated['end_time'])) {
            throw new InvalidArgumentException('End time must be in HH:MM:SS format');
        }

        $activityData = [
            'title' => $validated['title'],
            'season' => $validated['season'],
            'day_of_week' => $validated['day_of_week'],
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'capacity' => $validated['capacity'],
            'archived' => $validated['archived'] ?? 0
        ];

        if (!empty($validated['location'])) {
            $activityData['location'] = $validated['location'];
        }

        if (isset($validated['fee'])) {
            $activityData['fee'] = number_format((float)$validated['fee'], 2, '.', '');
        }

        return $this->db->insert('activities', $activityData);
    }

    public function updateActivity(int $activityId, array $data): bool
    {
        if ($activityId <= 0) {
            throw new InvalidArgumentException('Activity ID must be positive');
        }

        $allowedFields = ['title', 'season', 'day_of_week', 'start_time', 'end_time', 'location', 'capacity', 'fee', 'archived'];
        $updateData = array_intersect_key($data, array_flip($allowedFields));

        if (empty($updateData)) {
            return false;
        }

        if (isset($updateData['title'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['title' => $updateData['title']], ['title' => 'required|string|min:1|max:120']);
        }

        if (isset($updateData['season'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['season' => $updateData['season']], ['season' => 'required|string|min:1|max:40']);
        }

        if (isset($updateData['day_of_week'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['day_of_week' => $updateData['day_of_week']], ['day_of_week' => 'required|int|min:0|max:6']);
        }

        if (isset($updateData['start_time'])) {
            if (!preg_match('/^\d{2}:\d{2}:\d{2}$/', $updateData['start_time'])) {
                throw new InvalidArgumentException('Start time must be in HH:MM:SS format');
            }
        }

        if (isset($updateData['end_time'])) {
            if (!preg_match('/^\d{2}:\d{2}:\d{2}$/', $updateData['end_time'])) {
                throw new InvalidArgumentException('End time must be in HH:MM:SS format');
            }
        }

        if (isset($updateData['location'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['location' => $updateData['location']], ['location' => 'string|max:120']);
        }

        if (isset($updateData['capacity'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['capacity' => $updateData['capacity']], ['capacity' => 'required|int|min:1']);
        }

        if (isset($updateData['fee'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['fee' => $updateData['fee']], ['fee' => 'numeric|min:0']);
            $updateData['fee'] = number_format((float)$updateData['fee'], 2, '.', '');
        }

        if (isset($updateData['archived'])) {
            Skhoolar_SchoolKit_Core_Validate::validate(['archived' => $updateData['archived']], ['archived' => 'in:0,1']);
        }

        return $this->db->update('activities', $updateData, ['id' => $activityId]);
    }

    public function archiveActivity(int $activityId): bool
    {
        if ($activityId <= 0) {
            throw new InvalidArgumentException('Activity ID must be positive');
        }

        return $this->db->update('activities', ['archived' => 1], ['id' => $activityId]);
    }

    public function listActivities(array $filters = [], array $opts = []): array
    {
        $where = [];
        $params = [];

        if (isset($filters['season'])) {
            $where[] = 'season = ?';
            $params[] = $filters['season'];
        }

        if (isset($filters['archived'])) {
            if (!in_array($filters['archived'], [0, 1], true)) {
                throw new InvalidArgumentException('Archived filter must be 0 or 1');
            }
            $where[] = 'archived = ?';
            $params[] = $filters['archived'];
        }

        $sql = 'SELECT * FROM activities';

        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        if (isset($opts['order'])) {
            $orderSql = [];
            foreach ($opts['order'] as $column => $direction) {
                $this->db->validateColumnName($column);
                if (!in_array(strtoupper($direction), ['ASC', 'DESC'])) {
                    throw new InvalidArgumentException('Order direction must be ASC or DESC');
                }
                $orderSql[] = "`{$column}` {$direction}";
            }
            $sql .= ' ORDER BY ' . implode(', ', $orderSql);
        } else {
            $sql .= ' ORDER BY title ASC';
        }

        if (isset($opts['limit'])) {
            $sql .= ' LIMIT ' . (int)$opts['limit'];
        }

        return $this->db->query($sql, $params)->fetchAll();
    }

    // Staffing
    public function assignStaff(int $activityId, int $staffId, string $role = 'coach'): bool
    {
        if ($activityId <= 0) {
            throw new InvalidArgumentException('Activity ID must be positive');
        }

        if ($staffId <= 0) {
            throw new InvalidArgumentException('Staff ID must be positive');
        }

        Skhoolar_SchoolKit_Core_Validate::validate(['role' => $role], ['role' => 'required|string|max:40']);

        try {
            $this->db->insert('activity_staff', [
                'activity_id' => $activityId,
                'staff_id' => $staffId,
                'role' => $role
            ]);
            return true;
        } catch (RuntimeException $e) {
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return false;
            }
            throw $e;
        }
    }

    public function listActivityStaff(int $activityId): array
    {
        if ($activityId <= 0) {
            throw new InvalidArgumentException('Activity ID must be positive');
        }

        $sql = 'SELECT s.id, s.first_name, s.last_name, s.email, s.role as staff_role, ass.role as activity_role
                FROM activity_staff ass
                INNER JOIN staff s ON ass.staff_id = s.id
                WHERE ass.activity_id = ?
                ORDER BY s.last_name, s.first_name';

        return $this->db->query($sql, [$activityId])->fetchAll();
    }

    public function removeStaff(int $activityId, int $staffId): bool
    {
        if ($activityId <= 0) {
            throw new InvalidArgumentException('Activity ID must be positive');
        }

        if ($staffId <= 0) {
            throw new InvalidArgumentException('Staff ID must be positive');
        }

        return $this->db->delete('activity_staff', [
            'activity_id' => $activityId,
            'staff_id' => $staffId
        ]);
    }

    // Registration
    public function register(int $activityId, int $studentId): array
    {
        if ($activityId <= 0) {
            throw new InvalidArgumentException('Activity ID must be positive');
        }

        if ($studentId <= 0) {
            throw new InvalidArgumentException('Student ID must be positive');
        }

        $activity = $this->db->get('activities', ['id' => $activityId]);
        if (!$activity) {
            throw new InvalidArgumentException('Activity not found');
        }

        if ($activity['archived']) {
            throw new RuntimeException('Cannot register for archived activity');
        }

        $existingReg = $this->db->get('registrations', [
            'activity_id' => $activityId,
            'student_id' => $studentId
        ]);

        if ($existingReg && in_array($existingReg['status'], ['confirmed', 'waitlisted', 'pending'])) {
            throw new RuntimeException('Student already registered for this activity');
        }

        // Use transaction to prevent race condition between capacity check and insert
        $registrationId = null;
        $status = null;
        $waitlistPosition = null;
        
        $this->db->transaction(function() use ($activityId, $studentId, $activity, &$registrationId, &$status, &$waitlistPosition) {
            // Lock the activity row to prevent concurrent capacity checks
            $confirmedCount = $this->db->query(
                'SELECT COUNT(*) as count FROM registrations WHERE activity_id = ? AND status = "confirmed" FOR UPDATE',
                [$activityId]
            )->fetch();

            $status = 'confirmed';
            $waitlistPosition = null;

            if ($confirmedCount['count'] >= $activity['capacity']) {
                $status = 'waitlisted';
                $lastWaitlistPos = $this->db->query(
                    'SELECT COALESCE(MAX(waitlist_position), 0) as max_pos FROM registrations WHERE activity_id = ? AND status = "waitlisted"',
                    [$activityId]
                )->fetch();
                $waitlistPosition = $lastWaitlistPos['max_pos'] + 1;
            }

            $registrationData = [
                'activity_id' => $activityId,
                'student_id' => $studentId,
                'status' => $status,
                'paid_amount' => '0.00',
                'created_at' => date('Y-m-d H:i:s')
            ];

            if ($waitlistPosition !== null) {
                $registrationData['waitlist_position'] = $waitlistPosition;
            }

            $registrationId = $this->db->insert('registrations', $registrationData);
        });

        if ($status === 'confirmed') {
            $this->events->emit('ASA.Registered', [
                'registration_id' => $registrationId,
                'activity_id' => $activityId,
                'student_id' => $studentId
            ]);
        } else {
            $this->events->emit('ASA.Waitlisted', [
                'registration_id' => $registrationId,
                'activity_id' => $activityId,
                'student_id' => $studentId,
                'waitlist_position' => $waitlistPosition
            ]);
        }

        return [
            'registrationId' => $registrationId,
            'status' => $status,
            'waitlist_position' => $waitlistPosition
        ];
    }

    public function cancelRegistration(int $registrationId): bool
    {
        if ($registrationId <= 0) {
            throw new InvalidArgumentException('Registration ID must be positive');
        }

        $registration = $this->db->get('registrations', ['id' => $registrationId]);
        if (!$registration) {
            return false;
        }

        $result = $this->db->update('registrations', ['status' => 'cancelled'], ['id' => $registrationId]);

        if ($result) {
            $this->events->emit('ASA.Cancelled', [
                'registration_id' => $registrationId,
                'activity_id' => $registration['activity_id'],
                'student_id' => $registration['student_id']
            ]);

            if ($registration['status'] === 'confirmed') {
                $this->promoteFromWaitlist($registration['activity_id']);
            }
        }

        return $result;
    }

    public function registrations(int $activityId, array $opts = []): array
    {
        if ($activityId <= 0) {
            throw new InvalidArgumentException('Activity ID must be positive');
        }

        $where = ['r.activity_id = ?'];
        $params = [$activityId];

        if (isset($opts['status'])) {
            $validStatuses = ['pending', 'confirmed', 'waitlisted', 'cancelled'];
            if (!in_array($opts['status'], $validStatuses)) {
                throw new InvalidArgumentException('Invalid status filter');
            }
            $where[] = 'r.status = ?';
            $params[] = $opts['status'];
        }

        $sql = 'SELECT r.*, s.first_name, s.last_name, s.grade_level
                FROM registrations r
                INNER JOIN students s ON r.student_id = s.id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY 
                    CASE r.status 
                        WHEN "confirmed" THEN 1 
                        WHEN "waitlisted" THEN 2 
                        WHEN "pending" THEN 3 
                        WHEN "cancelled" THEN 4 
                    END,
                    r.waitlist_position ASC,
                    r.created_at ASC';

        return $this->db->query($sql, $params)->fetchAll();
    }

    public function markAttendance(int $activityId, string $date, int $studentId, bool $present): bool
    {
        if ($activityId <= 0) {
            throw new InvalidArgumentException('Activity ID must be positive');
        }

        if ($studentId <= 0) {
            throw new InvalidArgumentException('Student ID must be positive');
        }

        Skhoolar_SchoolKit_Core_Validate::validate(['date' => $date], ['date' => 'required|date']);

        $attendanceData = [
            'activity_id' => $activityId,
            'date' => $date,
            'student_id' => $studentId,
            'present' => $present ? 1 : 0
        ];

        try {
            $this->db->insert('attendance', $attendanceData);
        } catch (RuntimeException $e) {
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                $this->db->update('attendance', 
                    ['present' => $present ? 1 : 0],
                    [
                        'activity_id' => $activityId,
                        'date' => $date,
                        'student_id' => $studentId
                    ]
                );
            } else {
                throw $e;
            }
        }

        $this->events->emit('ASA.AttendanceMarked', [
            'activity_id' => $activityId,
            'date' => $date,
            'student_id' => $studentId,
            'present' => $present
        ]);

        return true;
    }

    public function attendanceSheet(int $activityId, string $date): array
    {
        if ($activityId <= 0) {
            throw new InvalidArgumentException('Activity ID must be positive');
        }

        Skhoolar_SchoolKit_Core_Validate::validate(['date' => $date], ['date' => 'required|date']);

        $sql = 'SELECT s.id as student_id, s.first_name, s.last_name, s.grade_level,
                       COALESCE(a.present, 0) as present
                FROM registrations r
                INNER JOIN students s ON r.student_id = s.id
                LEFT JOIN attendance a ON a.activity_id = r.activity_id 
                    AND a.student_id = r.student_id 
                    AND a.date = ?
                WHERE r.activity_id = ? AND r.status = "confirmed"
                ORDER BY s.last_name, s.first_name';

        return $this->db->query($sql, [$date, $activityId])->fetchAll();
    }

    public function isFull(int $activityId): bool
    {
        if ($activityId <= 0) {
            throw new InvalidArgumentException('Activity ID must be positive');
        }

        $activity = $this->db->get('activities', ['id' => $activityId]);
        if (!$activity) {
            throw new InvalidArgumentException('Activity not found');
        }

        $confirmedCount = $this->db->query(
            'SELECT COUNT(*) as count FROM registrations WHERE activity_id = ? AND status = "confirmed"',
            [$activityId]
        )->fetch();

        return $confirmedCount['count'] >= $activity['capacity'];
    }

    public function promoteFromWaitlist(int $activityId, ?int $studentId = null): ?int
    {
        if ($activityId <= 0) {
            throw new InvalidArgumentException('Activity ID must be positive');
        }

        if ($this->isFull($activityId)) {
            return null;
        }

        $sql = 'SELECT id FROM registrations 
                WHERE activity_id = ? AND status = "waitlisted"';
        $params = [$activityId];

        if ($studentId !== null) {
            $sql .= ' AND student_id = ?';
            $params[] = $studentId;
        }

        $sql .= ' ORDER BY waitlist_position ASC LIMIT 1';

        $waitlistReg = $this->db->query($sql, $params)->fetch();

        if (!$waitlistReg) {
            return null;
        }

        $this->db->update('registrations', [
            'status' => 'confirmed',
            'waitlist_position' => null
        ], ['id' => $waitlistReg['id']]);

        $registration = $this->db->get('registrations', ['id' => $waitlistReg['id']]);

        $this->events->emit('ASA.WaitlistPromoted', [
            'registration_id' => $waitlistReg['id'],
            'activity_id' => $activityId,
            'student_id' => $registration['student_id']
        ]);

        return $waitlistReg['id'];
    }

    // Payments/Exports
    public function recordPayment(int $registrationId, float $amount): bool
    {
        if ($registrationId <= 0) {
            throw new InvalidArgumentException('Registration ID must be positive');
        }

        if ($amount < 0) {
            throw new InvalidArgumentException('Payment amount cannot be negative');
        }

        $registration = $this->db->get('registrations', ['id' => $registrationId]);
        if (!$registration) {
            throw new InvalidArgumentException('Registration not found');
        }

        $newAmount = (float)$registration['paid_amount'] + $amount;
        $result = $this->db->update('registrations', [
            'paid_amount' => number_format($newAmount, 2, '.', '')
        ], ['id' => $registrationId]);

        if ($result) {
            $this->events->emit('ASA.PaymentRecorded', [
                'registration_id' => $registrationId,
                'amount' => $amount,
                'total_paid' => $newAmount
            ]);
        }

        return $result;
    }

    public function exportRosterCSV(int $activityId): string
    {
        if ($activityId <= 0) {
            throw new InvalidArgumentException('Activity ID must be positive');
        }

        $activity = $this->db->get('activities', ['id' => $activityId]);
        if (!$activity) {
            throw new InvalidArgumentException('Activity not found');
        }

        $registrations = $this->registrations($activityId, ['status' => 'confirmed']);

        $timestamp = date('Y-m-d_H-i-s');
        $filename = "asa_roster_{$activityId}_{$timestamp}.csv";
        $filepath = $this->storagePath . '/' . $filename;

        $handle = fopen($filepath, 'w');
        if (!$handle) {
            throw new RuntimeException('Failed to create export file');
        }

        $headers = ['student_id', 'first_name', 'last_name', 'grade_level', 'paid_amount', 'registered_at'];
        fputcsv($handle, $headers);

        foreach ($registrations as $reg) {
            fputcsv($handle, [
                $reg['student_id'],
                $reg['first_name'] ?? '',
                $reg['last_name'] ?? '',
                $reg['grade_level'] ?? '',
                $reg['paid_amount'] ?? '0.00',
                $reg['created_at'] ?? ''
            ]);
        }

        fclose($handle);
        return $filepath;
    }

    public function exportAttendanceCSV(int $activityId, string $from, string $to): string
    {
        if ($activityId <= 0) {
            throw new InvalidArgumentException('Activity ID must be positive');
        }

        Skhoolar_SchoolKit_Core_Validate::validate(['from' => $from, 'to' => $to], [
            'from' => 'required|date',
            'to' => 'required|date'
        ]);

        $activity = $this->db->get('activities', ['id' => $activityId]);
        if (!$activity) {
            throw new InvalidArgumentException('Activity not found');
        }

        $sql = 'SELECT s.id as student_id, s.first_name, s.last_name, s.grade_level,
                       a.date, a.present
                FROM registrations r
                INNER JOIN students s ON r.student_id = s.id
                LEFT JOIN attendance a ON a.activity_id = r.activity_id 
                    AND a.student_id = r.student_id 
                    AND a.date BETWEEN ? AND ?
                WHERE r.activity_id = ? AND r.status = "confirmed"
                ORDER BY s.last_name, s.first_name, a.date';

        $records = $this->db->query($sql, [$from, $to, $activityId])->fetchAll();

        $timestamp = date('Y-m-d_H-i-s');
        $filename = "asa_attendance_{$activityId}_{$from}_to_{$to}_{$timestamp}.csv";
        $filepath = $this->storagePath . '/' . $filename;

        $handle = fopen($filepath, 'w');
        if (!$handle) {
            throw new RuntimeException('Failed to create export file');
        }

        $headers = ['student_id', 'first_name', 'last_name', 'grade_level', 'date', 'present'];
        fputcsv($handle, $headers);

        foreach ($records as $record) {
            fputcsv($handle, [
                $record['student_id'],
                $record['first_name'] ?? '',
                $record['last_name'] ?? '',
                $record['grade_level'] ?? '',
                $record['date'] ?? '',
                $record['present'] ? 'Yes' : 'No'
            ]);
        }

        fclose($handle);
        return $filepath;
    }
}

// === src/Modules/Messaging.php ===

// use Skhoolar\SchoolKit\Core\DB;
// use Skhoolar\SchoolKit\Core\Events;
// use Skhoolar\SchoolKit\Core\Mail;
// use Skhoolar\SchoolKit\Core\Validate;

class Skhoolar_SchoolKit_Modules_Messaging
{
    private $db;
    private $events;
    private $mail;

    public function __construct($db, $events, $mail)
    {
        $this->db = $db;
        $this->events = $events;
        $this->mail = $mail;
    }

    // Templates
    public function createTemplate(
        string $name, 
        string $subject, 
        ?string $bodyHtml = null, 
        ?string $bodyText = null, 
        ?int $createdBy = null
    ): int {
        Skhoolar_SchoolKit_Core_Validate::validate([
            'name' => $name,
            'subject' => $subject
        ], [
            'name' => 'required|string|min:1|max:120',
            'subject' => 'required|string|min:1|max:190'
        ]);

        if ($bodyHtml === null && $bodyText === null) {
            throw new InvalidArgumentException('Template must have either HTML or text body');
        }

        if ($createdBy !== null && $createdBy <= 0) {
            throw new InvalidArgumentException('Created by must be positive');
        }

        $templateData = [
            'name' => $name,
            'subject' => $subject,
            'created_at' => date('Y-m-d H:i:s')
        ];

        if ($bodyHtml !== null) {
            $templateData['body_html'] = $bodyHtml;
        }

        if ($bodyText !== null) {
            $templateData['body_text'] = $bodyText;
        }

        if ($createdBy !== null) {
            $templateData['created_by'] = $createdBy;
        }

        return $this->db->insert('message_templates', $templateData);
    }

    public function listTemplates(array $filters = []): array
    {
        $where = [];
        $params = [];

        if (isset($filters['created_by'])) {
            if ($filters['created_by'] <= 0) {
                throw new InvalidArgumentException('Created by must be positive');
            }
            $where[] = 'created_by = ?';
            $params[] = $filters['created_by'];
        }

        if (isset($filters['name']) && !empty($filters['name'])) {
            $where[] = 'name LIKE ?';
            $params[] = '%' . $filters['name'] . '%';
        }

        $sql = 'SELECT * FROM message_templates';

        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $sql .= ' ORDER BY name ASC';

        return $this->db->query($sql, $params)->fetchAll();
    }

    public function deleteTemplate(int $templateId): bool
    {
        if ($templateId <= 0) {
            throw new InvalidArgumentException('Template ID must be positive');
        }

        return $this->db->delete('message_templates', ['id' => $templateId]);
    }

    // Compose
    public function create(array $data): int
    {
        $validated = Skhoolar_SchoolKit_Core_Validate::validate($data, [
            'subject' => 'required|string|min:1|max:190',
            'body_html' => 'string',
            'body_text' => 'string',
            'created_by' => 'int|min:1',
            'send_at' => 'datetime'
        ]);

        if (empty($validated['body_html']) && empty($validated['body_text'])) {
            throw new InvalidArgumentException('Message must have either HTML or text body');
        }

        $messageData = [
            'subject' => $validated['subject'],
            'created_at' => date('Y-m-d H:i:s')
        ];

        if (!empty($validated['body_html'])) {
            $messageData['body_html'] = $validated['body_html'];
        }

        if (!empty($validated['body_text'])) {
            $messageData['body_text'] = $validated['body_text'];
        }

        if (!empty($validated['created_by'])) {
            $messageData['created_by'] = $validated['created_by'];
        }

        if (!empty($validated['send_at'])) {
            $messageData['send_at'] = $validated['send_at'];
        }

        return $this->db->insert('messages', $messageData);
    }

    public function addTarget(int $messageId, string $scopeType, string $scopeId): bool
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        $validScopes = ['class', 'grade', 'activity', 'manual'];
        if (!in_array($scopeType, $validScopes)) {
            throw new InvalidArgumentException('Invalid scope type');
        }

        Skhoolar_SchoolKit_Core_Validate::validate(['scope_id' => $scopeId], ['scope_id' => 'required|string|max:64']);

        try {
            $this->db->insert('message_targets', [
                'message_id' => $messageId,
                'scope_type' => $scopeType,
                'scope_id' => $scopeId
            ]);
            return true;
        } catch (RuntimeException $e) {
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return false;
            }
            throw $e;
        }
    }

    public function addManual(int $messageId, string $email, string $name = ''): bool
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        Skhoolar_SchoolKit_Core_Validate::validate([
            'email' => $email,
            'name' => $name
        ], [
            'email' => 'required|email|max:190',
            'name' => 'string|max:120'
        ]);

        try {
            $this->db->insert('message_recipients', [
                'message_id' => $messageId,
                'email' => $email,
                'name' => $name,
                'status' => 'pending',
                'retry_count' => 0
            ]);
            return true;
        } catch (RuntimeException $e) {
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return false;
            }
            throw $e;
        }
    }

    public function attach(int $messageId, string $filePath, ?string $name = null, ?string $mime = null): bool
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        if (!file_exists($filePath)) {
            throw new InvalidArgumentException('File does not exist');
        }

        $filename = $name ?? basename($filePath);
        $mimeType = $mime;

        if ($mimeType === null) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($filePath);
        }

        Skhoolar_SchoolKit_Core_Validate::validate([
            'path' => $filePath,
            'filename' => $filename,
            'mime' => $mimeType
        ], [
            'path' => 'required|string|max:255',
            'filename' => 'required|string|max:190',
            'mime' => 'required|string|max:100'
        ]);

        $this->db->insert('message_attachments', [
            'message_id' => $messageId,
            'path' => $filePath,
            'filename' => $filename,
            'mime' => $mimeType
        ]);

        return true;
    }

    // Expand & Send
    public function expandRecipients(int $messageId): int
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        $message = $this->db->get('messages', ['id' => $messageId]);
        if (!$message) {
            throw new InvalidArgumentException('Message not found');
        }

        $targets = $this->db->select('message_targets', ['message_id' => $messageId]);
        $recipientCount = 0;

        foreach ($targets as $target) {
            $emails = $this->expandTarget($target['scope_type'], $target['scope_id']);
            
            foreach ($emails as $email) {
                try {
                    $this->db->insert('message_recipients', [
                        'message_id' => $messageId,
                        'email' => $email['email'],
                        'name' => $email['name'] ?? '',
                        'status' => 'pending',
                        'retry_count' => 0
                    ]);
                    $recipientCount++;
                } catch (RuntimeException $e) {
                    if (strpos($e->getMessage(), 'Duplicate entry') === false) {
                        throw $e;
                    }
                }
            }
        }

        return $recipientCount;
    }

    private function expandTarget(string $scopeType, string $scopeId): array
    {
        switch ($scopeType) {
            case 'class':
                return $this->getClassEmails($scopeId);
            
            case 'grade':
                return $this->getGradeEmails($scopeId);
            
            case 'activity':
                return $this->getActivityEmails($scopeId);
            
            case 'manual':
                return [];
                
            default:
                throw new InvalidArgumentException("Unknown scope type: {$scopeType}");
        }
    }

    private function getClassEmails(string $classId): array
    {
        $sql = 'SELECT DISTINCT g.email, CONCAT(g.first_name, " ", g.last_name) as name
                FROM enrollments e
                INNER JOIN students s ON e.student_id = s.id
                INNER JOIN student_guardians sg ON s.id = sg.student_id
                INNER JOIN guardians g ON sg.guardian_id = g.id
                WHERE e.class_id = ? AND s.status = "active"
                AND g.email NOT IN (SELECT email FROM do_not_contact)';

        return $this->db->query($sql, [$classId])->fetchAll();
    }

    private function getGradeEmails(string $grade): array
    {
        $sql = 'SELECT DISTINCT g.email, CONCAT(g.first_name, " ", g.last_name) as name
                FROM students s
                INNER JOIN student_guardians sg ON s.id = sg.student_id
                INNER JOIN guardians g ON sg.guardian_id = g.id
                WHERE s.grade_level = ? AND s.status = "active"
                AND g.email NOT IN (SELECT email FROM do_not_contact)';

        return $this->db->query($sql, [$grade])->fetchAll();
    }

    private function getActivityEmails(string $activityId): array
    {
        $sql = 'SELECT DISTINCT g.email, CONCAT(g.first_name, " ", g.last_name) as name
                FROM registrations r
                INNER JOIN students s ON r.student_id = s.id
                INNER JOIN student_guardians sg ON s.id = sg.student_id
                INNER JOIN guardians g ON sg.guardian_id = g.id
                WHERE r.activity_id = ? AND r.status = "confirmed" AND s.status = "active"
                AND g.email NOT IN (SELECT email FROM do_not_contact)';

        return $this->db->query($sql, [$activityId])->fetchAll();
    }

    public function sendNow(int $messageId): int
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        $this->db->update('messages', ['send_at' => date('Y-m-d H:i:s')], ['id' => $messageId]);

        $pendingCount = $this->db->query(
            'SELECT COUNT(*) as count FROM message_recipients WHERE message_id = ? AND status = "pending"',
            [$messageId]
        )->fetch();

        return (int)$pendingCount['count'];
    }

    public function schedule(int $messageId, string $sendAt): bool
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        Skhoolar_SchoolKit_Core_Validate::validate(['send_at' => $sendAt], ['send_at' => 'required|datetime']);

        $sendDateTime = new DateTime($sendAt);
        if ($sendDateTime <= new DateTime()) {
            throw new InvalidArgumentException('Send time must be in the future');
        }

        return $this->db->update('messages', ['send_at' => $sendAt], ['id' => $messageId]);
    }

    public function status(int $messageId): array
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        $sql = 'SELECT status, COUNT(*) as count 
                FROM message_recipients 
                WHERE message_id = ? 
                GROUP BY status';

        $statusCounts = $this->db->query($sql, [$messageId])->fetchAll();

        $totals = ['pending' => 0, 'sent' => 0, 'failed' => 0];
        foreach ($statusCounts as $status) {
            $totals[$status['status']] = (int)$status['count'];
        }

        return [
            'totals' => array_sum($totals),
            'sent' => $totals['sent'],
            'failed' => $totals['failed'],
            'pending' => $totals['pending']
        ];
    }

    public function dryRun(int $messageId): array
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        $message = $this->db->get('messages', ['id' => $messageId]);
        if (!$message) {
            throw new InvalidArgumentException('Message not found');
        }

        $this->expandRecipients($messageId);

        $recipients = $this->db->select('message_recipients', ['message_id' => $messageId]);
        $toEmails = array_column($recipients, 'email');

        $result = [
            'subject' => $message['subject'],
            'to' => $toEmails
        ];

        if (!empty($message['body_html'])) {
            $result['preview_html'] = $message['body_html'];
        }

        if (!empty($message['body_text'])) {
            $result['preview_text'] = $message['body_text'];
        }

        return $result;
    }

    public function unsubscribe(string $email): bool
    {
        Skhoolar_SchoolKit_Core_Validate::validate(['email' => $email], ['email' => 'required|email|max:190']);

        try {
            $this->db->insert('do_not_contact', ['email' => $email]);
            return true;
        } catch (RuntimeException $e) {
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return false;
            }
            throw $e;
        }
    }

    // Worker methods for bin/send.php
    public function getPendingMessages(): array
    {
        $sql = 'SELECT DISTINCT m.id, m.subject, m.body_html, m.body_text, m.send_at
                FROM messages m
                INNER JOIN message_recipients mr ON m.id = mr.message_id
                WHERE mr.status = "pending" 
                AND (m.send_at IS NULL OR m.send_at <= NOW())
                ORDER BY m.send_at ASC, m.id ASC';

        return $this->db->query($sql)->fetchAll();
    }

    public function getPendingRecipients(int $messageId, int $limit = 50): array
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        $sql = 'SELECT * FROM message_recipients 
                WHERE message_id = ? AND status = "pending" 
                ORDER BY id ASC 
                LIMIT ?';

        return $this->db->query($sql, [$messageId, $limit])->fetchAll();
    }

    public function markSent(int $recipientId): bool
    {
        if ($recipientId <= 0) {
            throw new InvalidArgumentException('Recipient ID must be positive');
        }

        return $this->db->update('message_recipients', [
            'status' => 'sent',
            'updated_at' => date('Y-m-d H:i:s')
        ], ['id' => $recipientId]);
    }

    public function markFailed(int $recipientId, string $error): bool
    {
        if ($recipientId <= 0) {
            throw new InvalidArgumentException('Recipient ID must be positive');
        }

        $recipient = $this->db->get('message_recipients', ['id' => $recipientId]);
        if (!$recipient) {
            return false;
        }

        $retryCount = $recipient['retry_count'] + 1;

        return $this->db->update('message_recipients', [
            'status' => $retryCount >= 4 ? 'failed' : 'pending',
            'last_error' => $error,
            'retry_count' => $retryCount,
            'updated_at' => date('Y-m-d H:i:s')
        ], ['id' => $recipientId]);
    }

    public function getMessageAttachments(int $messageId): array
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        return $this->db->select('message_attachments', ['message_id' => $messageId]);
    }

    public function shouldRetry(array $recipient): bool
    {
        $retryCount = $recipient['retry_count'];
        
        if ($retryCount >= 4) {
            return false;
        }

        if ($recipient['updated_at'] === null) {
            return true;
        }

        $lastTry = new DateTime($recipient['updated_at']);
        $now = new DateTime();
        $diff = $now->getTimestamp() - $lastTry->getTimestamp();

        $delays = [0, 60, 300, 900, 3600]; // 0, 1m, 5m, 15m, 1h
        $requiredDelay = $delays[$retryCount] ?? 3600;

        return $diff >= $requiredDelay;
    }

    /**
     * PERFORMANCE FIX: Batch version of markSent() to prevent N+1 queries
     */
    public function markSentBatch(array $recipientIds): bool
    {
        if (empty($recipientIds)) {
            return true;
        }

        // Validate all IDs are positive integers
        foreach ($recipientIds as $id) {
            if (!is_int($id) || $id <= 0) {
                throw new InvalidArgumentException('All recipient IDs must be positive integers');
            }
        }

        $placeholders = str_repeat('?,', count($recipientIds) - 1) . '?';
        $sql = "UPDATE message_recipients SET status = 'sent', updated_at = ? WHERE id IN ({$placeholders})";
        
        $params = [date('Y-m-d H:i:s')];
        $params = array_merge($params, $recipientIds);

        return $this->db->query($sql, $params)->rowCount() > 0;
    }

    /**
     * PERFORMANCE FIX: Batch version of markFailed() to prevent N+1 queries
     */
    public function markFailedBatch(array $failures): bool
    {
        if (empty($failures)) {
            return true;
        }

        // Validate input format: [['id' => 123, 'error' => 'message'], ...]
        foreach ($failures as $failure) {
            if (!isset($failure['id'], $failure['error']) || !is_int($failure['id']) || $failure['id'] <= 0) {
                throw new InvalidArgumentException('Each failure must have valid id and error message');
            }
        }

        // Get current retry counts for all failed recipients in one query
        $recipientIds = array_column($failures, 'id');
        $placeholders = str_repeat('?,', count($recipientIds) - 1) . '?';
        $sql = "SELECT id, retry_count FROM message_recipients WHERE id IN ({$placeholders})";
        
        $recipients = $this->db->query($sql, $recipientIds)->fetchAll();
        $retryCountMap = array_column($recipients, 'retry_count', 'id');

        // Build batch update using CASE statements
        $whenClauses = [];
        $errorClauses = [];
        $retryClauses = [];
        $params = [];

        foreach ($failures as $failure) {
            $id = $failure['id'];
            $error = $failure['error'];
            $currentRetryCount = $retryCountMap[$id] ?? 0;
            $newRetryCount = $currentRetryCount + 1;
            $newStatus = $newRetryCount >= 4 ? 'failed' : 'pending';

            $whenClauses[] = "WHEN ? THEN ?";
            $errorClauses[] = "WHEN ? THEN ?";  
            $retryClauses[] = "WHEN ? THEN ?";
            
            $params[] = $id;
            $params[] = $newStatus;
            $params[] = $id;
            $params[] = $error;
            $params[] = $id;
            $params[] = $newRetryCount;
        }

        $whenClause = implode(' ', $whenClauses);
        $errorClause = implode(' ', $errorClauses);
        $retryClause = implode(' ', $retryClauses);
        $idsPlaceholder = str_repeat('?,', count($recipientIds) - 1) . '?';
        
        $updateSql = "UPDATE message_recipients SET 
                        status = CASE id {$whenClause} END,
                        last_error = CASE id {$errorClause} END,
                        retry_count = CASE id {$retryClause} END,
                        updated_at = ?
                      WHERE id IN ({$idsPlaceholder})";

        $params[] = date('Y-m-d H:i:s');
        $params = array_merge($params, $recipientIds);

        return $this->db->query($updateSql, $params)->rowCount() > 0;
    }
}

// === src/Modules/Auth.php ===

// use Skhoolar\SchoolKit\Core\DB;
// use Skhoolar\SchoolKit\Core\Events;
// use Skhoolar\SchoolKit\Core\CSRF;
// use Skhoolar\SchoolKit\Core\Validate;

class Skhoolar_SchoolKit_Modules_Auth
{
    private $db;
    private $events;
    private $csrf;
    private array $config;
    private const REMEMBER_TOKEN_LENGTH = 32;
    private const PASSWORD_RESET_TOKEN_LENGTH = 64;
    private const EMAIL_VERIFY_TOKEN_LENGTH = 64;
    private const MAX_LOGIN_ATTEMPTS = 5;
    private const THROTTLE_WINDOW_MINUTES = 15;

    public function __construct($db, $events, $csrf, array $config = [])
    {
        $this->db = $db;
        $this->events = $events;
        $this->csrf = $csrf;
        $this->config = $config;
        
        // Only start sessions for web requests, not CLI
        if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_NONE) {
            if (!headers_sent()) {
                $this->initializeSession();
                if (!session_start()) {
                    throw new RuntimeException('Failed to start session for authentication');
                }
            }
        }
    }

    public function register(array $data): int
    {
        // SECURITY FIX: Enforce CSRF protection on registration
        if (!$this->isCommandLine() && !$this->config['skip_csrf'] ?? false) {
            $this->csrf->requireValidFromGlobals();
        }

        $validated = Skhoolar_SchoolKit_Core_Validate::validate($data, [
            'email' => 'required|email|max:190',
            'password' => 'required|string|min:8',
            'first_name' => 'required|string|min:1|max:100',
            'last_name' => 'required|string|min:1|max:100',
            'role' => 'in:admin,staff,guardian,student'
        ]);

        // Check if email already exists
        $existingUser = $this->db->get('users', ['email' => $validated['email']]);
        if ($existingUser) {
            throw new InvalidArgumentException('Email address is already registered');
        }

        $passwordHash = password_hash($validated['password'], PASSWORD_ARGON2ID);

        $userData = [
            'email' => $validated['email'],
            'pass_hash' => $passwordHash,
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'role' => $validated['role'] ?? 'staff',
            'is_active' => 1,
            'created_at' => date('Y-m-d H:i:s')
        ];

        $userId = $this->db->insert('users', $userData);

        $this->events->emit('Auth.UserRegistered', [
            'user_id' => $userId,
            'email' => $validated['email'],
            'role' => $userData['role']
        ]);

        return $userId;
    }

    public function login(string $email, string $password, bool $remember = false): bool
    {
        // SECURITY FIX: Enforce CSRF protection on login
        if (!$this->isCommandLine() && !$this->config['skip_csrf'] ?? false) {
            $this->csrf->requireValidFromGlobals();
        }

        Skhoolar_SchoolKit_Core_Validate::validate(['email' => $email], ['email' => 'required|email']);

        if (empty($password)) {
            throw new InvalidArgumentException('Password is required');
        }

        $ip = $this->getClientIp();

        // Check throttling
        if ($this->isThrottled($email, $ip)) {
            $this->logAttempt($email, $ip, false);
            throw new RuntimeException('Too many failed login attempts. Please try again later.');
        }

        $user = $this->db->get('users', ['email' => $email]);
        
        if (!$user || !$user['is_active']) {
            $this->logAttempt($email, $ip, false);
            return false;
        }

        // Verify password
        if (!password_verify($password, $user['pass_hash'])) {
            $this->logAttempt($email, $ip, false);
            return false;
        }

        // Check if password needs rehashing
        if (password_needs_rehash($user['pass_hash'], PASSWORD_ARGON2ID)) {
            $newHash = password_hash($password, PASSWORD_ARGON2ID);
            $this->db->update('users', ['pass_hash' => $newHash], ['id' => $user['id']]);
        }

        // Successful login
        $this->logAttempt($email, $ip, true);
        $this->startSession($user);

        if ($remember) {
            $this->createRememberToken($user['id']);
        }

        $this->events->emit('Auth.UserLoggedIn', [
            'user_id' => $user['id'],
            'email' => $user['email'],
            'remember' => $remember
        ]);

        return true;
    }

    public function logout(): void
    {
        $userId = $_SESSION['auth_user_id'] ?? null;

        // Clear remember token if exists
        if (isset($_COOKIE['remember_token'])) {
            $this->clearRememberToken($_COOKIE['remember_token']);
            // SECURITY FIX: Use secure cookie settings matching createRememberToken()
            setcookie('remember_token', '', [
                'expires' => time() - 3600,
                'path' => '/',
                'secure' => isset($_SERVER['HTTPS']),
                'httponly' => true,
                'samesite' => 'Strict'
            ]);
        }

        // Clear session
        $_SESSION = [];
        session_destroy();

        if ($userId) {
            $this->events->emit('Auth.UserLoggedOut', ['user_id' => $userId]);
        }
    }

    public function check(): bool
    {
        // Check session first
        if (isset($_SESSION['auth_user_id']) && isset($_SESSION['auth_user_email'])) {
            $user = $this->db->get('users', [
                'id' => $_SESSION['auth_user_id'],
                'email' => $_SESSION['auth_user_email']
            ]);
            
            if ($user && $user['is_active']) {
                return true;
            } else {
                // Invalid session, clear it
                unset($_SESSION['auth_user_id'], $_SESSION['auth_user_email'], $_SESSION['auth_user_role']);
            }
        }

        // Check remember token
        if (isset($_COOKIE['remember_token']) && !empty($_COOKIE['remember_token'])) {
            return $this->loginFromRememberToken($_COOKIE['remember_token']);
        }

        return false;
    }

    public function user(): ?array
    {
        if (!$this->check()) {
            return null;
        }

        $user = $this->db->get('users', ['id' => $_SESSION['auth_user_id']]);
        
        if (!$user) {
            return null;
        }

        // Remove sensitive data
        unset($user['pass_hash']);
        
        return $user;
    }

    public function hasRole(string $role): bool
    {
        if (!$this->check()) {
            return false;
        }

        $validRoles = ['admin', 'staff', 'guardian', 'student'];
        if (!in_array($role, $validRoles)) {
            throw new InvalidArgumentException("Invalid role: {$role}");
        }

        return $_SESSION['auth_user_role'] === $role;
    }

    public function requireRole(string $role): void
    {
        if (!$this->hasRole($role)) {
            throw new RuntimeException("Access denied. Required role: {$role}");
        }
    }

    public function beginPasswordReset(string $email): ?string
    {
        Skhoolar_SchoolKit_Core_Validate::validate(['email' => $email], ['email' => 'required|email']);

        $user = $this->db->get('users', ['email' => $email]);
        
        if (!$user || !$user['is_active']) {
            // Don't reveal whether email exists
            return null;
        }

        // Clear existing reset tokens
        $this->db->delete('auth_tokens', [
            'user_id' => $user['id'],
            'type' => 'password_reset'
        ]);

        $token = bin2hex(random_bytes(self::PASSWORD_RESET_TOKEN_LENGTH));
        $hashedToken = hash('sha256', $token);
        
        $expiresAt = new DateTime();
        $expiresAt->add(new DateInterval('PT1H')); // 1 hour

        $this->db->insert('auth_tokens', [
            'user_id' => $user['id'],
            'type' => 'password_reset',
            'selector' => substr($token, 0, 12),
            'validator_hash' => $hashedToken,
            'expires_at' => $expiresAt->format('Y-m-d H:i:s')
        ]);

        $this->events->emit('Auth.PasswordResetRequested', [
            'user_id' => $user['id'],
            'email' => $user['email'],
            'token' => $token
        ]);

        return $token;
    }

    public function completePasswordReset(string $token, string $newPassword): bool
    {
        // SECURITY FIX: Enforce CSRF protection on password reset completion
        if (!$this->isCommandLine() && !$this->config['skip_csrf'] ?? false) {
            $this->csrf->requireValidFromGlobals();
        }

        if (strlen($token) < 12) {
            return false;
        }

        Skhoolar_SchoolKit_Core_Validate::validate(['password' => $newPassword], ['password' => 'required|string|min:8']);

        $selector = substr($token, 0, 12);
        $validator = substr($token, 12);

        $tokenRecord = $this->db->get('auth_tokens', [
            'selector' => $selector,
            'type' => 'password_reset'
        ]);

        if (!$tokenRecord) {
            return false;
        }

        // Check if token is expired
        if (new DateTime($tokenRecord['expires_at']) < new DateTime()) {
            $this->db->delete('auth_tokens', ['id' => $tokenRecord['id']]);
            return false;
        }

        // Verify validator
        $expectedHash = hash('sha256', $token);
        if (!hash_equals($tokenRecord['validator_hash'], $expectedHash)) {
            return false;
        }

        // Update password
        $passwordHash = password_hash($newPassword, PASSWORD_ARGON2ID);
        $this->db->update('users', ['pass_hash' => $passwordHash], ['id' => $tokenRecord['user_id']]);

        // Clear the token
        $this->db->delete('auth_tokens', ['id' => $tokenRecord['id']]);

        // Clear all remember tokens for this user
        $this->db->delete('auth_tokens', [
            'user_id' => $tokenRecord['user_id'],
            'type' => 'remember'
        ]);

        $this->events->emit('Auth.PasswordReset', [
            'user_id' => $tokenRecord['user_id']
        ]);

        return true;
    }

    public function emailVerificationLink(int $userId): string
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('User ID must be positive');
        }

        $user = $this->db->get('users', ['id' => $userId]);
        if (!$user) {
            throw new InvalidArgumentException('User not found');
        }

        // Clear existing verification tokens
        $this->db->delete('auth_tokens', [
            'user_id' => $userId,
            'type' => 'email_verify'
        ]);

        $token = bin2hex(random_bytes(self::EMAIL_VERIFY_TOKEN_LENGTH));
        $hashedToken = hash('sha256', $token);
        
        $expiresAt = new DateTime();
        $expiresAt->add(new DateInterval('P7D')); // 7 days

        $this->db->insert('auth_tokens', [
            'user_id' => $userId,
            'type' => 'email_verify',
            'selector' => substr($token, 0, 12),
            'validator_hash' => $hashedToken,
            'expires_at' => $expiresAt->format('Y-m-d H:i:s')
        ]);

        return $token;
    }

    public function verifyEmail(string $token): bool
    {
        if (strlen($token) < 12) {
            return false;
        }

        $selector = substr($token, 0, 12);
        $validator = substr($token, 12);

        $tokenRecord = $this->db->get('auth_tokens', [
            'selector' => $selector,
            'type' => 'email_verify'
        ]);

        if (!$tokenRecord) {
            return false;
        }

        // Check if token is expired
        if (new DateTime($tokenRecord['expires_at']) < new DateTime()) {
            $this->db->delete('auth_tokens', ['id' => $tokenRecord['id']]);
            return false;
        }

        // Verify validator
        $expectedHash = hash('sha256', $token);
        if (!hash_equals($tokenRecord['validator_hash'], $expectedHash)) {
            return false;
        }

        // Mark email as verified
        $this->db->update('users', [
            'email_verified_at' => date('Y-m-d H:i:s')
        ], ['id' => $tokenRecord['user_id']]);

        // Clear the token
        $this->db->delete('auth_tokens', ['id' => $tokenRecord['id']]);

        $this->events->emit('Auth.EmailVerified', [
            'user_id' => $tokenRecord['user_id']
        ]);

        return true;
    }

    public function deactivateUser(int $userId): bool
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('User ID must be positive');
        }

        $result = $this->db->update('users', ['is_active' => 0], ['id' => $userId]);

        if ($result) {
            // Clear all tokens for this user
            $this->db->delete('auth_tokens', ['user_id' => $userId]);

            $this->events->emit('Auth.UserDeactivated', ['user_id' => $userId]);
        }

        return $result;
    }

    public function setRole(int $userId, string $role): bool
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('User ID must be positive');
        }

        $validRoles = ['admin', 'staff', 'guardian', 'student'];
        if (!in_array($role, $validRoles)) {
            throw new InvalidArgumentException("Invalid role: {$role}");
        }

        $result = $this->db->update('users', ['role' => $role], ['id' => $userId]);

        if ($result) {
            // Update session if this is the current user
            if (isset($_SESSION['auth_user_id']) && $_SESSION['auth_user_id'] == $userId) {
                $_SESSION['auth_user_role'] = $role;
            }

            $this->events->emit('Auth.UserRoleChanged', [
                'user_id' => $userId,
                'new_role' => $role
            ]);
        }

        return $result;
    }

    public function impersonate(int $adminId, int $targetUserId): bool
    {
        if ($adminId <= 0 || $targetUserId <= 0) {
            throw new InvalidArgumentException('User IDs must be positive');
        }

        $admin = $this->db->get('users', ['id' => $adminId]);
        $target = $this->db->get('users', ['id' => $targetUserId]);

        if (!$admin || $admin['role'] !== 'admin' || !$admin['is_active']) {
            throw new RuntimeException('Only active admin users can impersonate');
        }

        if (!$target || !$target['is_active']) {
            throw new InvalidArgumentException('Target user not found or inactive');
        }

        if ($adminId === $targetUserId) {
            throw new InvalidArgumentException('Cannot impersonate yourself');
        }

        // End any existing impersonations for this admin
        $this->db->update('auth_impersonations', 
            ['ended_at' => date('Y-m-d H:i:s')],
            ['admin_id' => $adminId, 'ended_at' => null]
        );

        // Start new impersonation
        $this->db->insert('auth_impersonations', [
            'admin_id' => $adminId,
            'target_id' => $targetUserId,
            'started_at' => date('Y-m-d H:i:s')
        ]);

        // Update session
        $_SESSION['auth_original_user_id'] = $adminId;
        $_SESSION['auth_user_id'] = $targetUserId;
        $_SESSION['auth_user_email'] = $target['email'];
        $_SESSION['auth_user_role'] = $target['role'];
        $_SESSION['auth_impersonating'] = true;

        $this->events->emit('Auth.ImpersonationStarted', [
            'admin_id' => $adminId,
            'target_id' => $targetUserId
        ]);

        return true;
    }

    public function stopImpersonating(): bool
    {
        if (!$this->isImpersonating()) {
            return false;
        }

        $adminId = $_SESSION['auth_original_user_id'];
        $targetId = $_SESSION['auth_user_id'];

        // End impersonation in database
        $this->db->update('auth_impersonations',
            ['ended_at' => date('Y-m-d H:i:s')],
            ['admin_id' => $adminId, 'target_id' => $targetId, 'ended_at' => null]
        );

        // Restore original admin session
        $admin = $this->db->get('users', ['id' => $adminId]);
        if ($admin && $admin['is_active']) {
            $_SESSION['auth_user_id'] = $adminId;
            $_SESSION['auth_user_email'] = $admin['email'];
            $_SESSION['auth_user_role'] = $admin['role'];
        }

        unset($_SESSION['auth_original_user_id'], $_SESSION['auth_impersonating']);

        $this->events->emit('Auth.ImpersonationEnded', [
            'admin_id' => $adminId,
            'target_id' => $targetId
        ]);

        return true;
    }

    public function isImpersonating(): bool
    {
        return isset($_SESSION['auth_impersonating']) && $_SESSION['auth_impersonating'] === true;
    }

    // Private helper methods
    private function isThrottled(string $email, string $ip): bool
    {
        $since = new DateTime();
        $since->sub(new DateInterval('PT' . self::THROTTLE_WINDOW_MINUTES . 'M'));

        // Check for throttling by either email OR IP for better protection
        $emailAttempts = $this->db->query(
            'SELECT COUNT(*) as count FROM auth_attempts 
             WHERE email = ? AND success = 0 AND occurred_at > ?',
            [$email, $since->format('Y-m-d H:i:s')]
        )->fetch();
        
        $ipAttempts = $this->db->query(
            'SELECT COUNT(*) as count FROM auth_attempts 
             WHERE ip = ? AND success = 0 AND occurred_at > ?',
            [$ip, $since->format('Y-m-d H:i:s')]
        )->fetch();
        
        $maxAttempts = max($emailAttempts['count'], $ipAttempts['count']);
        $attempts = ['count' => $maxAttempts];

        return $attempts['count'] >= self::MAX_LOGIN_ATTEMPTS;
    }

    private function logAttempt(string $email, string $ip, bool $success): void
    {
        $this->db->insert('auth_attempts', [
            'email' => $email,
            'ip' => $ip,
            'success' => $success ? 1 : 0,
            'occurred_at' => date('Y-m-d H:i:s')
        ]);

        // Clean up old attempts (older than 24 hours)
        $cleanupDate = new DateTime();
        $cleanupDate->sub(new DateInterval('P1D'));
        
        $this->db->query(
            'DELETE FROM auth_attempts WHERE occurred_at < ?',
            [$cleanupDate->format('Y-m-d H:i:s')]
        );
    }

    private function startSession(array $user): void
    {
        $_SESSION['auth_user_id'] = $user['id'];
        $_SESSION['auth_user_email'] = $user['email'];
        $_SESSION['auth_user_role'] = $user['role'];
        
        // Regenerate session ID for security
        session_regenerate_id(true);
    }

    private function createRememberToken(int $userId): void
    {
        // Clear existing remember tokens
        $this->db->delete('auth_tokens', [
            'user_id' => $userId,
            'type' => 'remember'
        ]);

        $selector = bin2hex(random_bytes(6)); // 12 chars
        $validator = bin2hex(random_bytes(16)); // 32 chars
        $token = $selector . $validator;

        $validatorHash = hash('sha256', $validator);
        
        $expiresAt = new DateTime();
        $expiresAt->add(new DateInterval('P30D')); // 30 days

        $this->db->insert('auth_tokens', [
            'user_id' => $userId,
            'type' => 'remember',
            'selector' => $selector,
            'validator_hash' => $validatorHash,
            'expires_at' => $expiresAt->format('Y-m-d H:i:s')
        ]);

        // Set cookie
        setcookie('remember_token', $token, [
            'expires' => $expiresAt->getTimestamp(),
            'path' => '/',
            'secure' => isset($_SERVER['HTTPS']),
            'httponly' => true,
            'samesite' => 'Strict'
        ]);
    }

    private function loginFromRememberToken(string $token): bool
    {
        if (strlen($token) !== 44) { // 12 + 32 chars
            return false;
        }

        $selector = substr($token, 0, 12);
        $validator = substr($token, 12);

        $tokenRecord = $this->db->get('auth_tokens', [
            'selector' => $selector,
            'type' => 'remember'
        ]);

        if (!$tokenRecord) {
            return false;
        }

        // Check if token is expired
        if (new DateTime($tokenRecord['expires_at']) < new DateTime()) {
            $this->db->delete('auth_tokens', ['id' => $tokenRecord['id']]);
            return false;
        }

        // Verify validator
        $expectedHash = hash('sha256', $validator);
        if (!hash_equals($tokenRecord['validator_hash'], $expectedHash)) {
            // Possible token theft, delete all remember tokens for this user
            $this->db->delete('auth_tokens', [
                'user_id' => $tokenRecord['user_id'],
                'type' => 'remember'
            ]);
            return false;
        }

        $user = $this->db->get('users', ['id' => $tokenRecord['user_id']]);
        
        if (!$user || !$user['is_active']) {
            $this->db->delete('auth_tokens', ['id' => $tokenRecord['id']]);
            return false;
        }

        // Rotate the token
        $this->db->delete('auth_tokens', ['id' => $tokenRecord['id']]);
        $this->createRememberToken($user['id']);

        // Start session
        $this->startSession($user);

        return true;
    }

    private function clearRememberToken(string $token): void
    {
        if (strlen($token) !== 44) {
            return;
        }

        $selector = substr($token, 0, 12);
        
        $this->db->delete('auth_tokens', [
            'selector' => $selector,
            'type' => 'remember'
        ]);
    }

    private function initializeSession(): void
    {
        $secure = $this->config['cookie_secure'] ?? isset($_SERVER['HTTPS']);
        $sameSite = $this->config['cookie_samesite'] ?? 'Lax';
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => $this->config['cookie_domain'] ?? '',
            'secure'   => (bool)$secure,
            'httponly' => true,
            'samesite' => $sameSite,
        ]);
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_secure', $secure ? '1' : '0');
        ini_set('session.cookie_samesite', $sameSite);
    }

    private function getClientIp(): string
    {
        $trusted = $this->config['trusted_proxies'] ?? [];
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR']) && in_array($ip, $trusted, true)) {
            $forwarded = array_map('trim', explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']));
            
            // Work backwards through forwarded IPs to find first non-trusted IP
            for ($i = count($forwarded) - 1; $i >= 0; $i--) {
                $candidate = $forwarded[$i];
                if (filter_var($candidate, FILTER_VALIDATE_IP) && !in_array($candidate, $trusted, true)) {
                    return $candidate;
                }
            }
        }
        
        return $ip;
    }

    /**
     * SECURITY: Helper to detect command line usage for CSRF bypass
     */
    private function isCommandLine(): bool
    {
        return php_sapi_name() === 'cli' || !isset($_SERVER['HTTP_HOST']);
    }
}

// === src/SchoolKit.php ===

// use Skhoolar\SchoolKit\Core\DB;
// use Skhoolar\SchoolKit\Core\Mail;
// use Skhoolar\SchoolKit\Core\Events;
// use Skhoolar\SchoolKit\Core\CSRF;
// use Skhoolar\SchoolKit\Core\Files;
// use Skhoolar\SchoolKit\Modules\Directory;
// use Skhoolar\SchoolKit\Modules\PTC;
// use Skhoolar\SchoolKit\Modules\ASA;
// use Skhoolar\SchoolKit\Modules\Messaging;
// use Skhoolar\SchoolKit\Modules\Auth;

class Skhoolar_SchoolKit_SchoolKit
{
    private $db;
    private $mail;
    private $events;
    private $csrf;
    private $files;
    private string $storagePath;
    private array $config;
    private $directory = null;
    private $ptc = null;
    private $asa = null;
    private $messaging = null;
    private $auth = null;

    private function __construct(array $config)
    {
        $this->config = $config;
        $this->storagePath = $config['storage_path'] ?? getcwd() . '/storage';
        
        try {
            // Build PDO options based on database type
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            
            // Add MySQL-specific options only for MySQL connections
            if (str_starts_with($config['db']['dsn'], 'mysql:')) {
                $options[PDO::MYSQL_ATTR_INIT_COMMAND] = "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci";
            }
            
            $pdo = new PDO(
                $config['db']['dsn'],
                $config['db']['user'],
                $config['db']['pass'],
                $options
            );
        } catch (PDOException $e) {
            // Do not leak credentials. Keep message generic; preserve code/trace.
            throw new PDOException('Database connection failed', (int) $e->getCode(), $e);
        }

        $this->db = new Skhoolar_SchoolKit_Core_DB($pdo);
        $this->mail = new Skhoolar_SchoolKit_Core_Mail($this->storagePath);
        $this->events = new Skhoolar_SchoolKit_Core_Events();
        $csrfConfig = $this->config['csrf'] ?? [];
        $this->csrf = new Skhoolar_SchoolKit_Core_CSRF($csrfConfig);
        $filesConfig = $this->config['files'] ?? [];
        $this->files = new Skhoolar_SchoolKit_Core_Files($this->storagePath, $filesConfig);
    }

    public static function start(array $config): self
    {
        if (!isset($config['db']['dsn'])) {
            throw new InvalidArgumentException('Database DSN is required');
        }
        if (!isset($config['db']['user'])) {
            throw new InvalidArgumentException('Database user is required');
        }
        if (!isset($config['db']['pass'])) {
            throw new InvalidArgumentException('Database password is required');
        }

        return new self($config);
    }

    public function db(): Skhoolar_SchoolKit_Core_DB
    {
        return $this->db;
    }

    public function mail(): Skhoolar_SchoolKit_Core_Mail
    {
        return $this->mail;
    }

    public function events(): Skhoolar_SchoolKit_Core_Events
    {
        return $this->events;
    }

    public function csrf(): Skhoolar_SchoolKit_Core_CSRF
    {
        return $this->csrf;
    }

    public function files(): Skhoolar_SchoolKit_Core_Files
    {
        return $this->files;
    }

    public function directory(): Skhoolar_SchoolKit_Modules_Directory
    {
        if ($this->directory === null) {
            $this->directory = new Skhoolar_SchoolKit_Modules_Directory($this->db, $this->events, $this->storagePath);
        }
        return $this->directory;
    }

    public function ptc(): Skhoolar_SchoolKit_Modules_PTC
    {
        if ($this->ptc === null) {
            $this->ptc = new Skhoolar_SchoolKit_Modules_PTC($this->db, $this->events, $this->storagePath);
        }
        return $this->ptc;
    }

    public function asa(): Skhoolar_SchoolKit_Modules_ASA
    {
        if ($this->asa === null) {
            $this->asa = new Skhoolar_SchoolKit_Modules_ASA($this->db, $this->events, $this->storagePath);
        }
        return $this->asa;
    }

    public function messaging(): Skhoolar_SchoolKit_Modules_Messaging
    {
        if ($this->messaging === null) {
            $this->messaging = new Skhoolar_SchoolKit_Modules_Messaging($this->db, $this->events, $this->mail);
        }
        return $this->messaging;
    }

    public function auth(): Skhoolar_SchoolKit_Modules_Auth
    {
        if ($this->auth === null) {
            $authConfig = $this->config['auth'] ?? [];
            $this->auth = new Skhoolar_SchoolKit_Modules_Auth($this->db, $this->events, $this->csrf, $authConfig);
        }
        return $this->auth;
    }
}

// Class aliases for backward compatibility
if (!class_exists('Skhoolar\\SchoolKit\\Core\\Validate')) {
    class_alias('Skhoolar_SchoolKit_Core_Validate', 'Skhoolar\\SchoolKit\\Core\\Validate');
}
if (!class_exists('Skhoolar\\SchoolKit\\Core\\Events')) {
    class_alias('Skhoolar_SchoolKit_Core_Events', 'Skhoolar\\SchoolKit\\Core\\Events');
}
if (!class_exists('Skhoolar\\SchoolKit\\Core\\DB')) {
    class_alias('Skhoolar_SchoolKit_Core_DB', 'Skhoolar\\SchoolKit\\Core\\DB');
}
if (!class_exists('Skhoolar\\SchoolKit\\Core\\Mail')) {
    class_alias('Skhoolar_SchoolKit_Core_Mail', 'Skhoolar\\SchoolKit\\Core\\Mail');
}
if (!class_exists('Skhoolar\\SchoolKit\\Core\\CSRF')) {
    class_alias('Skhoolar_SchoolKit_Core_CSRF', 'Skhoolar\\SchoolKit\\Core\\CSRF');
}
if (!class_exists('Skhoolar\\SchoolKit\\Core\\Files')) {
    class_alias('Skhoolar_SchoolKit_Core_Files', 'Skhoolar\\SchoolKit\\Core\\Files');
}
if (!class_exists('Skhoolar\\SchoolKit\\Modules\\Directory')) {
    class_alias('Skhoolar_SchoolKit_Modules_Directory', 'Skhoolar\\SchoolKit\\Modules\\Directory');
}
if (!class_exists('Skhoolar\\SchoolKit\\Modules\\PTC')) {
    class_alias('Skhoolar_SchoolKit_Modules_PTC', 'Skhoolar\\SchoolKit\\Modules\\PTC');
}
if (!class_exists('Skhoolar\\SchoolKit\\Modules\\ASA')) {
    class_alias('Skhoolar_SchoolKit_Modules_ASA', 'Skhoolar\\SchoolKit\\Modules\\ASA');
}
if (!class_exists('Skhoolar\\SchoolKit\\Modules\\Messaging')) {
    class_alias('Skhoolar_SchoolKit_Modules_Messaging', 'Skhoolar\\SchoolKit\\Modules\\Messaging');
}
if (!class_exists('Skhoolar\\SchoolKit\\Modules\\Auth')) {
    class_alias('Skhoolar_SchoolKit_Modules_Auth', 'Skhoolar\\SchoolKit\\Modules\\Auth');
}
if (!class_exists('Skhoolar\\SchoolKit\\SchoolKit')) {
    class_alias('Skhoolar_SchoolKit_SchoolKit', 'Skhoolar\\SchoolKit\\SchoolKit');
}
if (!class_exists('SchoolKit')) {
    class_alias('Skhoolar_SchoolKit_SchoolKit', 'SchoolKit');
}
