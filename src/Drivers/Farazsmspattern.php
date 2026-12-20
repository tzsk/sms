<?php

namespace Tzsk\Sms\Drivers;

use GuzzleHttp\Client;
use Illuminate\Support\Collection;
use Tzsk\Sms\Contracts\Driver;
use Tzsk\Sms\Exceptions\InvalidMessageException;
use Tzsk\Sms\Exceptions\InvalidSmsConfigurationException;

class Farazsmspattern extends Driver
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

        [$patternCode, $attributes] = $this->parsePattern();

        /** @var Collection $response */
        $response = collect();

        foreach ($this->recipients as $recipient) {
            $result = $this->client->request(
                'POST',
                $this->endpoint('/ws/v1/sms/pattern'),
                $this->payload($recipient, $patternCode, $attributes)
            );

            $response->put($recipient, json_decode((string) $result->getBody()));
        }

        return (count($this->recipients) == 1) ? $response->first() : $response;
    }

    /**
     * @param  array<string, string>  $attributes
     * @return array<string, mixed>
     */
    protected function payload(string $recipient, string $patternCode, array $attributes): array
    {
        $body = [
            'code' => $patternCode,
            'attributes' => (object) $attributes,
            'recipient' => $recipient,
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
     * Parse the pattern body.
     *
     * The first line is the pattern code (`code=PATTERN` or the code itself).
     * Following lines are `attribute=value` pairs.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    protected function parsePattern(): array
    {
        $lines = preg_split('/\r\n|[\r\n]/', $this->body) ?: [];
        $firstLine = trim((string) array_shift($lines));

        if ($firstLine === '') {
            throw new InvalidMessageException('Pattern code cannot be empty.');
        }

        $patternCode = str_contains($firstLine, '=')
            ? trim(explode('=', $firstLine, 2)[1])
            : $firstLine;

        if ($patternCode === '') {
            throw new InvalidMessageException('Pattern code cannot be empty.');
        }

        $attributes = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || ! str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $attributes[trim($key)] = trim($value);
        }

        return [$patternCode, $attributes];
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
            throw new InvalidSmsConfigurationException('farazsmspattern config not found: apiKey');
        }

        if (empty($this->sender)) {
            throw new InvalidSmsConfigurationException('farazsmspattern config not found: from');
        }
    }
}
