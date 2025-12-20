# Laravel Examples

These examples show how to integrate AgentPHP SDK with Laravel.

## Installation

1. Install the SDK:
```bash
composer require agentphp/sdk
```

2. Publish configuration:
```bash
php artisan vendor:publish --tag=agent-config
```

3. Set your API keys in `.env`:
```env
OPENAI_API_KEY=your-key
GOOGLE_API_KEY=your-key
```

## Using Examples

### Controllers

Copy controllers to your project:

```bash
cp examples/laravel/basic/ChatController.php app/Http/Controllers/
cp examples/laravel/streaming/StreamingController.php app/Http/Controllers/
cp examples/laravel/tools/ToolsController.php app/Http/Controllers/
```

### Tools

Copy tools to a new directory:

```bash
mkdir -p app/Tools
cp examples/laravel/tools/*.php app/Tools/
```

### Routes

Add routes to `routes/api.php`:

```php
use App\Http\Controllers\ChatController;
use App\Http\Controllers\StreamingController;

Route::post('/chat', [ChatController::class, 'chat']);
Route::get('/chat/stream', [StreamingController::class, 'stream']);
```

## Example Categories

### Basic (`basic/`)
- `ChatController.php` - Simple chat endpoint
- `AgentServiceExample.php` - Service class pattern

### Streaming (`streaming/`)
- `StreamingController.php` - SSE and AJAX streaming
- `stream-view.blade.php` - Frontend Blade template

### Tools (`tools/`)
- `ToolsController.php` - Agent with tools
- `DatabaseQueryTool.php` - Query database safely
- `SendNotificationTool.php` - Send notifications (with approval)

### Middleware (`middleware/`)
- `AgentMiddlewareServiceProvider.php` - Configure middleware

### Human-in-the-Loop (`human-loop/`)
- `ApprovalController.php` - Approval workflow
- `DatabaseApprovalStore.php` - Store approvals in database

## Configuration

The default configuration file (`config/agent.php`) supports:

```php
return [
    'default' => 'openai',

    'providers' => [
        'openai' => [
            'api_key' => env('OPENAI_API_KEY'),
            'model' => 'gpt-4o-mini',
        ],
        'google' => [
            'api_key' => env('GOOGLE_API_KEY'),
            'model' => 'gemini-1.5-flash',
        ],
    ],

    'memory' => [
        'driver' => 'conversation',
        'max_tokens' => 4000,
    ],
];
```
