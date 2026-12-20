<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\Controller;
use App\Services\AI\AIChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class QuickChatController extends Controller
{
    public function __invoke(Request $request, AIChatService $chat): JsonResponse
    {
        abort_unless($request->user(), 401);
        abort_unless((bool) config('services.ai.chat_enabled', false), 503, 'AI Companion is temporarily unavailable.');
        $data = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:20'],
            'messages.*.role' => ['required', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'min:1', 'max:16000', function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                $role = $request->input(str_replace('.content', '.role', $attribute));
                if ($role !== 'assistant' && is_string($value) && mb_strlen($value) > 8000) {
                    $fail('User messages must not exceed 8000 characters.');
                }
            }],
            'context' => ['nullable', 'array:title,topic,description'],
            'context.title' => ['nullable', 'string', 'max:500'],
            'context.topic' => ['nullable', 'string', 'max:500'],
            'context.description' => ['nullable', 'string', 'max:500'],
        ]);
        $memory = [];
        foreach (($data['context'] ?? []) as $key => $value) {
            if (is_string($value) && trim($value) !== '') {
                $memory[] = mb_substr($key.': '.$value, 0, 500);
            }
        }
        try {
            $reply = $chat->reply($data['messages'], $memory);
        } catch (RuntimeException $exception) {
            $status = in_array($exception->getCode(), [502, 503, 504], true) ? $exception->getCode() : 502;
            return response()->json(['status' => 'error', 'message' => 'Trợ lý chưa thể trả lời. Vui lòng thử lại.'], $status);
        }
        return response()->json(['status' => 'success', 'data' => ['content' => $reply['content']]]);
    }
}
