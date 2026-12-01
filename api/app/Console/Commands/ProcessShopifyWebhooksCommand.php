<?php

namespace App\Console\Commands;

use App\Services\Shopify\ComplianceHandler;
use Aws\Sqs\SqsClient;
use Illuminate\Console\Command;
use Throwable;

/**
 * Drains the webhooks SQS queue (fed by inbound-webhook-api via SNS) and acts on
 * privacy and uninstall topics. Order topics are acknowledged and dropped: the
 * scheduled sync already pulls orders, so they need no handling here.
 *
 * Message body (raw SNS delivery) = {"source","received_at","headers":{topic,shop_domain,webhook_id},"body":{...}}.
 */
class ProcessShopifyWebhooksCommand extends Command
{
    protected $signature = 'shopify:process-webhooks {--seconds=50 : Stop polling after this many seconds}';

    protected $description = 'Process queued Shopify webhooks (privacy/GDPR and app/uninstalled)';

    public function handle(ComplianceHandler $handler): int
    {
        $queueUrl = config('shopify.webhook_queue_url');
        if (empty($queueUrl)) {
            $this->warn('SHOPIFY_WEBHOOK_QUEUE_URL is not set; nothing to do.');
            return self::SUCCESS;
        }

        $sqs = new SqsClient(['version' => 'latest', 'region' => config('queue.connections.sqs.region', 'us-east-1')]);
        $deadline = time() + (int) $this->option('seconds');
        $processed = 0;

        while (time() < $deadline) {
            $messages = $sqs->receiveMessage([
                'QueueUrl' => $queueUrl,
                'MaxNumberOfMessages' => 10,
                'WaitTimeSeconds' => min(10, max(1, $deadline - time())),
            ])->get('Messages') ?? [];

            if (! $messages) {
                break;
            }

            foreach ($messages as $message) {
                try {
                    $this->processMessage($handler, (string) $message['Body']);
                    $sqs->deleteMessage(['QueueUrl' => $queueUrl, 'ReceiptHandle' => $message['ReceiptHandle']]);
                    $processed++;
                } catch (Throwable $e) {
                    // Leave it on the queue: it is retried, then moved to the DLQ after 5 attempts.
                    report($e);
                }
            }
        }

        $this->info("Processed {$processed} webhook message(s).");

        return self::SUCCESS;
    }

    public function processMessage(ComplianceHandler $handler, string $body): void
    {
        $message = json_decode($body, true);
        if (! is_array($message) || ($message['source'] ?? null) !== 'shopify') {
            return;
        }

        $topic = (string) ($message['headers']['topic'] ?? '');
        if (! $handler->handles($topic)) {
            return;
        }

        $handler->handle(
            $topic,
            (string) ($message['headers']['shop_domain'] ?? ''),
            is_array($message['body'] ?? null) ? $message['body'] : [],
            $message['headers']['webhook_id'] ?? null,
        );
    }
}
