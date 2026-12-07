<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChatbotMessageRequest;
use App\Services\WireShoesChatbot;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class ChatbotController extends Controller
{
    public function reply(ChatbotMessageRequest $request, WireShoesChatbot $chatbot): JsonResponse
    {
        try {
            $reply = $chatbot->reply(
                $request->validated('message'),
                $request->validated('history', []),
                $request->user(),
            );
        } catch (RuntimeException $error) {
            return response()->json([
                'message' => $error->getMessage(),
            ], 503);
        }

        return response()->json([
            'reply' => $reply,
        ]);
    }
}
