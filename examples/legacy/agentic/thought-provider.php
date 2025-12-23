<?php

declare(strict_types=1);

/**
 * Thought Provider Example - ReAct Mode with Separate Reasoning Model
 *
 * This example demonstrates how to use a different model/provider for the
 * "thinking" phase in ReAct mode. This allows:
 *
 * - Cost optimization: Use cheaper models for reasoning (e.g., gpt-4o-mini)
 * - Specialization: Use models optimized for different tasks
 * - Flexibility: Mix providers (e.g., Claude for reasoning, GPT-4 for actions)
 *
 * @package AgentPHP\Examples\Agentic
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\ReActStep;
use AgentPHP\Core\Response;
use AgentPHP\Tools\AbstractTool;

echo "=== ReAct Mode with Separate Thought Provider ===\n\n";

$openaiKey = requireEnv('OPENAI_API_KEY');
$anthropicKey = getenv('ANTHROPIC_API_KEY');

// ============================================================================
// Example Tool: Research Tool
// ============================================================================

class ResearchTool extends AbstractTool
{
    protected string $name = 'research';

    protected string $description = 'Searches for information on a topic. Returns relevant facts.';

    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'topic' => [
                'type' => 'string',
                'description' => 'The topic to research',
            ],
        ],
        'required' => ['topic'],
    ];

    protected function handle(array $arguments): string
    {
        $topic = strtolower($arguments['topic']);

        // Simulated research data
        $data = [
            'php' => [
                'PHP was created by Rasmus Lerdorf in 1994',
                'PHP 8.3 is the latest stable version (2024)',
                'PHP powers over 77% of websites with known server-side language',
            ],
            'ai' => [
                'AI research began in the 1950s at Dartmouth Conference',
                'Machine Learning is a subset of AI focused on learning from data',
                'Large Language Models use transformer architecture',
            ],
            'climate' => [
                'Global average temperature has risen 1.1C since pre-industrial times',
                'The Paris Agreement aims to limit warming to 1.5C',
                'Renewable energy capacity doubled in the last decade',
            ],
        ];

        foreach ($data as $key => $facts) {
            if (strpos($topic, $key) !== false) {
                return json_encode(['topic' => $topic, 'facts' => $facts]);
            }
        }

        return json_encode([
            'topic' => $topic,
            'facts' => ["General information about: {$topic}"],
        ]);
    }
}

class CalculatorTool extends AbstractTool
{
    protected string $name = 'calculator';

    protected string $description = 'Performs mathematical calculations.';

    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'expression' => [
                'type' => 'string',
                'description' => 'Mathematical expression to evaluate',
            ],
        ],
        'required' => ['expression'],
    ];

    protected function handle(array $arguments): string
    {
        $expression = $arguments['expression'];

        if (preg_match('/^[\d\s\+\-\*\/\.\(\)]+$/', $expression)) {
            try {
                $result = eval("return $expression;");
                return json_encode(['expression' => $expression, 'result' => $result]);
            } catch (\Throwable $e) {
                return json_encode(['error' => 'Invalid expression']);
            }
        }

        return json_encode(['error' => 'Expression contains invalid characters']);
    }
}

// ============================================================================
// SECTION 1: Same Provider, Different Model for Thinking
// ============================================================================

echo "--- Section 1: Different Model for Thinking (Same Provider) ---\n\n";

/**
 * In this example, we use:
 * - GPT-4 for actions (more capable, but more expensive)
 * - GPT-4o-mini for thinking (cheaper, still good at reasoning)
 *
 * This can significantly reduce costs while maintaining quality.
 */

$agentSameProvider = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o')          // Main model for actions
    ->withThoughtModel('gpt-4o-mini', 0.7)     // Cheaper model for thinking
    ->withSystemPrompt('You are a helpful research assistant.')
    ->withThoughtPrompt(
        'Before taking any action, carefully reason about what information you need. ' .
        'Consider multiple approaches and select the most efficient one.'
    )
    ->withTools([
        new ResearchTool(),
        new CalculatorTool(),
    ])
    ->withReActMode(true)
    ->withMaxReasoningSteps(5)
    ->build();

// Set up callbacks to see which model is used
$agentSameProvider->onThought(function (int $step, ?string $thought) {
    if ($thought) {
        echo "[Step $step - THINK (gpt-4o-mini)]\n";
        echo "  " . substr($thought, 0, 150) . (strlen($thought) > 150 ? '...' : '') . "\n\n";
    }
});

$agentSameProvider->onAction(function (int $step, Response $response) {
    $tools = array_map(fn($t) => $t->getName(), $response->getToolCalls());
    echo "[Step $step - ACT (gpt-4o)]\n";
    echo "  Using tools: " . implode(', ', $tools) . "\n\n";
});

$agentSameProvider->onObservation(function (int $step, array $results) {
    echo "[Step $step - OBSERVE]\n";
    echo "  Received " . count($results) . " result(s)\n\n";
});

echo "Query: What are 3 key facts about PHP and calculate 8 * 16?\n\n";

$response = $agentSameProvider->chat(
    'Tell me 3 interesting facts about PHP and calculate what is 8 multiplied by 16.'
);

echo "Final Answer:\n" . $response->getContent() . "\n\n";

// Show token usage (demonstrates cost savings)
$steps = $agentSameProvider->getReActSteps();
$thoughtTokens = 0;
$actionTokens = 0;

foreach ($steps as $step) {
    if ($step->isThought() || ($step->getThought() !== null)) {
        $thoughtTokens += $step->getTotalTokens() ?? 0;
    }
    if ($step->isAction()) {
        $actionTokens += $step->getTotalTokens() ?? 0;
    }
}

echo "Token Usage Summary:\n";
echo "  Thought phase (gpt-4o-mini): ~$thoughtTokens tokens\n";
echo "  Action phase (gpt-4o): ~$actionTokens tokens\n";
echo "  Cost savings: Using mini for thinking reduces costs significantly!\n\n";

// ============================================================================
// SECTION 2: Different Provider for Thinking
// ============================================================================

if ($anthropicKey) {
    echo "--- Section 2: Different Provider for Thinking ---\n\n";

    /**
     * In this example, we use:
     * - GPT-4 for actions (great at tool use)
     * - Claude Haiku for thinking (fast and great at reasoning)
     *
     * This leverages the strengths of different models.
     */

    $agentDifferentProvider = AgentBuilder::create()
        ->withOpenAI($openaiKey, 'gpt-4o')             // GPT-4 for actions
        ->withThoughtAnthropic($anthropicKey, 'claude-3-haiku-20240307', 0.5)  // Claude for thinking
        ->withSystemPrompt('You are an analytical research assistant.')
        ->withThoughtPrompt(
            'Analyze the request step by step. Consider what tools might help and why.'
        )
        ->withTools([
            new ResearchTool(),
            new CalculatorTool(),
        ])
        ->withReActMode(true)
        ->withMaxReasoningSteps(3)
        ->build();

    $agentDifferentProvider->onThought(function (int $step, ?string $thought) {
        if ($thought) {
            echo "[Step $step - THINK (Claude Haiku)]\n";
            echo "  " . substr($thought, 0, 150) . "...\n\n";
        }
    });

    $agentDifferentProvider->onAction(function (int $step, Response $response) {
        $tools = array_map(fn($t) => $t->getName(), $response->getToolCalls());
        echo "[Step $step - ACT (GPT-4)]\n";
        echo "  Tools: " . implode(', ', $tools) . "\n\n";
    });

    echo "Query: Research AI and calculate 2^10\n\n";

    $response2 = $agentDifferentProvider->chat(
        'What are the origins of AI research? Also, what is 2 to the power of 10?'
    );

    echo "Final Answer:\n" . $response2->getContent() . "\n\n";
} else {
    echo "--- Section 2: Skipped (ANTHROPIC_API_KEY not set) ---\n\n";
}

// ============================================================================
// SECTION 3: Thought Temperature and Tokens Configuration
// ============================================================================

echo "--- Section 3: Fine-tuned Thought Configuration ---\n\n";

/**
 * You can also configure temperature and max tokens specifically
 * for the thought phase, allowing different creativity levels.
 */

$agentFineTuned = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o')
    ->withThoughtModel('gpt-4o-mini')
    ->withThoughtTemperature(0.3)       // Lower temperature for more focused thinking
    ->withThoughtMaxTokens(200)         // Limit thought length to be concise
    ->withTemperature(0.7)              // Higher temperature for creative responses
    ->withMaxTokens(500)                // More tokens for detailed answers
    ->withSystemPrompt('You are a concise analyst.')
    ->withTools([new ResearchTool()])
    ->withReActMode(true)
    ->withMaxReasoningSteps(2)
    ->build();

echo "Configuration:\n";
echo "  Thought: gpt-4o-mini, temp=0.3, max_tokens=200\n";
echo "  Action: gpt-4o, temp=0.7, max_tokens=500\n\n";

$response3 = $agentFineTuned->chat('What do you know about climate change?');
echo "Response:\n" . $response3->getContent() . "\n\n";

// ============================================================================
// SECTION 4: Using withThoughtProvider for Custom Setup
// ============================================================================

echo "--- Section 4: Custom Thought Provider ---\n\n";

use AgentPHP\Providers\OpenAIProvider;
use AgentPHP\Providers\ProviderConfig;

// Create a custom configured provider for thinking
$thoughtConfig = ProviderConfig::forOpenAI($openaiKey, 'gpt-4o-mini')
    ->withTemperature(0.5)
    ->withMaxTokens(150);

$customThoughtProvider = new OpenAIProvider($thoughtConfig);

$agentCustom = AgentBuilder::create()
    ->withOpenAI($openaiKey, 'gpt-4o')
    ->withThoughtProvider($customThoughtProvider)  // Use custom provider instance
    ->withSystemPrompt('You are a methodical problem solver.')
    ->withTools([new CalculatorTool()])
    ->withReActMode(true)
    ->build();

echo "Using custom-configured thought provider\n";

$response4 = $agentCustom->chat('What is the square root of 144?');
echo "Response: " . $response4->getContent() . "\n\n";

// ============================================================================
// Summary
// ============================================================================

echo "=== Summary ===\n\n";
echo "This example demonstrated:\n";
echo "1. withThoughtModel() - Use different model from same provider\n";
echo "2. withThoughtAnthropic/OpenAI/Google() - Use different provider\n";
echo "3. withThoughtTemperature/MaxTokens() - Fine-tune thought phase\n";
echo "4. withThoughtProvider() - Use custom provider instance\n\n";

echo "Benefits of separate thought provider:\n";
echo "- Cost optimization (cheaper models for reasoning)\n";
echo "- Leverage strengths of different models\n";
echo "- Independent configuration for each phase\n";
echo "- Better control over reasoning vs execution\n";
