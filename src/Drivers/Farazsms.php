<?php

namespace Tzsk\Sms\Drivers;

use GuzzleHttp\Client;
use Tzsk\Sms\Contracts\Driver;
use Tzsk\Sms\Exceptions\InvalidSmsConfigurationException;

class Farazsms extends Driver
{
    protected Client $client;

    protected function boot(): void
    {
        $client = data_get($this->settings, 'client');
        $this->client = $client instanceof Client ? $client : new Client;
    }

    public function send()
    {
        $this->validateConfiguration();

        $response = $this->client->request(
            'POST',
            $this->endpoint('/ws/v1/sms/simple'),
            $this->payload()
        );

        return json_decode((string) $response->getBody());
    }

    /**
     * @return array<string, mixed>
     */
    protected function payload(): array
    {
        $body = [
            'text' => $this->body,
            'recipients' => $this->recipients,
            'line_number' => $this->sender,
            'number_format' => data_get($this->settings, 'number_format', 'english'),
        ];

        $schedule = data_get($this->settings, 'schedule');
        if ($schedule !== null && $schedule !== '') {
            $body['schedule'] = $schedule;
        }

        return [
            'headers' => $this->headers(),
            'json' => $body,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function headers(): array
    {
        return [
            'Api-Key' => (string) data_get($this->settings, 'apiKey'),
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
    }

    protected function endpoint(string $path): string
    {
        $baseUrl = rtrim((string) data_get($this->settings, 'url', 'https://api.iranpayamak.com'), '/');

        return $baseUrl.$path;
    }

    protected function validateConfiguration(): void
    {
        if (empty(data_get($this->settings, 'apiKey'))) {
            throw new InvalidSmsConfigurationException('farazsms config not found: apiKey');
        }

        if (empty($this->sender)) {
            throw new InvalidSmsConfigurationException('farazsms config not found: from');
        }
    }
}
