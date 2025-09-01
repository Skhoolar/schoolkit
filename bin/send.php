#!/usr/bin/env php
<?php

declare(strict_types=1);

use Skhoolar\SchoolKit\SchoolKit;

require_once __DIR__ . '/../vendor/autoload.php';

function printUsage(): void
{
    echo "SchoolKit Message Sender\n";
    echo "Usage: php bin/send.php [options]\n";
    echo "Options:\n";
    echo "  --config <file>    Configuration file (default: config.php)\n";
    echo "  --batch-size <n>   Number of emails to process per batch (default: 50)\n";
    echo "  --dry-run          Show what would be sent without actually sending\n";
    echo "  --verbose          Show detailed output\n";
    echo "  --help             Show this help message\n";
    echo "\nThis worker processes pending message recipients and sends emails.\n";
    echo "It implements exponential backoff for failed sends: 1m, 5m, 15m, 1h\n";
}

function loadConfig(string $configFile): array
{
    if (!file_exists($configFile)) {
        throw new RuntimeException("Configuration file not found: {$configFile}");
    }

    $config = require $configFile;
    
    if (!is_array($config)) {
        throw new RuntimeException("Configuration file must return an array");
    }

    return $config;
}

function log_message(string $message, bool $verbose = false): void
{
    global $verboseMode;
    
    if (!$verbose || $verboseMode) {
        echo '[' . date('Y-m-d H:i:s') . '] ' . $message . "\n";
    }
}

function processMessage(SchoolKit $schoolKit, array $message, int $batchSize, bool $dryRun): array
{
    $messaging = $schoolKit->messaging();
    $mail = $schoolKit->mail();
    $events = $schoolKit->events();
    
    $messageId = $message['id'];
    $processed = 0;
    $sent = 0;
    $failed = 0;
    $skipped = 0;

    log_message("Processing message #{$messageId}: \"{$message['subject']}\"", true);

    $recipients = $messaging->getPendingRecipients($messageId, $batchSize);
    
    if (empty($recipients)) {
        log_message("No pending recipients for message #{$messageId}", true);
        return ['processed' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];
    }

    $attachments = $messaging->getMessageAttachments($messageId);

    // PERFORMANCE FIX: Collect results for batch processing instead of individual database calls
    $sentRecipientIds = [];
    $failedRecipients = [];

    foreach ($recipients as $recipient) {
        $processed++;
        
        if (!$messaging->shouldRetry($recipient)) {
            $skipped++;
            log_message("Skipping recipient #{$recipient['id']} (retry delay not met)", true);
            continue;
        }

        $emailData = [
            'to' => $recipient['email'],
            'subject' => $message['subject']
        ];

        if (!empty($message['body_html'])) {
            $emailData['html'] = $message['body_html'];
        }

        if (!empty($message['body_text'])) {
            $emailData['text'] = $message['body_text'];
        }

        if (!empty($attachments)) {
            $emailData['attachments'] = [];
            foreach ($attachments as $attachment) {
                if (file_exists($attachment['path'])) {
                    $emailData['attachments'][] = [
                        'path' => $attachment['path'],
                        'name' => $attachment['filename'],
                        'type' => $attachment['mime']
                    ];
                }
            }
        }

        if ($dryRun) {
            log_message("DRY RUN: Would send to {$recipient['email']} ({$recipient['name']})", true);
            $sent++;
            continue;
        }

        try {
            $success = $mail->send($emailData);
            
            if ($success) {
                // PERFORMANCE FIX: Collect for batch processing
                $sentRecipientIds[] = $recipient['id'];
                $sent++;
                
                $events->emit('Msg.Sent', [
                    'message_id' => $messageId,
                    'recipient_id' => $recipient['id'],
                    'email' => $recipient['email'],
                    'name' => $recipient['name']
                ]);
                
                log_message("✓ Sent to {$recipient['email']} ({$recipient['name']})", true);
            } else {
                throw new RuntimeException('Mail send returned false');
            }
        } catch (Exception $e) {
            $errorMessage = $e->getMessage();
            
            // PERFORMANCE FIX: Collect for batch processing
            $failedRecipients[] = [
                'id' => $recipient['id'],
                'error' => $errorMessage
            ];
            $failed++;
            
            $events->emit('Msg.Failed', [
                'message_id' => $messageId,
                'recipient_id' => $recipient['id'],
                'email' => $recipient['email'],
                'name' => $recipient['name'],
                'error' => $errorMessage,
                'retry_count' => $recipient['retry_count'] + 1
            ]);
            
            log_message("✗ Failed to send to {$recipient['email']}: {$errorMessage}", true);
        }

        usleep(100000); // 100ms delay between sends
    }

    // PERFORMANCE FIX: Batch update database operations
    if (!empty($sentRecipientIds)) {
        $messaging->markSentBatch($sentRecipientIds);
        log_message("Batch updated " . count($sentRecipientIds) . " sent recipients", true);
    }

    if (!empty($failedRecipients)) {
        $messaging->markFailedBatch($failedRecipients);
        log_message("Batch updated " . count($failedRecipients) . " failed recipients", true);
    }

    return [
        'processed' => $processed,
        'sent' => $sent,
        'failed' => $failed,
        'skipped' => $skipped
    ];
}

// Parse command line arguments
$options = getopt('', ['config:', 'batch-size:', 'dry-run', 'verbose', 'help']);

if (isset($options['help'])) {
    printUsage();
    exit(0);
}

$verboseMode = isset($options['verbose']);
$dryRun = isset($options['dry-run']);
$batchSize = isset($options['batch-size']) ? (int)$options['batch-size'] : 50;

if ($batchSize < 1 || $batchSize > 1000) {
    echo "Error: Batch size must be between 1 and 1000\n";
    exit(1);
}

try {
    $configFile = $options['config'] ?? 'config.php';
    $config = loadConfig($configFile);
    
    $schoolKit = SchoolKit::start($config);
    $messaging = $schoolKit->messaging();

    log_message("SchoolKit Message Sender starting" . ($dryRun ? " (DRY RUN)" : ""));
    log_message("Batch size: {$batchSize}", true);

    $pendingMessages = $messaging->getPendingMessages();
    
    if (empty($pendingMessages)) {
        log_message("No pending messages found");
        exit(0);
    }

    log_message("Found " . count($pendingMessages) . " message(s) with pending recipients");

    $totalStats = [
        'messages' => 0,
        'processed' => 0,
        'sent' => 0,
        'failed' => 0,
        'skipped' => 0
    ];

    foreach ($pendingMessages as $message) {
        $totalStats['messages']++;
        
        $stats = processMessage($schoolKit, $message, $batchSize, $dryRun);
        
        $totalStats['processed'] += $stats['processed'];
        $totalStats['sent'] += $stats['sent'];
        $totalStats['failed'] += $stats['failed'];
        $totalStats['skipped'] += $stats['skipped'];

        if ($stats['processed'] > 0) {
            log_message("Message #{$message['id']}: {$stats['sent']} sent, {$stats['failed']} failed, {$stats['skipped']} skipped");
        }
    }

    log_message("Processing complete");
    log_message("Summary: {$totalStats['messages']} messages, {$totalStats['processed']} recipients processed");
    log_message("Results: {$totalStats['sent']} sent, {$totalStats['failed']} failed, {$totalStats['skipped']} skipped");

    if ($dryRun) {
        log_message("This was a dry run - no emails were actually sent");
    }

} catch (Exception $e) {
    log_message("Error: " . $e->getMessage());
    exit(1);
}