<?php

declare(strict_types=1);

namespace Skhoolar\SchoolKit\Modules;

use InvalidArgumentException;
use RuntimeException;
use Skhoolar\SchoolKit\Core\DB;
use Skhoolar\SchoolKit\Core\Events;
use Skhoolar\SchoolKit\Core\Validate;

class ASA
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
        $validated = Validate::validate($data, [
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
            Validate::validate(['title' => $updateData['title']], ['title' => 'required|string|min:1|max:120']);
        }

        if (isset($updateData['season'])) {
            Validate::validate(['season' => $updateData['season']], ['season' => 'required|string|min:1|max:40']);
        }

        if (isset($updateData['day_of_week'])) {
            Validate::validate(['day_of_week' => $updateData['day_of_week']], ['day_of_week' => 'required|int|min:0|max:6']);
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
            Validate::validate(['location' => $updateData['location']], ['location' => 'string|max:120']);
        }

        if (isset($updateData['capacity'])) {
            Validate::validate(['capacity' => $updateData['capacity']], ['capacity' => 'required|int|min:1']);
        }

        if (isset($updateData['fee'])) {
            Validate::validate(['fee' => $updateData['fee']], ['fee' => 'numeric|min:0']);
            $updateData['fee'] = number_format((float)$updateData['fee'], 2, '.', '');
        }

        if (isset($updateData['archived'])) {
            Validate::validate(['archived' => $updateData['archived']], ['archived' => 'in:0,1']);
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

        Validate::validate(['role' => $role], ['role' => 'required|string|max:40']);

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

        Validate::validate(['date' => $date], ['date' => 'required|date']);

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

        Validate::validate(['date' => $date], ['date' => 'required|date']);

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

        Validate::validate(['from' => $from, 'to' => $to], [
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