<?php

declare(strict_types=1);

namespace Skhoolar\SchoolKit\Modules;

use InvalidArgumentException;
use RuntimeException;
use DateTime;
use Skhoolar\SchoolKit\Core\DB;
use Skhoolar\SchoolKit\Core\Events;
use Skhoolar\SchoolKit\Core\Mail;
use Skhoolar\SchoolKit\Core\Validate;

class Messaging
{
    private $db;
    private $events;
    private $mail;

    public function __construct($db, $events, $mail)
    {
        $this->db = $db;
        $this->events = $events;
        $this->mail = $mail;
    }

    // Templates
    public function createTemplate(
        string $name, 
        string $subject, 
        ?string $bodyHtml = null, 
        ?string $bodyText = null, 
        ?int $createdBy = null
    ): int {
        Validate::validate([
            'name' => $name,
            'subject' => $subject
        ], [
            'name' => 'required|string|min:1|max:120',
            'subject' => 'required|string|min:1|max:190'
        ]);

        if ($bodyHtml === null && $bodyText === null) {
            throw new InvalidArgumentException('Template must have either HTML or text body');
        }

        if ($createdBy !== null && $createdBy <= 0) {
            throw new InvalidArgumentException('Created by must be positive');
        }

        $templateData = [
            'name' => $name,
            'subject' => $subject,
            'created_at' => date('Y-m-d H:i:s')
        ];

        if ($bodyHtml !== null) {
            $templateData['body_html'] = $bodyHtml;
        }

        if ($bodyText !== null) {
            $templateData['body_text'] = $bodyText;
        }

        if ($createdBy !== null) {
            $templateData['created_by'] = $createdBy;
        }

        return $this->db->insert('message_templates', $templateData);
    }

    public function listTemplates(array $filters = []): array
    {
        $where = [];
        $params = [];

        if (isset($filters['created_by'])) {
            if ($filters['created_by'] <= 0) {
                throw new InvalidArgumentException('Created by must be positive');
            }
            $where[] = 'created_by = ?';
            $params[] = $filters['created_by'];
        }

        if (isset($filters['name']) && !empty($filters['name'])) {
            $where[] = 'name LIKE ?';
            $params[] = '%' . $filters['name'] . '%';
        }

        $sql = 'SELECT * FROM message_templates';

        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $sql .= ' ORDER BY name ASC';

        return $this->db->query($sql, $params)->fetchAll();
    }

    public function deleteTemplate(int $templateId): bool
    {
        if ($templateId <= 0) {
            throw new InvalidArgumentException('Template ID must be positive');
        }

        return $this->db->delete('message_templates', ['id' => $templateId]);
    }

    // Compose
    public function create(array $data): int
    {
        $validated = Validate::validate($data, [
            'subject' => 'required|string|min:1|max:190',
            'body_html' => 'string',
            'body_text' => 'string',
            'created_by' => 'int|min:1',
            'send_at' => 'datetime'
        ]);

        if (empty($validated['body_html']) && empty($validated['body_text'])) {
            throw new InvalidArgumentException('Message must have either HTML or text body');
        }

        $messageData = [
            'subject' => $validated['subject'],
            'created_at' => date('Y-m-d H:i:s')
        ];

        if (!empty($validated['body_html'])) {
            $messageData['body_html'] = $validated['body_html'];
        }

        if (!empty($validated['body_text'])) {
            $messageData['body_text'] = $validated['body_text'];
        }

        if (!empty($validated['created_by'])) {
            $messageData['created_by'] = $validated['created_by'];
        }

        if (!empty($validated['send_at'])) {
            $messageData['send_at'] = $validated['send_at'];
        }

        return $this->db->insert('messages', $messageData);
    }

    public function addTarget(int $messageId, string $scopeType, string $scopeId): bool
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        $validScopes = ['class', 'grade', 'activity', 'manual'];
        if (!in_array($scopeType, $validScopes)) {
            throw new InvalidArgumentException('Invalid scope type');
        }

        Validate::validate(['scope_id' => $scopeId], ['scope_id' => 'required|string|max:64']);

        try {
            $this->db->insert('message_targets', [
                'message_id' => $messageId,
                'scope_type' => $scopeType,
                'scope_id' => $scopeId
            ]);
            return true;
        } catch (RuntimeException $e) {
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return false;
            }
            throw $e;
        }
    }

    public function addManual(int $messageId, string $email, string $name = ''): bool
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        Validate::validate([
            'email' => $email,
            'name' => $name
        ], [
            'email' => 'required|email|max:190',
            'name' => 'string|max:120'
        ]);

        try {
            $this->db->insert('message_recipients', [
                'message_id' => $messageId,
                'email' => $email,
                'name' => $name,
                'status' => 'pending',
                'retry_count' => 0
            ]);
            return true;
        } catch (RuntimeException $e) {
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return false;
            }
            throw $e;
        }
    }

    public function attach(int $messageId, string $filePath, ?string $name = null, ?string $mime = null): bool
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        if (!file_exists($filePath)) {
            throw new InvalidArgumentException('File does not exist');
        }

        $filename = $name ?? basename($filePath);
        $mimeType = $mime;

        if ($mimeType === null) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($filePath);
        }

        Validate::validate([
            'path' => $filePath,
            'filename' => $filename,
            'mime' => $mimeType
        ], [
            'path' => 'required|string|max:255',
            'filename' => 'required|string|max:190',
            'mime' => 'required|string|max:100'
        ]);

        $this->db->insert('message_attachments', [
            'message_id' => $messageId,
            'path' => $filePath,
            'filename' => $filename,
            'mime' => $mimeType
        ]);

        return true;
    }

    // Expand & Send
    public function expandRecipients(int $messageId): int
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        $message = $this->db->get('messages', ['id' => $messageId]);
        if (!$message) {
            throw new InvalidArgumentException('Message not found');
        }

        $targets = $this->db->select('message_targets', ['message_id' => $messageId]);
        $recipientCount = 0;

        foreach ($targets as $target) {
            $emails = $this->expandTarget($target['scope_type'], $target['scope_id']);
            
            foreach ($emails as $email) {
                try {
                    $this->db->insert('message_recipients', [
                        'message_id' => $messageId,
                        'email' => $email['email'],
                        'name' => $email['name'] ?? '',
                        'status' => 'pending',
                        'retry_count' => 0
                    ]);
                    $recipientCount++;
                } catch (RuntimeException $e) {
                    if (strpos($e->getMessage(), 'Duplicate entry') === false) {
                        throw $e;
                    }
                }
            }
        }

        return $recipientCount;
    }

    private function expandTarget(string $scopeType, string $scopeId): array
    {
        switch ($scopeType) {
            case 'class':
                return $this->getClassEmails($scopeId);
            
            case 'grade':
                return $this->getGradeEmails($scopeId);
            
            case 'activity':
                return $this->getActivityEmails($scopeId);
            
            case 'manual':
                return [];
                
            default:
                throw new InvalidArgumentException("Unknown scope type: {$scopeType}");
        }
    }

    private function getClassEmails(string $classId): array
    {
        $sql = 'SELECT DISTINCT g.email, CONCAT(g.first_name, " ", g.last_name) as name
                FROM enrollments e
                INNER JOIN students s ON e.student_id = s.id
                INNER JOIN student_guardians sg ON s.id = sg.student_id
                INNER JOIN guardians g ON sg.guardian_id = g.id
                WHERE e.class_id = ? AND s.status = "active"
                AND g.email NOT IN (SELECT email FROM do_not_contact)';

        return $this->db->query($sql, [$classId])->fetchAll();
    }

    private function getGradeEmails(string $grade): array
    {
        $sql = 'SELECT DISTINCT g.email, CONCAT(g.first_name, " ", g.last_name) as name
                FROM students s
                INNER JOIN student_guardians sg ON s.id = sg.student_id
                INNER JOIN guardians g ON sg.guardian_id = g.id
                WHERE s.grade_level = ? AND s.status = "active"
                AND g.email NOT IN (SELECT email FROM do_not_contact)';

        return $this->db->query($sql, [$grade])->fetchAll();
    }

    private function getActivityEmails(string $activityId): array
    {
        $sql = 'SELECT DISTINCT g.email, CONCAT(g.first_name, " ", g.last_name) as name
                FROM registrations r
                INNER JOIN students s ON r.student_id = s.id
                INNER JOIN student_guardians sg ON s.id = sg.student_id
                INNER JOIN guardians g ON sg.guardian_id = g.id
                WHERE r.activity_id = ? AND r.status = "confirmed" AND s.status = "active"
                AND g.email NOT IN (SELECT email FROM do_not_contact)';

        return $this->db->query($sql, [$activityId])->fetchAll();
    }

    public function sendNow(int $messageId): int
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        $this->db->update('messages', ['send_at' => date('Y-m-d H:i:s')], ['id' => $messageId]);

        $pendingCount = $this->db->query(
            'SELECT COUNT(*) as count FROM message_recipients WHERE message_id = ? AND status = "pending"',
            [$messageId]
        )->fetch();

        return (int)$pendingCount['count'];
    }

    public function schedule(int $messageId, string $sendAt): bool
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        Validate::validate(['send_at' => $sendAt], ['send_at' => 'required|datetime']);

        $sendDateTime = new DateTime($sendAt);
        if ($sendDateTime <= new DateTime()) {
            throw new InvalidArgumentException('Send time must be in the future');
        }

        return $this->db->update('messages', ['send_at' => $sendAt], ['id' => $messageId]);
    }

    public function status(int $messageId): array
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        $sql = 'SELECT status, COUNT(*) as count 
                FROM message_recipients 
                WHERE message_id = ? 
                GROUP BY status';

        $statusCounts = $this->db->query($sql, [$messageId])->fetchAll();

        $totals = ['pending' => 0, 'sent' => 0, 'failed' => 0];
        foreach ($statusCounts as $status) {
            $totals[$status['status']] = (int)$status['count'];
        }

        return [
            'totals' => array_sum($totals),
            'sent' => $totals['sent'],
            'failed' => $totals['failed'],
            'pending' => $totals['pending']
        ];
    }

    public function dryRun(int $messageId): array
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        $message = $this->db->get('messages', ['id' => $messageId]);
        if (!$message) {
            throw new InvalidArgumentException('Message not found');
        }

        $this->expandRecipients($messageId);

        $recipients = $this->db->select('message_recipients', ['message_id' => $messageId]);
        $toEmails = array_column($recipients, 'email');

        $result = [
            'subject' => $message['subject'],
            'to' => $toEmails
        ];

        if (!empty($message['body_html'])) {
            $result['preview_html'] = $message['body_html'];
        }

        if (!empty($message['body_text'])) {
            $result['preview_text'] = $message['body_text'];
        }

        return $result;
    }

    public function unsubscribe(string $email): bool
    {
        Validate::validate(['email' => $email], ['email' => 'required|email|max:190']);

        try {
            $this->db->insert('do_not_contact', ['email' => $email]);
            return true;
        } catch (RuntimeException $e) {
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return false;
            }
            throw $e;
        }
    }

    // Worker methods for bin/send.php
    public function getPendingMessages(): array
    {
        $sql = 'SELECT DISTINCT m.id, m.subject, m.body_html, m.body_text, m.send_at
                FROM messages m
                INNER JOIN message_recipients mr ON m.id = mr.message_id
                WHERE mr.status = "pending" 
                AND (m.send_at IS NULL OR m.send_at <= NOW())
                ORDER BY m.send_at ASC, m.id ASC';

        return $this->db->query($sql)->fetchAll();
    }

    public function getPendingRecipients(int $messageId, int $limit = 50): array
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        $sql = 'SELECT * FROM message_recipients 
                WHERE message_id = ? AND status = "pending" 
                ORDER BY id ASC 
                LIMIT ?';

        return $this->db->query($sql, [$messageId, $limit])->fetchAll();
    }

    public function markSent(int $recipientId): bool
    {
        if ($recipientId <= 0) {
            throw new InvalidArgumentException('Recipient ID must be positive');
        }

        return $this->db->update('message_recipients', [
            'status' => 'sent',
            'updated_at' => date('Y-m-d H:i:s')
        ], ['id' => $recipientId]);
    }

    public function markFailed(int $recipientId, string $error): bool
    {
        if ($recipientId <= 0) {
            throw new InvalidArgumentException('Recipient ID must be positive');
        }

        $recipient = $this->db->get('message_recipients', ['id' => $recipientId]);
        if (!$recipient) {
            return false;
        }

        $retryCount = $recipient['retry_count'] + 1;

        return $this->db->update('message_recipients', [
            'status' => $retryCount >= 4 ? 'failed' : 'pending',
            'last_error' => $error,
            'retry_count' => $retryCount,
            'updated_at' => date('Y-m-d H:i:s')
        ], ['id' => $recipientId]);
    }

    public function getMessageAttachments(int $messageId): array
    {
        if ($messageId <= 0) {
            throw new InvalidArgumentException('Message ID must be positive');
        }

        return $this->db->select('message_attachments', ['message_id' => $messageId]);
    }

    public function shouldRetry(array $recipient): bool
    {
        $retryCount = $recipient['retry_count'];
        
        if ($retryCount >= 4) {
            return false;
        }

        if ($recipient['updated_at'] === null) {
            return true;
        }

        $lastTry = new DateTime($recipient['updated_at']);
        $now = new DateTime();
        $diff = $now->getTimestamp() - $lastTry->getTimestamp();

        $delays = [0, 60, 300, 900, 3600]; // 0, 1m, 5m, 15m, 1h
        $requiredDelay = $delays[$retryCount] ?? 3600;

        return $diff >= $requiredDelay;
    }

    /**
     * PERFORMANCE FIX: Batch version of markSent() to prevent N+1 queries
     */
    public function markSentBatch(array $recipientIds): bool
    {
        if (empty($recipientIds)) {
            return true;
        }

        // Validate all IDs are positive integers
        foreach ($recipientIds as $id) {
            if (!is_int($id) || $id <= 0) {
                throw new InvalidArgumentException('All recipient IDs must be positive integers');
            }
        }

        $placeholders = str_repeat('?,', count($recipientIds) - 1) . '?';
        $sql = "UPDATE message_recipients SET status = 'sent', updated_at = ? WHERE id IN ({$placeholders})";
        
        $params = [date('Y-m-d H:i:s')];
        $params = array_merge($params, $recipientIds);

        return $this->db->query($sql, $params)->rowCount() > 0;
    }

    /**
     * PERFORMANCE FIX: Batch version of markFailed() to prevent N+1 queries
     */
    public function markFailedBatch(array $failures): bool
    {
        if (empty($failures)) {
            return true;
        }

        // Validate input format: [['id' => 123, 'error' => 'message'], ...]
        foreach ($failures as $failure) {
            if (!isset($failure['id'], $failure['error']) || !is_int($failure['id']) || $failure['id'] <= 0) {
                throw new InvalidArgumentException('Each failure must have valid id and error message');
            }
        }

        // Get current retry counts for all failed recipients in one query
        $recipientIds = array_column($failures, 'id');
        $placeholders = str_repeat('?,', count($recipientIds) - 1) . '?';
        $sql = "SELECT id, retry_count FROM message_recipients WHERE id IN ({$placeholders})";
        
        $recipients = $this->db->query($sql, $recipientIds)->fetchAll();
        $retryCountMap = array_column($recipients, 'retry_count', 'id');

        // Build batch update using CASE statements
        $whenClauses = [];
        $errorClauses = [];
        $retryClauses = [];
        $params = [];

        foreach ($failures as $failure) {
            $id = $failure['id'];
            $error = $failure['error'];
            $currentRetryCount = $retryCountMap[$id] ?? 0;
            $newRetryCount = $currentRetryCount + 1;
            $newStatus = $newRetryCount >= 4 ? 'failed' : 'pending';

            $whenClauses[] = "WHEN ? THEN ?";
            $errorClauses[] = "WHEN ? THEN ?";  
            $retryClauses[] = "WHEN ? THEN ?";
            
            $params[] = $id;
            $params[] = $newStatus;
            $params[] = $id;
            $params[] = $error;
            $params[] = $id;
            $params[] = $newRetryCount;
        }

        $whenClause = implode(' ', $whenClauses);
        $errorClause = implode(' ', $errorClauses);
        $retryClause = implode(' ', $retryClauses);
        $idsPlaceholder = str_repeat('?,', count($recipientIds) - 1) . '?';
        
        $updateSql = "UPDATE message_recipients SET 
                        status = CASE id {$whenClause} END,
                        last_error = CASE id {$errorClause} END,
                        retry_count = CASE id {$retryClause} END,
                        updated_at = ?
                      WHERE id IN ({$idsPlaceholder})";

        $params[] = date('Y-m-d H:i:s');
        $params = array_merge($params, $recipientIds);

        return $this->db->query($updateSql, $params)->rowCount() > 0;
    }
}