<?php

declare(strict_types=1);

namespace App\Tools;

use AgentPHP\Tools\AbstractTool;
use App\Models\User;
use App\Notifications\GenericNotification;
use Illuminate\Support\Facades\Notification;

/**
 * Send Notification Tool
 *
 * Allows the AI to send notifications to users.
 * Requires human approval for safety.
 */
class SendNotificationTool extends AbstractTool
{
    public function getName(): string
    {
        return 'send_notification';
    }

    public function getDescription(): string
    {
        return 'Send a notification to a user via email, SMS, or push notification. ' .
               'Requires approval before sending.';
    }

    public function getParameters(): array
    {
        return [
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
    }

    public function requiresApproval(): bool
    {
        return true; // Requires human approval
    }

    public function getApprovalMessage(array $arguments): string
    {
        return sprintf(
            'Send %s notification to user #%d: "%s"',
            $arguments['channel'],
            $arguments['user_id'],
            substr($arguments['message'], 0, 50) . '...'
        );
    }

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
