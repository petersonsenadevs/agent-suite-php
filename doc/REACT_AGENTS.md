# ReAct Agents (Reasoning + Acting)

## Overview

ReAct (Reasoning and Acting) is an agent paradigm that combines reasoning and acting in an interleaved manner. Instead of just executing tools when requested, ReAct agents explicitly reason about what information they need, decide which tools to use, observe the results, and continue until they have enough information to provide a final answer.

## How It Works

The ReAct pattern follows a loop:

1. **THINK**: The agent reasons about the current situation and what information is needed
2. **ACT**: The agent decides which tool(s) to use to gather information
3. **OBSERVE**: The agent analyzes the results from tool executions
4. **REPEAT**: Continue until the agent has enough information to answer

```
User Question
     │
     ▼
┌─────────────┐
│   THINK     │◄──────────────┐
│  (Reason)   │               │
└─────┬───────┘               │
      │                       │
      ▼                       │
┌─────────────┐               │
│    ACT      │               │
│ (Use Tools) │               │
└─────┬───────┘               │
      │                       │
      ▼                       │
┌─────────────┐    Need more  │
│  OBSERVE    │───────────────┘
│  (Results)  │    info?
└─────┬───────┘
      │ Have enough info
      ▼
┌─────────────┐
│   FINAL     │
│   ANSWER    │
└─────────────┘
```

## Basic Usage

### Creating a ReAct Agent

```php
use AgentPHP\Core\AgentBuilder;

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withSystemPrompt('You are a research assistant.')
    ->withTools([
        new SearchTool(),
        new WeatherTool(),
        new CalculatorTool(),
    ])
    ->withReActMode(true)           // Enable ReAct mode
    ->withMaxReasoningSteps(5)      // Maximum reasoning cycles
    ->build();

$response = $agent->chat('What is the weather in Paris and how does it compare to the December average?');
```

### Configuration Options

| Method | Description | Default |
|--------|-------------|---------|
| `withReActMode(bool)` | Enable/disable ReAct mode | `false` |
| `withMaxReasoningSteps(int)` | Maximum think-act-observe cycles (1-20) | `5` |
| `withThoughtPrompt(string)` | Custom prompt to guide reasoning | Built-in prompt |
| `withRequiredThought(bool)` | Require explicit thought before actions | `false` |

## Observing the Reasoning Process

ReAct agents provide callbacks to observe each step of the reasoning process:

```php
use AgentPHP\Core\ReActStep;
use AgentPHP\Core\Response;

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new SearchTool(), new WeatherTool()])
    ->withReActMode(true)
    ->build();

// Called when the agent generates a thought
$agent->onThought(function (int $step, ?string $thought, ?Response $response = null) {
    echo "Step $step - Thinking: $thought\n";
    if ($response && $response->getUsage()) {
        echo "  Tokens: {$response->getUsage()->getTotalTokens()}\n";
    }
});

// Called when the agent decides to use tools
$agent->onAction(function (int $step, Response $response) {
    $tools = array_map(fn($t) => $t->getName(), $response->getToolCalls());
    echo "Step $step - Using tools: " . implode(', ', $tools) . "\n";
});

// Called when the agent receives tool results
$agent->onObservation(function (int $step, array $results) {
    echo "Step $step - Observed " . count($results) . " result(s)\n";
});

// Called when the agent produces the final answer
$agent->onFinal(function (ReActStep $finalStep, ?Response $response = null) {
    echo "Final answer at step {$finalStep->getStepNumber()}\n";
    if ($finalStep->getDurationMs()) {
        echo "Duration: {$finalStep->getDurationMs()}ms\n";
    }
    if ($finalStep->reachedMaxSteps()) {
        echo "(Note: Max reasoning steps reached)\n";
    }
});

$response = $agent->chat('Compare weather in Paris and Tokyo');
```

### Additional Callbacks

ReAct mode provides additional callbacks for more granular control:

```php
// Called when the loop starts
$agent->onLoopStart(function (string $input, int $maxSteps) {
    echo "Starting ReAct loop with max $maxSteps steps\n";
});

// Called when each step completes (with full step details)
$agent->onStepComplete(function (ReActStep $step, ?Response $response) {
    echo "Step {$step->getStepNumber()} completed: {$step->getType()}\n";
    if ($step->getDurationMs()) {
        echo "  Duration: {$step->getDurationMs()}ms\n";
    }
    if ($step->getTotalTokens()) {
        echo "  Tokens: {$step->getTotalTokens()}\n";
    }
});

// Called when the loop ends
$agent->onLoopEnd(function (array $steps, Response $response) {
    echo "Loop completed with " . count($steps) . " steps\n";
});
```

## Accessing Reasoning Steps

After execution, you can access all the steps the agent took:

```php
$response = $agent->chat('What is 2+2 and what is the weather in London?');

// Get all steps
$steps = $agent->getReActSteps();

foreach ($steps as $step) {
    echo "Step {$step->getStepNumber()}: {$step->getType()}\n";

    if ($step->isThought()) {
        echo "  Thought: {$step->getThought()}\n";
    }

    if ($step->isAction()) {
        $tools = array_map(fn($t) => $t->getName(), $step->getActions());
        echo "  Tools: " . implode(', ', $tools) . "\n";
    }

    if ($step->isObservation()) {
        echo "  Results: " . count($step->getObservations()) . "\n";
    }

    if ($step->isFinal()) {
        echo "  Answer: {$step->getAnswer()}\n";
    }
}
```

## ReActStep Types

| Type | Description | Available Data |
|------|-------------|----------------|
| `thought` | Agent reasoning | `getThought()` |
| `action` | Tool execution decision | `getActions()`, `getThought()` |
| `observation` | Tool results | `getObservations()` |
| `final` | Final answer | `getAnswer()`, `getThought()`, `reachedMaxSteps()` |

## Custom Thought Prompt

You can customize the reasoning prompt to guide the agent's behavior:

```php
$customPrompt = <<<PROMPT
You are a methodical research agent. Before taking any action:

1. State what you currently know
2. Identify what information is missing
3. Explain which tool will help and why
4. After getting results, summarize what you learned

Be thorough but efficient. Stop when you have enough information.
PROMPT;

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new SearchTool()])
    ->withReActMode(true)
    ->withThoughtPrompt($customPrompt)
    ->build();
```

## Comparison: Normal vs ReAct Agents

### Normal Agent
```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new WeatherTool()])
    ->build();

// Agent calls tools as needed, no explicit reasoning
$response = $agent->chat('What is the weather?');
```

### ReAct Agent
```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new WeatherTool()])
    ->withReActMode(true)
    ->build();

// Agent explicitly reasons before each action
$response = $agent->chat('What is the weather?');

// You can see what the agent was thinking
$steps = $agent->getReActSteps();
```

| Feature | Normal Agent | ReAct Agent |
|---------|--------------|-------------|
| Tool execution | Automatic | Reasoned |
| Thought visibility | No | Yes |
| Step-by-step tracking | No | Yes |
| Callbacks | `before_tool`, `after_tool` | `onThought`, `onAction`, `onObservation`, `onFinal` |
| Best for | Simple tasks | Complex multi-step reasoning |

## Best Practices

### 1. Use ReAct for Complex Tasks
ReAct shines when tasks require multiple pieces of information or multi-step reasoning:

```php
// Good use case for ReAct
$agent->chat('Compare the GDP of France and Germany, and calculate the percentage difference');

// Simple task - normal agent is fine
$agent->chat('What is 2+2?');
```

### 2. Set Appropriate Max Steps
Balance thoroughness with efficiency:

```php
// For simple comparisons
->withMaxReasoningSteps(3)

// For complex research tasks
->withMaxReasoningSteps(7)
```

### 3. Use Callbacks for Debugging
During development, use callbacks to understand agent behavior:

```php
$agent->onThought(fn($s, $t) => error_log("Step $s thought: $t"));
$agent->onAction(fn($s, $r) => error_log("Step $s tools: " . count($r->getToolCalls())));
```

### 4. Provide Clear Tool Descriptions
ReAct agents make better decisions when tools have clear descriptions:

```php
class WeatherTool extends AbstractTool
{
    protected string $name = 'get_weather';

    // Clear, specific description helps the agent decide when to use it
    protected string $description = 'Gets current weather including temperature, humidity, and conditions for a specific city. Use this when you need real-time weather data.';
}
```

## Error Handling

ReAct agents handle tool errors gracefully and can try alternative approaches:

```php
$agent->onObservation(function (int $step, array $results) {
    foreach ($results as $result) {
        if (!$result->isSuccess()) {
            echo "Tool failed: {$result->getError()}\n";
            // Agent will reason about this and may try a different approach
        }
    }
});
```

## Performance Considerations

- ReAct agents make more LLM calls (one per reasoning step)
- Each step adds latency and token usage
- Use normal agents for simple, single-tool tasks
- Use ReAct for tasks requiring judgment about tool usage

## Example: Research Agent

```php
<?php

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;

class WikiSearchTool extends AbstractTool
{
    protected string $name = 'wiki_search';
    protected string $description = 'Search Wikipedia for information on a topic';
    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'query' => ['type' => 'string', 'description' => 'Search query'],
        ],
        'required' => ['query'],
    ];

    protected function handle(array $arguments): string
    {
        // Implementation...
    }
}

class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';
    protected string $description = 'Perform mathematical calculations';
    // ...
}

$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withSystemPrompt('You are a research assistant that provides accurate, well-sourced answers.')
    ->withTools([
        new WikiSearchTool(),
        new CalculatorTool(),
    ])
    ->withReActMode(true)
    ->withMaxReasoningSteps(5)
    ->build();

// The agent will:
// 1. Think: "I need to find population data for both countries"
// 2. Act: Use wiki_search for France population
// 3. Observe: Got France population
// 4. Think: "Now I need Germany's population"
// 5. Act: Use wiki_search for Germany population
// 6. Observe: Got Germany population
// 7. Think: "I have both, now I can compare"
// 8. Final: Provide comparison

$response = $agent->chat('Compare the populations of France and Germany');
echo $response->getContent();
```

## Verbose Output and Debugging

### Built-in Verbose Mode

Enable verbose mode to see detailed ReAct execution information:

```php
$agent = AgentBuilder::create()
    ->withOpenAI($apiKey, 'gpt-4o')
    ->withTools([new WeatherTool()])
    ->withReActMode(true)
    ->withVerbose(true, 3)  // Level 3 = detailed
    ->build();
```

Verbose levels:
- **Level 1 (minimal)**: Basic step indicators
- **Level 2 (normal)**: Step details with tool names
- **Level 3 (detailed)**: Full details including arguments, results, and timing

### ReActVerboseFormatter

For custom formatting, use the `ReActVerboseFormatter` class:

```php
use AgentPHP\Debug\ReActVerboseFormatter;

// Create formatter with preferred style
$formatter = ReActVerboseFormatter::detailed();  // or ::compact() or ::structured()

$agent->onLoopStart(fn($input, $max) => $formatter->logLoopStart($input, $max));
$agent->onStepStart(fn($step) => $formatter->logStepStart($step));
$agent->onThought(fn($step, $thought, $resp) => $formatter->logThought($step, $thought, $resp));
$agent->onAction(fn($step, $resp) => $formatter->logAction($step, $resp, true));
$agent->onObservation(fn($step, $results) => $formatter->logObservation($step, $results, true));
$agent->onFinal(fn($final, $resp) => $formatter->logFinalAnswer($final, $resp));
$agent->onLoopEnd(fn($steps, $resp) => $formatter->logLoopSummary($steps, $resp));
```

Format styles:
- **compact**: Minimal output, suitable for production logs
- **detailed**: Rich output with timing and token info
- **structured**: Box-drawing characters for visual hierarchy

### Accessing Statistics

After execution, retrieve loop statistics:

```php
$response = $agent->chat('Your question');

$stats = $agent->getReActStatistics();
// Returns:
// [
//     'total_steps' => 4,
//     'steps_by_type' => ['thought' => 0, 'action' => 2, 'observation' => 2, 'final' => 1],
//     'total_tool_calls' => 2,
//     'total_duration_ms' => 1234.56,
//     'tokens' => ['input' => 500, 'output' => 200, 'total' => 700],
//     'reached_max_steps' => false,
// ]
```

### Step Timing and Token Tracking

Each `ReActStep` now includes timing and token information:

```php
foreach ($agent->getReActSteps() as $step) {
    echo "Step {$step->getStepNumber()}: {$step->getType()}\n";

    // Timing info
    if ($step->getDurationMs()) {
        echo "  Duration: {$step->getDurationMs()}ms\n";
    }

    // Token usage
    if ($step->getTotalTokens()) {
        echo "  Tokens: {$step->getInputTokens()} in, {$step->getOutputTokens()} out\n";
    }

    // Detailed string representation
    echo $step->toDetailedString() . "\n";
}
```
