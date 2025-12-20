{{-- resources/views/chat/stream.blade.php --}}

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Laravel AI Chat Streaming</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-900 text-white min-h-screen">
    <div class="container mx-auto max-w-3xl p-6">
        <h1 class="text-3xl font-bold mb-6 text-purple-400">AI Chat with Streaming</h1>

        <div class="mb-4">
            <textarea
                id="prompt"
                class="w-full p-4 rounded-lg bg-gray-800 border border-gray-700 focus:border-purple-500 focus:outline-none"
                rows="3"
                placeholder="Enter your message..."
            ></textarea>
        </div>

        <div class="flex gap-4 mb-6">
            <button
                id="sendBtn"
                onclick="sendMessage()"
                class="px-6 py-2 bg-purple-600 hover:bg-purple-700 rounded-lg font-semibold"
            >
                Send Message
            </button>
            <button
                onclick="clearChat()"
                class="px-6 py-2 bg-gray-700 hover:bg-gray-600 rounded-lg font-semibold"
            >
                Clear
            </button>
        </div>

        <div
            id="response"
            class="bg-gray-800 rounded-lg p-6 min-h-[200px] whitespace-pre-wrap font-mono"
        >
            <span class="text-gray-500">Response will appear here...</span>
        </div>

        <div id="status" class="mt-4 text-sm text-gray-500"></div>
    </div>

    <script>
        let eventSource = null;

        function sendMessage() {
            const prompt = document.getElementById('prompt').value.trim();
            if (!prompt) return;

            const responseDiv = document.getElementById('response');
            const statusDiv = document.getElementById('status');
            const sendBtn = document.getElementById('sendBtn');

            // Reset UI
            responseDiv.innerHTML = '<span class="animate-pulse">Connecting...</span>';
            statusDiv.textContent = '';
            sendBtn.disabled = true;
            sendBtn.classList.add('opacity-50');

            // Close existing connection
            if (eventSource) {
                eventSource.close();
            }

            // Create SSE connection
            const url = `/chat/stream?message=${encodeURIComponent(prompt)}`;
            eventSource = new EventSource(url);

            eventSource.addEventListener('start', () => {
                responseDiv.innerHTML = '';
                statusDiv.textContent = 'Streaming...';
            });

            eventSource.addEventListener('content', (e) => {
                const data = JSON.parse(e.data);
                responseDiv.innerHTML += data.text;
            });

            eventSource.addEventListener('done', (e) => {
                const data = JSON.parse(e.data);
                statusDiv.textContent = `Completed. Tokens: ${data.usage?.total_tokens || 'N/A'}`;
                resetButton();
                eventSource.close();
            });

            eventSource.addEventListener('error', (e) => {
                if (e.data) {
                    const data = JSON.parse(e.data);
                    statusDiv.textContent = `Error: ${data.error}`;
                }
                resetButton();
                eventSource.close();
            });

            eventSource.onerror = () => {
                resetButton();
            };
        }

        function resetButton() {
            const sendBtn = document.getElementById('sendBtn');
            sendBtn.disabled = false;
            sendBtn.classList.remove('opacity-50');
        }

        function clearChat() {
            document.getElementById('response').innerHTML =
                '<span class="text-gray-500">Response will appear here...</span>';
            document.getElementById('status').textContent = '';
            document.getElementById('prompt').value = '';
        }

        // Send on Ctrl+Enter
        document.getElementById('prompt').addEventListener('keydown', (e) => {
            if (e.ctrlKey && e.key === 'Enter') {
                sendMessage();
            }
        });
    </script>
</body>
</html>
