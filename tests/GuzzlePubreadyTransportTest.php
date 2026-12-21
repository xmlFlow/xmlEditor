<?php

use APP\plugins\generic\xmlEditor\GuzzlePubreadyTransport;
use PHPUnit\Framework\TestCase;

require_once dirname(__FILE__) . '/../PubreadyHttpTransport.php';
require_once dirname(__FILE__) . '/../GuzzlePubreadyTransport.php';

/**
 * Runs where Guzzle is loadable: inside an OJS tree (lib/pkp/lib/vendor).
 * The plugin's own CI has no OJS tree and skips it.
 */
class GuzzlePubreadyTransportTest extends TestCase
{
    protected function setUp(): void
    {
        $autoload = dirname(__FILE__) . '/../../../../lib/pkp/lib/vendor/autoload.php';
        if (!class_exists(\GuzzleHttp\Client::class) && is_file($autoload)) {
            require_once $autoload;
        }
        if (!class_exists(\GuzzleHttp\Client::class)) {
            $this->markTestSkipped('Guzzle is only available inside an OJS installation.');
        }
    }

    private function transport(array $queue, array &$history): GuzzlePubreadyTransport
    {
        $stack = \GuzzleHttp\HandlerStack::create(new \GuzzleHttp\Handler\MockHandler($queue));
        $stack->push(\GuzzleHttp\Middleware::history($history));
        return new GuzzlePubreadyTransport(new \GuzzleHttp\Client(['handler' => $stack]));
    }

    public function testSendsTheExactBodyAndSafeOptions(): void
    {
        $history = [];
        $transport = $this->transport([new \GuzzleHttp\Psr7\Response(201, [], '{"comment":{}}')], $history);
        $result = $transport->send('POST', 'https://pubready.example/api/x/', ['X-Pubready-Nonce' => 'n', 'Content-Type' => 'application/json'], "{\"content\":\"ü\"}\n", 5.0);

        $this->assertSame(['status' => 201, 'body' => '{"comment":{}}'], $result);
        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $options = $history[0]['options'];
        $this->assertSame("{\"content\":\"ü\"}\n", (string) $request->getBody());
        $this->assertSame('n', $request->getHeaderLine('X-Pubready-Nonce'));
        $this->assertFalse($options['allow_redirects']);
        $this->assertTrue($options['verify']);
        $this->assertFalse($options['http_errors']);
        $this->assertSame(5.0, $options['timeout']);
        $this->assertSame(5.0, $options['connect_timeout']);
    }

    public function testErrorStatusesAndRedirectsAreAnswersNotExceptions(): void
    {
        $history = [];
        $transport = $this->transport([
            new \GuzzleHttp\Psr7\Response(404, [], '{"error":"not_found"}'),
            new \GuzzleHttp\Psr7\Response(308, ['Location' => 'https://evil.example/'], ''),
        ], $history);
        $this->assertSame(404, $transport->send('GET', 'https://pubready.example/a/', [], '', 5.0)['status']);
        $this->assertSame(308, $transport->send('GET', 'https://pubready.example/a', [], '', 5.0)['status']);
        $this->assertCount(2, $history, 'the redirect must not be followed');
    }

    public function testNetworkFailureBecomesRuntimeException(): void
    {
        $history = [];
        $transport = $this->transport([
            new \GuzzleHttp\Exception\ConnectException('timed out', new \GuzzleHttp\Psr7\Request('GET', 'https://pubready.example/')),
        ], $history);
        $this->expectException(\RuntimeException::class);
        $transport->send('GET', 'https://pubready.example/a/', [], '', 5.0);
    }
}
