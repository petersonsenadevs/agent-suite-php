<?php

declare(strict_types=1);

namespace AgentPHP\Tracing;

use AgentPHP\Core\Agent;
use AgentPHP\Core\ReActStep;
use AgentPHP\Core\Response;
use AgentPHP\Tools\ToolCall;
use AgentPHP\Tools\ToolResult;
use Throwable;

/**
 * Automatic tracing integration for Agent.
 *
 * Attaches to an Agent instance and automatically traces all operations
 * including chat messages, LLM calls, tool executions, and ReAct steps.
 *
 * Supports conversation sessions where multiple chats share the same trace_id.
 */
class AgentTracer
{
    /** @var Agent The agent to trace */
    private Agent $agent;

    /** @var Tracer The tracer instance */
    private Tracer $tracer;

    /** @var Span|null Current session span (root span for conversation) */
    private ?Span $sessionSpan = null;

    /** @var Span|null Current chat span */
    private ?Span $currentChatSpan = null;

    /** @var Span|null Current tool span */
    private ?Span $currentToolSpan = null;

    /** @var bool Whether to include message content in traces */
    private bool $includeMessageContent;

    /** @var bool Whether to include tool arguments in traces */
    private bool $includeToolArguments;

    /** @var bool Whether to include tool results in traces */
    private bool $includeToolResults;

    /** @var int Maximum content length to include (truncate after) */
    private int $maxContentLength;

    /** @var array<string, Span> ReAct step spans by step number */
    private array $reactSpans = [];

    /** @var string|null Current session ID */
    private ?string $sessionId = null;

    /** @var int Chat message counter within session */
    private int $chatCounter = 0;

    /**
     * Creates a new AgentTracer.
     *
     * @param Agent $agent The agent to trace
     * @param Tracer|null $tracer The tracer instance (uses singleton if not provided)
     * @param array $options Configuration options:
     *   - include_message_content: (bool) Include full message content (default: true)
     *   - include_tool_arguments: (bool) Include tool arguments (default: true)
     *   - include_tool_results: (bool) Include tool results (default: true)
     *   - max_content_length: (int) Max content length to include (default: 10000)
     *   - session_id: (string|null) Session ID for grouping traces (default: auto-generated)
     */
    public function __construct(
        Agent $agent,
        ?Tracer $tracer = null,
        array $options = []
    ) {
        $this->agent = $agent;
        $this->tracer = $tracer ?? Tracer::getInstance();

        $this->includeMessageContent = $options['include_message_content'] ?? true;
        $this->includeToolArguments = $options['include_tool_arguments'] ?? true;
        $this->includeToolResults = $options['include_tool_results'] ?? true;
        $this->maxContentLength = $options['max_content_length'] ?? 10000;
        $this->sessionId = $options['session_id'] ?? null;

        $this->attachCallbacks();
    }

    /**
     * Creates and attaches an AgentTracer to an agent.
     *
     * @param Agent $agent The agent to trace
     * @param Tracer|null $tracer The tracer instance
     * @param array $options Configuration options
     */
    public static function attach(
        Agent $agent,
        ?Tracer $tracer = null,
        array $options = []
    ): self {
        return new self($agent, $tracer, $options);
    }

    /**
     * Gets the tracer instance.
     */
    public function getTracer(): Tracer
    {
        return $this->tracer;
    }

    /**
     * Gets the current chat span.
     */
    public function getCurrentChatSpan(): ?Span
    {
        return $this->currentChatSpan;
    }

    /**
     * Gets the current session span.
     */
    public function getSessionSpan(): ?Span
    {
        return $this->sessionSpan;
    }

    /**
     * Gets the current session ID.
     */
    public function getSessionId(): ?string
    {
        return $this->sessionId;
    }

    /**
     * Starts a new conversation session.
     *
     * All subsequent chats will be grouped under this session's trace_id.
     *
     * @param string|null $sessionId Optional session ID (auto-generated if not provided)
     * @return string The session ID
     */
    public function startSession(?string $sessionId = null): string
    {
        // End any existing session first
        if ($this->sessionSpan !== null) {
            $this->endSession();
        }

        $this->sessionId = $sessionId ?? 'session_' . bin2hex(random_bytes(8));
        $this->chatCounter = 0;

        $agentName = $this->agent->getName() ?? 'agent';

        // Create the root session span
        $this->sessionSpan = $this->tracer->startTrace(
            "session.{$agentName}",
            Span::KIND_AGENT,
            [
                'session.id' => $this->sessionId,
                'agent.name' => $agentName,
                'llm.provider' => $this->agent->getProvider()->getName(),
                'llm.model' => $this->agent->getProvider()->getModel(),
                'agent.has_tools' => $this->agent->hasTools(),
                'agent.tool_count' => $this->agent->getTools()->count(),
            ]
        );

        $this->sessionSpan->addEvent('session.start', [
            'session.id' => $this->sessionId,
        ]);

        return $this->sessionId;
    }

    /**
     * Ends the current conversation session.
     *
     * Flushes all pending spans and closes the session.
     */
    public function endSession(): void
    {
        if ($this->sessionSpan === null) {
            return;
        }

        // Update session attributes with final stats
        $this->sessionSpan->setAttribute('session.chat_count', $this->chatCounter);
        $this->sessionSpan->addEvent('session.end', [
            'session.id' => $this->sessionId,
            'chat_count' => $this->chatCounter,
        ]);

        $this->sessionSpan->setStatus(Span::STATUS_OK);
        $this->tracer->endSpan($this->sessionSpan);

        $this->sessionSpan = null;
        $this->sessionId = null;
        $this->chatCounter = 0;

        // Flush to send all session spans
        $this->tracer->flush();
    }

    /**
     * Checks if a session is currently active.
     */
    public function hasActiveSession(): bool
    {
        return $this->sessionSpan !== null;
    }

    /**
     * Attaches tracing callbacks to the agent.
     */
    private function attachCallbacks(): void
    {
        // Chat callbacks
        $this->agent->beforeChat(function (string $input, array $options) {
            $this->onBeforeChat($input, $options);
        });

        $this->agent->afterChat(function (string $input, Response $response) {
            $this->onAfterChat($input, $response);
        });

        // Tool callbacks
        $this->agent->beforeTool(function (ToolCall $toolCall) {
            $this->onBeforeTool($toolCall);
        });

        $this->agent->afterTool(function (ToolCall $toolCall, ToolResult $result) {
            $this->onAfterTool($toolCall, $result);
        });

        // Error callback
        $this->agent->onError(function (Throwable $error) {
            $this->onError($error);
        });

        // ReAct callbacks (if enabled)
        $this->agent->onLoopStart(function (string $input, int $maxSteps) {
            $this->onReActLoopStart($input, $maxSteps);
        });

        $this->agent->onLoopEnd(function (array $steps, Response $response) {
            $this->onReActLoopEnd($steps, $response);
        });

        $this->agent->onThought(function (int $step, ?string $thought) {
            $this->onReActThought($step, $thought);
        });

        $this->agent->onAction(function (int $step, Response $response) {
            $this->onReActAction($step, $response);
        });

        $this->agent->onObservation(function (int $step, array $results) {
            $this->onReActObservation($step, $results);
        });

        $this->agent->onFinal(function (ReActStep $finalStep) {
            $this->onReActFinal($finalStep);
        });
    }

    /**
     * Called before chat starts.
     */
    private function onBeforeChat(string $input, array $options): void
    {
        $agentName = $this->agent->getName() ?? 'agent';
        $providerName = $this->agent->getProvider()->getName();
        $modelName = $this->agent->getProvider()->getModel();

        $this->chatCounter++;

        // Determine if this chat should be part of an existing session
        if ($this->sessionSpan !== null) {
            // Create chat span as child of session span
            $this->currentChatSpan = $this->tracer->startSpan(
                "chat.{$this->chatCounter}",
                Span::KIND_LLM,
                $this->sessionSpan,
                [
                    'agent.name' => $agentName,
                    'llm.provider' => $providerName,
                    'llm.model' => $modelName,
                    'agent.has_tools' => $this->agent->hasTools(),
                    'agent.tool_count' => $this->agent->getTools()->count(),
                    'agent.react_enabled' => $this->agent->isReActEnabled(),
                    'chat.number' => $this->chatCounter,
                    'session.id' => $this->sessionId,
                ]
            );
        } else {
            // No session - create standalone trace (original behavior)
            $this->currentChatSpan = $this->tracer->startTrace(
                "agent.chat.{$agentName}",
                Span::KIND_AGENT,
                [
                    'agent.name' => $agentName,
                    'llm.provider' => $providerName,
                    'llm.model' => $modelName,
                    'agent.has_tools' => $this->agent->hasTools(),
                    'agent.tool_count' => $this->agent->getTools()->count(),
                    'agent.react_enabled' => $this->agent->isReActEnabled(),
                ]
            );
        }

        // Store the user prompt directly as an attribute for easy querying
        if ($this->includeMessageContent) {
            $this->currentChatSpan->setAttribute('user_prompt', $this->truncateContent($input));
        }
        $this->currentChatSpan->setAttribute('user_prompt_length', strlen($input));

        // Add input message event
        $this->currentChatSpan->addEvent('chat.input', [
            'input.length' => strlen($input),
            'input.content' => $this->includeMessageContent
                ? $this->truncateContent($input)
                : '[content hidden]',
        ]);

        // Add conversation context and history
        $messages = $this->agent->getMemory()->getMessages();
        $this->currentChatSpan->setAttribute('conversation.message_count', count($messages));

        // Include conversation history if configured
        if ($this->includeMessageContent && count($messages) > 0) {
            $history = [];
            foreach ($messages as $msg) {
                $role = $msg->getRole();
                $content = $msg->getContent();
                if (is_string($content)) {
                    $history[] = [
                        'role' => $role,
                        'content' => $this->truncateContent($content),
                    ];
                }
            }
            $this->currentChatSpan->setAttribute('conversation.history', $history);
        }
    }

    /**
     * Called after chat completes.
     */
    private function onAfterChat(string $input, Response $response): void
    {
        if ($this->currentChatSpan === null) {
            return;
        }

        $content = $response->getContent();
        $usage = $response->getUsage();

        // Store the assistant response directly as an attribute for easy querying
        if ($this->includeMessageContent) {
            $this->currentChatSpan->setAttribute('assistant_response', $this->truncateContent($content));
        }
        $this->currentChatSpan->setAttribute('assistant_response_length', strlen($content));
        $this->currentChatSpan->setAttribute('finish_reason', $response->getFinishReason());

        // Add output event
        $this->currentChatSpan->addEvent('chat.output', [
            'output.length' => strlen($content),
            'output.content' => $this->includeMessageContent
                ? $this->truncateContent($content)
                : '[content hidden]',
            'output.finish_reason' => $response->getFinishReason(),
        ]);

        // Add LLM attributes
        if ($usage !== null) {
            $this->currentChatSpan->setLLMAttributes(
                $this->agent->getProvider()->getName(),
                $response->getModel() ?? $this->agent->getProvider()->getModel(),
                $usage->getPromptTokens(),
                $usage->getCompletionTokens()
            );

            $this->currentChatSpan->setAttributes([
                'llm.tokens.total' => $usage->getTotalTokens(),
            ]);
        }

        // Add tool call info
        if ($response->hasToolCalls()) {
            $toolCalls = $response->getToolCalls();
            $this->currentChatSpan->setAttributes([
                'tools.called' => true,
                'tools.count' => count($toolCalls),
                'tools.names' => array_map(fn(ToolCall $tc) => $tc->getName(), $toolCalls),
            ]);
        }

        // Set status and end span
        $this->currentChatSpan->setStatus(Span::STATUS_OK);
        $this->tracer->endSpan($this->currentChatSpan);
        $this->currentChatSpan = null;
    }

    /**
     * Called before tool execution.
     */
    private function onBeforeTool(ToolCall $toolCall): void
    {
        $this->currentToolSpan = $this->tracer->startSpan(
            "tool.{$toolCall->getName()}",
            Span::KIND_TOOL,
            $this->currentChatSpan,
            [
                'tool.id' => $toolCall->getId(),
                'tool.name' => $toolCall->getName(),
            ]
        );

        // Add arguments if configured
        if ($this->includeToolArguments) {
            $args = $toolCall->getArguments();
            $argsJson = json_encode($args);
            $this->currentToolSpan->setAttribute(
                'tool.arguments',
                $this->truncateContent($argsJson)
            );
            $this->currentToolSpan->setAttribute('tool.arguments.count', count($args));
        }

        $this->currentToolSpan->addEvent('tool.start', [
            'tool.name' => $toolCall->getName(),
        ]);
    }

    /**
     * Called after tool execution.
     */
    private function onAfterTool(ToolCall $toolCall, ToolResult $result): void
    {
        if ($this->currentToolSpan === null) {
            return;
        }

        $this->currentToolSpan->setAttributes([
            'tool.success' => $result->isSuccess(),
        ]);

        // Add result if configured
        if ($this->includeToolResults) {
            $resultContent = $result->getResultAsString();
            $this->currentToolSpan->setAttribute(
                'tool.result',
                $this->truncateContent($resultContent)
            );
            $this->currentToolSpan->setAttribute('tool.result.length', strlen($resultContent));
        }

        // Add error info if failed
        if (!$result->isSuccess()) {
            $this->currentToolSpan->setStatus(Span::STATUS_ERROR, $result->getError() ?? 'Unknown error');
            $this->currentToolSpan->addEvent('tool.error', [
                'error.message' => $result->getError() ?? 'Unknown error',
            ]);
        } else {
            $this->currentToolSpan->setStatus(Span::STATUS_OK);
        }

        $this->currentToolSpan->addEvent('tool.complete', [
            'tool.name' => $toolCall->getName(),
            'tool.success' => $result->isSuccess(),
        ]);

        $this->tracer->endSpan($this->currentToolSpan);
        $this->currentToolSpan = null;
    }

    /**
     * Called on error.
     */
    private function onError(Throwable $error): void
    {
        // Record on current tool span if active
        if ($this->currentToolSpan !== null) {
            $this->currentToolSpan->recordException($error);
            $this->tracer->endSpan($this->currentToolSpan);
            $this->currentToolSpan = null;
        }

        // Record on current chat span if active
        if ($this->currentChatSpan !== null) {
            $this->currentChatSpan->recordException($error);
            $this->tracer->endSpan($this->currentChatSpan);
            $this->currentChatSpan = null;
        }
    }

    /**
     * Called when ReAct loop starts.
     */
    private function onReActLoopStart(string $input, int $maxSteps): void
    {
        if ($this->currentChatSpan !== null) {
            $this->currentChatSpan->setAttributes([
                'react.enabled' => true,
                'react.max_steps' => $maxSteps,
            ]);

            $this->currentChatSpan->addEvent('react.loop_start', [
                'input.length' => strlen($input),
                'max_steps' => $maxSteps,
            ]);
        }
    }

    /**
     * Called when ReAct loop ends.
     *
     * @param ReActStep[] $steps
     */
    private function onReActLoopEnd(array $steps, Response $response): void
    {
        if ($this->currentChatSpan !== null) {
            $this->currentChatSpan->setAttributes([
                'react.total_steps' => count($steps),
            ]);

            // Count step types
            $thoughtCount = 0;
            $actionCount = 0;
            $observationCount = 0;

            foreach ($steps as $step) {
                if ($step->getThought() !== null) {
                    $thoughtCount++;
                }
                if (!empty($step->getActions())) {
                    $actionCount++;
                }
                if (!empty($step->getObservations())) {
                    $observationCount++;
                }
            }

            $this->currentChatSpan->setAttributes([
                'react.thought_count' => $thoughtCount,
                'react.action_count' => $actionCount,
                'react.observation_count' => $observationCount,
            ]);

            $this->currentChatSpan->addEvent('react.loop_end', [
                'total_steps' => count($steps),
            ]);
        }

        // End any pending react spans
        foreach ($this->reactSpans as $span) {
            if ($span->isRecording()) {
                $this->tracer->endSpan($span);
            }
        }
        $this->reactSpans = [];
    }

    /**
     * Called on ReAct thought step.
     */
    private function onReActThought(int $step, ?string $thought): void
    {
        if ($thought === null) {
            return;
        }

        $span = $this->tracer->startSpan(
            "react.thought.{$step}",
            Span::KIND_INTERNAL,
            $this->currentChatSpan,
            [
                'react.step' => $step,
                'react.type' => 'thought',
                'thought.length' => strlen($thought),
            ]
        );

        if ($this->includeMessageContent) {
            $span->setAttribute('thought.content', $this->truncateContent($thought));
        }

        $span->addEvent('react.thought', [
            'step' => $step,
        ]);

        $this->tracer->endSpan($span);
    }

    /**
     * Called on ReAct action step.
     */
    private function onReActAction(int $step, Response $response): void
    {
        $toolCalls = $response->getToolCalls();

        $span = $this->tracer->startSpan(
            "react.action.{$step}",
            Span::KIND_INTERNAL,
            $this->currentChatSpan,
            [
                'react.step' => $step,
                'react.type' => 'action',
                'tools.count' => count($toolCalls),
                'tools.names' => array_map(fn(ToolCall $tc) => $tc->getName(), $toolCalls),
            ]
        );

        $span->addEvent('react.action', [
            'step' => $step,
            'tool_count' => count($toolCalls),
        ]);

        $this->reactSpans["action_{$step}"] = $span;
        $this->tracer->endSpan($span);
    }

    /**
     * Called on ReAct observation step.
     *
     * @param ToolResult[] $results
     */
    private function onReActObservation(int $step, array $results): void
    {
        $successCount = count(array_filter($results, fn(ToolResult $r) => $r->isSuccess()));
        $failureCount = count($results) - $successCount;

        $span = $this->tracer->startSpan(
            "react.observation.{$step}",
            Span::KIND_INTERNAL,
            $this->currentChatSpan,
            [
                'react.step' => $step,
                'react.type' => 'observation',
                'results.count' => count($results),
                'results.success_count' => $successCount,
                'results.failure_count' => $failureCount,
            ]
        );

        $span->addEvent('react.observation', [
            'step' => $step,
            'result_count' => count($results),
        ]);

        $this->tracer->endSpan($span);
    }

    /**
     * Called on ReAct final answer.
     */
    private function onReActFinal(ReActStep $finalStep): void
    {
        $finalAnswer = $finalStep->getAnswer();

        if ($this->currentChatSpan !== null && $finalAnswer !== null) {
            $this->currentChatSpan->addEvent('react.final_answer', [
                'answer.length' => strlen($finalAnswer),
                'step' => $finalStep->getStepNumber(),
            ]);

            if ($this->includeMessageContent) {
                $this->currentChatSpan->setAttribute(
                    'react.final_answer',
                    $this->truncateContent($finalAnswer)
                );
            }
        }
    }

    /**
     * Truncates content to maximum length.
     */
    private function truncateContent(string $content): string
    {
        if (strlen($content) <= $this->maxContentLength) {
            return $content;
        }

        return substr($content, 0, $this->maxContentLength) . '... [truncated]';
    }
}
