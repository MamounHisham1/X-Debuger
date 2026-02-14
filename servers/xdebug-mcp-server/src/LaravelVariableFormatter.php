<?php

declare(strict_types=1);

namespace LaravelXdebugMcp;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Formats Laravel-specific types for debugging
 */
class LaravelVariableFormatter
{
    /**
     * Format a variable value with Laravel-specific handling
     *
     * @param mixed $value Variable value
     * @param int $maxDepth Maximum recursion depth
     * @return array<string, mixed> Formatted variable
     */
    public function format(mixed $value, int $maxDepth = 3): array
    {
        return $this->formatValue($value, $maxDepth);
    }

    /**
     * Format a value recursively
     *
     * @param mixed $value Value to format
     * @param int $depth Current depth
     * @return array<string, mixed> Formatted value
     */
    private function formatValue(mixed $value, int $depth): array
    {
        if ($depth <= 0) {
            return [
                'type' => $this->getType($value),
                'value' => '[max depth reached]',
            ];
        }

        if ($value instanceof Model) {
            return $this->formatModel($value, $depth);
        }

        if ($value instanceof Collection) {
            return $this->formatCollection($value, $depth);
        }

        if (is_array($value)) {
            return $this->formatArray($value, $depth);
        }

        if (is_object($value)) {
            return $this->formatObject($value, $depth);
        }

        return [
            'type' => $this->getType($value),
            'value' => $value,
        ];
    }

    /**
     * Format Eloquent model
     *
     * @param Model $model Eloquent model
     * @param int $depth Current depth
     * @return array<string, mixed> Formatted model
     */
    private function formatModel(Model $model, int $depth): array
    {
        return [
            'type' => 'Eloquent Model',
            'class' => get_class($model),
            'attributes' => $this->formatArray($model->getAttributes(), $depth - 1),
            'relations' => array_keys($model->getRelations()),
            'connection' => $model->getConnectionName(),
            'table' => $model->getTable(),
            'exists' => $model->exists,
            'wasRecentlyCreated' => $model->wasRecentlyCreated,
        ];
    }

    /**
     * Format Laravel Collection
     *
     * @param Collection $collection Laravel collection
     * @param int $depth Current depth
     * @return array<string, mixed> Formatted collection
     */
    private function formatCollection(Collection $collection, int $depth): array
    {
        $items = $collection->take(10)->map(function ($item, $key) use ($depth) {
            return [
                'key' => $key,
                'value' => $this->formatValue($item, $depth - 1),
            ];
        })->toArray();

        return [
            'type' => 'Laravel Collection',
            'class' => get_class($collection),
            'count' => $collection->count(),
            'items' => $items,
            'truncated' => $collection->count() > 10,
        ];
    }

    /**
     * Format array
     *
     * @param array $array Array to format
     * @param int $depth Current depth
     * @return array<string, mixed> Formatted array
     */
    private function formatArray(array $array, int $depth): array
    {
        $result = [];

        foreach ($array as $key => $value) {
            $result[(string) $key] = $this->formatValue($value, $depth - 1);
        }

        return [
            'type' => 'array',
            'count' => count($result),
            'value' => $result,
        ];
    }

    /**
     * Format generic object
     *
     * @param object $object Object to format
     * @param int $depth Current depth
     * @return array<string, mixed> Formatted object
     */
    private function formatObject(object $object, int $depth): array
    {
        $properties = [];

        // Handle Laravel Request objects specially
        if (method_exists($object, 'all')) {
            try {
                $data = $object->all();
                $properties['data'] = $this->formatArray($data, $depth - 1);
            } catch (\Throwable $e) {
                $properties['data'] = ['error' => $e->getMessage()];
            }
        }

        // Get object properties using reflection
        try {
            $reflection = new \ReflectionObject($object);
            foreach ($reflection->getProperties() as $property) {
                if ($property->isInitialized($object)) {
                    $property->setAccessible(true);
                    $value = $property->getValue($object);
                    $properties[$property->getName()] = $this->formatValue($value, $depth - 1);
                }
            }
        } catch (\Throwable $e) {
            $properties['_error'] = $e->getMessage();
        }

        return [
            'type' => 'object',
            'class' => get_class($object),
            'properties' => $properties,
        ];
    }

    /**
     * Get variable type
     *
     * @param mixed $value Value to check
     * @return string Type name
     */
    private function getType(mixed $value): string
    {
        return gettype($value);
    }
}
