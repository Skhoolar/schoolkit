<?php

declare(strict_types=1);

namespace Skhoolar\SchoolKit\Core;

class Events
{
    private array $listeners = [];

    public function on(string $event, callable $callback): void
    {
        if (!isset($this->listeners[$event])) {
            $this->listeners[$event] = [];
        }

        $this->listeners[$event][] = $callback;
    }

    public function emit(string $event, array $payload = []): void
    {
        if (!isset($this->listeners[$event])) {
            return;
        }

        foreach ($this->listeners[$event] as $callback) {
            call_user_func($callback, $payload);
        }
    }

    public function off(string $event, ?callable $callback = null): void
    {
        if (!isset($this->listeners[$event])) {
            return;
        }

        if ($callback === null) {
            unset($this->listeners[$event]);
            return;
        }

        $this->listeners[$event] = array_filter(
            $this->listeners[$event],
            fn($listener) => $listener !== $callback
        );

        if (empty($this->listeners[$event])) {
            unset($this->listeners[$event]);
        }
    }

    public function getListeners(string $event): array
    {
        return $this->listeners[$event] ?? [];
    }

    public function hasListeners(string $event): bool
    {
        return isset($this->listeners[$event]) && !empty($this->listeners[$event]);
    }
}