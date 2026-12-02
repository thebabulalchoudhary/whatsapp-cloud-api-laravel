<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppWebhookEvent;
use App\Services\WhatsAppService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function __construct(
        private readonly WhatsAppService $whatsAppService
    ) {}

    /**
     * Handle Meta webhook subscription verification.
     * GET /api/webhook/whatsapp
     */
    public function verify(Request $request): Response
    {
        $mode = $request->query('hub_mode') ?? $request->query('hub.mode');
        $token = $request->query('hub_verify_token') ?? $request->query('hub.verify_token');
        $challenge = $request->query('hub_challenge') ?? $request->query('hub.challenge');

        if ($this->whatsAppService->verifyWebhookToken($mode, $token) && filled($challenge)) {
            return response((string) $challenge, 200)
                ->header('Content-Type', 'text/plain');
        }

        Log::warning('WhatsApp webhook verification failed', [
            'mode' => $mode,
        ]);

        return response('Forbidden', 403);
    }

    /**
     * Receive incoming WhatsApp messages and delivery status updates.
     * POST /api/webhook/whatsapp
     */
    public function handle(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = $request->header('X-Hub-Signature-256');

        if (! $this->whatsAppService->verifyWebhookSignature($signature, $rawBody)) {
            Log::warning('Rejected WhatsApp webhook with invalid X-Hub-Signature-256');

            return response()->json([
                'success' => false,
                'message' => 'Invalid webhook signature.',
            ], 403);
        }

        $payload = $request->json()->all();
        if (empty($payload)) {
            return response()->json([
                'success' => true,
                'message' => 'Empty payload acknowledged.',
            ], 200);
        }

        $eventHash = hash('sha256', $rawBody);

        if (WhatsAppWebhookEvent::where('event_hash', $eventHash)->whereNotNull('processed_at')->exists()) {
            return response()->json([
                'success' => true,
                'message' => 'Duplicate webhook event skipped.',
            ], 200);
        }

        $eventType = $this->detectEventType($payload);

        $webhookEvent = WhatsAppWebhookEvent::firstOrCreate(
            ['event_hash' => $eventHash],
            [
                'event_type' => $eventType,
                'payload' => $payload,
                'processed_at' => null,
            ]
        );

        DB::transaction(function () use ($payload, $webhookEvent): void {
            foreach ($payload['entry'] ?? [] as $entry) {
                foreach ($entry['changes'] ?? [] as $change) {
                    $value = $change['value'] ?? [];
                    $businessPhoneNumberId = $value['metadata']['phone_number_id']
                        ?? $value['metadata']['display_phone_number']
                        ?? config('whatsapp.phone_number_id');

                    foreach ($value['messages'] ?? [] as $incoming) {
                        $this->processIncomingMessage($incoming, (string) $businessPhoneNumberId);
                    }

                    foreach ($value['statuses'] ?? [] as $statusUpdate) {
                        $this->processStatusUpdate($statusUpdate);
                    }
                }
            }

            $webhookEvent->update(['processed_at' => now()]);
        });

        return response()->json([
            'success' => true,
            'message' => 'EVENT_RECEIVED',
        ], 200);
    }

    /**
     * Persist an incoming WhatsApp message idempotently using wa_message_id.
     */
    private function processIncomingMessage(array $incoming, string $toNumber): void
    {
        $waMessageId = $incoming['id'] ?? null;
        if (blank($waMessageId)) {
            return;
        }

        $messageType = $incoming['type'] ?? 'unknown';
        $messageText = $this->extractMessageBody($incoming, $messageType);
        $timestamp = isset($incoming['timestamp'])
            ? Carbon::createFromTimestamp((int) $incoming['timestamp'])
            : now();

        WhatsAppMessage::firstOrCreate(
            ['wa_message_id' => $waMessageId],
            [
                'from_number' => $incoming['from'] ?? null,
                'to_number' => $toNumber,
                'message' => $messageText,
                'message_type' => $messageType,
                'direction' => WhatsAppMessage::DIRECTION_INCOMING,
                'status' => WhatsAppMessage::STATUS_RECEIVED,
                'timestamp' => $timestamp,
                'response_payload' => $incoming,
            ]
        );
    }

    /**
     * Update outgoing message delivery status (sent, delivered, read, failed).
     */
    private function processStatusUpdate(array $statusUpdate): void
    {
        $waMessageId = $statusUpdate['id'] ?? null;
        $newStatus = $statusUpdate['status'] ?? null;

        if (blank($waMessageId) || blank($newStatus)) {
            return;
        }

        $message = WhatsAppMessage::where('wa_message_id', $waMessageId)->first();
        if (! $message) {
            return;
        }

        $shouldUpdate = $newStatus === WhatsAppMessage::STATUS_FAILED
            || WhatsAppMessage::statusRank($newStatus) >= WhatsAppMessage::statusRank($message->status);

        if (! $shouldUpdate) {
            return;
        }

        $payload = $message->response_payload ?? [];
        $payload['status_updates'] = array_merge($payload['status_updates'] ?? [], [
            [
                'status' => $newStatus,
                'timestamp' => $statusUpdate['timestamp'] ?? null,
                'errors' => $statusUpdate['errors'] ?? null,
            ],
        ]);

        $message->update([
            'status' => $newStatus,
            'response_payload' => $payload,
        ]);
    }

    /**
     * Extract human-readable text or summary from incoming message payload.
     */
    private function extractMessageBody(array $incoming, string $type): string
    {
        return match ($type) {
            'text' => (string) ($incoming['text']['body'] ?? ''),
            'button' => (string) ($incoming['button']['text'] ?? '[Button Reply]'),
            'interactive' => (string) (
                $incoming['interactive']['button_reply']['title']
                ?? $incoming['interactive']['list_reply']['title']
                ?? '[Interactive Reply]'
            ),
            'image' => (string) ($incoming['image']['caption'] ?? '[Image]'),
            'document' => (string) ($incoming['document']['caption'] ?? $incoming['document']['filename'] ?? '[Document]'),
            'audio' => '[Audio Message]',
            'video' => (string) ($incoming['video']['caption'] ?? '[Video]'),
            'location' => '[Location]',
            default => "[{$type}]",
        };
    }

    /**
     * Classify webhook event type for audit logging.
     */
    private function detectEventType(array $payload): string
    {
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                if (! empty($value['messages'])) {
                    return 'messages';
                }
                if (! empty($value['statuses'])) {
                    return 'statuses';
                }
                if (! empty($change['field'])) {
                    return (string) $change['field'];
                }
            }
        }

        return 'unknown';
    }
}
