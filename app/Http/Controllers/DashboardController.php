<?php

namespace App\Http\Controllers;

use App\Exceptions\WhatsAppApiException;
use App\Http\Requests\SendTemplateMessageRequest;
use App\Http\Requests\SendTextMessageRequest;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppWebhookEvent;
use App\Services\WhatsAppService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly WhatsAppService $whatsAppService
    ) {}

    /**
     * Render the WhatsApp Cloud API Admin Dashboard.
     */
    public function index(): View
    {
        $configStatus = $this->whatsAppService->getConfigurationStatus();

        $stats = [
            'total_sent' => WhatsAppMessage::outgoing()->count(),
            'total_incoming' => WhatsAppMessage::incoming()->count(),
            'delivered' => WhatsAppMessage::outgoing()
                ->whereIn('status', [WhatsAppMessage::STATUS_DELIVERED, WhatsAppMessage::STATUS_READ])
                ->count(),
            'failed' => WhatsAppMessage::outgoing()
                ->where('status', WhatsAppMessage::STATUS_FAILED)
                ->count(),
        ];

        $messages = WhatsAppMessage::query()
            ->latest('id')
            ->paginate(10);

        $recentWebhookCount = WhatsAppWebhookEvent::count();

        return view('dashboard', [
            'configStatus' => $configStatus,
            'stats' => $stats,
            'messages' => $messages,
            'recentWebhookCount' => $recentWebhookCount,
        ]);
    }

    /**
     * Handle test text message submission from the dashboard form.
     */
    public function sendTestMessage(SendTextMessageRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $record = $this->whatsAppService->sendTextMessage(
                to: $validated['to'],
                message: $validated['message'],
                previewUrl: (bool) ($validated['preview_url'] ?? false),
            );

            return redirect()
                ->route('dashboard')
                ->with('success', "Message accepted by Meta Cloud API! WA Message ID: {$record->wa_message_id}");
        } catch (WhatsAppApiException $e) {
            return redirect()
                ->route('dashboard')
                ->withInput()
                ->with('error', 'Failed to send message: '.$e->getMessage());
        }
    }

    /**
     * Handle test template message submission from the dashboard form.
     */
    public function sendTestTemplate(SendTemplateMessageRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $parameters = array_values(array_filter(
                $validated['parameters'] ?? [],
                fn ($value) => $value !== null && $value !== ''
            ));

            $record = $this->whatsAppService->sendTemplateMessage(
                to: $validated['to'],
                templateName: $validated['template_name'],
                languageCode: $validated['language_code'],
                parameters: $parameters,
            );

            return redirect()
                ->route('dashboard')
                ->with('success', "Template message accepted by Meta Cloud API! WA Message ID: {$record->wa_message_id}");
        } catch (WhatsAppApiException $e) {
            return redirect()
                ->route('dashboard')
                ->withInput()
                ->with('error', 'Failed to send template message: '.$e->getMessage());
        }
    }

    /**
     * Trigger a live Meta Graph API credential verification check.
     */
    public function verifyConnection(): RedirectResponse
    {
        try {
            $result = $this->whatsAppService->verifyCredentials();
            $phone = $result['display_phone_number'] ?? 'Configured Number';
            $name = $result['verified_name'] ?? 'WABA';

            return redirect()
                ->route('dashboard')
                ->with('success', "Meta API connection verified! Verified Name: {$name} ({$phone})");
        } catch (WhatsAppApiException $e) {
            return redirect()
                ->route('dashboard')
                ->with('error', 'Connection verification failed: '.$e->getMessage());
        }
    }
}
