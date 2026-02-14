<?php

declare(strict_types=1);

namespace LaravelXdebugMcp\Tools;

use LaravelXdebugMcp\ConnectionManager;
use Exception;

/**
 * Step Control Tool
 *
 * Controls execution flow through step operations:
 * - step_into: Step into function calls
 * - step_over: Step to next line (skip function internals)
 * - step_out: Step out of current function
 * - continue: Continue until next breakpoint
 * - stop: Stop debugging session
 */
class StepControl
{
    private ConnectionManager $connectionManager;

    public function __construct(ConnectionManager $connectionManager)
    {
        $this->connectionManager = $connectionManager;
    }

    /**
     * Step into function calls
     *
     * @return array<string, mixed> Execution state after step
     * @throws Exception if not connected or command fails
     */
    public function stepInto(): array
    {
        $client = $this->connectionManager->getClient();
        $response = $client->sendCommand('step_into');

        if ($response === null) {
            throw new Exception('Failed to step into: No response from Xdebug');
        }

        return $this->parseExecutionState($response);
    }

    /**
     * Step over to next line
     *
     * @return array<string, mixed> Execution state after step
     * @throws Exception if not connected or command fails
     */
    public function stepOver(): array
    {
        $client = $this->connectionManager->getClient();
        $response = $client->sendCommand('step_over');

        if ($response === null) {
            throw new Exception('Failed to step over: No response from Xdebug');
        }

        return $this->parseExecutionState($response);
    }

    /**
     * Step out of current function
     *
     * @return array<string, mixed> Execution state after step
     * @throws Exception if not connected or command fails
     */
    public function stepOut(): array
    {
        $client = $this->connectionManager->getClient();
        $response = $client->sendCommand('step_out');

        if ($response === null) {
            throw new Exception('Failed to step out: No response from Xdebug');
        }

        return $this->parseExecutionState($response);
    }

    /**
     * Continue execution until next breakpoint
     *
     * @return array<string, mixed> Execution state
     * @throws Exception if not connected or command fails
     */
    public function continue(): array
    {
        $client = $this->connectionManager->getClient();
        $response = $client->sendCommand('run');

        if ($response === null) {
            throw new Exception('Failed to continue: No response from Xdebug');
        }

        return [
            'status' => 'running',
            'message' => 'Continuing execution until next breakpoint',
            'command' => 'run',
        ];
    }

    /**
     * Stop debugging session
     *
     * @return array<string, mixed> Result
     */
    public function stop(): array
    {
        try {
            $client = $this->connectionManager->getClient();
            $client->sendCommand('stop');
        } catch (Exception $e) {
            // Ignore errors during stop
        }

        $this->connectionManager->disconnect();

        return [
            'status' => 'stopped',
            'message' => 'Debugging session stopped',
        ];
    }

    /**
     * Pause execution (if running)
     *
     * Note: DBGp doesn't have a native pause command.
     * This is a placeholder for future implementation.
     *
     * @return array<string, mixed> Result
     */
    public function pause(): array
    {
        // DBGp doesn't support pause directly
        // Would need to send a signal to the running process
        return [
            'status' => 'not_implemented',
            'message' => 'Pause is not supported by DBGp protocol',
        ];
    }

    /**
     * Get current execution status
     *
     * @return array<string, mixed> Execution status
     */
    public function getStatus(): array
    {
        try {
            $client = $this->connectionManager->getClient();

            // Try to get status without changing state
            $response = $client->sendCommand('status');

            if ($response !== null) {
                return $this->parseExecutionState($response);
            }
        } catch (Exception $e) {
            // Not connected or error
        }

        return [
            'status' => 'unknown',
            'connected' => false,
            'message' => 'Could not determine execution status',
        ];
    }

    /**
     * Parse execution state from DBGp response
     *
     * @param array<string, mixed> $response DBGp response
     * @return array<string, mixed> Parsed execution state
     */
    private function parseExecutionState(array $response): array
    {
        $attrs = $response['attributes'] ?? [];

        $state = [
            'status' => $attrs['status'] ?? 'unknown',
            'command' => $attrs['command'] ?? '',
        ];

        // Add file and line information if available
        if (isset($attrs['filename'])) {
            $state['file'] = str_replace('file://', '', $attrs['filename']);
        }

        if (isset($attrs['lineno'])) {
            $state['line'] = (int) $attrs['lineno'];
        }

        // Add stack trace if available
        if (isset($response['children'])) {
            $state['stack'] = $this->parseStackTrace($response['children']);
        }

        return $state;
    }

    /**
     * Parse stack trace from DBGp response
     *
     * @param array<array<string, mixed>> $children Stack frame elements
     * @return array<array<string, mixed>> Parsed stack trace
     */
    private function parseStackTrace(array $children): array
    {
        $stack = [];

        foreach ($children as $child) {
            if (isset($child['name']) && $child['name'] === 'stack') {
                $attrs = $child['attributes'] ?? [];
                $stack[] = [
                    'level' => (int) ($attrs['level'] ?? 0),
                    'type' => $attrs['type'] ?? 'file',
                    'file' => isset($attrs['filename']) ? str_replace('file://', '', $attrs['filename']) : '',
                    'line' => (int) ($attrs['lineno'] ?? 0),
                    'function' => $attrs['function'] ?? '',
                    'class' => $attrs['class'] ?? null,
                ];
            }
        }

        // Sort by level (ascending)
        usort($stack, fn($a, $b) => $a['level'] <=> $b['level']);

        return $stack;
    }
}
