<?php

namespace Tzsk\Sms\Tests\Drivers;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Tzsk\Sms\Drivers\Farazsmspattern;
use Tzsk\Sms\Exceptions\InvalidSmsConfigurationException;
use Tzsk\Sms\Tests\Mocks\Drivers\MockFarazsmspattern;
use Tzsk\Sms\Tests\TestCase;

class FarazsmspatternTest extends TestCase
{
    use DriverCommon;

    /** @var array<int, mixed> */
    protected array $history = [];

    protected function getDriver()
    {
        return new MockFarazsmspattern;
    }

    public function test_it_sends_pattern_sms_with_api_key_authentication()
    {
        $driver = $this->driverWithMockedClient([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'status' => 'success',
                'data' => 111,
                'messages' => null,
            ])),
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'status' => 'success',
                'data' => 222,
                'messages' => null,
            ])),
        ]);

        $result = $driver
            ->message("code=SJ3FgPrE0C\nvar1=1\nvar2=2")
            ->to(['09120000000', '09120000001'])
            ->send();

        $this->assertCount(2, $result);
        $this->assertSame(111, $result['09120000000']->data);
        $this->assertSame(222, $result['09120000001']->data);
        $this->assertCount(2, $this->history);

        foreach ($this->history as $index => $transaction) {
            $request = $transaction['request'];
            $this->assertSame('POST', $request->getMethod());
            $this->assertSame('https://api.iranpayamak.com/ws/v1/sms/pattern', (string) $request->getUri());
            $this->assertSame('test-api-key', $request->getHeaderLine('Api-Key'));
            $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));

            $payload = json_decode((string) $request->getBody(), true);
            $this->assertSame('SJ3FgPrE0C', $payload['code']);
            $this->assertSame(['var1' => '1', 'var2' => '2'], $payload['attributes']);
            $this->assertSame($index === 0 ? '09120000000' : '09120000001', $payload['recipient']);
            $this->assertSame('50002178584000', $payload['line_number']);
            $this->assertSame('english', $payload['number_format']);
            $this->assertArrayNotHasKey('username', $payload);
            $this->assertArrayNotHasKey('password', $payload);
        }
    }

    public function test_it_returns_a_single_response_for_one_recipient()
    {
        $driver = $this->driverWithMockedClient([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'status' => 'success',
                'data' => 333,
                'messages' => null,
            ])),
        ]);

        $result = $driver
            ->message("patterncode=SJ3FgPrE0C\ncode=12345")
            ->to('09120000000')
            ->send();

        $this->assertSame('success', $result->status);
        $this->assertSame(333, $result->data);
        $this->assertCount(1, $this->history);
    }

    public function test_it_requires_an_api_key()
    {
        $this->expectException(InvalidSmsConfigurationException::class);
        $this->expectExceptionMessage('farazsmspattern config not found: apiKey');

        $driver = new Farazsmspattern([
            'url' => 'https://api.iranpayamak.com',
            'from' => '50002178584000',
        ]);

        $driver->message("code=SJ3FgPrE0C\nvar1=1")->to('09120000000')->send();
    }

    public function test_config_uses_official_api_credentials()
    {
        $config = config('sms.drivers.farazsmspattern');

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
    protected function driverWithMockedClient(array $responses): Farazsmspattern
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new Farazsmspattern([
            'url' => 'https://api.iranpayamak.com',
            'apiKey' => 'test-api-key',
            'from' => '50002178584000',
            'number_format' => 'english',
            'client' => new Client(['handler' => $stack]),
        ]);
    }
}
