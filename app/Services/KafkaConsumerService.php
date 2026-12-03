<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Junges\Kafka\Contracts\ConsumerMessage;
use Junges\Kafka\Facades\Kafka;

class KafkaConsumerService
{
    public function consume(?string $topic = null, ?string $groupId = null, int $maxMessages = 0, ?callable $onMessage = null): void {
        $topic ??= (string) env('KAFKA_TOPIC', 'laravel-events');
        $groupId ??= (string) env('KAFKA_CONSUMER_GROUP_ID', 'laravel-consumer');

        $consumer = Kafka::consumer([$topic], $groupId)
            ->withHandler(function (ConsumerMessage $message) use ($onMessage): void {
                $data = [
                    'topic' => $message->getTopicName(),
                    'partition' => $message->getPartition(),
                    'offset' => $message->getOffset(),
                    'timestamp' => $message->getTimestamp(),
                    'key' => $message->getKey(),
                    'headers' => $message->getHeaders(),
                    'body' => $message->getBody(),
                ];

                Log::info('Kafka message consumed', $data);

                if ($onMessage !== null) {
                    $onMessage($message, $data);
                }
            })
            ->withOptions([
                'auto.offset.reset' => env('KAFKA_OFFSET_RESET', 'earliest'),
            ]);

        if ((bool) env('KAFKA_AUTO_COMMIT', true)) {
            $consumer->withAutoCommit();
        } else {
            $consumer->withManualCommit();
        }

        if ($maxMessages > 0) {
            $consumer->withMaxMessages($maxMessages);
        }

        $consumer->build()->consume();
    }
}
