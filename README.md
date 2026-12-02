# WhatsApp Business Cloud API Integration (Laravel 12)

A production-style **Laravel 12** demonstration project integrating **Meta's official WhatsApp Business Platform – Cloud API** for sending text and template messages, receiving incoming messages and delivery status webhooks (`sent`, `delivered`, `read`, `failed`), persisting message history in **MySQL**, and monitoring activity from a **Bootstrap 5** admin dashboard.

---

## Features

- **Official Meta Graph API Integration** via Laravel `Http` client (`WhatsAppService`), with zero unofficial libraries or WhatsApp Web automation.
- **Send Text Messages** (`POST /api/whatsapp/send-message`) with E.164-digit validation, error handling, and `wa_message_id` persistence.
- **Send Template Messages** (`POST /api/whatsapp/send-template`) supporting approved templates, locale codes, and dynamic parameters.
- **Webhook Verification & Ingestion** (`GET` & `POST /api/webhook/whatsapp`) with `X-Hub-Signature-256` HMAC-SHA256 verification, idempotent duplicate protection, incoming message parsing, and status progression tracking.
- **Message History API** (`GET /api/whatsapp/messages` and `GET /api/whatsapp/messages/{id}`) with pagination, filtering, and search.
- **Admin Dashboard** (`GET /`) built with Laravel Blade & Bootstrap 5 showing connection status, masked IDs, KPI counters, test message forms, and recent message history.
- **Postman Collection** ready for import in [`postman/WhatsApp_Cloud_API.postman_collection.json`](postman/WhatsApp_Cloud_API.postman_collection.json).

---

## Technology Stack

- **Backend:** PHP 8.2+, Laravel 12
- **API:** Meta WhatsApp Business Platform – Cloud API (`v22.0`)
- **HTTP Client:** Laravel HTTP Client (Guzzle)
- **Database:** MySQL (with SQLite in-memory for automated PHPUnit tests)
- **Frontend:** Laravel Blade + Bootstrap 5.3
- **API Testing:** Postman
- **Webhook Tunneling:** ngrok
- **Version Control:** Git

---

## Prerequisites

- PHP `>= 8.2` with `curl`, `mbstring`, `openssl`, `pdo_mysql`, and `pdo_sqlite` extensions
- Composer `>= 2.x`
- MySQL `>= 8.0` (or MariaDB via XAMPP)
- Git
- [ngrok](https://ngrok.com/) (for local webhook testing)
- [Postman](https://www.postman.com/) (for API testing)
- A Meta Developer account with a WhatsApp-enabled app

---

## Laravel Installation & Database Setup

1. **Clone the repository and install dependencies:**
   ```bash
   git clone <your-repo-url> whatsapp-cloud-api
   cd whatsapp-cloud-api
   composer install
   ```

2. **Configure environment variables:**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. **Create the MySQL database:**
   ```sql
   CREATE DATABASE whatsapp_cloud_api CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

4. **Update `.env` with your MySQL and Meta credentials:**
   ```dotenv
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=whatsapp_cloud_api
   DB_USERNAME=root
   DB_PASSWORD=

   META_APP_ID=your_meta_app_id
   META_APP_SECRET=your_meta_app_secret
   WHATSAPP_BUSINESS_ACCOUNT_ID=your_waba_id
   WHATSAPP_PHONE_NUMBER_ID=your_phone_number_id
   WHATSAPP_ACCESS_TOKEN=your_access_token
   WHATSAPP_API_VERSION=v22.0
   WHATSAPP_VERIFY_TOKEN=your_custom_verify_token
   ```

5. **Run database migrations:**
   ```bash
   php artisan migrate
   ```

6. **Start the local development server:**
   ```bash
   php artisan serve
   ```
   Open the dashboard at `http://127.0.0.1:8000`.

---

## Meta Developer & WhatsApp Business Account Setup

1. Go to [Meta for Developers](https://developers.facebook.com/) and log in.
2. Click **My Apps** → **Create App** → choose **Other** → **Business** app type.
3. From the App Dashboard, add the **WhatsApp** product.
4. Navigate to **WhatsApp → API Setup**:
   - Copy the **Phone number ID** → `WHATSAPP_PHONE_NUMBER_ID`.
   - Copy the **WhatsApp Business Account ID (WABA ID)** → `WHATSAPP_BUSINESS_ACCOUNT_ID`.
   - Generate or copy the **Temporary Access Token** (or create a permanent System User token in Meta Business Settings) → `WHATSAPP_ACCESS_TOKEN`.
   - Add your personal WhatsApp number under **To → Manage phone number list** and verify it via OTP (required for Meta's sandbox test number).
5. Navigate to **App Settings → Basic**:
   - Copy **App ID** → `META_APP_ID`.
   - Copy **App Secret** → `META_APP_SECRET` (used to verify `X-Hub-Signature-256`).
6. Choose any random secret string for `WHATSAPP_VERIFY_TOKEN` (e.g., `my_secure_verify_token_2026`).

---

## ngrok & Webhook Verification Instructions

Meta requires a publicly accessible HTTPS URL to deliver webhooks.

1. Start Laravel locally:
   ```bash
   php artisan serve --port=8000
   ```
2. Start ngrok in a second terminal:
   ```bash
   ngrok http 8000
   ```
3. Copy the HTTPS forwarding URL from ngrok (e.g., `https://abc123.ngrok-free.app`).
4. In **Meta for Developers → WhatsApp → Configuration → Webhook**, click **Edit**:
   - **Callback URL:** `https://abc123.ngrok-free.app/api/webhook/whatsapp`
   - **Verify token:** Must match `WHATSAPP_VERIFY_TOKEN` in your `.env`
5. Click **Verify and Save**. Meta will send a `GET` request with `hub.mode=subscribe`, `hub.verify_token`, and `hub.challenge`, and Laravel will return the challenge.
6. Under **Webhook fields**, subscribe to **`messages`**.

---

## Postman Testing Instructions

1. Open **Postman** → click **Import** → select `postman/WhatsApp_Cloud_API.postman_collection.json`.
2. Open the collection **Variables** tab and set:
   - `base_url`: `http://127.0.0.1:8000`
   - `recipient_number`: your verified test recipient number with country code (e.g., `919876543210`)
   - `verify_token`: your `WHATSAPP_VERIFY_TOKEN`
3. Execute requests in order:
   1. **Test API Configuration** (`GET /api/whatsapp/config-status?verify=1`)
   2. **Send Text Message** (`POST /api/whatsapp/send-message`)
   3. **Send Template Message** (`POST /api/whatsapp/send-template`)
   4. **Fetch Message History** (`GET /api/whatsapp/messages`)
   5. **Fetch Individual Message** (`GET /api/whatsapp/messages/{{message_id}}`)

---

## API Reference & Sample Responses

### Understanding Delivery States

This integration strictly distinguishes between each lifecycle state—**never assume delivery from API acceptance alone**:

| Status | Meaning | Source |
| :--- | :--- | :--- |
| `accepted` | Meta Graph API accepted the request and returned a `wamid` | Synchronous `POST /messages` response |
| `sent` | Meta dispatched the message to WhatsApp servers | Webhook `statuses` event |
| `delivered` | Message delivered to recipient's device | Webhook `statuses` event |
| `read` | Recipient opened/read the message | Webhook `statuses` event |
| `failed` | API rejected the request or delivery failed | API error or webhook `statuses` event |
| `received` | Incoming message from a WhatsApp user | Webhook `messages` event |

### Sample Success Response (`POST /api/whatsapp/send-message`)

```json
{
  "success": true,
  "message": "Message accepted by Meta WhatsApp Cloud API.",
  "data": {
    "id": 1,
    "wa_message_id": "wamid.HBgMOTE5ODc2NTQzMjEwFQIAERgSM0E5RjE2...",
    "to": "919876543210",
    "status": "accepted",
    "message_type": "text",
    "timestamp": "2026-12-02T12:20:00+00:00"
  }
}
```

### Sample Failed Response (Invalid Token / Invalid Recipient)

```json
{
  "success": false,
  "message": "Invalid OAuth access token - Cannot parse access token",
  "error": {
    "code": 190,
    "error_subcode": null,
    "type": "OAuthException",
    "fbtrace_id": "A1B2C3D4E5"
  }
}
```

---

## Testing & Verification Checklist

Run automated PHPUnit tests (uses `Http::fake()` and in-memory SQLite):

```bash
php artisan test
```

Manual live verification checklist with your Meta test WABA:

1. **Verify Meta API credentials:** Call `GET /api/whatsapp/config-status?verify=1` or click **Verify Connection** on the dashboard.
2. **Send a text message:** `POST /api/whatsapp/send-message` with a verified recipient number.
3. **Confirm `wa_message_id`:** Verify the JSON response contains `data.wa_message_id` and `status: "accepted"`.
4. **Confirm receipt on WhatsApp:** Check the destination phone for the delivered message.
5. **Send an approved template message:** `POST /api/whatsapp/send-template` with `hello_world` (`en_US`).
6. **Configure ngrok:** Run `ngrok http 8000` and copy the HTTPS URL.
7. **Verify webhook with Meta:** Save Callback URL + Verify Token in Meta Developer Console.
8. **Send an incoming reply:** Reply from your phone to the Meta test number.
9. **Confirm incoming message:** Check `GET /api/whatsapp/messages` and the dashboard table for `direction: "incoming"`.
10. **Verify status updates:** Confirm outgoing messages transition from `accepted` → `sent` → `delivered` → `read` as webhook events arrive.
11. **Test error handling:** Test with an invalid `WHATSAPP_ACCESS_TOKEN` or unverified/malformed recipient number and confirm clean error JSON + `failed` record.

---

## Screenshots Checklist (For Assignment Submission)

- [ ] Admin Dashboard showing connected status, masked IDs, and KPI cards
- [ ] Postman `POST /api/whatsapp/send-message` returning `wa_message_id`
- [ ] Postman `POST /api/whatsapp/send-template` response
- [ ] Meta Developer Console showing Webhook **Verified**
- [ ] ngrok terminal showing `200 OK` on `GET` and `POST /api/webhook/whatsapp`
- [ ] Destination WhatsApp mobile screen showing received text & template messages
- [ ] Dashboard / `GET /api/whatsapp/messages` showing incoming reply and `delivered` / `read` statuses

---

## Security Practices

- All credentials (`WHATSAPP_ACCESS_TOKEN`, `META_APP_SECRET`, `WHATSAPP_VERIFY_TOKEN`) are stored exclusively in `.env` and accessed via `config/whatsapp.php`.
- Access tokens and App Secrets are **never** returned in API responses, Blade views, or application logs.
- Incoming webhooks are authenticated via `X-Hub-Signature-256` using `hash_hmac('sha256', ...)` and `hash_equals()`.
- Duplicate webhook deliveries are prevented via SHA-256 `event_hash` and unique `wa_message_id` constraints.

---

## Troubleshooting

- **Webhook verification fails (403):** Ensure `WHATSAPP_VERIFY_TOKEN` in `.env` matches Meta's Verify Token and run `php artisan config:clear`.
- **Signature verification fails (403):** Confirm `META_APP_SECRET` matches **App Settings → Basic → App Secret** in Meta Developer Console.
- **Message accepted but not received:** In Meta Sandbox mode, the recipient number must be added and OTP-verified under **API Setup → To**.
- **Token expired (Code 190):** Meta temporary tokens expire after 24 hours; generate a new token or configure a permanent System User token.
