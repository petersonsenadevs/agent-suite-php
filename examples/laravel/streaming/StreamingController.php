<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use AgentPHP\Core\Agent;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streaming Controller Example
 *
 * Shows how to implement streaming responses in Laravel.
 */
class StreamingController extends Controller
{
    public function __construct(
        private Agent $agent
    ) {}

    /**
     * Server-Sent Events streaming endpoint.
     */
    public function stream(Request $request): StreamedResponse
    {
        $request->validate([
            'message' => 'required|string',
        ]);

        $message = $request->input('message');

        return response()->stream(function () use ($message) {
            // Disable output buffering
            while (ob_get_level()) {
                ob_end_clean();
            }

            // Send initial event
            echo "event: start\n";
            echo "data: " . json_encode(['status' => 'started']) . "\n\n";
            flush();

            try {
                $stream = $this->agent->chatStream($message);

                foreach ($stream as $chunk) {
                    if ($chunk->hasContent()) {
                        echo "event: content\n";
                        echo "data: " . json_encode(['text' => $chunk->getContent()]) . "\n\n";
                        flush();
                    }

                    if ($chunk->isFinal()) {
                        $usage = $chunk->getUsage();
                        echo "event: done\n";
                        echo "data: " . json_encode([
                            'status' => 'completed',
                            'usage' => $usage ? $usage->toArray() : null,
                        ]) . "\n\n";
                        flush();
                    }
                }
            } catch (\Throwable $e) {
                echo "event: error\n";
                echo "data: " . json_encode(['error' => $e->getMessage()]) . "\n\n";
                flush();
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * AJAX streaming endpoint (for fetch API).
     */
    public function streamAjax(Request $request): StreamedResponse
    {
        $request->validate([
            'message' => 'required|string',
        ]);

        $message = $request->input('message');

        return response()->stream(function () use ($message) {
            while (ob_get_level()) {
                ob_end_clean();
            }

            try {
                $stream = $this->agent->chatStream($message);

                foreach ($stream as $chunk) {
                    if ($chunk->hasContent()) {
                        echo $chunk->getContent();
                        flush();
                    }
                }
            } catch (\Throwable $e) {
                echo "\n[ERROR]: " . $e->getMessage();
            }
        }, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}

// Routes (routes/web.php or routes/api.php):
//
// Route::get('/chat/stream', [StreamingController::class, 'stream']);
// Route::post('/chat/stream-ajax', [StreamingController::class, 'streamAjax']);
