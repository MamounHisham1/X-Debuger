<?php

declare(strict_types=1);

namespace LaravelXdebugMcp\Tools;

use Exception;

/**
 * Dump Capture Tool
 *
 * Captures and analyzes dd() and dump() output for AI analysis.
 * Uses file-based storage for captured dumps.
 */
class DumpCapture
{
    private string $captureDir;
    private string $indexFile;

    public function __construct()
    {
        $this->captureDir = sys_get_temp_dir() . '/xdebug-dumps';
        $this->indexFile = $this->captureDir . '/index.json';

        // Ensure capture directory exists
        if (!is_dir($this->captureDir)) {
            @mkdir($this->captureDir, 0755, true);
        }

        // Initialize index if it doesn't exist
        if (!file_exists($this->indexFile)) {
            $this->saveIndex([]);
        }
    }

    /**
     * Capture the most recent dd() or dump() output
     *
     * @return array<string, mixed> Captured dump data
     * @throws Exception if no dump found
     */
    public function captureLast(): array
    {
        $dumps = $this->getIndex();

        if (empty($dumps)) {
            throw new Exception('No dumps captured yet');
        }

        // Get the most recent dump
        $lastDump = end($dumps);
        $dumpFile = $this->captureDir . '/' . $lastDump['file'];

        if (!file_exists($dumpFile)) {
            throw new Exception("Dump file not found: {$dumpFile}");
        }

        $content = file_get_contents($dumpFile);
        $data = json_decode($content, true);

        if ($data === null) {
            throw new Exception("Failed to decode dump data: {$dumpFile}");
        }

        return [
            'dump_id' => $lastDump['id'],
            'timestamp' => $lastDump['timestamp'],
            'file' => $lastDump['original_file'],
            'line' => $lastDump['line'],
            'variables' => $data['variables'] ?? [],
            'backtrace' => $data['backtrace'] ?? [],
        ];
    }

    /**
     * Get history of all captured dumps
     *
     * @return array<string, mixed> Dump history
     */
    public function getHistory(): array
    {
        $dumps = $this->getIndex();

        return [
            'dumps' => array_map(function ($dump) {
                return [
                    'id' => $dump['id'],
                    'timestamp' => $dump['timestamp'],
                    'file' => $dump['original_file'],
                    'line' => $dump['line'],
                    'variable_count' => $dump['variable_count'],
                ];
            }, $dumps),
            'count' => count($dumps),
        ];
    }

    /**
     * Analyze a dump for insights and patterns
     *
     * @param string|null $dumpId Dump ID (null for most recent)
     * @return array<string, mixed> Analysis results
     * @throws Exception if dump not found
     */
    public function analyze(?string $dumpId = null): array
    {
        $dump = $dumpId === null
            ? $this->captureLast()
            : $this->getDumpById($dumpId);

        $insights = [];
        $patterns = [];

        // Analyze variables
        foreach ($dump['variables'] as $variable) {
            $type = $variable['type'] ?? 'unknown';
            $value = $variable['value'] ?? null;
            $name = $variable['name'] ?? 'unknown';

            // Pattern: Null values
            if ($value === null) {
                $patterns[] = [
                    'type' => 'null_value',
                    'variable' => $name,
                    'suggestion' => "Variable \${$name} is null. This might indicate a missing or failed assignment.",
                ];
            }

            // Pattern: Empty arrays/collections
            if ($type === 'array' && isset($variable['size']) && $variable['size'] === 0) {
                $patterns[] = [
                    'type' => 'empty_array',
                    'variable' => $name,
                    'suggestion' => "Array \${$name} is empty. Check if data was loaded correctly.",
                ];
            }

            // Pattern: Laravel Eloquent model
            if (isset($variable['laravel_type']) && $variable['laravel_type'] === 'eloquent_model') {
                $insights[] = [
                    'type' => 'eloquent_model',
                    'variable' => $name,
                    'class' => $variable['class'] ?? 'unknown',
                    'suggestion' => "Eloquent model detected. Check relationships and attributes.",
                ];
            }

            // Pattern: Laravel Collection
            if (isset($variable['laravel_type']) && $variable['laravel_type'] === 'collection') {
                $count = $variable['count'] ?? $variable['size'] ?? 0;
                $insights[] = [
                    'type' => 'collection',
                    'variable' => $name,
                    'count' => $count,
                    'suggestion' => $count > 100
                        ? "Large collection ({$count} items). Consider pagination or lazy loading."
                        : "Collection with {$count} items.",
                ];
            }

            // Pattern: Exception/Error objects
            if ($type === 'object' && isset($variable['class'])) {
                $class = $variable['class'];
                if (str_ends_with($class, 'Exception') || $class === 'Error') {
                    $patterns[] = [
                        'type' => 'exception',
                        'variable' => $name,
                        'class' => $class,
                        'suggestion' => "Exception detected. Check error message and stack trace.",
                    ];
                }
            }
        }

        // Analyze backtrace
        if (!empty($dump['backtrace'])) {
            $backtraceInsights = $this->analyzeBacktrace($dump['backtrace']);
            $insights = array_merge($insights, $backtraceInsights);
        }

        return [
            'dump_id' => $dump['dump_id'],
            'timestamp' => $dump['timestamp'],
            'insights' => $insights,
            'patterns' => $patterns,
            'summary' => $this->generateSummary($dump, $insights, $patterns),
        ];
    }

    /**
     * Get a specific dump by ID
     *
     * @param string $dumpId Dump ID
     * @return array<string, mixed> Dump data
     * @throws Exception if dump not found
     */
    private function getDumpById(string $dumpId): array
    {
        $dumps = $this->getIndex();

        foreach ($dumps as $dump) {
            if ($dump['id'] === $dumpId) {
                $dumpFile = $this->captureDir . '/' . $dump['file'];

                if (!file_exists($dumpFile)) {
                    throw new Exception("Dump file not found: {$dumpFile}");
                }

                $content = file_get_contents($dumpFile);
                $data = json_decode($content, true);

                return [
                    'dump_id' => $dump['id'],
                    'timestamp' => $dump['timestamp'],
                    'file' => $dump['original_file'],
                    'line' => $dump['line'],
                    'variables' => $data['variables'] ?? [],
                    'backtrace' => $data['backtrace'] ?? [],
                ];
            }
        }

        throw new Exception("Dump not found: {$dumpId}");
    }

    /**
     * Analyze backtrace for insights
     *
     * @param array<array<string, mixed>> $backtrace Backtrace data
     * @return array<array<string, mixed>> Backtrace insights
     */
    private function analyzeBacktrace(array $backtrace): array
    {
        $insights = [];

        // Check for Laravel-specific patterns
        foreach ($backtrace as $frame) {
            $file = $frame['file'] ?? '';
            $function = $frame['function'] ?? '';

            // Controller action
            if (preg_match('|Controllers/.*Controller\.php|', $file)) {
                $insights[] = [
                    'type' => 'controller',
                    'file' => $file,
                    'line' => $frame['line'] ?? 0,
                    'suggestion' => 'Breakpoint in controller action. Check request data and validation.',
                ];
            }

            // Middleware
            if (str_contains($file, 'Middleware/')) {
                $insights[] = [
                    'type' => 'middleware',
                    'file' => $file,
                    'function' => $function,
                    'suggestion' => 'Breakpoint in middleware. Check authentication, authorization, or request modification.',
                ];
            }

            // Eloquent query
            if (str_contains($function, '->get(') || str_contains($function, '->first(')) {
                $insights[] = [
                    'type' => 'eloquent_query',
                    'function' => $function,
                    'suggestion' => 'Eloquent query breakpoint. Check query conditions and relationships.',
                ];
            }
        }

        return $insights;
    }

    /**
     * Generate a summary of the dump analysis
     *
     * @param array<string, mixed> $dump Dump data
     * @param array<array<string, mixed>> $insights Insights
     * @param array<array<string, mixed>> $patterns Patterns
     * @return string Summary text
     */
    private function generateSummary(array $dump, array $insights, array $patterns): string
    {
        $varCount = count($dump['variables']);
        $patternCount = count($patterns);
        $insightCount = count($insights);

        $summary = "Dump captured at {$dump['file']}:{$dump['line']} with {$varCount} variable(s).";

        if ($patternCount > 0) {
            $summary .= " Found {$patternCount} potential issue(s).";
        }

        if ($insightCount > 0) {
            $summary .= " Generated {$insightCount} insight(s).";
        }

        return $summary;
    }

    /**
     * Get dump index
     *
     * @return array<array<string, mixed>> Dump index
     */
    private function getIndex(): array
    {
        $content = @file_get_contents($this->indexFile);
        if ($content === false) {
            return [];
        }

        $index = json_decode($content, true);
        return $index ?? [];
    }

    /**
     * Save dump index
     *
     * @param array<array<string, mixed>> $index Dump index
     */
    private function saveIndex(array $index): void
    {
        @file_put_contents($this->indexFile, json_encode($index, JSON_PRETTY_PRINT));
    }

    /**
     * Record a dump (called by custom dd() override)
     *
     * @param array $variables Variables to dump
     * @param string $file File where dd() was called
     * @param int $line Line number where dd() was called
     * @return string Dump ID
     */
    public function recordDump(array $variables, string $file, int $line): string
    {
        $dumpId = uniqid('dump_', true);
        $timestamp = time();
        $filename = "dump_{$timestamp}_{$dumpId}.json";
        $filepath = $this->captureDir . '/' . $filename;

        // Capture backtrace
        $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);

        // Prepare dump data
        $dumpData = [
            'id' => $dumpId,
            'timestamp' => $timestamp,
            'original_file' => $file,
            'line' => $line,
            'variables' => $variables,
            'backtrace' => array_slice($backtrace, 0, 10), // Limit to 10 frames
        ];

        // Save to file
        file_put_contents($filepath, json_encode($dumpData, JSON_PRETTY_PRINT));

        // Update index
        $index = $this->getIndex();
        $index[] = [
            'id' => $dumpId,
            'timestamp' => $timestamp,
            'file' => $filename,
            'original_file' => $file,
            'line' => $line,
            'variable_count' => count($variables),
        ];

        // Keep only last 100 dumps
        if (count($index) > 100) {
            $index = array_slice($index, -100);
        }

        $this->saveIndex($index);

        return $dumpId;
    }

    /**
     * Clear all dumps
     *
     * @return array<string, mixed> Result
     */
    public function clear(): array
    {
        // Clear index
        $this->saveIndex([]);

        // Remove all dump files
        $files = glob($this->captureDir . '/dump_*.json');
        foreach ($files as $file) {
            @unlink($file);
        }

        return [
            'success' => true,
            'message' => 'All dumps cleared',
        ];
    }
}
