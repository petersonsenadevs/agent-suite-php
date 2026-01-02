<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use AgentPHP\Exceptions\AgentException;
use InvalidArgumentException;
use JsonSerializable;
use Throwable;

/**
 * Represents a workflow of agents with defined steps and conditions.
 *
 * AgentWorkflow allows defining complex multi-step processes where
 * agents execute in a specific order with conditional branching.
 */
class AgentWorkflow implements JsonSerializable
{
    /** @var string The workflow name */
    private string $name;

    /** @var array<string, array> Workflow steps */
    private array $steps = [];

    /** @var array<string, array> Step conditions */
    private array $conditions = [];

    /** @var string|null Starting step name */
    private ?string $startStep = null;

    /** @var array Shared context for the workflow */
    private array $sharedContext = [];

    /** @var array Execution history */
    private array $executionHistory = [];

    /** @var int Maximum steps to prevent infinite loops */
    private int $maxSteps = 50;

    /** @var bool Whether the workflow is currently executing */
    private bool $isExecuting = false;

    /** @var array Event callbacks */
    private array $callbacks = [
        'on_workflow_start' => [],
        'on_step_start' => [],
        'on_step_complete' => [],
        'on_condition_check' => [],
        'on_workflow_complete' => [],
        'on_error' => [],
    ];

    /**
     * Creates a new AgentWorkflow instance.
     *
     * @param string $name The workflow name
     */
    public function __construct(string $name = 'workflow')
    {
        $this->name = $name;
    }

    /**
     * Creates a new workflow.
     *
     * @param string $name The workflow name
     */
    public static function create(string $name = 'workflow'): self
    {
        return new self($name);
    }

    /**
     * Adds a step to the workflow.
     *
     * @param string $name The step name
     * @param Agent $agent The agent to execute
     * @param string|null $nextStep Default next step (null means end)
     * @param string|null $prompt Optional custom prompt for this step
     */
    public function step(
        string $name,
        Agent $agent,
        ?string $nextStep = null,
        ?string $prompt = null
    ): self {
        $this->steps[$name] = [
            'agent' => $agent,
            'next' => $nextStep,
            'prompt' => $prompt,
        ];

        // Set first step as start if not set
        if ($this->startStep === null) {
            $this->startStep = $name;
        }

        return $this;
    }

    /**
     * Sets the starting step.
     *
     * @param string $name The step name
     */
    public function startWith(string $name): self
    {
        if (!isset($this->steps[$name])) {
            throw new InvalidArgumentException(
                sprintf('Step not found: %s', $name)
            );
        }

        $this->startStep = $name;

        return $this;
    }

    /**
     * Adds a conditional transition.
     *
     * @param string $fromStep The source step
     * @param callable $condition Function(Response $response, array $context): bool
     * @param string $trueStep Step to go if condition is true
     * @param string|null $falseStep Step to go if condition is false (null = default next)
     */
    public function when(
        string $fromStep,
        callable $condition,
        string $trueStep,
        ?string $falseStep = null
    ): self {
        if (!isset($this->conditions[$fromStep])) {
            $this->conditions[$fromStep] = [];
        }

        $this->conditions[$fromStep][] = [
            'condition' => $condition,
            'true_step' => $trueStep,
            'false_step' => $falseStep,
        ];

        return $this;
    }

    /**
     * Adds a condition that checks response content.
     *
     * @param string $fromStep The source step
     * @param string $pattern Regex pattern to match
     * @param string $trueStep Step to go if pattern matches
     * @param string|null $falseStep Step to go if pattern doesn't match
     */
    public function whenMatches(
        string $fromStep,
        string $pattern,
        string $trueStep,
        ?string $falseStep = null
    ): self {
        return $this->when(
            $fromStep,
            fn(Response $response) => preg_match($pattern, $response->getContent() ?? '') === 1,
            $trueStep,
            $falseStep
        );
    }

    /**
     * Adds a condition that checks for specific keywords.
     *
     * @param string $fromStep The source step
     * @param array $keywords Keywords to check for
     * @param string $trueStep Step to go if any keyword is found
     * @param string|null $falseStep Step to go if no keywords found
     */
    public function whenContains(
        string $fromStep,
        array $keywords,
        string $trueStep,
        ?string $falseStep = null
    ): self {
        return $this->when(
            $fromStep,
            function (Response $response) use ($keywords) {
                $content = strtolower($response->getContent() ?? '');
                foreach ($keywords as $keyword) {
                    if (str_contains($content, strtolower($keyword))) {
                        return true;
                    }
                }
                return false;
            },
            $trueStep,
            $falseStep
        );
    }

    /**
     * Adds a condition based on tool calls.
     *
     * @param string $fromStep The source step
     * @param string $toolName Tool name to check for
     * @param string $trueStep Step to go if tool was called
     * @param string|null $falseStep Step to go if tool was not called
     */
    public function whenToolCalled(
        string $fromStep,
        string $toolName,
        string $trueStep,
        ?string $falseStep = null
    ): self {
        return $this->when(
            $fromStep,
            function (Response $response) use ($toolName) {
                foreach ($response->getToolCalls() as $toolCall) {
                    if ($toolCall->getName() === $toolName) {
                        return true;
                    }
                }
                return false;
            },
            $trueStep,
            $falseStep
        );
    }

    /**
     * Sets shared context for the workflow.
     *
     * @param array $context The context
     */
    public function setSharedContext(array $context): self
    {
        $this->sharedContext = $context;

        return $this;
    }

    /**
     * Adds to shared context.
     *
     * @param string $key The context key
     * @param mixed $value The context value
     */
    public function addContext(string $key, $value): self
    {
        $this->sharedContext[$key] = $value;

        return $this;
    }

    /**
     * Gets shared context.
     */
    public function getSharedContext(): array
    {
        return $this->sharedContext;
    }

    /**
     * Sets maximum steps.
     *
     * @param int $max Maximum steps
     */
    public function setMaxSteps(int $max): self
    {
        $this->maxSteps = max(1, $max);

        return $this;
    }

    /**
     * Executes the workflow.
     *
     * @param string $input The initial input
     * @param array $options Additional options
     *
     * @return WorkflowResult The workflow result
     */
    public function execute(string $input, array $options = []): WorkflowResult
    {
        if (empty($this->steps)) {
            throw new AgentException('Workflow has no steps defined');
        }

        if ($this->startStep === null) {
            throw new AgentException('Workflow has no starting step');
        }

        $this->isExecuting = true;

        $result = new WorkflowResult($this->name, $input);
        $currentStep = $this->startStep;
        $currentInput = $input;
        $stepCount = 0;

        $this->fireCallback('on_workflow_start', $input, $this->steps);

        try {
            while ($currentStep !== null && $stepCount < $this->maxSteps) {
                $stepCount++;

                if (!isset($this->steps[$currentStep])) {
                    throw new AgentException(
                        sprintf('Step not found: %s', $currentStep)
                    );
                }

                $stepConfig = $this->steps[$currentStep];
                $agent = $stepConfig['agent'];
                $customPrompt = $stepConfig['prompt'];

                $this->fireCallback('on_step_start', $currentStep, $stepCount);

                // Build input for this step
                $stepInput = $customPrompt !== null
                    ? sprintf("%s\n\nContext: %s", $customPrompt, $currentInput)
                    : $currentInput;

                // Execute step
                $startTime = microtime(true);
                $response = $agent->chat($stepInput, array_merge($this->sharedContext, $options));
                $duration = microtime(true) - $startTime;

                // Record step result
                $stepResult = new WorkflowStepResult(
                    $currentStep,
                    $response,
                    $duration,
                    $stepCount
                );

                $result->addStepResult($stepResult);

                $this->fireCallback('on_step_complete', $currentStep, $response, $duration);

                // Use response as input for next step
                $currentInput = $response->getContent() ?? '';

                // Update shared context with response
                $this->sharedContext['last_response'] = $currentInput;
                $this->sharedContext['step_' . $currentStep] = $currentInput;

                // Determine next step
                $nextStep = $this->determineNextStep($currentStep, $response);
                $currentStep = $nextStep;
            }

            if ($stepCount >= $this->maxSteps) {
                $result->setStatus('max_steps_reached');
            } else {
                $result->setStatus('completed');
            }

        } catch (Throwable $e) {
            $this->fireCallback('on_error', $e);
            $result->setStatus('error');
            $result->setError($e);
        } finally {
            $this->isExecuting = false;
        }

        $result->finalize();
        $this->executionHistory[] = $result;

        $this->fireCallback('on_workflow_complete', $result);

        return $result;
    }

    /**
     * Executes the workflow with a callback for each step.
     *
     * @param string $input The initial input
     * @param callable $stepCallback Callback for each step: fn(string $step, Response $response)
     * @param array $options Additional options
     *
     * @return WorkflowResult
     */
    public function executeWithCallback(
        string $input,
        callable $stepCallback,
        array $options = []
    ): WorkflowResult {
        $this->on('on_step_complete', $stepCallback);

        return $this->execute($input, $options);
    }

    /**
     * Gets a step configuration.
     *
     * @param string $name The step name
     */
    public function getStep(string $name): ?array
    {
        return $this->steps[$name] ?? null;
    }

    /**
     * Gets all step names.
     *
     * @return string[]
     */
    public function getStepNames(): array
    {
        return array_keys($this->steps);
    }

    /**
     * Checks if a step exists.
     *
     * @param string $name The step name
     */
    public function hasStep(string $name): bool
    {
        return isset($this->steps[$name]);
    }

    /**
     * Gets execution history.
     */
    public function getExecutionHistory(): array
    {
        return $this->executionHistory;
    }

    /**
     * Clears execution history.
     */
    public function clearHistory(): self
    {
        $this->executionHistory = [];

        return $this;
    }

    /**
     * Registers an event callback.
     *
     * @param string $event The event name
     * @param callable $callback The callback
     */
    public function on(string $event, callable $callback): self
    {
        if (isset($this->callbacks[$event])) {
            $this->callbacks[$event][] = $callback;
        }

        return $this;
    }

    /**
     * Resets all agents in the workflow.
     */
    public function resetAgents(): self
    {
        foreach ($this->steps as $step) {
            $step['agent']->reset();
        }

        return $this;
    }

    /**
     * Gets the workflow name.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Gets the step count.
     */
    public function count(): int
    {
        return count($this->steps);
    }

    /**
     * Checks if workflow is empty.
     */
    public function isEmpty(): bool
    {
        return empty($this->steps);
    }

    /**
     * Checks if workflow is currently executing.
     */
    public function isExecuting(): bool
    {
        return $this->isExecuting;
    }

    /**
     * Converts to array.
     */
    public function toArray(): array
    {
        $steps = [];
        foreach ($this->steps as $name => $config) {
            $steps[$name] = [
                'agent' => $config['agent']->getName(),
                'next' => $config['next'],
                'has_prompt' => $config['prompt'] !== null,
                'conditions' => count($this->conditions[$name] ?? []),
            ];
        }

        return [
            'name' => $this->name,
            'start_step' => $this->startStep,
            'steps' => $steps,
            'max_steps' => $this->maxSteps,
            'execution_count' => count($this->executionHistory),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Determines the next step based on conditions.
     */
    private function determineNextStep(string $currentStep, Response $response): ?string
    {
        // Check conditions first
        if (isset($this->conditions[$currentStep])) {
            foreach ($this->conditions[$currentStep] as $condition) {
                $this->fireCallback('on_condition_check', $currentStep, $condition);

                $result = ($condition['condition'])($response, $this->sharedContext);

                if ($result) {
                    return $condition['true_step'];
                } elseif ($condition['false_step'] !== null) {
                    return $condition['false_step'];
                }
            }
        }

        // Return default next step
        return $this->steps[$currentStep]['next'] ?? null;
    }

    /**
     * Fires event callbacks.
     *
     * @param string $event The event name
     * @param mixed ...$args Event arguments
     */
    private function fireCallback(string $event, mixed ...$args): void
    {
        if (!isset($this->callbacks[$event])) {
            return;
        }

        foreach ($this->callbacks[$event] as $callback) {
            $callback(...$args);
        }
    }
}

/**
 * Represents the result of a workflow execution.
 */
class WorkflowResult implements JsonSerializable
{
    private string $workflowName;
    private string $input;
    private array $stepResults = [];
    private string $status = 'pending';
    private ?Throwable $error = null;
    private float $startTime;
    private ?float $endTime = null;

    public function __construct(string $workflowName, string $input)
    {
        $this->workflowName = $workflowName;
        $this->input = $input;
        $this->startTime = microtime(true);
    }

    public function addStepResult(WorkflowStepResult $result): void
    {
        $this->stepResults[] = $result;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
    }

    public function setError(Throwable $error): void
    {
        $this->error = $error;
    }

    public function finalize(): void
    {
        $this->endTime = microtime(true);
    }

    public function getWorkflowName(): string
    {
        return $this->workflowName;
    }

    public function getInput(): string
    {
        return $this->input;
    }

    public function getStepResults(): array
    {
        return $this->stepResults;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getError(): ?Throwable
    {
        return $this->error;
    }

    public function isSuccess(): bool
    {
        return $this->status === 'completed';
    }

    public function getTotalDuration(): float
    {
        return ($this->endTime ?? microtime(true)) - $this->startTime;
    }

    public function getStepCount(): int
    {
        return count($this->stepResults);
    }

    public function getFinalResponse(): ?Response
    {
        if (empty($this->stepResults)) {
            return null;
        }

        return end($this->stepResults)->getResponse();
    }

    public function getFinalContent(): ?string
    {
        return $this->getFinalResponse()?->getContent();
    }

    public function toArray(): array
    {
        return [
            'workflow' => $this->workflowName,
            'input' => $this->input,
            'status' => $this->status,
            'steps' => array_map(fn($s) => $s->toArray(), $this->stepResults),
            'step_count' => $this->getStepCount(),
            'duration' => $this->getTotalDuration(),
            'error' => $this->error?->getMessage(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}

/**
 * Represents the result of a single workflow step.
 */
class WorkflowStepResult implements JsonSerializable
{
    private string $stepName;
    private Response $response;
    private float $duration;
    private int $stepNumber;

    public function __construct(
        string $stepName,
        Response $response,
        float $duration,
        int $stepNumber
    ) {
        $this->stepName = $stepName;
        $this->response = $response;
        $this->duration = $duration;
        $this->stepNumber = $stepNumber;
    }

    public function getStepName(): string
    {
        return $this->stepName;
    }

    public function getResponse(): Response
    {
        return $this->response;
    }

    public function getContent(): ?string
    {
        return $this->response->getContent();
    }

    public function getDuration(): float
    {
        return $this->duration;
    }

    public function getStepNumber(): int
    {
        return $this->stepNumber;
    }

    public function toArray(): array
    {
        return [
            'step' => $this->stepName,
            'number' => $this->stepNumber,
            'content' => $this->getContent(),
            'duration' => $this->duration,
            'has_tool_calls' => $this->response->hasToolCalls(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
