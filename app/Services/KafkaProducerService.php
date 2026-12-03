<?php

namespace App\Services;

use Junges\Kafka\Facades\Kafka;

class KafkaProducerService
{
    public function publish(mixed $body, ?string $topic = null, array $headers = [], ?string $key = null): bool {
        $topic ??= (string) env('KAFKA_TOPIC', 'laravel-events');

        /*
        Default to Kafka::publish() inside web requests or anywhere correctness matters. It's simpler and safer.
        Switch to Kafka::asyncPublish() for bulk or high-volume paths, and make sure the buffer gets flushed. 
        In a short-lived request that happens automatically at shutdown,
        but in a long-running worker (Horizon, queue workers, daemons like artisan watch commands) a crash or kill can lose buffered messages.
        */
        //$producerBuilder = ((bool) env('KAFKA_PRODUCER_ASYNC', true)) ? Kafka::asyncPublish() : Kafka::publish();
        $producerBuilder = Kafka::publish();

        $producer = $producerBuilder
            ->onTopic($topic)
            ->withHeaders($headers)
            ->withBody($body)
            ->withConfigOptions([
                'linger.ms' => 0,
                'acks' => '1',
                'socket.timeout.ms' => 1000,
                'message.timeout.ms' => 5000,
            ])
            ->withFlushRetries(3)
            ->withFlushTimeout(3000);

        if ($key !== null) {
            $producer->withKafkaKey($key);
        }

        return $producer->send();
    }
}
