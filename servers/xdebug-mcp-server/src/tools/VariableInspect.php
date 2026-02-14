<?php

declare(strict_types=1);

namespace LaravelXdebugMcp\Tools;

use LaravelXdebugMcp\ConnectionManager;
use LaravelXdebugMcp\LaravelVariableFormatter;
use Exception;

/**
 * Variable Inspection Tool
 *
 * Inspects variables in different contexts:
 * - get_locals: Get local variables in current scope
 * - get_globals: Get global variables
 * - evaluate_expression: Evaluate PHP expression
 * - watch_variable: Watch a specific variable
 */
class VariableInspect
{
    private ConnectionManager $connectionManager;
    private LaravelVariableFormatter $formatter;

    public function __construct(ConnectionManager $connectionManager)
    {
        $this->connectionManager = $connectionManager;
        $this->formatter = new LaravelVariableFormatter();
    }

    /**
     * Get local variables in current scope
     *
     * @param int $depth Context depth (default: 1)
     * @return array<string, mixed> Local variables
     * @throws Exception if not connected or command fails
     */
    public function getLocals(int $depth = 1): array
    {
        $client = $this->connectionManager->getClient();
        $response = $client->sendCommand('context_get', ['-d' => $depth]);

        if ($response === null) {
            throw new Exception('Failed to get locals: No response from Xdebug');
        }

        $variables = $this->parseContext($response);

        return [
            'context' => 'locals',
            'depth' => $depth,
            'count' => count($variables),
            'variables' => $variables,
        ];
    }

    /**
     * Get global variables
     *
     * @return array<string, mixed> Global variables
     * @throws Exception if not connected or command fails
     */
    public function getGlobals(): array
    {
        $client = $this->connectionManager->getClient();
        $response = $client->sendCommand('context_get', ['-c' => 0]);

        if ($response === null) {
            throw new Exception('Failed to get globals: No response from Xdebug');
        }

        $variables = $this->parseContext($response);

        // Filter to common globals and exclude superglobals that are too large
        $filtered = array_filter($variables, function ($var) {
            $name = $var['name'] ?? '';
            // Exclude large superglobals
            if (in_array($name, ['_SERVER', '_ENV', '_GET', '_POST', '_FILES', '_COOKIE'], true)) {
                return false;
            }
            return true;
        });

        return [
            'context' => 'globals',
            'count' => count($filtered),
            'variables' => array_values($filtered),
        ];
    }

    /**
     * Evaluate a PHP expression
     *
     * @param string $expression PHP expression to evaluate
     * @return array<string, mixed> Evaluation result
     * @throws Exception if not connected or command fails
     */
    public function evaluate(string $expression): array
    {
        // Basic security check - don't allow certain dangerous functions
        $dangerous = ['exec(', 'system(', 'shell_exec(', 'passthru(', 'file_get_contents(', 'file_put_contents('];
        foreach ($dangerous as $func) {
            if (str_contains($expression, $func)) {
                throw new Exception("Expression contains potentially dangerous function: {$func}");
            }
        }

        $client = $this->connectionManager->getClient();
        $response = $client->sendCommand('eval', ['--' => $expression]);

        if ($response === null) {
            throw new Exception('Failed to evaluate expression: No response from Xdebug');
        }

        // Check for errors
        if (isset($response['attributes']['error'])) {
            throw new Exception('Evaluation error: ' . $response['attributes']['error']);
        }

        // Parse the result
        $result = $this->parsePropertyValue($response);

        return [
            'expression' => $expression,
            'result' => $result,
        ];
    }

    /**
     * Watch a specific variable
     *
     * @param string $variableName Variable name to watch
     * @return array<string, mixed> Watch result
     * @throws Exception if not connected or command fails
     */
    public function watch(string $variableName): array
    {
        $client = $this->connectionManager->getClient();

        // Build eval command to get variable value
        $expression = '$' . $variableName;
        $response = $client->sendCommand('eval', ['--' => $expression]);

        if ($response === null) {
            throw new Exception('Failed to watch variable: No response from Xdebug');
        }

        $result = $this->parsePropertyValue($response);

        // Save to watch list
        $this->connectionManager->saveWatchVariable($variableName);

        return [
            'variable' => $variableName,
            'value' => $result,
        ];
    }

    /**
     * Parse context response (variables)
     *
     * @param array<string, mixed> $response DBGp response
     * @return array<array<string, mixed>> Parsed variables
     */
    private function parseContext(array $response): array
    {
        $variables = [];

        if (isset($response['children'])) {
            foreach ($response['children'] as $child) {
                if (isset($child['name']) && $child['name'] === 'property') {
                    $variables[] = $this->parsePropertyValue($child);
                }
            }
        }

        return $variables;
    }

    /**
     * Parse property value from DBGp response
     *
     * @param array<string, mixed> $element Property element
     * @return array<string, mixed> Parsed property
     */
    private function parsePropertyValue(array $element): array
    {
        $attrs = $element['attributes'] ?? [];

        $property = [
            'name' => $attrs['name'] ?? '',
            'type' => $attrs['type'] ?? 'unknown',
            'fullname' => $attrs['fullname'] ?? '',
        ];

        // Get value if available
        if (isset($element['value'])) {
            $value = $element['value'];

            // Try to decode as JSON first
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $property['value'] = $decoded;
            } else {
                $property['value'] = $value;
            }
        }

        // Handle children (nested properties)
        if (isset($element['children'])) {
            $children = [];
            foreach ($element['children'] as $child) {
                if (isset($child['name']) && $child['name'] === 'property') {
                    $children[] = $this->parsePropertyValue($child);
                }
            }

            if (!empty($children)) {
                $property['children'] = $children;
                $property['count'] = count($children);
            }
        }

        // Handle size attribute for arrays/objects
        if (isset($attrs['size'])) {
            $property['size'] = (int) $attrs['size'];
        }

        // Handle class name for objects
        if (isset($attrs['classname'])) {
            $property['class'] = $attrs['classname'];
        }

        // Apply Laravel-specific formatting if we have enough info
        if (isset($property['class'])) {
            $className = $property['class'];

            // Check if this is a Laravel Eloquent model
            if (str_contains($className, 'Models\\') || str_contains($className, 'App\\Models\\')) {
                $property['laravel_type'] = 'eloquent_model';
            }

            // Check if this is a Laravel Collection
            if ($className === 'Illuminate\\Support\\Collection' ||
                str_ends_with($className, '\\Collection')) {
                $property['laravel_type'] = 'collection';
            }
        }

        return $property;
    }

    /**
     * Get all watched variables
     *
     * @return array<string, mixed> Watched variables
     */
    public function getWatched(): array
    {
        $watchList = $this->connectionManager->getWatchVariables();
        $results = [];

        foreach ($watchList as $variableName) {
            try {
                $result = $this->watch($variableName);
                $results[] = $result;
            } catch (Exception $e) {
                $results[] = [
                    'variable' => $variableName,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return [
            'count' => count($results),
            'variables' => $results,
        ];
    }
}
