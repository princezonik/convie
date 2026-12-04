<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class Sms
{
    public function send(string $phone, string $text): void
    {
        $config = config('notifications.sms');

        if ($config['driver'] !== 'termii') {
            Log::info('SMS (log driver)', ['to' => $phone, 'text' => $text]);

            return;
        }

        Http::baseUrl($config['termii']['base_url'])->timeout(10)->acceptJson()->throw()
            ->post('/api/sms/send', [
                'to' => ltrim($phone, '+'),
                'from' => $config['termii']['sender_id'],
                'sms' => $text,
                'type' => 'plain',
                'channel' => 'generic',
                'api_key' => $config['termii']['api_key'],
            ]);
    }
}
