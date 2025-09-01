<?php

declare(strict_types=1);

namespace Skhoolar\SchoolKit\Core;

use InvalidArgumentException;
use RuntimeException;

class Mail
{
    private string $storagePath;
    private string $transport;

    public function __construct(string $storagePath, string $transport = 'log')
    {
        $this->storagePath = $storagePath;
        $this->transport = $transport;

        if (!is_dir($this->storagePath)) {
            if (!mkdir($this->storagePath, 0755, true)) {
                throw new RuntimeException("Failed to create storage directory: {$this->storagePath}");
            }
        }
    }

    public function send(array $message): bool
    {
        $this->validateMessage($message);

        switch ($this->transport) {
            case 'log':
                return $this->sendViaLog($message);
            case 'mail':
                return $this->sendViaMail($message);
            default:
                throw new InvalidArgumentException("Unknown mail transport: {$this->transport}");
        }
    }

    public function setTransport(string $transport): void
    {
        if (!in_array($transport, ['log', 'mail'])) {
            throw new InvalidArgumentException("Invalid mail transport: {$transport}");
        }
        $this->transport = $transport;
    }

    private function validateMessage(array $message): void
    {
        if (empty($message['to'])) {
            throw new InvalidArgumentException('Mail message must have a "to" field');
        }

        if (empty($message['subject'])) {
            throw new InvalidArgumentException('Mail message must have a "subject" field');
        }

        if (empty($message['text']) && empty($message['html'])) {
            throw new InvalidArgumentException('Mail message must have either "text" or "html" content');
        }

        if (is_string($message['to'])) {
            if (!filter_var($message['to'], FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Invalid email address in "to" field');
            }
        } elseif (is_array($message['to'])) {
            foreach ($message['to'] as $email) {
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new InvalidArgumentException("Invalid email address: {$email}");
                }
            }
        } else {
            throw new InvalidArgumentException('"to" field must be string or array');
        }
    }

    private function sendViaLog(array $message): bool
    {
        $logFile = $this->storagePath . '/mail.log';
        
        $logEntry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'to' => $message['to'],
            'subject' => $message['subject'],
            'text' => $message['text'] ?? null,
            'html' => $message['html'] ?? null,
            'attachments' => $message['attachments'] ?? []
        ];

        $logLine = json_encode($logEntry, JSON_UNESCAPED_UNICODE) . "\n";

        if (file_put_contents($logFile, $logLine, FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException("Failed to write to mail log: {$logFile}");
        }

        return true;
    }

    private function sendViaMail(array $message): bool
    {
        $to = is_array($message['to']) ? implode(', ', array_map([$this, 'sanitizeHeader'], $message['to'])) : $this->sanitizeHeader($message['to']);
        $subject = $this->sanitizeHeader($message['subject']);
        $body = $message['html'] ?? $message['text'];

        $headers = [];

        if (isset($message['html'])) {
            $headers[] = 'Content-Type: text/html; charset=UTF-8';
        } else {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        }

        $headers[] = 'From: noreply@schoolkit.local';
        $headers[] = 'X-Mailer: SchoolKit';

        $headersString = implode("\r\n", $headers);

        $result = mail($to, $subject, $body, $headersString);

        if (!$result) {
            throw new RuntimeException('Failed to send mail via PHP mail() function');
        }

        return true;
    }

    public function getLogEntries(int $limit = 100): array
    {
        $logFile = $this->storagePath . '/mail.log';

        if (!file_exists($logFile)) {
            return [];
        }

        $lines = file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            throw new RuntimeException("Failed to read mail log: {$logFile}");
        }

        $entries = array_slice(array_reverse($lines), 0, $limit);
        
        return array_map(function($line) {
            $decoded = json_decode($line, true);
            return $decoded ?? ['error' => 'Invalid log entry'];
        }, $entries);
    }

    private function sanitizeHeader(string $header): string
    {
        // Remove CR/LF characters to prevent header injection
        return str_replace(["\r", "\n"], '', $header);
    }

    public function clearLog(): bool
    {
        $logFile = $this->storagePath . '/mail.log';
        
        if (file_exists($logFile)) {
            return unlink($logFile);
        }

        return true;
    }
}