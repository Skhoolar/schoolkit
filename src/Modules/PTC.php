<?php

declare(strict_types=1);

namespace Skhoolar\SchoolKit\Modules;

use InvalidArgumentException;
use RuntimeException;
use DateTime;
use DateTimeZone;
use Skhoolar\SchoolKit\Core\DB;
use Skhoolar\SchoolKit\Core\Events;
use Skhoolar\SchoolKit\Core\Validate;

class PTC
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

        Validate::validate([
            'date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime
        ], [
            'date' => 'required|date',
            'start_time' => 'required|string',
            'end_time' => 'required|string'
        ]);

        if ($location !== null) {
            Validate::validate(['location' => $location], ['location' => 'string|max:120']);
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
            Validate::validate(['date' => $filters['date']], ['date' => 'required|date']);
            $where[] = 'date = ?';
            $params[] = $filters['date'];
        }

        if (isset($filters['from'])) {
            Validate::validate(['from' => $filters['from']], ['from' => 'required|datetime']);
            $where[] = 'starts_at >= ?';
            $params[] = $filters['from'];
        }

        if (isset($filters['to'])) {
            Validate::validate(['to' => $filters['to']], ['to' => 'required|datetime']);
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

        Validate::validate([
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

        Validate::validate([
            'guardian_name' => $guardianName,
            'guardian_email' => $guardianEmail
        ], [
            'guardian_name' => 'required|string|min:1|max:120',
            'guardian_email' => 'required|email|max:190'
        ]);

        if ($notes !== null) {
            Validate::validate(['notes' => $notes], ['notes' => 'string']);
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

        Validate::validate(['date' => $date], ['date' => 'required|date']);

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
        Validate::validate(['email' => $email], ['email' => 'required|email']);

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

        Validate::validate(['date' => $date], ['date' => 'required|date']);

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

        Validate::validate(['date' => $date], ['date' => 'required|date']);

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