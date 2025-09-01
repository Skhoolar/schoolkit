<?php

declare(strict_types=1);

use Skhoolar\SchoolKit\SchoolKit;

/**
 * Migration: ASA (After School Activities) Module Tables (MySQL only)
 * Created: 2024-08-27
 * 
 * Creates tables for activities, staff assignments, registrations, and attendance.
 */
return function (SchoolKit $schoolKit): void {
    $db = $schoolKit->db();
    
    // Create activities table
    $db->createTable('activities', [
        'id' => ['type' => 'pk'],
        'title' => ['type' => 'varchar', 'length' => 120, 'null' => false],
        'season' => ['type' => 'varchar', 'length' => 40, 'null' => false],
        'day_of_week' => ['type' => 'tinyint', 'null' => false],
        'start_time' => ['type' => 'time', 'null' => false],
        'end_time' => ['type' => 'time', 'null' => false],
        'location' => ['type' => 'varchar', 'length' => 120, 'null' => true],
        'capacity' => ['type' => 'int', 'null' => false],
        'fee' => ['type' => 'decimal', 'precision' => 10, 'scale' => 2, 'null' => true],
        'archived' => ['type' => 'tinyint', 'default' => '0']
    ], [
        ['type' => 'index', 'columns' => ['season']],
        ['type' => 'index', 'columns' => ['day_of_week']],
        ['type' => 'index', 'columns' => ['archived']],
        ['type' => 'index', 'columns' => ['title']]
    ]);

    // Create activity_staff table
    $db->createTable('activity_staff', [
        'id' => ['type' => 'pk'],
        'activity_id' => ['type' => 'fk', 'name' => 'activity_id', 'ref' => 'activities(id)', 'on_delete' => 'CASCADE'],
        'staff_id' => ['type' => 'fk', 'name' => 'staff_id', 'ref' => 'staff(id)', 'on_delete' => 'CASCADE'],
        'role' => ['type' => 'varchar', 'length' => 40, 'null' => false]
    ], [
        ['type' => 'unique', 'columns' => ['activity_id', 'staff_id']],
        ['type' => 'index', 'columns' => ['activity_id']],
        ['type' => 'index', 'columns' => ['staff_id']]
    ]);

    // Create registrations table
    $db->createTable('registrations', [
        'id' => ['type' => 'pk'],
        'activity_id' => ['type' => 'fk', 'name' => 'asa_enrollments_activity_id', 'ref' => 'activities(id)', 'on_delete' => 'CASCADE'],
        'student_id' => ['type' => 'fk', 'name' => 'asa_enrollments_student_id', 'ref' => 'students(id)', 'on_delete' => 'CASCADE'],
        'status' => ['type' => 'enum', 'values' => ['pending', 'confirmed', 'waitlisted', 'cancelled'], 'default' => 'pending'],
        'paid_amount' => ['type' => 'decimal', 'precision' => 10, 'scale' => 2, 'default' => '0.00'],
        'waitlist_position' => ['type' => 'int', 'null' => true],
        'created_at' => ['type' => 'datetime', 'default' => 'CURRENT_TIMESTAMP']
    ], [
        ['type' => 'unique', 'columns' => ['activity_id', 'student_id']],
        ['type' => 'index', 'columns' => ['activity_id', 'waitlist_position']],
        ['type' => 'index', 'columns' => ['student_id']],
        ['type' => 'index', 'columns' => ['status']],
        ['type' => 'index', 'columns' => ['created_at']]
    ]);

    // Static DDL only. No user input concatenated. Using direct exec is acceptable here.
    // Create attendance table with composite primary key
    $db->query('CREATE TABLE `attendance` (
        `activity_id` INT UNSIGNED NOT NULL,
        `date` DATE NOT NULL,
        `student_id` INT UNSIGNED NOT NULL,
        `present` TINYINT NOT NULL DEFAULT 0,
        PRIMARY KEY (`activity_id`, `date`, `student_id`),
        CONSTRAINT `fk_attendance_activity_id` FOREIGN KEY (`activity_id`) REFERENCES `activities`(`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_attendance_student_id` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
        INDEX `idx_attendance_activity_date` (`activity_id`, `date`),
        INDEX `idx_attendance_student` (`student_id`),
        INDEX `idx_attendance_date` (`date`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
};