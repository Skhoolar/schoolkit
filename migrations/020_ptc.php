<?php

declare(strict_types=1);

use Skhoolar\SchoolKit\SchoolKit;

/**
 * Migration: PTC (Parent-Teacher Conference) Module Tables (MySQL only)
 * Created: 2024-08-27
 * 
 * Creates tables for PTC scheduling system including slots and bookings.
 */
return function (SchoolKit $schoolKit): void {
    $db = $schoolKit->db();
    
    // Create ptc_slots table
    $db->createTable('ptc_slots', [
        'id' => ['type' => 'pk'],
        'teacher_id' => ['type' => 'fk', 'name' => 'teacher_id', 'ref' => 'staff(id)', 'on_delete' => 'CASCADE'],
        'date' => ['type' => 'date', 'null' => false],
        'starts_at' => ['type' => 'datetime', 'null' => false],
        'ends_at' => ['type' => 'datetime', 'null' => false],
        'capacity' => ['type' => 'int', 'null' => false],
        'location' => ['type' => 'varchar', 'length' => 120, 'null' => true],
        'blocked' => ['type' => 'tinyint', 'default' => '0']
    ], [
        ['type' => 'index', 'columns' => ['teacher_id', 'date']],
        ['type' => 'index', 'columns' => ['date']],
        ['type' => 'index', 'columns' => ['starts_at']],
        ['type' => 'index', 'columns' => ['blocked']]
    ]);

    // Create ptc_bookings table
    $db->createTable('ptc_bookings', [
        'id' => ['type' => 'pk'],
        'slot_id' => ['type' => 'fk', 'name' => 'ptc_bookings_slot_id', 'ref' => 'ptc_slots(id)', 'on_delete' => 'CASCADE'],
        'student_id' => ['type' => 'fk', 'name' => 'ptc_bookings_student_id', 'ref' => 'students(id)', 'on_delete' => 'CASCADE'],
        'guardian_name' => ['type' => 'varchar', 'length' => 120, 'null' => false],
        'guardian_email' => ['type' => 'varchar', 'length' => 190, 'null' => false],
        'status' => ['type' => 'enum', 'values' => ['confirmed', 'cancelled'], 'default' => 'confirmed'],
        'notes' => ['type' => 'text', 'null' => true],
        'created_at' => ['type' => 'datetime', 'default' => 'CURRENT_TIMESTAMP']
    ], [
        ['type' => 'index', 'columns' => ['slot_id']],
        ['type' => 'index', 'columns' => ['student_id']],
        ['type' => 'index', 'columns' => ['guardian_email']],
        ['type' => 'index', 'columns' => ['status']],
        ['type' => 'index', 'columns' => ['created_at']]
    ]);
};