<?php

require_once 'schoolkit.php';

echo "Creating simple sample test data...\n";

try {
    $config = [
        'db' => [
            'dsn' => 'mysql:host=localhost;dbname=schoolkit;charset=utf8mb4',
            'user' => 'your_username',
            'pass' => 'your_password'
        ],
        'storage_path' => __DIR__ . '/storage',
        'auth' => [
            'skip_csrf' => true // Skip CSRF for data creation
        ]
    ];

    $schoolkit = SchoolKit::start($config);
    $auth = $schoolkit->auth();
    $directory = $schoolkit->directory();

    echo "✅ SchoolKit initialized\n";

    // Create test user accounts with proper password hashing
    echo "Creating test user accounts...\n";
    
    $adminUserId = $auth->register([
        'email' => 'admin@test.com',
        'password' => 'password123',
        'first_name' => 'Test',
        'last_name' => 'Admin',
        'role' => 'admin'
    ]);
    echo "  Created admin user (ID: $adminUserId)\n";
    
    $teacherUserId = $auth->register([
        'email' => 'teacher@test.com',
        'password' => 'password123',
        'first_name' => 'Demo',
        'last_name' => 'Teacher',
        'role' => 'staff'
    ]);
    echo "  Created teacher user (ID: $teacherUserId)\n";
    
    $studentUserId = $auth->register([
        'email' => 'student@test.com',
        'password' => 'password123',
        'first_name' => 'Demo',
        'last_name' => 'Student',
        'role' => 'student'
    ]);
    echo "  Created student user (ID: $studentUserId)\n";

    // Create sample staff
    echo "Creating sample staff...\n";
    
    $staff1Id = $directory->createStaff([
        'first_name' => 'Jane',
        'last_name' => 'Wilson',
        'email' => 'jane@demo.com',
        'role' => 'teacher'
    ]);
    echo "  Created staff: Jane Wilson (ID: $staff1Id)\n";
    
    $staff2Id = $directory->createStaff([
        'first_name' => 'John',
        'last_name' => 'Davis',
        'email' => 'john@demo.com',
        'role' => 'teacher'
    ]);
    echo "  Created staff: John Davis (ID: $staff2Id)\n";

    // Create sample students
    echo "Creating sample students...\n";
    
    $student1Id = $directory->createStudent([
        'first_name' => 'Alice',
        'last_name' => 'Johnson',
        'email' => 'alice@demo.com',
        'grade_level' => '9'
    ]);
    echo "  Created student: Alice Johnson (ID: $student1Id)\n";
    
    $student2Id = $directory->createStudent([
        'first_name' => 'Bob',
        'last_name' => 'Smith',
        'email' => 'bob@demo.com',
        'grade_level' => '10'
    ]);
    echo "  Created student: Bob Smith (ID: $student2Id)\n";
    
    $student3Id = $directory->createStudent([
        'first_name' => 'Charlie',
        'last_name' => 'Brown',
        'email' => 'charlie@demo.com',
        'grade_level' => '9'
    ]);
    echo "  Created student: Charlie Brown (ID: $student3Id)\n";

    // Create sample guardians
    echo "Creating sample guardians...\n";
    
    $guardian1Id = $directory->createGuardian([
        'first_name' => 'Mary',
        'last_name' => 'Johnson',
        'email' => 'mary.johnson@demo.com',
        'phone' => '+1-555-0101'
    ]);
    echo "  Created guardian: Mary Johnson (ID: $guardian1Id)\n";
    
    $guardian2Id = $directory->createGuardian([
        'first_name' => 'Robert',
        'last_name' => 'Smith',
        'email' => 'robert.smith@demo.com',
        'phone' => '+1-555-0102'
    ]);
    echo "  Created guardian: Robert Smith (ID: $guardian2Id)\n";

    // Link students to guardians
    echo "Linking students to guardians...\n";
    $directory->linkGuardian($student1Id, $guardian1Id, 'mother');
    $directory->linkGuardian($student2Id, $guardian2Id, 'father');
    echo "  Linked students to guardians\n";

    // Create sample classes
    echo "Creating sample classes...\n";
    
    $class1Id = $directory->createClass([
        'code' => 'MATH-ALG2',
        'name' => 'Algebra II',
        'grade' => '10',
        'homeroom_teacher_id' => $staff1Id,
        'room' => 'M101'
    ]);
    echo "  Created class: Algebra II (ID: $class1Id)\n";
    
    $class2Id = $directory->createClass([
        'code' => 'SCI-BIO',
        'name' => 'Biology',
        'grade' => '9',
        'homeroom_teacher_id' => $staff2Id,
        'room' => 'S205'
    ]);
    echo "  Created class: Biology (ID: $class2Id)\n";

    // Enroll students in classes
    echo "Enrolling students in classes...\n";
    $directory->assignStudentToClass($class2Id, $student1Id);
    $directory->assignStudentToClass($class1Id, $student2Id);
    $directory->assignStudentToClass($class2Id, $student3Id);
    echo "  Enrolled students in classes\n";

    echo "\n🎉 Basic sample data creation completed successfully!\n\n";
    
    echo "📊 Summary of created data:\n";
    echo "  • 3 test user accounts (admin, teacher, student)\n";
    echo "  • 2 staff members (Jane Wilson, John Davis)\n";
    echo "  • 3 students (Alice, Bob, Charlie)\n";
    echo "  • 2 guardians with student links\n";
    echo "  • 2 classes with enrollments\n";
    echo "\n✅ Database is ready for basic testing and demos!\n";

    // Display test credentials
    echo "\n🔑 Test Accounts:\n";
    echo "  Admin:   admin@test.com / password123\n";
    echo "  Teacher: teacher@test.com / password123  \n";
    echo "  Student: student@test.com / password123\n";

} catch (Exception $e) {
    echo "❌ Sample data creation failed: " . $e->getMessage() . "\n";
    echo "Stack trace: " . $e->getTraceAsString() . "\n";
    exit(1);
}