<?php

declare(strict_types=1);

use Skhoolar\SchoolKit\SchoolKit;

/**
 * Migration: Messaging Module Tables (MySQL only)
 * Created: 2024-08-27
 * 
 * Creates tables for messaging system including messages, recipients, templates, and attachments.
 */
return function (SchoolKit $schoolKit): void {
    $db = $schoolKit->db();
    
    // Create messages table
    $db->createTable('messages', [
        'id' => ['type' => 'pk'],
        'subject' => ['type' => 'varchar', 'length' => 190, 'null' => false],
        'body_html' => ['type' => 'text', 'null' => true],
        'body_text' => ['type' => 'text', 'null' => true],
        'created_by' => ['type' => 'int', 'null' => true],
        'created_at' => ['type' => 'datetime', 'default' => 'CURRENT_TIMESTAMP'],
        'send_at' => ['type' => 'datetime', 'null' => true]
    ], [
        ['type' => 'index', 'columns' => ['created_by']],
        ['type' => 'index', 'columns' => ['send_at']],
        ['type' => 'index', 'columns' => ['created_at']]
    ]);

    // Create message_targets table
    $db->createTable('message_targets', [
        'id' => ['type' => 'pk'],
        'message_id' => ['type' => 'fk', 'name' => 'message_targets_message_id', 'ref' => 'messages(id)', 'on_delete' => 'CASCADE'],
        'scope_type' => ['type' => 'varchar', 'length' => 20, 'null' => false],
        'scope_id' => ['type' => 'varchar', 'length' => 64, 'null' => false]
    ], [
        ['type' => 'unique', 'columns' => ['message_id', 'scope_type', 'scope_id']],
        ['type' => 'index', 'columns' => ['message_id']],
        ['type' => 'index', 'columns' => ['scope_type']]
    ]);

    // Create message_recipients table
    $db->createTable('message_recipients', [
        'id' => ['type' => 'pk'],
        'message_id' => ['type' => 'fk', 'name' => 'message_recipients_message_id', 'ref' => 'messages(id)', 'on_delete' => 'CASCADE'],
        'email' => ['type' => 'varchar', 'length' => 190, 'null' => false],
        'name' => ['type' => 'varchar', 'length' => 120, 'null' => false],
        'status' => ['type' => 'enum', 'values' => ['pending', 'sent', 'failed'], 'default' => 'pending'],
        'last_error' => ['type' => 'text', 'null' => true],
        'retry_count' => ['type' => 'int', 'default' => '0'],
        'updated_at' => ['type' => 'datetime', 'null' => true]
    ], [
        ['type' => 'unique', 'columns' => ['message_id', 'email']],
        ['type' => 'index', 'columns' => ['message_id', 'status']],
        ['type' => 'index', 'columns' => ['status']],
        ['type' => 'index', 'columns' => ['email']],
        ['type' => 'index', 'columns' => ['retry_count']]
    ]);

    // Create message_attachments table
    $db->createTable('message_attachments', [
        'id' => ['type' => 'pk'],
        'message_id' => ['type' => 'fk', 'name' => 'message_attachments_message_id', 'ref' => 'messages(id)', 'on_delete' => 'CASCADE'],
        'path' => ['type' => 'varchar', 'length' => 255, 'null' => false],
        'filename' => ['type' => 'varchar', 'length' => 190, 'null' => false],
        'mime' => ['type' => 'varchar', 'length' => 100, 'null' => false]
    ], [
        ['type' => 'index', 'columns' => ['message_id']],
        ['type' => 'index', 'columns' => ['filename']]
    ]);

    // Create message_templates table
    $db->createTable('message_templates', [
        'id' => ['type' => 'pk'],
        'name' => ['type' => 'varchar', 'length' => 120, 'null' => false],
        'subject' => ['type' => 'varchar', 'length' => 190, 'null' => false],
        'body_html' => ['type' => 'text', 'null' => true],
        'body_text' => ['type' => 'text', 'null' => true],
        'created_by' => ['type' => 'int', 'null' => true],
        'created_at' => ['type' => 'datetime', 'default' => 'CURRENT_TIMESTAMP']
    ], [
        ['type' => 'unique', 'columns' => ['name']],
        ['type' => 'index', 'columns' => ['created_by']],
        ['type' => 'index', 'columns' => ['created_at']]
    ]);

    // Create do_not_contact table
    $db->createTable('do_not_contact', [
        'email' => ['type' => 'varchar', 'length' => 190, 'null' => false, 'unique' => true]
    ], [
        ['type' => 'primary', 'columns' => ['email']]
    ]);
};