<?php

declare(strict_types=1);

namespace App\Tools;

use AgentPHP\Tools\AbstractTool;
use App\Models\User;
use App\Notifications\GenericNotification;

/**
 * Send Notification Tool
 *
 * Allows the AI to send notifications to users.
 * Requires human approval for safety.
 */
class SendNotificationTool extends AbstractTool
{
    protected string $name = 'send_notification';

    protected string $description = 'Send a notification to a user via email, SMS, or push notification. Requires approval before sending.';

    protected array $parameters = [
        'type' => 'object',
        'properties' => [
            'user_id' => [
                'type' => 'integer',
                'description' => 'The user ID to notify',
            ],
            'channel' => [
                'type' => 'string',
                'enum' => ['email', 'sms', 'push', 'database'],
                'description' => 'Notification channel',
            ],
            'subject' => [
                'type' => 'string',
                'description' => 'Notification subject/title',
            ],
            'message' => [
                'type' => 'string',
                'description' => 'Notification message content',
            ],
        ],
        'required' => ['user_id', 'channel', 'message'],
    ];

    protected bool $requiresApproval = true;

    protected function handle(array $arguments): string
    {
        $user = User::find($arguments['user_id']);

        if (!$user) {
            return json_encode(['error' => 'User not found']);
        }

        try {
            // Send notification using Laravel's notification system
            $user->notify(new GenericNotification(
                channel: $arguments['channel'],
                subject: $arguments['subject'] ?? 'Notification',
                message: $arguments['message']
            ));

            return json_encode([
                'success' => true,
                'message' => "Notification sent to {$user->email} via {$arguments['channel']}",
            ]);
        } catch (\Throwable $e) {
            return json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
