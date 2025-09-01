<?php

declare(strict_types=1);

namespace Skhoolar\SchoolKit\Core;

use InvalidArgumentException;
use RuntimeException;
use PDO;
use PDOStatement;
use PDOException;

class DB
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