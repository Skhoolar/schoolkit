<?php

declare(strict_types=1);

namespace Skhoolar\SchoolKit\Modules;

use InvalidArgumentException;
use RuntimeException;
use Skhoolar\SchoolKit\Core\DB;
use Skhoolar\SchoolKit\Core\Events;
use Skhoolar\SchoolKit\Core\Validate;

class Directory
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
        $validated = Validate::validate($data, [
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
            Validate::validate(['first_name' => $updateData['first_name']], ['first_name' => 'required|string|min:1|max:100']);
        }

        if (isset($updateData['last_name'])) {
            Validate::validate(['last_name' => $updateData['last_name']], ['last_name' => 'required|string|min:1|max:100']);
        }

        if (isset($updateData['email'])) {
            Validate::validate(['email' => $updateData['email']], ['email' => 'email|max:255']);
        }

        if (isset($updateData['grade_level'])) {
            Validate::validate(['grade_level' => $updateData['grade_level']], ['grade_level' => 'required|string|max:10']);
        }

        if (isset($updateData['status'])) {
            Validate::validate(['status' => $updateData['status']], ['status' => 'in:active,archived']);
        }

        if (isset($updateData['ext_id'])) {
            Validate::validate(['ext_id' => $updateData['ext_id']], ['ext_id' => 'string|max:50']);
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
        $validated = Validate::validate($data, [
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
            Validate::validate(['first_name' => $updateData['first_name']], ['first_name' => 'required|string|min:1|max:100']);
        }

        if (isset($updateData['last_name'])) {
            Validate::validate(['last_name' => $updateData['last_name']], ['last_name' => 'required|string|min:1|max:100']);
        }

        if (isset($updateData['email'])) {
            Validate::validate(['email' => $updateData['email']], ['email' => 'required|email|max:255']);
        }

        if (isset($updateData['phone'])) {
            Validate::validate(['phone' => $updateData['phone']], ['phone' => 'string|max:20']);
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

        Validate::validate(['relationship' => $relationship], ['relationship' => 'required|string|max:40']);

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
        $validated = Validate::validate($data, [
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
            Validate::validate(['first_name' => $updateData['first_name']], ['first_name' => 'required|string|min:1|max:100']);
        }

        if (isset($updateData['last_name'])) {
            Validate::validate(['last_name' => $updateData['last_name']], ['last_name' => 'required|string|min:1|max:100']);
        }

        if (isset($updateData['email'])) {
            Validate::validate(['email' => $updateData['email']], ['email' => 'required|email|max:255']);
        }

        if (isset($updateData['role'])) {
            Validate::validate(['role' => $updateData['role']], ['role' => 'required|string|max:100']);
        }

        return $this->db->update('staff', $updateData, ['id' => $staffId]);
    }

    public function findStaffByEmail(string $email): ?array
    {
        Validate::validate(['email' => $email], ['email' => 'required|email']);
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
        $validated = Validate::validate($data, [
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
            Validate::validate(['code' => $updateData['code']], ['code' => 'required|string|max:20']);
        }

        if (isset($updateData['name'])) {
            Validate::validate(['name' => $updateData['name']], ['name' => 'required|string|max:255']);
        }

        if (isset($updateData['grade'])) {
            Validate::validate(['grade' => $updateData['grade']], ['grade' => 'required|string|max:10']);
        }

        if (isset($updateData['homeroom_teacher_id'])) {
            Validate::validate(['homeroom_teacher_id' => $updateData['homeroom_teacher_id']], ['homeroom_teacher_id' => 'int']);
        }

        if (isset($updateData['room'])) {
            Validate::validate(['room' => $updateData['room']], ['room' => 'string|max:50']);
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