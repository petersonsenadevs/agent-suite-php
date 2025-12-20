<?php

declare(strict_types=1);

/**
 * API Integration Tool Example
 *
 * This example shows how to create tools that call external APIs.
 */

require_once __DIR__ . '/../bootstrap.php';

use AgentPHP\Core\AgentBuilder;
use AgentPHP\Tools\AbstractTool;
use GuzzleHttp\Client;

/**
 * GitHub API Tool - Fetches repository information from GitHub.
 */
class GitHubTool extends AbstractTool
{
    private Client $client;

    public function __construct()
    {
        $this->client = new Client([
            'base_uri' => 'https://api.github.com/',
            'headers' => [
                'Accept' => 'application/vnd.github.v3+json',
                'User-Agent' => 'AgentPHP-Example',
            ],
        ]);
    }

    public function getName(): string
    {
        return 'github';
    }

    public function getDescription(): string
    {
        return 'Fetches information from GitHub API. Can get repository details, user info, and search repositories.';
    }

    public function getParameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => [
                    'type' => 'string',
                    'enum' => ['repo', 'user', 'search'],
                    'description' => 'The action to perform',
                ],
                'owner' => [
                    'type' => 'string',
                    'description' => 'Repository owner or username',
                ],
                'repo' => [
                    'type' => 'string',
                    'description' => 'Repository name',
                ],
                'query' => [
                    'type' => 'string',
                    'description' => 'Search query for search action',
                ],
            ],
            'required' => ['action'],
        ];
    }

    protected function handle(array $arguments): string
    {
        try {
            return match ($arguments['action']) {
                'repo' => $this->getRepo($arguments),
                'user' => $this->getUser($arguments),
                'search' => $this->searchRepos($arguments),
                default => json_encode(['error' => 'Unknown action']),
            };
        } catch (\Throwable $e) {
            return json_encode(['error' => $e->getMessage()]);
        }
    }

    private function getRepo(array $args): string
    {
        $owner = $args['owner'] ?? '';
        $repo = $args['repo'] ?? '';

        if (!$owner || !$repo) {
            return json_encode(['error' => 'Owner and repo are required']);
        }

        $response = $this->client->get("repos/{$owner}/{$repo}");
        $data = json_decode($response->getBody()->getContents(), true);

        return json_encode([
            'name' => $data['full_name'],
            'description' => $data['description'],
            'stars' => $data['stargazers_count'],
            'forks' => $data['forks_count'],
            'language' => $data['language'],
            'url' => $data['html_url'],
        ]);
    }

    private function getUser(array $args): string
    {
        $username = $args['owner'] ?? '';

        if (!$username) {
            return json_encode(['error' => 'Username is required']);
        }

        $response = $this->client->get("users/{$username}");
        $data = json_decode($response->getBody()->getContents(), true);

        return json_encode([
            'login' => $data['login'],
            'name' => $data['name'],
            'bio' => $data['bio'],
            'public_repos' => $data['public_repos'],
            'followers' => $data['followers'],
            'url' => $data['html_url'],
        ]);
    }

    private function searchRepos(array $args): string
    {
        $query = $args['query'] ?? '';

        if (!$query) {
            return json_encode(['error' => 'Search query is required']);
        }

        $response = $this->client->get('search/repositories', [
            'query' => ['q' => $query, 'per_page' => 5],
        ]);
        $data = json_decode($response->getBody()->getContents(), true);

        $repos = array_map(fn($r) => [
            'name' => $r['full_name'],
            'description' => $r['description'],
            'stars' => $r['stargazers_count'],
        ], $data['items']);

        return json_encode(['total' => $data['total_count'], 'repos' => $repos]);
    }
}

// Create agent with GitHub tool
$agent = AgentBuilder::create()
    ->withOpenAI(requireEnv('OPENAI_API_KEY'), 'gpt-4o-mini')
    ->withSystemPrompt(
        'You are a helpful assistant that can fetch information from GitHub. ' .
        'When asked about repositories or GitHub users, use the github tool to get real data.'
    )
    ->withTool(new GitHubTool())
    ->build();

// Example queries
echo "--- Repository Info ---\n";
$response = $agent->chat('Tell me about the laravel/laravel repository on GitHub.');
echo "Agent: " . $response->getContent() . "\n\n";

echo "--- Search Repositories ---\n";
$response = $agent->chat('Search for PHP AI agent libraries on GitHub.');
echo "Agent: " . $response->getContent() . "\n";
