<?php

declare(strict_types=1);

namespace Skhoolar\SchoolKit;

use InvalidArgumentException;
use RuntimeException;
use PDO;
use PDOException;
use Skhoolar\SchoolKit\Core\DB;
use Skhoolar\SchoolKit\Core\Mail;
use Skhoolar\SchoolKit\Core\Events;
use Skhoolar\SchoolKit\Core\CSRF;
use Skhoolar\SchoolKit\Core\Files;
use Skhoolar\SchoolKit\Modules\Directory;
use Skhoolar\SchoolKit\Modules\PTC;
use Skhoolar\SchoolKit\Modules\ASA;
use Skhoolar\SchoolKit\Modules\Messaging;
use Skhoolar\SchoolKit\Modules\Auth;

class SchoolKit
{
    private $db;
    private $mail;
    private $events;
    private $csrf;
    private $files;
    private string $storagePath;
    private array $config;
    private $directory = null;
    private $ptc = null;
    private $asa = null;
    private $messaging = null;
    private $auth = null;

    private function __construct(array $config)
    {
        $this->config = $config;
        $this->storagePath = $config['storage_path'] ?? getcwd() . '/storage';
        
        try {
            // Build PDO options based on database type
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            
            // Add MySQL-specific options only for MySQL connections
            if (str_starts_with($config['db']['dsn'], 'mysql:')) {
                $options[PDO::MYSQL_ATTR_INIT_COMMAND] = "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci";
            }
            
            $pdo = new PDO(
                $config['db']['dsn'],
                $config['db']['user'],
                $config['db']['pass'],
                $options
            );
        } catch (PDOException $e) {
            // Do not leak credentials. Keep message generic; preserve code/trace.
            throw new PDOException('Database connection failed', (int) $e->getCode(), $e);
        }

        $this->db = new DB($pdo);
        $this->mail = new Mail($this->storagePath);
        $this->events = new Events();
        $csrfConfig = $this->config['csrf'] ?? [];
        $this->csrf = new CSRF($csrfConfig);
        $filesConfig = $this->config['files'] ?? [];
        $this->files = new Files($this->storagePath, $filesConfig);
    }

    public static function start(array $config): self
    {
        if (!isset($config['db']['dsn'])) {
            throw new InvalidArgumentException('Database DSN is required');
        }
        if (!isset($config['db']['user'])) {
            throw new InvalidArgumentException('Database user is required');
        }
        if (!isset($config['db']['pass'])) {
            throw new InvalidArgumentException('Database password is required');
        }

        return new self($config);
    }

    public function db(): DB
    {
        return $this->db;
    }

    public function mail(): Mail
    {
        return $this->mail;
    }

    public function events(): Events
    {
        return $this->events;
    }

    public function csrf(): CSRF
    {
        return $this->csrf;
    }

    public function files(): Files
    {
        return $this->files;
    }

    public function directory(): Directory
    {
        if ($this->directory === null) {
            $this->directory = new Directory($this->db, $this->events, $this->storagePath);
        }
        return $this->directory;
    }

    public function ptc(): PTC
    {
        if ($this->ptc === null) {
            $this->ptc = new PTC($this->db, $this->events, $this->storagePath);
        }
        return $this->ptc;
    }

    public function asa(): ASA
    {
        if ($this->asa === null) {
            $this->asa = new ASA($this->db, $this->events, $this->storagePath);
        }
        return $this->asa;
    }

    public function messaging(): Messaging
    {
        if ($this->messaging === null) {
            $this->messaging = new Messaging($this->db, $this->events, $this->mail);
        }
        return $this->messaging;
    }

    public function auth(): Auth
    {
        if ($this->auth === null) {
            $authConfig = $this->config['auth'] ?? [];
            $this->auth = new Auth($this->db, $this->events, $this->csrf, $authConfig);
        }
        return $this->auth;
    }
}