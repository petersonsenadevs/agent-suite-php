<?php

declare(strict_types=1);

namespace AgentPHP\Core;

use AgentPHP\Exceptions\AgentException;
use InvalidArgumentException;
use JsonSerializable;
use Throwable;

/**
 * Represents a team of collaborative agents.
 *
 * AgentTeam enables multiple agents to work together through
 * discussions, voting, consensus building, and collaborative tasks.
 */
class AgentTeam implements JsonSerializable
{
    /** @var string The team name */
    private string $name;

    /** @var array<string, array{agent: Agent, role: string}> Team members */
    private array $members = [];

    /** @var string|null The team leader name */
    private ?string $leader = null;

    /** @var array Shared context for the team */
    private array $sharedContext = [];

    /** @var array Discussion history */
    private array $discussionHistory = [];

    /** @var int Maximum rounds for discussions */
    private int $maxDiscussionRounds = 5;

    /** @var array Event callbacks */
    private array $callbacks = [
        'on_discussion_start' => [],
        'on_discussion_round' => [],
        'on_discussion_end' => [],
        'on_vote' => [],
        'on_consensus' => [],
        'on_error' => [],
    ];

    /**
     * Creates a new AgentTeam instance.
     *
     * @param string $name The team name
     */
    public function __construct(string $name = 'team')
    {
        $this->name = $name;
    }

    /**
     * Creates a new team.
     *
     * @param string $name The team name
     */
    public static function create(string $name = 'team'): self
    {
        return new self($name);
    }

    /**
     * Adds an agent to the team with a role.
     *
     * @param Agent $agent The agent to add
     * @param string $role The agent's role in the team
     * @param string|null $name Optional name override
     */
    public function addAgent(Agent $agent, string $role, ?string $name = null): self
    {
        $agentName = $name ?? $agent->getName() ?? 'member_' . count($this->members);

        $this->members[$agentName] = [
            'agent' => $agent,
            'role' => $role,
        ];

        return $this;
    }

    /**
     * Adds multiple agents to the team.
     *
     * @param array<string, array{agent: Agent, role: string}> $members
     */
    public function addAgents(array $members): self
    {
        foreach ($members as $name => $config) {
            $this->addAgent($config['agent'], $config['role'], $name);
        }

        return $this;
    }

    /**
     * Removes an agent from the team.
     *
     * @param string $name The agent name
     */
    public function removeAgent(string $name): self
    {
        unset($this->members[$name]);

        if ($this->leader === $name) {
            $this->leader = null;
        }

        return $this;
    }

    /**
     * Sets the team leader.
     *
     * @param string $name The leader's name
     */
    public function setLeader(string $name): self
    {
        if (!isset($this->members[$name])) {
            throw new InvalidArgumentException(
                sprintf('Agent not found in team: %s', $name)
            );
        }

        $this->leader = $name;

        return $this;
    }

    /**
     * Gets the team leader.
     */
    public function getLeader(): ?Agent
    {
        if ($this->leader === null) {
            return null;
        }

        return $this->members[$this->leader]['agent'] ?? null;
    }

    /**
     * Gets a member by name.
     *
     * @param string $name The member name
     */
    public function getMember(string $name): ?Agent
    {
        return $this->members[$name]['agent'] ?? null;
    }

    /**
     * Gets member role.
     *
     * @param string $name The member name
     */
    public function getMemberRole(string $name): ?string
    {
        return $this->members[$name]['role'] ?? null;
    }

    /**
     * Gets all members.
     *
     * @return array<string, Agent>
     */
    public function getMembers(): array
    {
        return array_map(fn($m) => $m['agent'], $this->members);
    }

    /**
     * Gets member names.
     *
     * @return string[]
     */
    public function getMemberNames(): array
    {
        return array_keys($this->members);
    }

    /**
     * Sets shared context for the team.
     *
     * @param array $context The context
     */
    public function setSharedContext(array $context): self
    {
        $this->sharedContext = $context;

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
     * Sets maximum discussion rounds.
     *
     * @param int $rounds Maximum rounds
     */
    public function setMaxDiscussionRounds(int $rounds): self
    {
        $this->maxDiscussionRounds = max(1, $rounds);

        return $this;
    }

    /**
     * Conducts a group discussion on a topic.
     *
     * Each team member contributes their perspective based on their role,
     * and can respond to previous contributions.
     *
     * @param string $topic The discussion topic
     * @param int|null $maxRounds Maximum discussion rounds (null uses default)
     *
     * @return array{
     *     topic: string,
     *     rounds: array,
     *     summary: string,
     *     participants: string[]
     * }
     */
    public function discuss(string $topic, ?int $maxRounds = null): array
    {
        $rounds = $maxRounds ?? $this->maxDiscussionRounds;

        $this->fireCallback('on_discussion_start', $topic, $rounds);

        $discussion = [
            'topic' => $topic,
            'rounds' => [],
            'participants' => $this->getMemberNames(),
        ];

        $context = $this->buildDiscussionContext($topic);

        for ($round = 1; $round <= $rounds; $round++) {
            $roundResponses = [];

            foreach ($this->members as $name => $config) {
                $agent = $config['agent'];
                $role = $config['role'];

                $prompt = $this->buildDiscussionPrompt(
                    $topic,
                    $role,
                    $round,
                    $discussion['rounds']
                );

                try {
                    $response = $agent->chat($prompt, $this->sharedContext);
                    $roundResponses[$name] = [
                        'role' => $role,
                        'content' => $response->getContent(),
                        'timestamp' => time(),
                    ];
                } catch (Throwable $e) {
                    $this->fireCallback('on_error', $e);
                    $roundResponses[$name] = [
                        'role' => $role,
                        'content' => sprintf('Error: %s', $e->getMessage()),
                        'timestamp' => time(),
                        'error' => true,
                    ];
                }
            }

            $discussion['rounds'][$round] = $roundResponses;
            $this->fireCallback('on_discussion_round', $round, $roundResponses);

            // Check if discussion has converged (members agree)
            if ($this->hasConverged($roundResponses)) {
                break;
            }
        }

        // Generate summary
        $discussion['summary'] = $this->generateDiscussionSummary($discussion);

        $this->discussionHistory[] = $discussion;
        $this->fireCallback('on_discussion_end', $discussion);

        return $discussion;
    }

    /**
     * Conducts a vote on a question.
     *
     * Each team member votes and provides reasoning.
     *
     * @param string $question The question to vote on
     * @param array $options Optional predefined options
     *
     * @return array{
     *     question: string,
     *     votes: array,
     *     tally: array,
     *     result: string,
     *     unanimous: bool
     * }
     */
    public function vote(string $question, array $options = ['YES', 'NO']): array
    {
        $votes = [];
        $tally = array_fill_keys($options, 0);

        $optionsStr = implode(', ', $options);

        foreach ($this->members as $name => $config) {
            $agent = $config['agent'];
            $role = $config['role'];

            $prompt = sprintf(
                "As a %s, vote on the following question.\n\n" .
                "Question: %s\n\n" .
                "Options: %s\n\n" .
                "Respond with your vote (one of the options above) followed by a brief justification.\n" .
                "Format: VOTE: [option]\nReason: [your reasoning]",
                $role,
                $question,
                $optionsStr
            );

            try {
                $response = $agent->chat($prompt, $this->sharedContext);
                $content = $response->getContent() ?? '';

                // Parse vote from response
                $vote = $this->parseVote($content, $options);

                $votes[$name] = [
                    'vote' => $vote,
                    'role' => $role,
                    'content' => $content,
                ];

                if (isset($tally[$vote])) {
                    $tally[$vote]++;
                }
            } catch (Throwable $e) {
                $this->fireCallback('on_error', $e);
                $votes[$name] = [
                    'vote' => 'ABSTAIN',
                    'role' => $role,
                    'content' => 'Error: ' . $e->getMessage(),
                    'error' => true,
                ];
            }
        }

        // Determine result
        $maxVotes = max($tally);
        $winners = array_keys(array_filter($tally, fn($v) => $v === $maxVotes));
        $result = count($winners) === 1 ? $winners[0] : 'TIE';
        $unanimous = $maxVotes === count($this->members);

        $voteResult = [
            'question' => $question,
            'votes' => $votes,
            'tally' => $tally,
            'result' => $result,
            'unanimous' => $unanimous,
        ];

        $this->fireCallback('on_vote', $voteResult);

        return $voteResult;
    }

    /**
     * Builds consensus on a topic.
     *
     * Uses the team leader (or first member) to synthesize
     * all perspectives into a unified position.
     *
     * @param string $topic The topic to build consensus on
     *
     * @return Response The consensus response
     */
    public function consensus(string $topic): Response
    {
        // First, gather all perspectives
        $perspectives = [];

        foreach ($this->members as $name => $config) {
            $agent = $config['agent'];
            $role = $config['role'];

            $prompt = sprintf(
                "As a %s, provide your perspective on:\n\n%s\n\n" .
                "Be concise but thorough. Focus on your area of expertise.",
                $role,
                $topic
            );

            try {
                $response = $agent->chat($prompt, $this->sharedContext);
                $perspectives[$name] = [
                    'role' => $role,
                    'content' => $response->getContent(),
                ];
            } catch (Throwable $e) {
                $this->fireCallback('on_error', $e);
            }
        }

        // Have leader or first member synthesize
        $synthesizer = $this->getLeader() ?? reset($this->members)['agent'];

        $synthesisPrompt = $this->buildConsensusPrompt($topic, $perspectives);

        $consensus = $synthesizer->chat($synthesisPrompt, $this->sharedContext);

        $this->fireCallback('on_consensus', $topic, $perspectives, $consensus);

        return $consensus;
    }

    /**
     * Collaborates on a task where each member contributes sequentially.
     *
     * @param string $task The task description
     * @param array $memberOrder Optional specific order
     *
     * @return array{contributions: array, final: Response}
     */
    public function collaborate(string $task, array $memberOrder = []): array
    {
        $order = !empty($memberOrder) ? $memberOrder : array_keys($this->members);
        $contributions = [];
        $context = sprintf("Team task: %s\n\n", $task);

        foreach ($order as $memberName) {
            if (!isset($this->members[$memberName])) {
                continue;
            }

            $config = $this->members[$memberName];
            $agent = $config['agent'];
            $role = $config['role'];

            // Build prompt with previous contributions
            $prompt = sprintf(
                "%s\nYou are the %s. Previous contributions:\n%s\n\n" .
                "Add your contribution based on your expertise as %s.",
                $context,
                $role,
                $this->formatContributions($contributions),
                $role
            );

            try {
                $response = $agent->chat($prompt, $this->sharedContext);
                $contributions[$memberName] = [
                    'role' => $role,
                    'content' => $response->getContent(),
                ];

                $context .= sprintf(
                    "[%s (%s)]: %s\n\n",
                    $memberName,
                    $role,
                    $response->getContent()
                );
            } catch (Throwable $e) {
                $this->fireCallback('on_error', $e);
            }
        }

        // Final synthesis by leader
        $synthesizer = $this->getLeader() ?? reset($this->members)['agent'];

        $finalPrompt = sprintf(
            "Synthesize the following team contributions into a final deliverable:\n\n%s",
            $this->formatContributions($contributions)
        );

        $final = $synthesizer->chat($finalPrompt, $this->sharedContext);

        return [
            'contributions' => $contributions,
            'final' => $final,
        ];
    }

    /**
     * Asks the team a question and collects all responses.
     *
     * @param string $question The question to ask
     *
     * @return array<string, Response>
     */
    public function askAll(string $question): array
    {
        $responses = [];

        foreach ($this->members as $name => $config) {
            $agent = $config['agent'];
            $role = $config['role'];

            $prompt = sprintf(
                "As the team's %s, answer the following:\n\n%s",
                $role,
                $question
            );

            try {
                $responses[$name] = $agent->chat($prompt, $this->sharedContext);
            } catch (Throwable $e) {
                $this->fireCallback('on_error', $e);
                $responses[$name] = Response::text('Error: ' . $e->getMessage());
            }
        }

        return $responses;
    }

    /**
     * Gets discussion history.
     */
    public function getDiscussionHistory(): array
    {
        return $this->discussionHistory;
    }

    /**
     * Clears discussion history.
     */
    public function clearHistory(): self
    {
        $this->discussionHistory = [];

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
     * Resets all team members.
     */
    public function resetAll(): self
    {
        foreach ($this->members as $config) {
            $config['agent']->reset();
        }

        $this->clearHistory();

        return $this;
    }

    /**
     * Gets the team name.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Gets the member count.
     */
    public function count(): int
    {
        return count($this->members);
    }

    /**
     * Checks if empty.
     */
    public function isEmpty(): bool
    {
        return empty($this->members);
    }

    /**
     * Converts to array.
     */
    public function toArray(): array
    {
        $members = [];
        foreach ($this->members as $name => $config) {
            $members[$name] = [
                'role' => $config['role'],
                'name' => $config['agent']->getName(),
            ];
        }

        return [
            'name' => $this->name,
            'leader' => $this->leader,
            'members' => $members,
            'discussion_count' => count($this->discussionHistory),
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
     * Builds discussion context.
     */
    private function buildDiscussionContext(string $topic): string
    {
        $roles = [];
        foreach ($this->members as $name => $config) {
            $roles[] = sprintf("- %s: %s", $name, $config['role']);
        }

        return sprintf(
            "Discussion topic: %s\n\nTeam members:\n%s",
            $topic,
            implode("\n", $roles)
        );
    }

    /**
     * Builds a discussion prompt.
     */
    private function buildDiscussionPrompt(
        string $topic,
        string $role,
        int $round,
        array $previousRounds
    ): string {
        $prompt = sprintf(
            "You are participating in a team discussion as the %s.\n\n" .
            "Topic: %s\n\n",
            $role,
            $topic
        );

        if ($round === 1) {
            $prompt .= "This is the first round. Share your initial thoughts on this topic " .
                       "from your perspective as the " . $role . ".";
        } else {
            $prompt .= "Previous discussion:\n";

            foreach ($previousRounds as $r => $responses) {
                $prompt .= sprintf("\n--- Round %d ---\n", $r);
                foreach ($responses as $name => $data) {
                    $prompt .= sprintf("[%s (%s)]: %s\n", $name, $data['role'], $data['content']);
                }
            }

            $prompt .= sprintf(
                "\n\nThis is round %d. Consider the previous points and add your response. " .
                "You may agree, disagree, or build upon what others have said.",
                $round
            );
        }

        return $prompt;
    }

    /**
     * Checks if discussion has converged.
     */
    private function hasConverged(array $responses): bool
    {
        // Simple convergence check: look for agreement indicators
        $contents = array_column($responses, 'content');
        $agreementCount = 0;

        foreach ($contents as $content) {
            if (preg_match('/\b(agree|consensus|aligned|concur)\b/i', $content)) {
                $agreementCount++;
            }
        }

        return $agreementCount >= count($responses) * 0.8;
    }

    /**
     * Generates a discussion summary.
     */
    private function generateDiscussionSummary(array $discussion): string
    {
        $keyPoints = [];
        $lastRound = end($discussion['rounds']) ?: [];

        foreach ($lastRound as $name => $data) {
            $content = $data['content'] ?? '';
            if (strlen($content) > 100) {
                $content = substr($content, 0, 100) . '...';
            }
            $keyPoints[] = sprintf("- %s (%s): %s", $name, $data['role'], $content);
        }

        return sprintf(
            "Discussion on '%s' completed in %d rounds.\n\nFinal positions:\n%s",
            $discussion['topic'],
            count($discussion['rounds']),
            implode("\n", $keyPoints)
        );
    }

    /**
     * Parses a vote from response content.
     */
    private function parseVote(string $content, array $options): string
    {
        // Look for explicit VOTE: format
        if (preg_match('/VOTE:\s*(\w+)/i', $content, $matches)) {
            $vote = strtoupper(trim($matches[1]));
            if (in_array($vote, $options, true)) {
                return $vote;
            }
        }

        // Look for options in the first line
        $firstLine = strtoupper(strtok($content, "\n"));
        foreach ($options as $option) {
            if (str_contains($firstLine, strtoupper($option))) {
                return $option;
            }
        }

        return $options[0] ?? 'UNKNOWN';
    }

    /**
     * Builds a consensus prompt.
     */
    private function buildConsensusPrompt(string $topic, array $perspectives): string
    {
        $prompt = sprintf(
            "You need to synthesize the following team perspectives into a consensus position.\n\n" .
            "Topic: %s\n\n" .
            "Team perspectives:\n",
            $topic
        );

        foreach ($perspectives as $name => $data) {
            $prompt .= sprintf(
                "\n--- %s (%s) ---\n%s\n",
                $name,
                $data['role'],
                $data['content']
            );
        }

        $prompt .= "\nCreate a unified position that:\n" .
                   "1. Acknowledges key points from each perspective\n" .
                   "2. Resolves any conflicts\n" .
                   "3. Provides a clear, actionable conclusion";

        return $prompt;
    }

    /**
     * Formats contributions for display.
     */
    private function formatContributions(array $contributions): string
    {
        if (empty($contributions)) {
            return "No contributions yet.";
        }

        $formatted = [];
        foreach ($contributions as $name => $data) {
            $formatted[] = sprintf("[%s (%s)]: %s", $name, $data['role'], $data['content']);
        }

        return implode("\n\n", $formatted);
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
