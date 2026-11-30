<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class SMSService
{
    protected ?string $apiKey;

    protected ?string $senderId;

    protected int|string $route;

    /**
     * Initialize SMS Gateway Hub configuration.
     */
    public function __construct()
    {
        $this->apiKey = config('services.sms.api_key');
        $this->senderId = config('services.sms.sender_id');
        $this->route = config('services.sms.route', 1);
    }

    /**
     * Send SMS through SMS Gateway Hub.
     */
    public function sendSMS(string $number, string $message): array
    {
        if (empty($this->apiKey) || empty($this->senderId)) {
            throw new RuntimeException(
                'SMS Gateway configuration is missing.'
            );
        }

        $response = Http::timeout(20)
            ->acceptJson()
            ->get('https://www.smsgatewayhub.com/api/mt/SendSMS', [
                'APIKey' => $this->apiKey,
                'senderid' => $this->senderId,
                'channel' => 2,
                'DCS' => 0,
                'flashsms' => 0,
                'number' => $number,
                'text' => $message,
                'route' => $this->route,
            ]);

        // Throw an exception if the HTTP request fails.
        $response->throw();

        return [
            'success' => true,
            'http_status' => $response->status(),
            'response' => $response->json() ?? $response->body(),
        ];
    }
}
