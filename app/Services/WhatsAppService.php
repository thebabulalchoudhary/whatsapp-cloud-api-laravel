<?php

namespace App\Services;

use App\Exceptions\WhatsAppApiException;
use App\Models\WhatsAppMessage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService
{
    private string $baseUrl;

    private string $apiVersion;

    private ?string $appId;

    private ?string $appSecret;

    private ?string $businessAccountId;

    private ?string $phoneNumberId;

    private ?string $accessToken;

    private ?string $verifyToken;

    private int $timeout;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('whatsapp.base_url', 'https://graph.facebook.com'), '/');
        $this->apiVersion = (string) config('whatsapp.api_version', 'v22.0');
        $this->appId = config('whatsapp.app_id');
        $this->appSecret = config('whatsapp.app_secret');
        $this->businessAccountId = config('whatsapp.business_account_id');
        $this->phoneNumberId = config('whatsapp.phone_number_id');
        $this->accessToken = config('whatsapp.access_token');
        $this->verifyToken = config('whatsapp.verify_token');
        $this->timeout = (int) config('whatsapp.timeout', 15);
    }

    /**
     * Check whether the minimum required credentials for sending messages are configured.
     */
    public function isConfigured(): bool
    {
        return filled($this->accessToken) && filled($this->phoneNumberId);
    }

    /**
     * Return non-sensitive configuration status for API & dashboard display.
     */
    public function getConfigurationStatus(): array
    {
        return [
            'configured' => $this->isConfigured(),
            'api_version' => $this->apiVersion,
            'app_id_configured' => filled($this->appId),
            'app_secret_configured' => filled($this->appSecret),
            'verify_token_configured' => filled($this->verifyToken),
            'access_token_configured' => filled($this->accessToken),
            'business_account_id_masked' => self::maskIdentifier($this->businessAccountId),
            'phone_number_id_masked' => self::maskIdentifier($this->phoneNumberId),
        ];
    }

    /**
     * Mask sensitive identifiers while keeping the last 4 characters recognizable.
     */
    public static function maskIdentifier(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        $length = strlen($value);
        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        return str_repeat('*', $length - 4).substr($value, -4);
    }

    /**
     * Normalize a phone number to digits only (country code + subscriber number).
     */
    public static function normalizePhoneNumber(string $phone): string
    {
        return preg_replace('/\D+/', '', $phone) ?? '';
    }

    /**
     * Verify Meta Graph API credentials by querying the configured Phone Number ID.
     *
     * @throws WhatsAppApiException
     */
    public function verifyCredentials(): array
    {
        $this->ensureConfigured();

        $url = "{$this->baseUrl}/{$this->apiVersion}/{$this->phoneNumberId}";

        try {
            $response = $this->httpClient()->get($url, [
                'fields' => 'id,display_phone_number,verified_name,quality_rating',
            ]);
        } catch (ConnectionException $e) {
            Log::error('WhatsApp credential verification connection failed', [
                'error' => $e->getMessage(),
            ]);

            throw new WhatsAppApiException(
                'Unable to reach Meta Graph API. Please check your network connection.',
                503,
                ['type' => 'connection_error'],
                $e
            );
        }

        if ($response->failed()) {
            throw $this->buildApiException($response, 'Meta API credential verification failed.');
        }

        $data = $response->json() ?? [];

        return [
            'connected' => true,
            'api_version' => $this->apiVersion,
            'phone_number_id_masked' => self::maskIdentifier((string) ($data['id'] ?? $this->phoneNumberId)),
            'display_phone_number' => $data['display_phone_number'] ?? null,
            'verified_name' => $data['verified_name'] ?? null,
            'quality_rating' => $data['quality_rating'] ?? null,
        ];
    }

    /**
     * Send a plain text WhatsApp message via Meta Cloud API.
     *
     * @throws WhatsAppApiException
     */
    public function sendTextMessage(string $to, string $message, bool $previewUrl = false): WhatsAppMessage
    {
        $recipient = self::normalizePhoneNumber($to);

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $recipient,
            'type' => 'text',
            'text' => [
                'preview_url' => $previewUrl,
                'body' => $message,
            ],
        ];

        return $this->dispatchMessage(
            recipient: $recipient,
            messageType: 'text',
            messageBody: $message,
            payload: $payload
        );
    }

    /**
     * Send an approved WhatsApp template message via Meta Cloud API.
     *
     * @param  array<int, string|array>  $parameters  Simple body parameters or full Meta components.
     *
     * @throws WhatsAppApiException
     */
    public function sendTemplateMessage(
        string $to,
        string $templateName,
        string $languageCode = 'en_US',
        array $parameters = [],
        array $components = []
    ): WhatsAppMessage {
        $recipient = self::normalizePhoneNumber($to);

        $templatePayload = [
            'name' => $templateName,
            'language' => [
                'code' => $languageCode,
            ],
        ];

        if (! empty($components)) {
            $templatePayload['components'] = $components;
        } elseif (! empty($parameters)) {
            $templatePayload['components'] = [
                [
                    'type' => 'body',
                    'parameters' => array_map(
                        fn ($value) => is_array($value)
                            ? $value
                            : ['type' => 'text', 'text' => (string) $value],
                        array_values($parameters)
                    ),
                ],
            ];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $recipient,
            'type' => 'template',
            'template' => $templatePayload,
        ];

        $summary = "Template: {$templateName} ({$languageCode})";
        if (! empty($parameters)) {
            $flatParams = array_map(
                fn ($p) => is_array($p) ? json_encode($p) : (string) $p,
                $parameters
            );
            $summary .= ' | Params: '.implode(', ', $flatParams);
        }

        return $this->dispatchMessage(
            recipient: $recipient,
            messageType: 'template',
            messageBody: $summary,
            payload: $payload
        );
    }

    /**
     * Verify Meta webhook X-Hub-Signature-256 header against raw request body.
     */
    public function verifyWebhookSignature(?string $signatureHeader, string $rawBody): bool
    {
        if (blank($this->appSecret) || blank($signatureHeader)) {
            return false;
        }

        if (! str_starts_with($signatureHeader, 'sha256=')) {
            return false;
        }

        $providedHash = substr($signatureHeader, 7);
        $expectedHash = hash_hmac('sha256', $rawBody, $this->appSecret);

        return hash_equals($expectedHash, $providedHash);
    }

    /**
     * Verify Meta webhook subscription token.
     */
    public function verifyWebhookToken(?string $mode, ?string $token): bool
    {
        return $mode === 'subscribe'
            && filled($this->verifyToken)
            && filled($token)
            && hash_equals($this->verifyToken, $token);
    }

    /**
     * Dispatch a message payload to Meta Cloud API and persist the record.
     *
     * @throws WhatsAppApiException
     */
    private function dispatchMessage(
        string $recipient,
        string $messageType,
        string $messageBody,
        array $payload
    ): WhatsAppMessage {
        $this->ensureConfigured();

        $url = "{$this->baseUrl}/{$this->apiVersion}/{$this->phoneNumberId}/messages";

        try {
            $response = $this->httpClient()->post($url, $payload);
        } catch (ConnectionException $e) {
            Log::error('WhatsApp Cloud API connection error', [
                'to' => self::maskIdentifier($recipient),
                'type' => $messageType,
                'error' => $e->getMessage(),
            ]);

            WhatsAppMessage::create([
                'from_number' => $this->phoneNumberId,
                'to_number' => $recipient,
                'message' => $messageBody,
                'message_type' => $messageType,
                'direction' => WhatsAppMessage::DIRECTION_OUTGOING,
                'status' => WhatsAppMessage::STATUS_FAILED,
                'timestamp' => now(),
                'response_payload' => [
                    'error' => [
                        'type' => 'connection_error',
                        'message' => 'Network failure communicating with Meta Cloud API.',
                    ],
                ],
            ]);

            throw new WhatsAppApiException(
                'Network error while communicating with Meta WhatsApp Cloud API.',
                503,
                ['type' => 'connection_error'],
                $e
            );
        }

        $responseData = $response->json() ?? [];

        if ($response->failed()) {
            $errorPayload = $responseData['error'] ?? ['message' => 'Unknown Meta API error'];

            WhatsAppMessage::create([
                'from_number' => $this->phoneNumberId,
                'to_number' => $recipient,
                'message' => $messageBody,
                'message_type' => $messageType,
                'direction' => WhatsAppMessage::DIRECTION_OUTGOING,
                'status' => WhatsAppMessage::STATUS_FAILED,
                'timestamp' => now(),
                'response_payload' => ['error' => $errorPayload],
            ]);

            throw $this->buildApiException($response, 'Failed to send WhatsApp message.');
        }

        $waMessageId = $responseData['messages'][0]['id'] ?? null;

        return WhatsAppMessage::create([
            'wa_message_id' => $waMessageId,
            'from_number' => $this->phoneNumberId,
            'to_number' => $recipient,
            'message' => $messageBody,
            'message_type' => $messageType,
            'direction' => WhatsAppMessage::DIRECTION_OUTGOING,
            'status' => WhatsAppMessage::STATUS_ACCEPTED,
            'timestamp' => now(),
            'response_payload' => $responseData,
        ]);
    }

    /**
     * Build a preconfigured Laravel HTTP client with bearer token and timeouts.
     */
    private function httpClient(): PendingRequest
    {
        return Http::withToken((string) $this->accessToken)
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeout);
    }

    /**
     * Ensure required API credentials exist before making an outbound API call.
     *
     * @throws WhatsAppApiException
     */
    private function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new WhatsAppApiException(
                'WhatsApp Cloud API is not configured. Set WHATSAPP_ACCESS_TOKEN and WHATSAPP_PHONE_NUMBER_ID in .env.',
                500,
                ['type' => 'configuration_error']
            );
        }
    }

    /**
     * Translate Meta Graph API error responses into safe, structured exceptions.
     */
    private function buildApiException(Response $response, string $fallbackMessage): WhatsAppApiException
    {
        $error = $response->json('error') ?? [];
        $code = $error['code'] ?? null;
        $message = $error['message'] ?? $fallbackMessage;

        Log::warning('Meta WhatsApp Cloud API returned an error', [
            'http_status' => $response->status(),
            'meta_code' => $code,
            'meta_subcode' => $error['error_subcode'] ?? null,
            'message' => $message,
        ]);

        $httpStatus = $response->status() >= 400 && $response->status() < 500
            ? $response->status()
            : 502;

        return new WhatsAppApiException(
            $message,
            $httpStatus,
            [
                'code' => $code,
                'error_subcode' => $error['error_subcode'] ?? null,
                'type' => $error['type'] ?? 'GraphMethodException',
                'fbtrace_id' => $error['fbtrace_id'] ?? null,
            ]
        );
    }
}
