<?php

declare(strict_types=1);

namespace AgentPHP\Tests\Integration\Providers;

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Core\Message;
use AgentPHP\Providers\OllamaProvider;
use AgentPHP\Tools\AbstractTool;
use AgentPHP\Tools\ToolSchemaBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Integration tests for OllamaProvider.
 *
 * These tests require a running Ollama instance with llama3.1 model.
 * They are skipped automatically if Ollama is not available.
 *
 * To run these tests:
 * 1. Install Ollama: https://ollama.ai/
 * 2. Pull llama3.1: ollama pull llama3.1
 * 3. Start server: ollama serve
 * 4. Run tests: ./vendor/bin/phpunit tests/Integration/Providers/OllamaProviderIntegrationTest.php
 *
 * @group integration
 * @group ollama
 */
class OllamaProviderIntegrationTest extends TestCase
{
    private ?OllamaProvider $provider = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->provider = OllamaProvider::create('llama3.1');

        if (!$this->provider->isAvailable()) {
            $this->markTestSkipped('Ollama is not running. Start with: ollama serve');
        }
    }

    public function testIsAvailable(): void
    {
        $this->assertTrue($this->provider->isAvailable());
    }

    public function testListModels(): void
    {
        $models = $this->provider->listModels();

        $this->assertIsArray($models);
        // Should have at least one model if Ollama is running
        $this->assertNotEmpty($models);

        // Each model should have a name
        foreach ($models as $model) {
            $this->assertArrayHasKey('name', $model);
        }
    }

    public function testBasicChat(): void
    {
        $response = $this->provider->chat([
            Message::user('Say "Hello" and nothing else.'),
        ]);

        $this->assertNotEmpty($response->getContent());
        $this->assertStringContainsStringIgnoringCase('hello', $response->getContent());
    }

    public function testChatWithSystemMessage(): void
    {
        $response = $this->provider->chat([
            Message::system('You always respond with exactly "PONG" and nothing else.'),
            Message::user('PING'),
        ]);

        $this->assertStringContainsStringIgnoringCase('pong', $response->getContent());
    }

    public function testChatWithConversationHistory(): void
    {
        $messages = [
            Message::user('My name is TestUser123.'),
        ];

        $response1 = $this->provider->chat($messages);
        $this->assertNotEmpty($response1->getContent());

        // Add assistant response and follow-up
        $messages[] = Message::assistant($response1->getContent());
        $messages[] = Message::user('What is my name?');

        $response2 = $this->provider->chat($messages);
        $this->assertStringContainsString('TestUser123', $response2->getContent());
    }

    public function testChatWithTemperature(): void
    {
        // Low temperature should give more deterministic results
        $response = $this->provider->chat(
            [Message::user('What is 2+2? Answer with just the number.')],
            ['temperature' => 0.0]
        );

        $this->assertStringContainsString('4', $response->getContent());
    }

    public function testChatReturnsUsageStatistics(): void
    {
        $response = $this->provider->chat([
            Message::user('Hi'),
        ]);

        $usage = $response->getUsage();

        // Ollama should return token counts
        if ($usage !== null) {
            $this->assertGreaterThan(0, $usage->getPromptTokens());
            $this->assertGreaterThan(0, $usage->getCompletionTokens());
            $this->assertGreaterThan(0, $usage->getTotalTokens());
        }
    }

    public function testAgentBuilderWithOllama(): void
    {
        $agent = AgentBuilder::create()
            ->withOllama('llama3.1')
            ->withSystemPrompt('You always respond with exactly one word.')
            ->withMaxTokens(50)
            ->build();

        $response = $agent->chat('Say yes or no.');

        $this->assertNotEmpty($response->getContent());
    }

    public function testAgentWithConversationMemory(): void
    {
        $agent = AgentBuilder::create()
            ->withOllama('llama3.1')
            ->withConversationMemory()
            ->withMaxTokens(100)
            ->build();

        $agent->chat('Remember this number: 42');
        $response = $agent->chat('What number did I tell you to remember?');

        $this->assertStringContainsString('42', $response->getContent());
    }

    /**
     * @group tools
     */
    public function testChatWithToolCalling(): void
    {
        if (!$this->provider->supportsTools()) {
            $this->markTestSkipped('Current model does not support tool calling');
        }

        $calculatorTool = new class extends AbstractTool {
            protected string $name = 'calculator';
            protected string $description = 'Performs mathematical calculations';

            public function __construct()
            {
                $this->parameters = ToolSchemaBuilder::create()
                    ->addString('expression', 'Math expression to evaluate', required: true)
                    ->build();
            }

            protected function handle(array $arguments): array
            {
                $expression = preg_replace('/[^0-9+\-*\/\(\)\.\s]/', '', $arguments['expression']);
                return ['result' => eval("return $expression;")];
            }
        };

        $agent = AgentBuilder::create()
            ->withOllama('llama3.1')
            ->withTool($calculatorTool)
            ->withMaxTokens(200)
            ->build();

        $response = $agent->chat('Calculate 15 * 7');

        // Should either call the tool or provide the answer
        $this->assertNotEmpty($response->getContent());
    }

    public function testShowModel(): void
    {
        $models = $this->provider->listModels();

        if (empty($models)) {
            $this->markTestSkipped('No models available');
        }

        $modelName = explode(':', $models[0]['name'])[0];
        $info = $this->provider->showModel($modelName);

        $this->assertIsArray($info);
    }

    /**
     * @group embeddings
     */
    public function testEmbeddings(): void
    {
        // Check if embedding model is available
        $models = $this->provider->listModels();
        $hasEmbeddingModel = false;

        foreach ($models as $model) {
            if (str_contains($model['name'], 'embed') || str_contains($model['name'], 'llama')) {
                $hasEmbeddingModel = true;
                break;
            }
        }

        if (!$hasEmbeddingModel) {
            $this->markTestSkipped('No embedding model available. Pull with: ollama pull nomic-embed-text');
        }

        // Use the first available model for embeddings
        $embedding = $this->provider->embeddings('Hello world');

        $this->assertIsArray($embedding);
        $this->assertNotEmpty($embedding);
        $this->assertIsFloat($embedding[0]);
    }

    /**
     * @group embeddings
     */
    public function testEmbeddingsSimilarity(): void
    {
        $models = $this->provider->listModels();
        $hasEmbeddingModel = false;

        foreach ($models as $model) {
            if (str_contains($model['name'], 'llama')) {
                $hasEmbeddingModel = true;
                break;
            }
        }

        if (!$hasEmbeddingModel) {
            $this->markTestSkipped('No embedding model available');
        }

        $text1 = 'The quick brown fox jumps over the lazy dog';
        $text2 = 'A fast auburn fox leaps above a sleepy canine';
        $text3 = 'PHP is a programming language for web development';

        $emb1 = $this->provider->embeddings($text1);
        $emb2 = $this->provider->embeddings($text2);
        $emb3 = $this->provider->embeddings($text3);

        // Similar texts should have higher cosine similarity
        $sim12 = $this->cosineSimilarity($emb1, $emb2);
        $sim13 = $this->cosineSimilarity($emb1, $emb3);

        // Text 1 and 2 are semantically similar, text 3 is different
        $this->assertGreaterThan($sim13, $sim12);
    }

    public function testJsonFormatOption(): void
    {
        $response = $this->provider->chat(
            [Message::user('Return a JSON object with name="test" and value=123. Only output the JSON.')],
            ['format' => 'json']
        );

        $content = $response->getContent();
        $decoded = json_decode($content, true);

        // Should be valid JSON
        $this->assertNotNull($decoded);
    }

    private function cosineSimilarity(array $a, array $b): float
    {
        $dotProduct = 0;
        $normA = 0;
        $normB = 0;

        for ($i = 0; $i < count($a); $i++) {
            $dotProduct += $a[$i] * $b[$i];
            $normA += $a[$i] * $a[$i];
            $normB += $b[$i] * $b[$i];
        }

        return $dotProduct / (sqrt($normA) * sqrt($normB));
    }
}
