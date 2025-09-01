<?php

declare(strict_types=1);

use Skhoolar\SchoolKit\SchoolKit;

/**
 * Migration: Directory Module Tables (MySQL only)
 * Created: 2024-08-27
 * 
 * Creates tables for students, guardians, staff, classes, and their relationships.
 */
return function (SchoolKit $schoolKit): void {
    $db = $schoolKit->db();
    
    // Create students table
    $db->createTable('students', [
        'id' => ['type' => 'pk'],
        'first_name' => ['type' => 'varchar', 'length' => 100, 'null' => false],
        'last_name' => ['type' => 'varchar', 'length' => 100, 'null' => false],
        'email' => ['type' => 'varchar', 'length' => 255, 'null' => true],
        'grade_level' => ['type' => 'varchar', 'length' => 10, 'null' => false],
        'status' => ['type' => 'enum', 'values' => ['active', 'archived'], 'default' => 'active'],
        'ext_id' => ['type' => 'varchar', 'length' => 50, 'null' => true],
        'created_at' => ['type' => 'datetime', 'default' => 'CURRENT_TIMESTAMP']
    ], [
        ['type' => 'index', 'columns' => ['grade_level']],
        ['type' => 'index', 'columns' => ['status']],
        ['type' => 'index', 'columns' => ['ext_id']],
        ['type' => 'index', 'columns' => ['email']]
    ]);

    // Create guardians table
    $db->createTable('guardians', [
        'id' => ['type' => 'pk'],
        'first_name' => ['type' => 'varchar', 'length' => 100, 'null' => false],
        'last_name' => ['type' => 'varchar', 'length' => 100, 'null' => false],
        'email' => ['type' => 'varchar', 'length' => 255, 'null' => false],
        'phone' => ['type' => 'varchar', 'length' => 20, 'null' => true]
    ], [
        ['type' => 'index', 'columns' => ['email']],
        ['type' => 'index', 'columns' => ['phone']]
    ]);

    // Create student_guardians junction table
    $db->createTable('student_guardians', [
        'id' => ['type' => 'pk'],
        'student_id' => ['type' => 'fk', 'name' => 'student_guardians_student_id', 'ref' => 'students(id)', 'on_delete' => 'CASCADE'],
        'guardian_id' => ['type' => 'fk', 'name' => 'student_guardians_guardian_id', 'ref' => 'guardians(id)', 'on_delete' => 'CASCADE'],
        'relationship' => ['type' => 'varchar', 'length' => 40, 'null' => true]
    ], [
        ['type' => 'unique', 'columns' => ['student_id', 'guardian_id']],
        ['type' => 'index', 'columns' => ['student_id']],
        ['type' => 'index', 'columns' => ['guardian_id']]
    ]);

    // Create staff table
    $db->createTable('staff', [
        'id' => ['type' => 'pk'],
        'first_name' => ['type' => 'varchar', 'length' => 100, 'null' => false],
        'last_name' => ['type' => 'varchar', 'length' => 100, 'null' => false],
        'email' => ['type' => 'varchar', 'length' => 255, 'null' => false, 'unique' => true],
        'role' => ['type' => 'varchar', 'length' => 100, 'null' => false]
    ], [
        ['type' => 'unique', 'columns' => ['email']],
        ['type' => 'index', 'columns' => ['role']]
    ]);

    // Create classes table
    $db->createTable('classes', [
        'id' => ['type' => 'pk'],
        'code' => ['type' => 'varchar', 'length' => 20, 'null' => false, 'unique' => true],
        'name' => ['type' => 'varchar', 'length' => 255, 'null' => false],
        'grade' => ['type' => 'varchar', 'length' => 10, 'null' => false],
        'homeroom_teacher_id' => ['type' => 'fk', 'name' => 'homeroom_teacher_id', 'ref' => 'staff(id)', 'on_delete' => 'SET NULL', 'null' => true],
        'room' => ['type' => 'varchar', 'length' => 50, 'null' => true]
    ], [
        ['type' => 'unique', 'columns' => ['code']],
        ['type' => 'index', 'columns' => ['grade']],
        ['type' => 'index', 'columns' => ['homeroom_teacher_id']]
    ]);

    // Create enrollments junction table
    $db->createTable('enrollments', [
        'id' => ['type' => 'pk'],
        'class_id' => ['type' => 'fk', 'name' => 'class_students_class_id', 'ref' => 'classes(id)', 'on_delete' => 'CASCADE'],
        'student_id' => ['type' => 'fk', 'name' => 'class_students_student_id', 'ref' => 'students(id)', 'on_delete' => 'CASCADE']
    ], [
        ['type' => 'unique', 'columns' => ['class_id', 'student_id']],
        ['type' => 'index', 'columns' => ['class_id']],
        ['type' => 'index', 'columns' => ['student_id']]
    ]);
};