<?php

declare(strict_types=1);

namespace AgentPHP\Tools;

use AgentPHP\Contracts\HumanLoopInterface;
use AgentPHP\Exceptions\HumanApprovalException;
use AgentPHP\Exceptions\ToolException;
use AgentPHP\Exceptions\ValidationException;
use AgentPHP\HumanLoop\ApprovalRequest;

/**
 * Executes tools safely with validation and approval handling.
 *
 * Orchestrates tool execution including parameter validation,
 * human approval requests, and error handling.
 *
 * @package AgentPHP\Tools
 */
class ToolExecutor
{
    /**
     * @var ToolRegistry The tool registry
     */
    private ToolRegistry $registry;

    /**
     * @var ToolValidator The parameter validator
     */
    private ToolValidator $validator;

    /**
     * @var HumanLoopInterface|null Human approval handler
     */
    private ?HumanLoopInterface $humanLoop;

    /**
     * @var bool Whether to validate arguments before execution
     */
    private bool $validateArguments = true;

    /**
     * @var bool Whether to skip approval for tools requiring it
     */
    private bool $skipApproval = false;

    /**
     * Creates a new ToolExecutor instance.
     *
     * @param ToolRegistry            $registry  The tool registry
     * @param ToolValidator|null      $validator The validator (optional, creates new if null)
     * @param HumanLoopInterface|null $humanLoop Human approval handler
     */
    public function __construct(
        ToolRegistry $registry,
        ?ToolValidator $validator = null,
        ?HumanLoopInterface $humanLoop = null
    ) {
        $this->registry = $registry;
        $this->validator = $validator ?? new ToolValidator();
        $this->humanLoop = $humanLoop;
    }

    /**
     * Executes a tool call.
     *
     * @param ToolCall $toolCall The tool call to execute
     *
     * @return ToolResult
     *
     * @throws ToolException If the tool is not found
     * @throws ValidationException If arguments are invalid
     * @throws HumanApprovalException If approval is required but denied
     */
    public function execute(ToolCall $toolCall): ToolResult
    {
        $toolName = $toolCall->getName();

        // Get the tool
        if (!$this->registry->has($toolName)) {
            return ToolResult::failure(
                $toolName,
                $toolCall->getId(),
                sprintf('Tool "%s" not found', $toolName)
            );
        }

        $tool = $this->registry->get($toolName);
        $arguments = $toolCall->getArguments();

        // Validate arguments
        if ($this->validateArguments) {
            try {
                $this->validator->validate($tool, $arguments);
            } catch (ValidationException $e) {
                return ToolResult::failure(
                    $toolName,
                    $toolCall->getId(),
                    $e->getMessage()
                );
            }
        }

        // Check for approval requirement
        if ($tool->requiresApproval() && !$this->skipApproval) {
            if (!$this->requestApproval($toolCall)) {
                return ToolResult::failure(
                    $toolName,
                    $toolCall->getId(),
                    'Human approval denied'
                );
            }
        }

        // Execute the tool
        try {
            // Add tool call ID to arguments for the tool to use
            $arguments['__tool_call_id'] = $toolCall->getId();

            return $tool->execute($arguments);
        } catch (\Throwable $e) {
            return ToolResult::failure(
                $toolName,
                $toolCall->getId(),
                $e->getMessage()
            );
        }
    }

    /**
     * Executes multiple tool calls.
     *
     * @param ToolCall[] $toolCalls The tool calls to execute
     *
     * @return ToolResult[]
     */
    public function executeMany(array $toolCalls): array
    {
        $results = [];

        foreach ($toolCalls as $toolCall) {
            $results[] = $this->execute($toolCall);
        }

        return $results;
    }

    /**
     * Executes multiple tool calls in parallel (simulated).
     *
     * Note: True parallelism requires async support (e.g., Fibers in PHP 8.1+).
     * This method executes sequentially but returns results as if parallel.
     *
     * @param ToolCall[] $toolCalls The tool calls to execute
     *
     * @return ToolResult[]
     */
    public function executeManyParallel(array $toolCalls): array
    {
        // In a real implementation, this would use async/parallel execution
        // For now, we execute sequentially
        return $this->executeMany($toolCalls);
    }

    /**
     * Executes a tool by name with arguments.
     *
     * @param string $toolName  The tool name
     * @param array  $arguments The arguments
     * @param string $callId    Optional call ID
     *
     * @return ToolResult
     */
    public function executeByName(string $toolName, array $arguments = [], ?string $callId = null): ToolResult
    {
        $callId = $callId ?? $this->generateCallId();
        $toolCall = new ToolCall($callId, $toolName, $arguments);

        return $this->execute($toolCall);
    }

    /**
     * Sets whether to validate arguments before execution.
     *
     * @param bool $validate Whether to validate
     *
     * @return self
     */
    public function setValidateArguments(bool $validate): self
    {
        $this->validateArguments = $validate;

        return $this;
    }

    /**
     * Sets whether to skip approval requirements.
     *
     * @param bool $skip Whether to skip approval
     *
     * @return self
     */
    public function setSkipApproval(bool $skip): self
    {
        $this->skipApproval = $skip;

        return $this;
    }

    /**
     * Sets the human loop handler.
     *
     * @param HumanLoopInterface|null $humanLoop The handler
     *
     * @return self
     */
    public function setHumanLoop(?HumanLoopInterface $humanLoop): self
    {
        $this->humanLoop = $humanLoop;

        return $this;
    }

    /**
     * Gets the tool registry.
     *
     * @return ToolRegistry
     */
    public function getRegistry(): ToolRegistry
    {
        return $this->registry;
    }

    /**
     * Gets the validator.
     *
     * @return ToolValidator
     */
    public function getValidator(): ToolValidator
    {
        return $this->validator;
    }

    /**
     * Checks if a tool can be executed (exists and passes validation).
     *
     * @param ToolCall $toolCall The tool call
     *
     * @return bool
     */
    public function canExecute(ToolCall $toolCall): bool
    {
        if (!$this->registry->has($toolCall->getName())) {
            return false;
        }

        $tool = $this->registry->get($toolCall->getName());

        return $this->validator->isValid($tool, $toolCall->getArguments());
    }

    /**
     * Gets validation errors for a tool call.
     *
     * @param ToolCall $toolCall The tool call
     *
     * @return array Validation errors, empty if valid
     */
    public function getValidationErrors(ToolCall $toolCall): array
    {
        if (!$this->registry->has($toolCall->getName())) {
            return [sprintf('Tool "%s" not found', $toolCall->getName())];
        }

        $tool = $this->registry->get($toolCall->getName());

        try {
            $this->validator->validate($tool, $toolCall->getArguments());

            return [];
        } catch (ValidationException $e) {
            return $this->validator->getErrors();
        }
    }

    /**
     * Requests human approval for a tool call.
     *
     * @param ToolCall $toolCall The tool call requiring approval
     *
     * @return bool True if approved
     *
     * @throws HumanApprovalException If no approval handler is configured
     */
    private function requestApproval(ToolCall $toolCall): bool
    {
        if ($this->humanLoop === null) {
            throw new HumanApprovalException(
                sprintf(
                    'Tool "%s" requires approval but no approval handler is configured',
                    $toolCall->getName()
                )
            );
        }

        $request = ApprovalRequest::forToolExecution($toolCall);

        return $this->humanLoop->requestApproval($request);
    }

    /**
     * Generates a unique call ID.
     *
     * @return string
     */
    private function generateCallId(): string
    {
        return 'call_' . bin2hex(random_bytes(12));
    }

    /**
     * Creates a ToolExecutor with a new registry.
     *
     * @param ToolInterface[] $tools The tools to register
     *
     * @return self
     */
    public static function withTools(array $tools): self
    {
        $registry = ToolRegistry::fromArray($tools);

        return new self($registry);
    }
}
