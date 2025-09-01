<?php

declare(strict_types=1);

namespace Skhoolar\SchoolKit\Core;

use InvalidArgumentException;
use RuntimeException;

class Files
{
    private string $storagePath;
    private array $config;
    private array $allowedMimeTypes = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'image/svg+xml',
        'text/plain',
        'text/csv',
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    ];
    private int $maxFileSize = 10485760; // 10MB

    public function __construct(string $storagePath, array $config = [])
    {
        $this->storagePath = rtrim($storagePath, '/');
        $this->config = $config;
        
        if (!is_dir($this->storagePath)) {
            if (!mkdir($this->storagePath, 0755, true)) {
                throw new RuntimeException("Failed to create storage directory: {$this->storagePath}");
            }
        }
    }

    public function store(array $uploadedFile, array $options = []): array
    {
        $this->validateUploadedFile($uploadedFile);

        $targetDir = $options['directory'] ?? 'uploads';
        $preserveOriginalName = $options['preserve_name'] ?? false;
        $allowedMimeTypes = $options['allowed_mime_types'] ?? $this->allowedMimeTypes;
        $maxFileSize = $options['max_file_size'] ?? $this->maxFileSize;

        // SECURITY FIX: Prevent path traversal attacks
        $targetDir = $this->sanitizeDirectory($targetDir);

        if ($uploadedFile['size'] > $maxFileSize) {
            throw new InvalidArgumentException("File size exceeds maximum allowed size of {$maxFileSize} bytes");
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($uploadedFile['tmp_name']);

        if (!in_array($mimeType, $allowedMimeTypes)) {
            throw new InvalidArgumentException("File type '{$mimeType}' is not allowed");
        }

        // Additional defense-in-depth validation
        if (!empty($this->config['max_upload_bytes']) && $uploadedFile['size'] > $this->config['max_upload_bytes']) {
            throw new RuntimeException('Uploaded file too large');
        }
        
        if (!empty($this->config['allowed_extensions'])) {
            $ext = strtolower(pathinfo($uploadedFile['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $this->config['allowed_extensions'], true)) {
                throw new RuntimeException('File type not allowed');
            }
        }

        $uploadDir = $this->storagePath . '/' . $targetDir;
        
        // SECURITY FIX: Validate the final path stays within storage boundaries
        $this->validatePathSecurity($uploadDir);
        
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true)) {
                throw new RuntimeException("Failed to create upload directory: {$uploadDir}");
            }
        }

        $originalName = $uploadedFile['name'];
        $extension = pathinfo($originalName, PATHINFO_EXTENSION);

        if ($preserveOriginalName) {
            $filename = $this->sanitizeFilename($originalName);
            $targetPath = $uploadDir . '/' . $filename;
            
            $counter = 1;
            $baseName = pathinfo($filename, PATHINFO_FILENAME);
            
            while (file_exists($targetPath)) {
                $filename = $baseName . "_{$counter}." . $extension;
                $targetPath = $uploadDir . '/' . $filename;
                $counter++;
            }
        } else {
            $filename = $this->generateUniqueFilename($extension);
            $targetPath = $uploadDir . '/' . $filename;
        }

        if (!move_uploaded_file($uploadedFile['tmp_name'], $targetPath)) {
            throw new RuntimeException('Failed to move uploaded file to storage location');
        }

        chmod($targetPath, 0644);

        $relativePath = trim($targetDir, '/') . '/' . $filename;

        return [
            'path' => $relativePath,
            'filename' => $filename,
            'original_name' => $originalName,
            'size' => $uploadedFile['size'],
            'mime' => $mimeType,
            'extension' => $extension,
            'full_path' => $targetPath
        ];
    }

    public function delete(string $path): bool
    {
        if (strpos($path, '..') !== false) {
            throw new InvalidArgumentException('Path cannot contain ".." for security reasons');
        }

        $fullPath = $this->storagePath . '/' . ltrim($path, '/');

        if (!file_exists($fullPath)) {
            return false;
        }

        if (!is_file($fullPath)) {
            throw new InvalidArgumentException('Path does not point to a file');
        }

        if (!unlink($fullPath)) {
            throw new RuntimeException("Failed to delete file: {$path}");
        }

        return true;
    }

    public function exists(string $path): bool
    {
        if (strpos($path, '..') !== false) {
            throw new InvalidArgumentException('Path cannot contain ".." for security reasons');
        }

        $fullPath = $this->storagePath . '/' . ltrim($path, '/');
        return is_file($fullPath);
    }

    public function getFullPath(string $path): string
    {
        if (strpos($path, '..') !== false) {
            throw new InvalidArgumentException('Path cannot contain ".." for security reasons');
        }

        return $this->storagePath . '/' . ltrim($path, '/');
    }

    public function getFileInfo(string $path): array
    {
        $fullPath = $this->getFullPath($path);

        if (!is_file($fullPath)) {
            throw new InvalidArgumentException('File does not exist');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        
        return [
            'path' => $path,
            'full_path' => $fullPath,
            'filename' => basename($path),
            'size' => filesize($fullPath),
            'mime' => $finfo->file($fullPath),
            'modified' => filemtime($fullPath),
            'extension' => pathinfo($path, PATHINFO_EXTENSION)
        ];
    }

    public function createDirectory(string $path): bool
    {
        if (strpos($path, '..') !== false) {
            throw new InvalidArgumentException('Path cannot contain ".." for security reasons');
        }

        $fullPath = $this->storagePath . '/' . ltrim($path, '/');

        if (is_dir($fullPath)) {
            return true;
        }

        return mkdir($fullPath, 0755, true);
    }

    public function setAllowedMimeTypes(array $mimeTypes): void
    {
        $this->allowedMimeTypes = $mimeTypes;
    }

    public function setMaxFileSize(int $bytes): void
    {
        $this->maxFileSize = $bytes;
    }

    private function validateUploadedFile(array $uploadedFile): void
    {
        $requiredKeys = ['name', 'type', 'tmp_name', 'error', 'size'];
        
        foreach ($requiredKeys as $key) {
            if (!isset($uploadedFile[$key])) {
                throw new InvalidArgumentException("Missing required key '{$key}' in uploaded file array");
            }
        }

        if ($uploadedFile['error'] !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException($this->getUploadErrorMessage($uploadedFile['error']));
        }

        if (!is_uploaded_file($uploadedFile['tmp_name'])) {
            throw new InvalidArgumentException('File was not uploaded via HTTP POST');
        }
    }

    private function getUploadErrorMessage(int $error): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE => 'File exceeds upload_max_filesize directive',
            UPLOAD_ERR_FORM_SIZE => 'File exceeds MAX_FILE_SIZE directive',
            UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
            UPLOAD_ERR_EXTENSION => 'File upload stopped by extension',
            default => 'Unknown upload error'
        };
    }

    private function sanitizeFilename(string $filename): string
    {
        $filename = preg_replace('/[^a-zA-Z0-9\-_\.\s]/', '', $filename);
        $filename = preg_replace('/\s+/', '_', $filename);
        $filename = trim($filename, '.-_');
        
        if (empty($filename)) {
            return 'file_' . uniqid();
        }

        return $filename;
    }

    private function generateUniqueFilename(string $extension): string
    {
        $timestamp = date('Y-m-d_H-i-s');
        $random = bin2hex(random_bytes(8));
        
        return $timestamp . '_' . $random . ($extension ? '.' . $extension : '');
    }

    /**
     * SECURITY: Sanitize directory path to prevent path traversal attacks
     */
    private function sanitizeDirectory(string $directory): string
    {
        // Reject any path containing traversal sequences
        if (strpos($directory, '..') !== false || strpos($directory, '..\\') !== false) {
            throw new InvalidArgumentException('Directory path cannot contain ".." sequences for security reasons');
        }
        
        // Reject absolute paths
        if (str_starts_with($directory, '/') || preg_match('/^[a-zA-Z]:/', $directory)) {
            throw new InvalidArgumentException('Directory path cannot be absolute for security reasons');
        }
        
        // Remove any null bytes or control characters
        $directory = preg_replace('/[\x00-\x1F\x7F]/', '', $directory);
        
        // Normalize path separators and clean up
        $directory = str_replace('\\', '/', $directory);
        $directory = trim($directory, '/');
        
        // Ensure directory is not empty after sanitization
        if (empty($directory)) {
            return 'uploads';
        }
        
        return $directory;
    }

    /**
     * SECURITY: Validate that the final resolved path stays within storage boundaries
     */
    private function validatePathSecurity(string $path): void
    {
        $resolvedPath = realpath($path) ?: $path;
        $storageRealPath = realpath($this->storagePath);
        
        // If storage path doesn't exist yet, use the configured path
        if (!$storageRealPath) {
            $storageRealPath = $this->storagePath;
        }
        
        // Ensure the resolved path starts with the storage path
        if (!str_starts_with($resolvedPath, $storageRealPath)) {
            throw new InvalidArgumentException('Path traversal attempt detected - path must stay within storage directory');
        }
    }
}