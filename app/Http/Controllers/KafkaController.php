<?php

namespace App\Http\Controllers;

use App\Services\KafkaProducerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class KafkaController extends Controller
{
    public function send(Request $request, KafkaProducerService $producer): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required'],
            'topic' => ['nullable', 'string'],
            'key' => ['nullable', 'string'],
            'headers' => ['nullable', 'array'],
        ]);

        try {
            $sent = $producer->publish(
                body: $validated['body'],
                topic: $validated['topic'] ?? null,
                headers: $validated['headers'] ?? [],
                key: $validated['key'] ?? null,
            );
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Unable to publish message to Kafka.',
            ], 500);
        }

        if (! $sent) {
            return response()->json([
                'success' => false,
                'message' => 'Kafka did not accept the message.',
            ], 502);
        }

        return response()->json([
            'success' => true,
            'message' => 'Kafka message published successfully.',
            'topic' => $validated['topic'] ?? env('KAFKA_TOPIC', 'laravel-events'),
        ], 200);
    }
}
