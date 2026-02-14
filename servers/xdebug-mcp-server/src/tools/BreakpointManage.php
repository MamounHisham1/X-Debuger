<?php

declare(strict_types=1);

namespace LaravelXdebugMcp\Tools;

use LaravelXdebugMcp\ConnectionManager;
use Exception;

/**
 * Breakpoint Management Tool
 *
 * Handles adding, removing, listing, and toggling breakpoints
 * using DBGp protocol commands.
 */
class BreakpointManage
{
    private ConnectionManager $connectionManager;

    public function __construct(ConnectionManager $connectionManager)
    {
        $this->connectionManager = $connectionManager;
    }

    /**
     * Add a breakpoint at a specific file and line
     *
     * @param string $file Absolute file path
     * @param int $line Line number
     * @param string|null $condition Optional conditional breakpoint expression
     * @return array<string, mixed> Result with breakpoint_id
     * @throws Exception if breakpoint cannot be set
     */
    public function add(string $file, int $line, ?string $condition = null): array
    {
        // Validate file exists
        if (!file_exists($file)) {
            throw new Exception("File not found: {$file}");
        }

        // Validate line number
        $fileLines = count(file($file));
        if ($line < 1 || $line > $fileLines) {
            throw new Exception("Invalid line number: {$line} (file has {$fileLines} lines)");
        }

        // Get DBGp client
        $client = $this->connectionManager->getClient();

        // Build DBGp command arguments
        $args = [
            '-t' => 'line',
            '-f' => 'file://' . $file,
            '-n' => $line,
        ];

        if ($condition !== null && $condition !== '') {
            $args['--'] = $condition;
        }

        // Send DBGp command
        $response = $client->sendCommand('breakpoint_set', $args);

        if ($response === null) {
            throw new Exception('Failed to set breakpoint: No response from Xdebug');
        }

        // Check for errors in response
        if (isset($response['attributes']['error'])) {
            throw new Exception('Failed to set breakpoint: ' . $response['attributes']['error']);
        }

        // Get breakpoint ID from response
        $breakpointId = $response['attributes']['id'] ?? null;

        if ($breakpointId === null) {
            // Fallback: generate local ID if Xdebug didn't return one
            $breakpointId = $this->connectionManager->saveBreakpoint($file, $line, $condition);
        } else {
            // Save to session state
            $this->connectionManager->saveBreakpoint($file, $line, $condition);
        }

        return [
            'success' => true,
            'breakpoint_id' => $breakpointId,
            'file' => $file,
            'line' => $line,
            'condition' => $condition,
            'message' => "Breakpoint set at {$file}:{$line}" .
                ($condition ? " (condition: {$condition})" : ''),
        ];
    }

    /**
     * Remove a breakpoint
     *
     * @param string $breakpointId Breakpoint ID
     * @return array<string, mixed> Result
     * @throws Exception if breakpoint cannot be removed
     */
    public function remove(string $breakpointId): array
    {
        $breakpoints = $this->connectionManager->getBreakpoints();
        $found = false;

        foreach ($breakpoints as $bp) {
            if ($bp['id'] === $breakpointId) {
                $found = true;
                break;
            }
        }

        if (!$found) {
            throw new Exception("Breakpoint not found: {$breakpointId}");
        }

        // Try to remove via DBGp
        try {
            $client = $this->connectionManager->getClient();
            $client->sendCommand('breakpoint_remove', ['-d' => $breakpointId]);
        } catch (Exception $e) {
            // DBGp removal failed, but continue with local removal
        }

        // Remove from session state
        $removed = $this->connectionManager->removeBreakpoint($breakpointId);

        return [
            'success' => $removed,
            'breakpoint_id' => $breakpointId,
            'message' => $removed ? "Breakpoint {$breakpointId} removed" : 'Failed to remove breakpoint',
        ];
    }

    /**
     * List all breakpoints
     *
     * @return array<string, mixed> List of breakpoints
     */
    public function list(): array
    {
        $breakpoints = $this->connectionManager->getBreakpoints();

        // Try to get fresh list from DBGp
        try {
            $client = $this->connectionManager->getClient();
            $response = $client->sendCommand('breakpoint_list');

            if ($response !== null && isset($response['children'])) {
                // Merge DBGp response with cached breakpoints
                $dbgpBreakpoints = [];
                foreach ($response['children'] as $child) {
                    $attrs = $child['attributes'] ?? [];
                    $dbgpBreakpoints[] = [
                        'id' => $attrs['id'] ?? '',
                        'file' => str_replace('file://', '', $attrs['filename'] ?? ''),
                        'line' => (int) ($attrs['lineno'] ?? 0),
                        'state' => $attrs['state'] ?? 'enabled',
                        'type' => $attrs['type'] ?? 'line',
                    ];
                }

                // Use DBGp list as source of truth
                return [
                    'breakpoints' => $dbgpBreakpoints,
                    'count' => count($dbgpBreakpoints),
                ];
            }
        } catch (Exception $e) {
            // DBGp list failed, use cached breakpoints
        }

        return [
            'breakpoints' => array_map(function ($bp) {
                return [
                    'id' => $bp['id'],
                    'file' => $bp['file'],
                    'line' => $bp['line'],
                    'state' => $bp['enabled'] ? 'enabled' : 'disabled',
                    'type' => 'line',
                    'condition' => $bp['condition'] ?? null,
                ];
            }, $breakpoints),
            'count' => count($breakpoints),
            'source' => 'cached',
        ];
    }

    /**
     * Toggle breakpoint enabled state
     *
     * @param string $breakpointId Breakpoint ID
     * @param bool $enabled Enable or disable
     * @return array<string, mixed> Result
     * @throws Exception if breakpoint cannot be toggled
     */
    public function toggle(string $breakpointId, bool $enabled): array
    {
        $breakpoints = $this->connectionManager->getBreakpoints();
        $found = false;

        foreach ($breakpoints as $bp) {
            if ($bp['id'] === $breakpointId) {
                $found = true;

                // If disabling, remove from DBGp
                if (!$enabled && $bp['enabled']) {
                    try {
                        $client = $this->connectionManager->getClient();
                        $client->sendCommand('breakpoint_remove', ['-d' => $breakpointId]);
                    } catch (Exception $e) {
                        // Ignore DBGp errors
                    }
                }

                // If enabling, re-add to DBGp
                if ($enabled && !$bp['enabled']) {
                    try {
                        $client = $this->connectionManager->getClient();
                        $client->sendCommand('breakpoint_set', [
                            '-t' => 'line',
                            '-f' => 'file://' . $bp['file'],
                            '-n' => $bp['line'],
                        ]);
                    } catch (Exception $e) {
                        throw new Exception("Failed to enable breakpoint: " . $e->getMessage());
                    }
                }

                break;
            }
        }

        if (!$found) {
            throw new Exception("Breakpoint not found: {$breakpointId}");
        }

        $toggled = $this->connectionManager->toggleBreakpoint($breakpointId, $enabled);

        return [
            'success' => $toggled,
            'breakpoint_id' => $breakpointId,
            'enabled' => $enabled,
            'message' => $toggled
                ? "Breakpoint {$breakpointId} " . ($enabled ? 'enabled' : 'disabled')
                : 'Failed to toggle breakpoint',
        ];
    }
}
