<?php

declare(strict_types=1);

namespace AgentPHP\Streaming;

/**
 * Parser for Server-Sent Events (SSE) streams.
 *
 * SSEParser handles the parsing of SSE format data as specified in the
 * W3C Server-Sent Events specification. It supports both standard SSE
 * format and the variations used by different LLM providers.
 *
 * @package AgentPHP\Streaming
 */
class SSEParser
{
    /**
     * @var string|null The current event type
     */
    private ?string $currentEventType = null;

    /**
     * @var string The current data buffer
     */
    private string $currentData = '';

    /**
     * @var string|null The current event ID
     */
    private ?string $currentId = null;

    /**
     * @var int|null Retry interval in milliseconds
     */
    private ?int $retry = null;

    /**
     * @var string Buffer for incomplete lines
     */
    private string $lineBuffer = '';

    /**
     * Parses a single line of SSE data.
     *
     * @param string $line The line to parse
     *
     * @return array Array of parsed events (may be empty or contain multiple events)
     */
    public function parseLine(string $line): array
    {
        $events = [];

        // Handle line continuations
        $line = $this->lineBuffer . $line;
        $this->lineBuffer = '';

        // Remove trailing whitespace but preserve leading
        $line = rtrim($line, "\r\n");

        // Empty line indicates end of event
        if ($line === '') {
            $event = $this->dispatchEvent();
            if ($event !== null) {
                $events[] = $event;
            }
            return $events;
        }

        // Skip comments (lines starting with :)
        if (strpos($line, ':') === 0) {
            return $events;
        }

        // Parse field
        $colonPos = strpos($line, ':');

        if ($colonPos === false) {
            // Line without colon - treat entire line as field name
            $this->processField($line, '');
        } else {
            $field = substr($line, 0, $colonPos);
            $value = substr($line, $colonPos + 1);

            // Remove single leading space from value if present
            if (strlen($value) > 0 && $value[0] === ' ') {
                $value = substr($value, 1);
            }

            $this->processField($field, $value);
        }

        return $events;
    }

    /**
     * Parses multiple lines of SSE data.
     *
     * @param string $data The data to parse (may contain multiple lines)
     *
     * @return array Array of parsed events
     */
    public function parse(string $data): array
    {
        $events = [];
        $lines = preg_split('/\r\n|\r|\n/', $data);

        foreach ($lines as $line) {
            $lineEvents = $this->parseLine($line);
            $events = array_merge($events, $lineEvents);
        }

        return $events;
    }

    /**
     * Parses a complete SSE stream.
     *
     * @param string $stream The complete stream data
     *
     * @return array Array of all parsed events
     */
    public function parseStream(string $stream): array
    {
        $this->reset();
        $events = $this->parse($stream);

        // Dispatch any remaining event
        $finalEvent = $this->dispatchEvent();
        if ($finalEvent !== null) {
            $events[] = $finalEvent;
        }

        return $events;
    }

    /**
     * Processes an SSE field.
     *
     * @param string $field The field name
     * @param string $value The field value
     */
    private function processField(string $field, string $value): void
    {
        switch ($field) {
            case 'event':
                $this->currentEventType = $value;
                break;

            case 'data':
                // Append data with newline separator for multi-line data
                if ($this->currentData !== '') {
                    $this->currentData .= "\n";
                }
                $this->currentData .= $value;
                break;

            case 'id':
                // Empty ID is valid (resets the ID)
                $this->currentId = $value !== '' ? $value : null;
                break;

            case 'retry':
                // Retry must be a valid integer
                if (ctype_digit($value)) {
                    $this->retry = (int) $value;
                }
                break;

            default:
                // Ignore unknown fields per spec
                break;
        }
    }

    /**
     * Dispatches the current event and resets state.
     *
     * @return array|null The event data or null if no data
     */
    private function dispatchEvent(): ?array
    {
        // Only dispatch if we have data
        if ($this->currentData === '') {
            $this->resetEventState();
            return null;
        }

        $event = [
            'event' => $this->currentEventType ?? 'message',
            'data' => $this->currentData,
        ];

        if ($this->currentId !== null) {
            $event['id'] = $this->currentId;
        }

        if ($this->retry !== null) {
            $event['retry'] = $this->retry;
        }

        $this->resetEventState();

        return $event;
    }

    /**
     * Resets the event state for the next event.
     */
    private function resetEventState(): void
    {
        $this->currentEventType = null;
        $this->currentData = '';
        // Note: ID and retry persist across events per SSE spec
    }

    /**
     * Resets the parser completely.
     */
    public function reset(): void
    {
        $this->currentEventType = null;
        $this->currentData = '';
        $this->currentId = null;
        $this->retry = null;
        $this->lineBuffer = '';
    }

    /**
     * Parses JSON data from an SSE event.
     *
     * @param array $event The SSE event
     *
     * @return array|null The parsed JSON or null on failure
     */
    public static function parseEventJson(array $event): ?array
    {
        $data = $event['data'] ?? '';

        if ($data === '' || $data === '[DONE]') {
            return null;
        }

        $decoded = json_decode($data, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Extracts the data field from an SSE line.
     *
     * @param string $line The SSE line
     *
     * @return string|null The data value or null if not a data line
     */
    public static function extractData(string $line): ?string
    {
        $line = trim($line);

        if (strpos($line, 'data:') !== 0) {
            return null;
        }

        $data = substr($line, 5);

        // Remove leading space if present
        if (strlen($data) > 0 && $data[0] === ' ') {
            $data = substr($data, 1);
        }

        return $data;
    }

    /**
     * Extracts the event type from an SSE line.
     *
     * @param string $line The SSE line
     *
     * @return string|null The event type or null if not an event line
     */
    public static function extractEventType(string $line): ?string
    {
        $line = trim($line);

        if (strpos($line, 'event:') !== 0) {
            return null;
        }

        $eventType = substr($line, 6);

        if (strlen($eventType) > 0 && $eventType[0] === ' ') {
            $eventType = substr($eventType, 1);
        }

        return $eventType;
    }

    /**
     * Checks if a line indicates the end of stream.
     *
     * @param string $line The line to check
     *
     * @return bool
     */
    public static function isEndOfStream(string $line): bool
    {
        $data = self::extractData($line);

        if ($data === null) {
            return false;
        }

        return $data === '[DONE]' || $data === 'done';
    }

    /**
     * Gets the last event ID.
     *
     * @return string|null
     */
    public function getLastEventId(): ?string
    {
        return $this->currentId;
    }

    /**
     * Gets the retry interval.
     *
     * @return int|null
     */
    public function getRetryInterval(): ?int
    {
        return $this->retry;
    }

    /**
     * Checks if there's pending data.
     *
     * @return bool
     */
    public function hasPendingData(): bool
    {
        return $this->currentData !== '' || $this->lineBuffer !== '';
    }

    /**
     * Appends data to the line buffer.
     *
     * @param string $data The data to append
     */
    public function appendToBuffer(string $data): void
    {
        $this->lineBuffer .= $data;
    }

    /**
     * Flushes the line buffer.
     *
     * @return string The buffered data
     */
    public function flushBuffer(): string
    {
        $data = $this->lineBuffer;
        $this->lineBuffer = '';
        return $data;
    }
}
