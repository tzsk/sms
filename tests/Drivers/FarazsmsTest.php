<?php

namespace Tzsk\Sms\Tests\Drivers;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Tzsk\Sms\Drivers\Farazsms;
use Tzsk\Sms\Exceptions\InvalidSmsConfigurationException;
use Tzsk\Sms\Tests\Mocks\Drivers\MockFarazsms;
use Tzsk\Sms\Tests\TestCase;

class FarazsmsTest extends TestCase
{
    use DriverCommon;

    /** @var array<int, mixed> */
    protected array $history = [];

    protected function getDriver()
    {
        return new MockFarazsms;
    }

    public function test_it_sends_simple_sms_with_api_key_authentication()
    {
        $driver = $this->driverWithMockedClient([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'status' => 'success',
                'data' => 12345,
                'messages' => null,
            ])),
        ]);

        $result = $driver
            ->message('Hello from Faraz SMS')
            ->to(['09120000000', '09120000001'])
            ->send();

        $this->assertSame('success', $result->status);
        $this->assertSame(12345, $result->data);
        $this->assertCount(1, $this->history);

        $request = $this->history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://api.iranpayamak.com/ws/v1/sms/simple', (string) $request->getUri());
        $this->assertSame('test-api-key', $request->getHeaderLine('Api-Key'));
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));

        $payload = json_decode((string) $request->getBody(), true);
        $this->assertSame('Hello from Faraz SMS', $payload['text']);
        $this->assertSame(['09120000000', '09120000001'], $payload['recipients']);
        $this->assertSame('90008361', $payload['line_number']);
        $this->assertSame('english', $payload['number_format']);
        $this->assertArrayNotHasKey('username', $payload);
        $this->assertArrayNotHasKey('password', $payload);
    }

    public function test_it_requires_an_api_key()
    {
        $this->expectException(InvalidSmsConfigurationException::class);
        $this->expectExceptionMessage('farazsms config not found: apiKey');

        $driver = new Farazsms([
            'url' => 'https://api.iranpayamak.com',
            'from' => '90008361',
        ]);

        $driver->message('Hello')->to('09120000000')->send();
    }

    public function test_config_uses_official_api_credentials()
    {
        $config = config('sms.drivers.farazsms');

        $this->assertSame('https://api.iranpayamak.com', $config['url']);
        $this->assertArrayHasKey('apiKey', $config);
        $this->assertArrayHasKey('from', $config);
        $this->assertArrayHasKey('number_format', $config);
        $this->assertArrayNotHasKey('username', $config);
        $this->assertArrayNotHasKey('password', $config);
    }

    /**
     * @param  array<int, Response>  $responses
     */
    protected function driverWithMockedClient(array $responses): Farazsms
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new Farazsms([
            'url' => 'https://api.iranpayamak.com',
            'apiKey' => 'test-api-key',
            'from' => '90008361',
            'number_format' => 'english',
            'client' => new Client(['handler' => $stack]),
        ]);
    }
}
