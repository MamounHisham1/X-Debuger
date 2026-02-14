<?php

declare(strict_types=1);

namespace LaravelXdebugMcp;

use Exception;

/**
 * Manages DBGp connection state and session persistence
 */
class ConnectionManager
{
    private static ?self $instance = null;
    private ?DbgpClient $client = null;
    private array $breakpoints = [];
    private array $watchVariables = [];
    private string $cacheFile;

    private function __construct()
    {
        $cacheDir = sys_get_temp_dir() . '/xdebug-mcp';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        $this->cacheFile = $cacheDir . '/session.json';
        $this->loadState();
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Get or create DBGp client
     */
    public function getClient(): DbgpClient
    {
        if ($this->client === null) {
            $this->client = new DbgpClient();
            $this->client->connect();
            $this->restoreBreakpoints();
        }

        return $this->client;
    }

    /**
     * Save breakpoint to cache
     */
    public function saveBreakpoint(string $file, int $line, ?string $condition = null): string
    {
        $id = uniqid('bp_', true);

        $this->breakpoints[$id] = [
            'id' => $id,
            'file' => $file,
            'line' => $line,
            'condition' => $condition,
            'enabled' => true,
            'created_at' => time(),
        ];

        $this->saveState();

        return $id;
    }

    /**
     * Remove breakpoint
     */
    public function removeBreakpoint(string $breakpointId): bool
    {
        if (isset($this->breakpoints[$breakpointId])) {
            unset($this->breakpoints[$breakpointId]);
            $this->saveState();
            return true;
        }

        return false;
    }

    /**
     * Toggle breakpoint enabled state
     */
    public function toggleBreakpoint(string $breakpointId, bool $enabled): bool
    {
        if (isset($this->breakpoints[$breakpointId])) {
            $this->breakpoints[$breakpointId]['enabled'] = $enabled;
            $this->saveState();
            return true;
        }

        return false;
    }

    /**
     * Get all breakpoints
     */
    public function getBreakpoints(): array
    {
        return array_values($this->breakpoints);
    }

    /**
     * Restore breakpoints on reconnection
     */
    private function restoreBreakpoints(): void
    {
        foreach ($this->breakpoints as $bp) {
            if ($bp['enabled']) {
                try {
                    $this->client->sendCommand('breakpoint_set', [
                        '-t' => 'line',
                        '-f' => 'file://' . $bp['file'],
                        '-n' => $bp['line'],
                    ]);
                } catch (Exception $e) {
                    // Breakpoint restoration failed, continue
                }
            }
        }
    }

    /**
     * Save watch variable
     */
    public function saveWatchVariable(string $variableName): void
    {
        if (!in_array($variableName, $this->watchVariables, true)) {
            $this->watchVariables[] = $variableName;
            $this->saveState();
        }
    }

    /**
     * Remove watch variable
     */
    public function removeWatchVariable(string $variableName): bool
    {
        $key = array_search($variableName, $this->watchVariables, true);
        if ($key !== false) {
            unset($this->watchVariables[$key]);
            $this->watchVariables = array_values($this->watchVariables);
            $this->saveState();
            return true;
        }

        return false;
    }

    /**
     * Get watch variables
     */
    public function getWatchVariables(): array
    {
        return $this->watchVariables;
    }

    /**
     * Save session state to file
     */
    private function saveState(): void
    {
        $state = [
            'breakpoints' => $this->breakpoints,
            'watch_variables' => $this->watchVariables,
        ];

        @file_put_contents($this->cacheFile, json_encode($state, JSON_PRETTY_PRINT));
    }

    /**
     * Load session state from file
     */
    private function loadState(): void
    {
        if (!file_exists($this->cacheFile)) {
            return;
        }

        $content = @file_get_contents($this->cacheFile);
        if ($content === false) {
            return;
        }

        $state = json_decode($content, true);
        if ($state !== null) {
            $this->breakpoints = $state['breakpoints'] ?? [];
            $this->watchVariables = $state['watch_variables'] ?? [];
        }
    }

    /**
     * Clear all session state
     */
    public function clearState(): void
    {
        $this->breakpoints = [];
        $this->watchVariables = [];
        $this->saveState();
    }

    /**
     * Disconnect and cleanup
     */
    public function disconnect(): void
    {
        if ($this->client !== null) {
            $this->client->disconnect();
            $this->client = null;
        }
    }
}
