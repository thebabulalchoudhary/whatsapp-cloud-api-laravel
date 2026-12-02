<?php

namespace Tests\Feature;

use App\Models\WhatsAppMessage;
use App\Models\WhatsAppWebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('whatsapp.base_url', 'https://graph.facebook.com');
        Config::set('whatsapp.api_version', 'v22.0');
        Config::set('whatsapp.app_id', '123456789012345');
        Config::set('whatsapp.app_secret', 'test_app_secret_do_not_expose');
        Config::set('whatsapp.business_account_id', '987654321098765');
        Config::set('whatsapp.phone_number_id', '112233445566778');
        Config::set('whatsapp.access_token', 'EAAB_secret_token_do_not_expose');
        Config::set('whatsapp.verify_token', 'my_verify_token');
    }

    public function test_config_status_masks_ids_and_never_exposes_secrets(): void
    {
        $response = $this->getJson('/api/whatsapp/config-status');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.business_account_id_masked', '***********8765')
            ->assertJsonPath('data.phone_number_id_masked', '***********6778');

        $content = $response->getContent();
        $this->assertStringNotContainsString('EAAB_secret_token_do_not_expose', $content);
        $this->assertStringNotContainsString('test_app_secret_do_not_expose', $content);
        $this->assertStringNotContainsString('my_verify_token', $content);
    }

    public function test_verify_credentials_against_meta_graph_api(): void
    {
        Http::fake([
            'https://graph.facebook.com/v22.0/112233445566778*' => Http::response([
                'id' => '112233445566778',
                'display_phone_number' => '+1 555-019-9999',
                'verified_name' => 'Test Business',
                'quality_rating' => 'GREEN',
            ], 200),
        ]);

        $response = $this->getJson('/api/whatsapp/config-status?verify=1');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.verification.connected', true)
            ->assertJsonPath('data.verification.verified_name', 'Test Business');
    }

    public function test_send_text_message_succeeds_and_persists_accepted_status(): void
    {
        Http::fake([
            'https://graph.facebook.com/v22.0/112233445566778/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'contacts' => [['input' => '919876543210', 'wa_id' => '919876543210']],
                'messages' => [['id' => 'wamid.test_msg_001']],
            ], 200),
        ]);

        $response = $this->postJson('/api/whatsapp/send-message', [
            'to' => '+91 98765 43210',
            'message' => 'Hello! This is a WhatsApp API integration test.',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.wa_message_id', 'wamid.test_msg_001')
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.to', '919876543210');

        $this->assertDatabaseHas('whatsapp_messages', [
            'wa_message_id' => 'wamid.test_msg_001',
            'to_number' => '919876543210',
            'direction' => 'outgoing',
            'status' => 'accepted',
            'message_type' => 'text',
        ]);
    }

    public function test_send_text_message_validates_phone_number(): void
    {
        $response = $this->postJson('/api/whatsapp/send-message', [
            'to' => '123',
            'message' => 'Invalid recipient test',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['to']);
    }

    public function test_send_text_message_handles_meta_api_error_and_persists_failed(): void
    {
        Http::fake([
            'https://graph.facebook.com/v22.0/112233445566778/messages' => Http::response([
                'error' => [
                    'message' => 'Invalid OAuth access token.',
                    'type' => 'OAuthException',
                    'code' => 190,
                    'fbtrace_id' => 'trace123',
                ],
            ], 401),
        ]);

        $response = $this->postJson('/api/whatsapp/send-message', [
            'to' => '919876543210',
            'message' => 'Hello',
        ]);

        $response->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 190);

        $this->assertDatabaseHas('whatsapp_messages', [
            'to_number' => '919876543210',
            'direction' => 'outgoing',
            'status' => 'failed',
        ]);
    }

    public function test_send_text_message_handles_network_connection_failure(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });

        $response = $this->postJson('/api/whatsapp/send-message', [
            'to' => '919876543210',
            'message' => 'Timeout test',
        ]);

        $response->assertStatus(503)
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('whatsapp_messages', [
            'to_number' => '919876543210',
            'status' => 'failed',
        ]);
    }

    public function test_send_template_message_with_dynamic_parameters(): void
    {
        Http::fake([
            'https://graph.facebook.com/v22.0/112233445566778/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.tpl_001']],
            ], 200),
        ]);

        $response = $this->postJson('/api/whatsapp/send-template', [
            'to' => '919876543210',
            'template_name' => 'order_confirmation',
            'language_code' => 'en_US',
            'parameters' => ['John', 'ORD-9001'],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.wa_message_id', 'wamid.tpl_001')
            ->assertJsonPath('data.message_type', 'template');

        Http::assertSent(function ($request) {
            $body = $request->data();

            return ($body['type'] ?? null) === 'template'
                && ($body['template']['name'] ?? null) === 'order_confirmation'
                && ($body['template']['components'][0]['parameters'][0]['text'] ?? null) === 'John'
                && ($body['template']['components'][0]['parameters'][1]['text'] ?? null) === 'ORD-9001';
        });
    }

    public function test_webhook_verification_succeeds_and_rejects_invalid_token(): void
    {
        $valid = $this->get('/api/webhook/whatsapp?hub_mode=subscribe&hub_verify_token=my_verify_token&hub_challenge=CHALLENGE_999');
        $valid->assertOk();
        $this->assertSame('CHALLENGE_999', $valid->getContent());

        $invalid = $this->get('/api/webhook/whatsapp?hub_mode=subscribe&hub_verify_token=wrong_token&hub_challenge=CHALLENGE_999');
        $invalid->assertStatus(403);
    }

    public function test_webhook_rejects_invalid_signature(): void
    {
        $payload = json_encode(['object' => 'whatsapp_business_account', 'entry' => []]);

        $response = $this->call(
            'POST',
            '/api/webhook/whatsapp',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_HUB_SIGNATURE_256' => 'sha256=invalid_signature',
            ],
            $payload
        );

        $response->assertStatus(403);
    }

    public function test_webhook_saves_incoming_message_and_prevents_duplicates(): void
    {
        $payload = json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => '987654321098765',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'metadata' => ['phone_number_id' => '112233445566778'],
                        'messages' => [[
                            'from' => '919876543210',
                            'id' => 'wamid.incoming_123',
                            'timestamp' => '1733140000',
                            'type' => 'text',
                            'text' => ['body' => 'Hi from WhatsApp user!'],
                        ]],
                    ],
                ]],
            ]],
        ]);

        $signature = 'sha256='.hash_hmac('sha256', $payload, 'test_app_secret_do_not_expose');

        $first = $this->call('POST', '/api/webhook/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $payload);

        $first->assertOk();

        // Replay identical webhook
        $second = $this->call('POST', '/api/webhook/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $payload);

        $second->assertOk();

        $this->assertSame(1, WhatsAppMessage::where('wa_message_id', 'wamid.incoming_123')->count());
        $this->assertSame(1, WhatsAppWebhookEvent::count());
        $this->assertDatabaseHas('whatsapp_messages', [
            'wa_message_id' => 'wamid.incoming_123',
            'from_number' => '919876543210',
            'direction' => 'incoming',
            'status' => 'received',
            'message' => 'Hi from WhatsApp user!',
        ]);
    }

    public function test_webhook_updates_outgoing_message_status_without_regression(): void
    {
        $message = WhatsAppMessage::create([
            'wa_message_id' => 'wamid.out_555',
            'from_number' => '112233445566778',
            'to_number' => '919876543210',
            'message' => 'Status progression test',
            'message_type' => 'text',
            'direction' => 'outgoing',
            'status' => 'accepted',
            'timestamp' => now(),
        ]);

        $sendStatusWebhook = function (string $status) {
            $payload = json_encode([
                'object' => 'whatsapp_business_account',
                'entry' => [[
                    'changes' => [[
                        'field' => 'messages',
                        'value' => [
                            'statuses' => [[
                                'id' => 'wamid.out_555',
                                'status' => $status,
                                'timestamp' => (string) time(),
                            ]],
                        ],
                    ]],
                ]],
            ]);
            $signature = 'sha256='.hash_hmac('sha256', $payload, 'test_app_secret_do_not_expose');

            return $this->call('POST', '/api/webhook/whatsapp', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_HUB_SIGNATURE_256' => $signature,
            ], $payload);
        };

        $sendStatusWebhook('read')->assertOk();
        $this->assertSame('read', $message->fresh()->status);

        // Older status arriving late should not overwrite 'read'
        $sendStatusWebhook('sent')->assertOk();
        $this->assertSame('read', $message->fresh()->status);
    }

    public function test_message_history_and_single_message_endpoints(): void
    {
        $msg = WhatsAppMessage::create([
            'wa_message_id' => 'wamid.hist_1',
            'from_number' => '112233445566778',
            'to_number' => '919876543210',
            'message' => 'History test',
            'message_type' => 'text',
            'direction' => 'outgoing',
            'status' => 'delivered',
            'timestamp' => now(),
        ]);

        $this->getJson('/api/whatsapp/messages')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 1);

        $this->getJson("/api/whatsapp/messages/{$msg->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.wa_message_id', 'wamid.hist_1');

        $this->getJson('/api/whatsapp/messages/999999')
            ->assertStatus(404);
    }

    public function test_admin_dashboard_renders_without_exposing_secrets(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('WhatsApp Business Cloud API')
            ->assertSee('***********8765')
            ->assertSee('***********6778')
            ->assertDontSee('EAAB_secret_token_do_not_expose')
            ->assertDontSee('test_app_secret_do_not_expose');
    }
}
