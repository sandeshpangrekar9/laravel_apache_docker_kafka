<?php

namespace App\Console\Commands;

use App\Services\KafkaConsumerService;
use Illuminate\Console\Command;

class KafkaConsumerCommand extends Command
{
    protected $signature = 'kafka:consume
                            {--topic= : Kafka topic to consume}
                            {--group-id= : Kafka consumer group id}
                            {--max-messages=0 : Stop after this many messages (0 = unlimited)}';

    protected $description = 'Consume messages from a Kafka topic';

    public function handle(KafkaConsumerService $consumer): int
    {
        $topic = $this->option('topic') ?: null;
        $groupId = $this->option('group-id') ?: null;
        $maxMessages = (int) $this->option('max-messages');

        $this->info('Starting Kafka consumer'.($topic ? " on topic [{$topic}]" : '').'...');

        try {
            $consumer->consume(
                topic: $topic,
                groupId: $groupId,
                maxMessages: $maxMessages,
                onMessage: function (\Junges\Kafka\Contracts\ConsumerMessage $message, array $data): void {
                    $this->newLine();
                    $this->info('Kafka message received at consumer:');
                    $this->line((string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
                },
            );
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Kafka consumer stopped gracefully.');

        return self::SUCCESS;
    }
}
