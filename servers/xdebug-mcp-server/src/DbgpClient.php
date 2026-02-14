<?php

declare(strict_types=1);

namespace LaravelXdebugMcp;

use Exception;
use XMLReader;

/**
 * DBGp (Debug Adapter Protocol) Client for Xdebug
 *
 * Implements the DBGp protocol to communicate with Xdebug.
 * See: https://xdebug.org/docs/dbgp
 */
class DbgpClient
{
    private ?resource $socket = null;
    private bool $isConnected = false;
    private string $host = '127.0.0.1';
    private int $port = 9003;
    private int $timeout = 30;
    private int $transactionId = 0;
    private string $buffer = '';

    /**
     * Create a new DBGp client instance
     */
    public function __construct(?string $host = null, ?int $port = null, ?int $timeout = null)
    {
        $this->host = $host ?? getenv('XDEBUG_HOST') ?: '127.0.0.1';
        $this->port = $port ?? (int) (getenv('XDEBUG_PORT') ?: 9003);
        $this->timeout = $timeout ?? (int) (getenv('XDEBUG_TIMEOUT') ?: 30);
    }

    /**
     * Connect to Xdebug
     *
     * @throws Exception if connection fails
     */
    public function connect(): bool
    {
        $this->socket = @fsockopen(
            $this->host,
            $this->port,
            $errorCode,
            $errorMessage,
            $this->timeout
        );

        if ($this->socket === false) {
            throw new Exception(
                "Failed to connect to Xdebug at {$this->host}:{$this->port}. " .
                "Error: {$errorMessage} ({$errorCode})"
            );
        }

        stream_set_timeout($this->socket, $this->timeout);
        $this->isConnected = true;

        // Wait for Xdebug initiation message
        $initMessage = $this->readResponse();
        if ($initMessage && $initMessage->getName() === 'init') {
            return true;
        }

        return true;
    }

    /**
     * Disconnect from Xdebug
     */
    public function disconnect(): void
    {
        if ($this->socket && is_resource($this->socket)) {
            $this->sendCommand('stop');
            fclose($this->socket);
        }

        $this->socket = null;
        $this->isConnected = false;
    }

    /**
     * Check if connected to Xdebug
     */
    public function isConnected(): bool
    {
        return $this->isConnected && $this->socket && is_resource($this->socket);
    }

    /**
     * Send a DBGp command and read the response
     *
     * @param string $command DBGp command (e.g., 'breakpoint_set', 'step_into')
     * @param array<string, string|int> $args Command arguments
     * @return array<string, mixed>|null Parsed response or null on failure
     * @throws Exception if not connected or command fails
     */
    public function sendCommand(string $command, array $args = []): ?array
    {
        if (!$this->isConnected()) {
            throw new Exception('Not connected to Xdebug. Call connect() first.');
        }

        $txnId = $this->nextTransactionId();
        $cmd = $this->buildCommand($command, $args, $txnId);

        fwrite($this->socket, $cmd);

        return $this->parseResponse($this->readResponse());
    }

    /**
     * Build a DBGp command string
     *
     * @param string $command DBGp command
     * @param array<string, string|int> $args Command arguments
     * @param string $txnId Transaction ID
     * @return string Formatted DBGp command
     */
    private function buildCommand(string $command, array $args, string $txnId): string
    {
        $cmd = "{$command} -i {$txnId}";

        foreach ($args as $key => $value) {
            if (str_starts_with($key, '-')) {
                $cmd .= " {$key}";
                if ($value !== '') {
                    $escapedValue = addslashes((string) $value);
                    $cmd .= " \"{$escapedValue}\"";
                }
            } else {
                $cmd .= " -{$key} \"" . addslashes((string) $value) . "\"";
            }
        }

        return $cmd . "\0";
    }

    /**
     * Read response from Xdebug
     *
     * @return XMLReader|null XML reader for the response
     * @throws Exception if reading fails
     */
    private function readResponse(): ?XMLReader
    {
        if (!$this->socket || !is_resource($this->socket)) {
            return null;
        }

        $response = '';
        $nullCount = 0;

        // DBGp responses are null-terminated
        while (!feof($this->socket)) {
            $char = fgetc($this->socket);

            if ($char === "\0") {
                $nullCount++;
                if ($nullCount === 2) {
                    break;
                }
            } else {
                $nullCount = 0;
                $response .= $char;
            }
        }

        if (empty($response)) {
            return null;
        }

        $reader = new XMLReader();
        $reader->XML($response, null, LIBXML_NOERROR | LIBXML_NOWARNING);

        if ($reader->read()) {
            return $reader;
        }

        return null;
    }

    /**
     * Parse DBGp XML response into array
     *
     * @param XMLReader|null $reader XML reader
     * @return array<string, mixed>|null Parsed response
     */
    private function parseResponse(?XMLReader $reader): ?array
    {
        if ($reader === null) {
            return null;
        }

        $response = [
            'name' => $reader->name,
            'attributes' => $this->parseAttributes($reader),
        ];

        // Parse child elements
        if ($reader->read()) {
            $children = [];
            do {
                if ($reader->nodeType === XMLReader::ELEMENT) {
                    $children[] = $this->parseElement($reader);
                }
            } while ($reader->next());

            if (!empty($children)) {
                $response['children'] = $children;
            }
        }

        $reader->close();

        return $response;
    }

    /**
     * Parse XML element
     *
     * @param XMLReader $reader XML reader
     * @return array<string, mixed> Parsed element
     */
    private function parseElement(XMLReader $reader): array
    {
        $element = [
            'name' => $reader->name,
            'attributes' => $this->parseAttributes($reader),
        ];

        // Get text content if present
        if ($reader->read() && $reader->nodeType === XMLReader::TEXT) {
            $element['value'] = $reader->value;
            $reader->read(); // Move past text
        }

        return $element;
    }

    /**
     * Parse XML element attributes
     *
     * @param XMLReader $reader XML reader
     * @return array<string, string> Attributes
     */
    private function parseAttributes(XMLReader $reader): array
    {
        $attributes = [];

        if ($reader->hasAttributes) {
            while ($reader->moveToNextAttribute()) {
                $attributes[$reader->name] = $reader->value;
            }
            $reader->moveToElement();
        }

        return $attributes;
    }

    /**
     * Get next transaction ID
     */
    private function nextTransactionId(): string
    {
        return (string) $this->transactionId++;
    }

    /**
     * Get connection status
     */
    public function getStatus(): array
    {
        return [
            'connected' => $this->isConnected(),
            'host' => $this->host,
            'port' => $this->port,
            'timeout' => $this->timeout,
        ];
    }

    public function __destruct()
    {
        $this->disconnect();
    }
}
