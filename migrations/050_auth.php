<?php

declare(strict_types=1);

use Skhoolar\SchoolKit\SchoolKit;

/**
 * Migration: Authentication Module Tables (MySQL only)
 * Created: 2024-08-27
 * 
 * Creates tables for user authentication, login attempts, tokens, and impersonation.
 */
return function (SchoolKit $schoolKit): void {
    $db = $schoolKit->db();
    
    // Create users table
    $db->createTable('users', [
        'id' => ['type' => 'pk'],
        'email' => ['type' => 'varchar', 'length' => 190, 'null' => false, 'unique' => true],
        'pass_hash' => ['type' => 'varchar', 'length' => 255, 'null' => false],
        'first_name' => ['type' => 'varchar', 'length' => 100, 'null' => false],
        'last_name' => ['type' => 'varchar', 'length' => 100, 'null' => false],
        'role' => ['type' => 'enum', 'values' => ['admin', 'staff', 'guardian', 'student'], 'default' => 'staff'],
        'is_active' => ['type' => 'tinyint', 'default' => '1'],
        'email_verified_at' => ['type' => 'datetime', 'null' => true],
        'created_at' => ['type' => 'datetime', 'default' => 'CURRENT_TIMESTAMP']
    ], [
        ['type' => 'unique', 'columns' => ['email']],
        ['type' => 'index', 'columns' => ['role']],
        ['type' => 'index', 'columns' => ['is_active']],
        ['type' => 'index', 'columns' => ['created_at']]
    ]);

    // Create auth_attempts table
    $db->createTable('auth_attempts', [
        'id' => ['type' => 'pk'],
        'email' => ['type' => 'varchar', 'length' => 190, 'null' => false],
        'ip' => ['type' => 'varchar', 'length' => 45, 'null' => false],
        'success' => ['type' => 'tinyint', 'null' => false],
        'occurred_at' => ['type' => 'datetime', 'default' => 'CURRENT_TIMESTAMP']
    ], [
        ['type' => 'index', 'columns' => ['email']],
        ['type' => 'index', 'columns' => ['ip']],
        ['type' => 'index', 'columns' => ['occurred_at']],
        ['type' => 'index', 'columns' => ['email', 'ip', 'occurred_at']]
    ]);

    // Create auth_tokens table
    $db->createTable('auth_tokens', [
        'id' => ['type' => 'pk'],
        'user_id' => ['type' => 'fk', 'name' => 'user_id', 'ref' => 'users(id)', 'on_delete' => 'CASCADE'],
        'type' => ['type' => 'enum', 'values' => ['remember', 'password_reset', 'email_verify'], 'null' => false],
        'selector' => ['type' => 'varchar', 'length' => 12, 'null' => false, 'unique' => true],
        'validator_hash' => ['type' => 'varchar', 'length' => 64, 'null' => false],
        'expires_at' => ['type' => 'datetime', 'null' => false]
    ], [
        ['type' => 'unique', 'columns' => ['selector']],
        ['type' => 'index', 'columns' => ['user_id']],
        ['type' => 'index', 'columns' => ['type']],
        ['type' => 'index', 'columns' => ['expires_at']],
        ['type' => 'index', 'columns' => ['user_id', 'type']]
    ]);

    // Static DDL only. No user input concatenated. Using direct exec is acceptable here.
    // Create auth_impersonations table with composite primary key
    $db->query('CREATE TABLE `auth_impersonations` (
        `admin_id` INT UNSIGNED NOT NULL,
        `target_id` INT UNSIGNED NOT NULL,
        `started_at` DATETIME NOT NULL,
        `ended_at` DATETIME NULL,
        PRIMARY KEY (`admin_id`, `target_id`, `started_at`),
        CONSTRAINT `fk_impersonations_admin_id` FOREIGN KEY (`admin_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_impersonations_target_id` FOREIGN KEY (`target_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
        INDEX `idx_impersonations_admin` (`admin_id`),
        INDEX `idx_impersonations_target` (`target_id`),
        INDEX `idx_impersonations_active` (`admin_id`, `ended_at`),
        INDEX `idx_impersonations_started` (`started_at`),
        INDEX `idx_impersonations_ended` (`ended_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
};