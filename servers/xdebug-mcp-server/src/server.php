<?php

declare(strict_types=1);

/**
 * Laravel Xdebug MCP Server
 *
 * MCP server providing Xdebug debugging tools for Laravel applications.
 * Implements DBGp protocol for communication with Xdebug.
 */

require_once __DIR__ . '/DbgpClient.php';
require_once __DIR__ . '/ConnectionManager.php';
require_once __DIR__ . '/LaravelVariableFormatter.php';
require_once __DIR__ . '/tools/BreakpointManage.php';
require_once __DIR__ . '/tools/StepControl.php';
require_once __DIR__ . '/tools/VariableInspect.php';
require_once __DIR__ . '/tools/DumpCapture.php';

use LaravelXdebugMcp\ConnectionManager;

/**
 * Main MCP Server class
 */
class XdebugMcpServer
{
    private ConnectionManager $connectionManager;
    private array $tools = [];

    public function __construct()
    {
        $this->connectionManager = ConnectionManager::getInstance();
        $this->registerTools();
    }

    /**
     * Register all MCP tools
     */
    private function registerTools(): void
    {
        $this->tools = [
            'add_breakpoint' => [
                'description' => 'Set a breakpoint at a specific line in a PHP file',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'file' => [
                            'type' => 'string',
                            'description' => 'Absolute file path to the PHP file',
                        ],
                        'line' => [
                            'type' => 'integer',
                            'description' => 'Line number for the breakpoint',
                        ],
                        'condition' => [
                            'type' => 'string',
                            'description' => 'Optional conditional expression',
                        ],
                    ],
                    'required' => ['file', 'line'],
                ],
            ],
            'remove_breakpoint' => [
                'description' => 'Remove a breakpoint',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'breakpoint_id' => [
                            'type' => 'string',
                            'description' => 'Breakpoint ID to remove',
                        ],
                    ],
                    'required' => ['breakpoint_id'],
                ],
            ],
            'list_breakpoints' => [
                'description' => 'List all active breakpoints',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [],
                ],
            ],
            'toggle_breakpoint' => [
                'description' => 'Enable or disable a breakpoint',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'breakpoint_id' => [
                            'type' => 'string',
                            'description' => 'Breakpoint ID',
                        ],
                        'enabled' => [
                            'type' => 'boolean',
                            'description' => 'Enable or disable',
                        ],
                    ],
                    'required' => ['breakpoint_id', 'enabled'],
                ],
            ],
            'step_into' => [
                'description' => 'Step into function calls',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [],
                ],
            ],
            'step_over' => [
                'description' => 'Step over to next line',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [],
                ],
            ],
            'step_out' => [
                'description' => 'Step out of current function',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [],
                ],
            ],
            'continue_execution' => [
                'description' => 'Continue execution until next breakpoint',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [],
                ],
            ],
            'stop_debugging' => [
                'description' => 'Stop debugging session',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [],
                ],
            ],
            'get_locals' => [
                'description' => 'Get local variables in current scope',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'depth' => [
                            'type' => 'integer',
                            'description' => 'Context depth (default: 1)',
                        ],
                    ],
                ],
            ],
            'get_globals' => [
                'description' => 'Get global variables',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [],
                ],
            ],
            'evaluate_expression' => [
                'description' => 'Evaluate a PHP expression',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'expression' => [
                            'type' => 'string',
                            'description' => 'PHP expression to evaluate',
                        ],
                    ],
                    'required' => ['expression'],
                ],
            ],
            'capture_last_dump' => [
                'description' => 'Capture the most recent dd() or dump() output',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [],
                ],
            ],
            'get_dump_history' => [
                'description' => 'Get history of all captured dumps',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [],
                ],
            ],
        ];
    }

    /**
     * Run MCP server - read from stdin, write to stdout
     */
    public function run(): void
    {
        // Initialize tools
        $breakpointTool = new \LaravelXdebugMcp\Tools\BreakpointManage($this->connectionManager);
        $stepTool = new \LaravelXdebugMcp\Tools\StepControl($this->connectionManager);
        $variableTool = new \LaravelXdebugMcp\Tools\VariableInspect($this->connectionManager);
        $dumpTool = new \LaravelXdebugMcp\Tools\DumpCapture();

        // Write initialization message
        $this->sendResponse([
            'jsonrpc' => '2.0',
            'method' => 'initialize',
            'result' => [
                'name' => 'laravel-xdebug-mcp-server',
                'version' => '1.0.0',
                'capabilities' => [
                    'tools' => $this->tools,
                ],
            ],
        ]);

        // Main server loop
        while (true) {
            $line = $this->readLine();
            if ($line === null || $line === '') {
                continue;
            }

            $request = json_decode($line, true);
            if ($request === null) {
                $this->sendError('Invalid JSON request');
                continue;
            }

            try {
                $result = $this->handleRequest($request, $breakpointTool, $stepTool, $variableTool, $dumpTool);
                if ($result !== null) {
                    $this->sendResponse($result);
                }
            } catch (\Throwable $e) {
                $this->sendError($e->getMessage(), $request['id'] ?? null);
            }
        }
    }

    /**
     * Handle MCP request
     *
     * @param array<string, mixed> $request MCP request
     * @return array<string, mixed>|null Response or null for notifications
     */
    private function handleRequest(
        array $request,
        \LaravelXdebugMcp\Tools\BreakpointManage $breakpointTool,
        \LaravelXdebugMcp\Tools\StepControl $stepTool,
        \LaravelXdebugMcp\Tools\VariableInspect $variableTool,
        \LaravelXdebugMcp\Tools\DumpCapture $dumpTool
    ): ?array {
        $method = $request['method'] ?? '';
        $params = $request['params'] ?? [];
        $id = $request['id'] ?? null;

        // Handle tools/list
        if ($method === 'tools/list') {
            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'tools' => $this->tools,
                ],
            ];
        }

        // Handle tools/call
        if ($method === 'tools/call') {
            $toolName = $params['name'] ?? '';
            $arguments = $params['arguments'] ?? [];

            return match ($toolName) {
                'add_breakpoint' => $this->wrapToolCall($id, fn() => $breakpointTool->add($arguments['file'], $arguments['line'], $arguments['condition'] ?? null)),
                'remove_breakpoint' => $this->wrapToolCall($id, fn() => $breakpointTool->remove($arguments['breakpoint_id'])),
                'list_breakpoints' => $this->wrapToolCall($id, fn() => $breakpointTool->list()),
                'toggle_breakpoint' => $this->wrapToolCall($id, fn() => $breakpointTool->toggle($arguments['breakpoint_id'], $arguments['enabled'])),
                'step_into' => $this->wrapToolCall($id, fn() => $stepTool->stepInto()),
                'step_over' => $this->wrapToolCall($id, fn() => $stepTool->stepOver()),
                'step_out' => $this->wrapToolCall($id, fn() => $stepTool->stepOut()),
                'continue_execution' => $this->wrapToolCall($id, fn() => $stepTool->continue()),
                'stop_debugging' => $this->wrapToolCall($id, fn() => $stepTool->stop()),
                'get_locals' => $this->wrapToolCall($id, fn() => $variableTool->getLocals($arguments['depth'] ?? 1)),
                'get_globals' => $this->wrapToolCall($id, fn() => $variableTool->getGlobals()),
                'evaluate_expression' => $this->wrapToolCall($id, fn() => $variableTool->evaluate($arguments['expression'])),
                'capture_last_dump' => $this->wrapToolCall($id, fn() => $dumpTool->captureLast()),
                'get_dump_history' => $this->wrapToolCall($id, fn() => $dumpTool->getHistory()),
                default => $this->sendError("Unknown tool: {$toolName}", $id),
            };
        }

        return null;
    }

    /**
     * Wrap tool call with error handling
     *
     * @param mixed $id Request ID
     * @param callable $callback Tool callback
     * @return array<string, mixed> MCP response
     */
    private function wrapToolCall(mixed $id, callable $callback): array
    {
        try {
            $result = $callback();
            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => json_encode($result, JSON_PRETTY_PRINT),
                        ],
                    ],
                ],
            ];
        } catch (\Throwable $e) {
            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'error' => [
                    'code' => -1,
                    'message' => $e->getMessage(),
                ],
            ];
        }
    }

    /**
     * Send response to stdout
     *
     * @param array<string, mixed> $response Response data
     */
    private function sendResponse(array $response): void
    {
        $json = json_encode($response);
        if ($json !== false) {
            echo $json . "\n";
        }
    }

    /**
     * Send error response
     *
     * @param string $message Error message
     * @param mixed $id Request ID
     */
    private function sendError(string $message, mixed $id = null): void
    {
        $this->sendResponse([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => [
                'code' => -1,
                'message' => $message,
            ],
        ]);
    }

    /**
     * Read line from stdin
     */
    private function readLine(): ?string
    {
        $line = fgets(STDIN);
        return $line === false ? null : trim($line);
    }
}

// Run the server
try {
    $server = new XdebugMcpServer();
    $server->run();
} catch (\Throwable $e) {
    fprintf(STDERR, "Error: %s\n", $e->getMessage());
    exit(1);
}
