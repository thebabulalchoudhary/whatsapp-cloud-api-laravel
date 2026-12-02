<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Meta WhatsApp Business Cloud API Configuration
    |--------------------------------------------------------------------------
    |
    | All credentials are loaded from environment variables. Never hardcode
    | access tokens, app secrets, or verify tokens in source code.
    |
    */

    'base_url' => env('WHATSAPP_BASE_URL', 'https://graph.facebook.com'),

    'api_version' => env('WHATSAPP_API_VERSION', 'v22.0'),

    'app_id' => env('META_APP_ID'),

    'app_secret' => env('META_APP_SECRET'),

    'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),

    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),

    'access_token' => env('WHATSAPP_ACCESS_TOKEN'),

    'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),

    'timeout' => (int) env('WHATSAPP_HTTP_TIMEOUT', 15),
];
