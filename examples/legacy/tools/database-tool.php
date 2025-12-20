<?php

declare(strict_types=1);

/**
 * Database Tool Example
 *
 * This example shows how to create a tool that interacts with a database.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;

/**
 * User Database Tool - Simulates database operations on users.
 */
class UserDatabaseTool extends AbstractTool
{
    private array $users = [
        1 => ['id' => 1, 'name' => 'John Doe', 'email' => 'john@example.com', 'role' => 'admin'],
        2 => ['id' => 2, 'name' => 'Jane Smith', 'email' => 'jane@example.com', 'role' => 'user'],
        3 => ['id' => 3, 'name' => 'Bob Wilson', 'email' => 'bob@example.com', 'role' => 'user'],
    ];

    public function getName(): string
    {
        return 'user_database';
    }

    public function getDescription(): string
    {
        return 'Query and manage users in the database. Supports: list, get, search, count operations.';
    }

    public function getParameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => [
                    'type' => 'string',
                    'enum' => ['list', 'get', 'search', 'count'],
                    'description' => 'The database action to perform',
                ],
                'user_id' => [
                    'type' => 'integer',
                    'description' => 'User ID for get action',
                ],
                'search_term' => [
                    'type' => 'string',
                    'description' => 'Search term for search action',
                ],
                'role' => [
                    'type' => 'string',
                    'description' => 'Filter by role',
                ],
            ],
            'required' => ['action'],
        ];
    }

    protected function handle(array $arguments): string
    {
        $action = $arguments['action'];

        return match ($action) {
            'list' => $this->listUsers($arguments),
            'get' => $this->getUser($arguments),
            'search' => $this->searchUsers($arguments),
            'count' => $this->countUsers($arguments),
            default => json_encode(['error' => 'Unknown action']),
        };
    }

    private function listUsers(array $args): string
    {
        $users = $this->users;

        if (isset($args['role'])) {
            $users = array_filter($users, fn($u) => $u['role'] === $args['role']);
        }

        return json_encode(['users' => array_values($users)]);
    }

    private function getUser(array $args): string
    {
        $id = $args['user_id'] ?? null;

        if (!$id || !isset($this->users[$id])) {
            return json_encode(['error' => 'User not found']);
        }

        return json_encode(['user' => $this->users[$id]]);
    }

    private function searchUsers(array $args): string
    {
        $term = strtolower($args['search_term'] ?? '');

        if (!$term) {
            return json_encode(['error' => 'Search term required']);
        }

        $results = array_filter($this->users, function ($user) use ($term) {
            return str_contains(strtolower($user['name']), $term)
                || str_contains(strtolower($user['email']), $term);
        });

        return json_encode(['results' => array_values($results)]);
    }

    private function countUsers(array $args): string
    {
        $users = $this->users;

        if (isset($args['role'])) {
            $users = array_filter($users, fn($u) => $u['role'] === $args['role']);
        }

        return json_encode(['count' => count($users)]);
    }
}

// Create agent with database tool
$agent = AgentBuilder::create()
    ->withOpenAI(requireEnv('OPENAI_API_KEY'), 'gpt-4o-mini')
    ->withSystemPrompt(
        'You are a database administrator assistant. You can query and manage users in the database. ' .
        'Always provide clear and formatted responses about database operations.'
    )
    ->withTool(new UserDatabaseTool())
    ->build();

// Query examples
echo "--- List All Users ---\n";
$response = $agent->chat('Show me all users in the database.');
echo "Agent: " . $response->getContent() . "\n\n";

echo "--- Search Users ---\n";
$response = $agent->chat('Find users with "john" in their name or email.');
echo "Agent: " . $response->getContent() . "\n\n";

echo "--- Count by Role ---\n";
$response = $agent->chat('How many admin users do we have?');
echo "Agent: " . $response->getContent() . "\n\n";

echo "--- Get Specific User ---\n";
$response = $agent->chat('Get the details for user with ID 2.');
echo "Agent: " . $response->getContent() . "\n";
