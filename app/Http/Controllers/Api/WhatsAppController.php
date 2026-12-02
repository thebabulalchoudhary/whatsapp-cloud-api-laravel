<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\WhatsAppApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\SendTemplateMessageRequest;
use App\Http\Requests\SendTextMessageRequest;
use App\Models\WhatsAppMessage;
use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WhatsAppController extends Controller
{
    public function __construct(
        private readonly WhatsAppService $whatsAppService
    ) {}

    /**
     * Check API configuration status and optionally verify credentials with Meta.
     * GET /api/whatsapp/config-status
     */
    public function configStatus(Request $request): JsonResponse
    {
        $status = $this->whatsAppService->getConfigurationStatus();

        if ($request->boolean('verify')) {
            try {
                $verification = $this->whatsAppService->verifyCredentials();

                return response()->json([
                    'success' => true,
                    'message' => 'Meta WhatsApp Cloud API credentials verified.',
                    'data' => array_merge($status, ['verification' => $verification]),
                ]);
            } catch (WhatsAppApiException $e) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'data' => $status,
                    'error' => $e->errorDetails,
                ], $e->statusCode);
            }
        }

        return response()->json([
            'success' => true,
            'data' => $status,
        ]);
    }

    /**
     * Send a plain text WhatsApp message.
     * POST /api/whatsapp/send-message
     */
    public function sendMessage(SendTextMessageRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $record = $this->whatsAppService->sendTextMessage(
                to: $validated['to'],
                message: $validated['message'],
                previewUrl: (bool) ($validated['preview_url'] ?? false),
            );

            return response()->json([
                'success' => true,
                'message' => 'Message accepted by Meta WhatsApp Cloud API.',
                'data' => [
                    'id' => $record->id,
                    'wa_message_id' => $record->wa_message_id,
                    'to' => $record->to_number,
                    'status' => $record->status,
                    'message_type' => $record->message_type,
                    'timestamp' => $record->timestamp?->toIso8601String(),
                ],
            ], 200);
        } catch (WhatsAppApiException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'error' => $e->errorDetails,
            ], $e->statusCode);
        }
    }

    /**
     * Send an approved WhatsApp template message.
     * POST /api/whatsapp/send-template
     */
    public function sendTemplate(SendTemplateMessageRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $record = $this->whatsAppService->sendTemplateMessage(
                to: $validated['to'],
                templateName: $validated['template_name'],
                languageCode: $validated['language_code'],
                parameters: $validated['parameters'] ?? [],
                components: $validated['components'] ?? [],
            );

            return response()->json([
                'success' => true,
                'message' => 'Template message accepted by Meta WhatsApp Cloud API.',
                'data' => [
                    'id' => $record->id,
                    'wa_message_id' => $record->wa_message_id,
                    'to' => $record->to_number,
                    'template_name' => $validated['template_name'],
                    'language_code' => $validated['language_code'],
                    'status' => $record->status,
                    'message_type' => $record->message_type,
                    'timestamp' => $record->timestamp?->toIso8601String(),
                ],
            ], 200);
        } catch (WhatsAppApiException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'error' => $e->errorDetails,
            ], $e->statusCode);
        }
    }

    /**
     * Paginated list of incoming and outgoing WhatsApp messages.
     * GET /api/whatsapp/messages
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);

        $query = WhatsAppMessage::query()->latest('id');

        if ($direction = $request->query('direction')) {
            $query->where('direction', $direction);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('from_number', 'like', "%{$search}%")
                    ->orWhere('to_number', 'like', "%{$search}%")
                    ->orWhere('wa_message_id', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%");
            });
        }

        $messages = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $messages->items(),
            'meta' => [
                'current_page' => $messages->currentPage(),
                'last_page' => $messages->lastPage(),
                'per_page' => $messages->perPage(),
                'total' => $messages->total(),
            ],
        ]);
    }

    /**
     * Fetch a single message by local ID.
     * GET /api/whatsapp/messages/{id}
     */
    public function show(int $id): JsonResponse
    {
        $message = WhatsAppMessage::find($id);

        if (! $message) {
            return response()->json([
                'success' => false,
                'message' => 'Message not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $message,
        ]);
    }
}
