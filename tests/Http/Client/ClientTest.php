<?php
/*
 * This file is part of Berlioz framework.
 *
 * @license   https://opensource.org/licenses/MIT MIT License
 * @copyright 2021 Ronan GIRON
 * @author    Ronan GIRON <https://github.com/ElGigi>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code, to the root.
 */

declare(strict_types=1);

namespace Berlioz\Http\Client\Tests;

use Berlioz\Http\Client\Adapter\AdapterInterface;
use Berlioz\Http\Client\Adapter\CurlAdapter;
use Berlioz\Http\Client\Adapter\StreamAdapter;
use Berlioz\Http\Client\Client;
use Berlioz\Http\Client\Exception\HttpException;
use Berlioz\Http\Client\Exception\NetworkException;
use Berlioz\Http\Client\Exception\RequestException;
use Berlioz\Http\Client\HttpContext;
use Berlioz\Http\Client\Options;
use Berlioz\Http\Client\Tests\Adapter\FakeAdapter;
use Berlioz\Http\Message\Request;
use Berlioz\Http\Message\Response;
use Berlioz\Http\Message\Stream;
use Berlioz\Http\Message\Stream\MemoryStream;
use Berlioz\Http\Message\Uri;
use Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use ReflectionMethod;
use ReflectionObject;
use RuntimeException;

class ClientTest extends TestCase
{
    use PhpServerTrait;

    public function testGet()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php');
        $client = new Client();
        $response = $client->get($uri);

        $this->assertEquals(200, $response->getStatusCode());

        $bodyExploded = preg_split('/\r?\n/', (string)$response->getBody());
        $this->assertEquals('GET', $bodyExploded[0]);
    }

    public function testGet_redirection()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php?redirect=2');
        $client = new Client();
        $response = $client->get($uri);

        $this->assertEquals(200, $response->getStatusCode());

        $bodyExploded = preg_split('/\r?\n/', (string)$response->getBody());
        $this->assertEquals('GET', $bodyExploded[0]);
    }

    public function testPost_307Redirection()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php?redirect=1&response_code=307');
        $client = new Client();
        $response = $client->post($uri, http_build_query(['body' => 'test']));

        $this->assertEquals(200, $response->getStatusCode());

        $bodyExploded = preg_split('/\r?\n/', (string)$response->getBody());
        $this->assertEquals('POST', $bodyExploded[0]);
        $this->assertEquals('test', end($bodyExploded));
    }

    public function testGet_encodedHttpReason()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php?test=encoded_http_reason');
        $client = new Client();
        $response = $client->get($uri);

        $this->assertEquals('Requête OK', $response->getReasonPhrase());
    }

    public function testGet_tooManyRedirection()
    {
        $this->expectException(RequestException::class);

        $uri = new Uri('http', 'localhost', 8080, '/request.php?redirect=10');
        $client = new Client();
        $client->get($uri);
    }

    public function testGet_tooManyRedirection_withDefinedNumber()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php?redirect=10');
        $client = new Client();
        $response = $client->get($uri, options: ['followLocation' => 10]);

        $this->assertEquals(200, $response->getStatusCode());
    }

    public function testGet_noRedirection()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php?redirect=10');
        $client = new Client();
        $response = $client->get($uri, options: ['followLocation' => false]);

        $this->assertEquals(301, $response->getStatusCode());
        $this->assertEquals(
            ['http://localhost:8080/request.php?encoding=&redirect=9'],
            $response->getHeader('Location')
        );
    }

    public function testGet_withHeaders()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php');
        $client = new Client();
        $client->get($uri, options: ['headers' => ['Foo' => 'FooHeader']]);

        $this->assertArrayNotHasKey('Foo', $client->getOptions()->headers);
    }

    public function testPost()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php');
        $client = new Client();
        $response = $client->post($uri, '');

        $this->assertEquals(200, $response->getStatusCode());

        $bodyExploded = preg_split('/\r?\n/', (string)$response->getBody());
        $this->assertEquals('POST', $bodyExploded[0]);
    }

    public function testPut()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php');
        $client = new Client();
        $response = $client->put($uri, '');

        $this->assertEquals(200, $response->getStatusCode());

        $bodyExploded = preg_split('/\r?\n/', (string)$response->getBody());
        $this->assertEquals('PUT', $bodyExploded[0]);
    }

    public function testPatch()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php');
        $client = new Client();
        $response = $client->patch($uri, '');

        $this->assertEquals(200, $response->getStatusCode());

        $bodyExploded = preg_split('/\r?\n/', (string)$response->getBody());
        $this->assertEquals('PATCH', $bodyExploded[0]);
    }

    public function testTrace()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php');
        $client = new Client();
        $response = $client->trace($uri);

        $this->assertEquals(200, $response->getStatusCode());

        $bodyExploded = preg_split('/\r?\n/', (string)$response->getBody());
        $this->assertEquals('TRACE', $bodyExploded[0]);
    }

    public function testOptions()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php');
        $client = new Client();
        $response = $client->options($uri);

        $this->assertEquals(200, $response->getStatusCode());

        $bodyExploded = preg_split('/\r?\n/', (string)$response->getBody());
        $this->assertEquals('OPTIONS', $bodyExploded[0]);
    }

    public function testHead()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php');
        $client = new Client();
        $response = $client->head($uri);

        $this->assertEquals(200, $response->getStatusCode());
    }

    public function testDelete()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php');
        $client = new Client();
        $response = $client->delete($uri);

        $this->assertEquals(200, $response->getStatusCode());
    }

    public function testSendRequest()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php');
        $request = new Request('get', $uri);

        $client = new Client();
        $response = $client->sendRequest($request);
        $this->assertEquals(200, $response->getStatusCode());
    }

    public function testSendRequestError()
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('404 - Not Found');

        $uri = new Uri('http', 'localhost', 8080, '/404');
        $request = new Request('get', $uri);
        $client = new Client();
        $client->sendRequest($request);
    }

    public function testSessionHistory_failedStreamRequestTimings(): void
    {
        $adapter = new StreamAdapter();
        $client = new Client(null, $adapter);
        $client->get('http://localhost:8080/request.php');
        $successTimings = $adapter->getTimings();
        $this->assertNotNull($successTimings);

        // HTTPS through an HTTPS proxy fails during request setup.
        try {
            $context = new HttpContext(proxy: 'https://proxy.invalid');
            $client->get('https://origin.invalid', options: ['context' => $context]);
            $this->fail('Expected the stream adapter to reject the proxy');
        } catch (RequestException) {
            $history = $client->getSession()->getHistory();
            $this->assertCount(2, $history);
            $this->assertSame($successTimings, $history->getFirst()->getTimings());
            $failedTimings = $history->getLast()->getTimings();
            $this->assertNotNull($failedTimings);
            $this->assertNotSame($successTimings, $failedTimings);
            $this->assertSame($adapter->getTimings(), $failedTimings);
        }
    }

    public function testSessionHistory()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php');
        $client = new Client();
        $client->get($uri);
        $client->post($uri);

        $history1 = $client->getSession()->getHistory()->get(0);
        $history2 = $client->getSession()->getHistory()->get(1);

        $this->assertCount(2, $client->getSession()->getHistory());
        $this->assertInstanceOf(RequestInterface::class, $history1->getRequest());
        $this->assertInstanceOf(ResponseInterface::class, $history1->getResponse());
        $this->assertEquals('GET', $history1->getRequest()->getMethod());
        $this->assertEquals('POST', $history2->getRequest()->getMethod());

        $client->getSession()->getHistory()->clear();
        $this->assertCount(0, $client->getSession()->getHistory());
    }

    public function testSetDefaultHeaders()
    {
        $headers = ['Header1' => ['Value']];
        $headers2 = ['Header2' => ['Value']];

        $client = new Client();
        $client->setDefaultHeaders(['Header1' => ['Value']]);

        $this->assertEquals($headers, $client->getDefaultHeaders());
        $this->assertEquals($headers['Header1'], $client->getDefaultHeader('Header1'));

        $client->setDefaultHeaders($headers2);
        $this->assertEquals($headers2, $client->getDefaultHeaders());

        $client->setDefaultHeaders($headers, false);
        $this->assertEquals(array_merge($headers, $headers2), $client->getDefaultHeaders());
    }

    public function testSetDefaultHeader()
    {
        $client = new Client();

        $class = new ReflectionObject($client);
        $property = $class->getProperty('defaultHeaders');
        PHP_VERSION_ID < 80100 && $property->setAccessible(true);
        $defaultHeaders = $property->getValue($client);

        // Tests
        $client->setDefaultHeader('Header1', 'Value');
        $this->assertEquals(array_merge($defaultHeaders, ['Header1' => ['Value']]), $property->getValue($client));
        $client->setDefaultHeader('Header1', 'Value2');
        $this->assertEquals(array_merge($defaultHeaders, ['Header1' => ['Value2']]), $property->getValue($client));
        $client->setDefaultHeader('Header1', 'Value1', false);
        $this->assertEquals(
            array_merge(
                $defaultHeaders,
                [
                    'Header1' => [
                        'Value2',
                        'Value1',
                    ],
                ]
            ),
            $property->getValue($client)
        );

        // Test request headers
        $uri = new Uri('http', 'localhost', 8080, '/request.php');
        $client->get($uri);
        $history = $client->getSession()->getHistory()->get(0);
        $request = $history->getRequest();

        $this->assertEquals(
            array_merge(
                $defaultHeaders,
                [
                    'Header1' => ['Value2', 'Value1'],
                    'Host' => ['localhost:8080'],
                    'Content-Length' => [0]
                ]
            ),
            $request->getHeaders()
        );
    }

    public function testConstructRequest_stringBodyStartsAtPositionZero(): void
    {
        $client = new Client();
        $body = $client->constructRequest('POST', '/request.php', body: 'a=1')->getBody();

        $this->assertSame(0, $body->tell());
        $this->assertSame('a=1', $body->getContents());
    }

    public function testConstructRequest_preservesStreamBodyPosition(): void
    {
        $client = new Client();
        $stream = new MemoryStream('a=1');
        $stream->seek(2);
        $body = $client->constructRequest('POST', '/request.php', body: $stream)->getBody();

        $this->assertSame($stream, $body);
        $this->assertSame(2, $body->tell());
        $this->assertSame('1', $body->getContents());
    }

    public function testRequest()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php');
        $client = new Client();
        $response = $client->request('get', $uri);

        $this->assertEquals(200, $response->getStatusCode());

        $bodyExploded = preg_split('/\r?\n/', (string)$response->getBody());
        $this->assertEquals('GET', $bodyExploded[0]);
    }

    public function testRequestWithDefaultBaseUri()
    {
        $uri = Uri::createFromString('/request.php');
        $client = new Client(['baseUri' => 'http://localhost:8080']);
        $response = $client->request('get', $uri);

        $this->assertEquals(200, $response->getStatusCode());

        $bodyExploded = preg_split('/\r?\n/', (string)$response->getBody());
        $this->assertEquals('GET', $bodyExploded[0]);
    }

    public function testRequestWithPreviousUriRequest()
    {
        $client = new Client();
        $response1 = $client->get(Uri::createFromString('http://localhost:8080/request.php'));
        $response2 = $client->get(Uri::createFromString('/request.php'));

        $this->assertEquals(200, $response1->getStatusCode());
        $this->assertEquals(200, $response2->getStatusCode());
    }

    public function testRequestWithCallback()
    {
        $nbCallback = 0;
        $callback = function () use (&$nbCallback): void {
            $nbCallback++;
        };
        $client = new Client();
        $response = $client->get('http://localhost:8080/request.php?redirect=2', options: ['callback' => $callback]);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals(3, $nbCallback);
    }

    public function testRequestWithCallbackAndException()
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('My exception of callback');

        $callback = fn() => throw new Exception('My exception of callback');
        $client = new Client();
        $client->request('get', 'http://localhost:8080/request.php?redirect=2', options: ['callback' => $callback]);
    }

    public function testSessionCookies()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php');
        $client = new Client();
        $client->request('get', $uri);

        $this->assertEquals(
            'test=value',
            implode('; ', $client->getSession()->getCookies()->getCookiesForUri($uri))
        );
    }

    public function testSerialization()
    {
        $uri = new Uri('http', 'localhost', 8080, '/request.php');
        $client = new Client();
        $client->request('get', $uri);
        $client->request('get', $uri);

        $clientSerialized = serialize($client);
        $clientUnserialized = unserialize($clientSerialized);

        $this->assertEquals(
            $client->getSession()->getHistory()->get(0)->getResponse()->getBody()->getContents(),
            $clientUnserialized->getSession()->getHistory()->get(0)->getResponse()->getBody()->getContents()
        );
        $this->assertEquals(
            $client->getSession()->getHistory()->get(1)->getResponse()->getBody()->getContents(),
            $clientUnserialized->getSession()->getHistory()->get(1)->getResponse()->getBody()->getContents()
        );
    }

    public function testContentLengthHeader()
    {
        $client = new Client();
        $reflection = new ReflectionMethod($client, 'prepareRequest');
        PHP_VERSION_ID < 80100 && $reflection->setAccessible(true);

        $request = new Request('get', 'http://localhost:8080/request.php', new MemoryStream('FOO'));

        $this->assertFalse($request->hasHeader('Content-Length'));

        $request = $reflection->invoke($client, $request, null, new Options());

        $this->assertTrue($request->hasHeader('Content-Length'));
        $this->assertEquals(['3'], $request->getHeader('Content-Length'));
    }

    public function testContentLengthHeader_alreadyDefined()
    {
        $client = new Client();
        $reflection = new ReflectionMethod($client, 'prepareRequest');
        PHP_VERSION_ID < 80100 && $reflection->setAccessible(true);

        $request = new Request(
            'get',
            'http://localhost:8080/request.php',
            new MemoryStream('FOO'),
            ['Content-Length' => 10]
        );

        $this->assertTrue($request->hasHeader('Content-Length'));

        $request = $reflection->invoke($client, $request, null, new Options());

        $this->assertTrue($request->hasHeader('Content-Length'));
        $this->assertEquals(['10'], $request->getHeader('Content-Length'));
    }

    public function testGetOptions()
    {
        $client = new Client(['baseUri' => 'https://getberlioz.com']);
        $this->assertInstanceOf(Options::class, $client->getOptions());
        $this->assertEquals('https://getberlioz.com', $client->getOptions()->baseUri);
    }

    public function testContext()
    {
        $test = function ($request, $context) {
            $this->assertEquals(
                new HttpContext(proxy: 'my_proxy', ssl_verify_peer: false),
                $context,
            );

            return new Response();
        };
        $client = new Client(
            options: ['context' => new HttpContext(proxy: 'my_proxy', ssl_verify_peer: false)],
            adapter: new FakeAdapter($test),
        );
        $client->get('');
    }

    public function testContextInherit()
    {
        $test = function ($request, $context) {
            $this->assertEquals(
                new HttpContext(proxy: 'my_proxy', ssl_verify_peer: true),
                $context,
            );

            return new Response();
        };
        $client = new Client(
            options: ['context' => new HttpContext(proxy: 'my_proxy', ssl_verify_peer: false)],
            adapter: new FakeAdapter($test),
        );
        $client->get('', options: ['context' => ['ssl_verify_peer' => true]]);
    }

    public function testSendRequest_nonSeekableBody()
    {
        $sent = [];
        $adapter = new FakeAdapter(function (RequestInterface $request) use (&$sent) {
            $sent[] = [
                $request->getBody()->isSeekable(),
                $request->getBody()->tell(),
                $request->getHeaderLine('Content-Length'),
                (string)$request->getBody(),
            ];

            if (1 === count($sent)) {
                throw new NetworkException(message: 'Error', request: $request);
            }

            return new Response();
        });
        $client = new Client(adapter: $adapter);
        $body = new Stream($this->createSocket('payload'));

        $this->assertFalse($body->isSeekable());

        $client->sendRequest(new Request('POST', 'http://localhost/', $body), ['retry' => 2, 'retryTime' => 0]);

        // Body is sent from its beginning with its real length, and again on the retry
        $this->assertSame([[true, 0, '7', 'payload'], [true, 0, '7', 'payload']], $sent);
    }

    public function testSendRequest_nonSeekableBodyNotAvailable()
    {
        // Writer left open: the body has no more data for now, but is not at its end
        [$reader, $writer] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        fwrite($writer, 'part');
        stream_set_blocking($reader, false);

        $sent = 0;
        $adapter = new FakeAdapter(function () use (&$sent) {
            $sent++;

            return new Response();
        });
        $client = new Client(adapter: $adapter);

        try {
            $client->sendRequest(new Request('POST', 'http://localhost/', new Stream($reader)));
            $this->fail('A body that is not completely available must not be sent');
        } catch (RequestException $exception) {
            $this->assertSame('Request body is not completely available', $exception->getMessage());
        } finally {
            fclose($writer);
        }

        $this->assertSame(0, $sent);
    }

    public function testSendRequest_nonSeekableBodyReadFailure()
    {
        $failure = new RuntimeException('Unable to read stream');
        $body = $this->createStub(StreamInterface::class);
        $body->method('isReadable')->willReturn(true);
        $body->method('isSeekable')->willReturn(false);
        $body->method('eof')->willReturn(false);
        $body->method('read')->willThrowException($failure);

        $sent = 0;
        $adapter = new FakeAdapter(function () use (&$sent) {
            $sent++;

            return new Response();
        });
        $client = new Client(adapter: $adapter);

        try {
            $client->sendRequest(new Request('POST', 'http://localhost/', $body));
            $this->fail('A body that cannot be read must not be sent');
        } catch (RequestException $exception) {
            $this->assertSame('Unable to read request body', $exception->getMessage());
            $this->assertSame($failure, $exception->getPrevious());
        }

        $this->assertSame(0, $sent);
    }

    public function testSendRequest_nonSeekableBodyOnRedirect()
    {
        $sent = [];
        $adapter = new FakeAdapter(function (RequestInterface $request) use (&$sent) {
            $sent[] = [
                (string)$request->getUri(),
                $request->getHeaderLine('Content-Length'),
                (string)$request->getBody(),
            ];

            return 1 === count($sent) ? new Response(null, 307, ['Location' => '/next']) : new Response();
        });
        $client = new Client(adapter: $adapter);

        $client->sendRequest(new Request('POST', 'http://localhost/', new Stream($this->createSocket('payload'))));

        $this->assertSame(
            [['http://localhost/', '7', 'payload'], ['http://localhost/next', '7', 'payload']],
            $sent,
        );
    }

    public static function provideAdapters(): array
    {
        return [
            'curl' => [new CurlAdapter([CURLOPT_TIMEOUT => 2])],
            'stream' => [new StreamAdapter(timeout: 2)],
        ];
    }

    #[DataProvider('provideAdapters')]
    public function testSendRequest_nonSeekableBodyWithAdapter(AdapterInterface $adapter)
    {
        $client = new Client(adapter: $adapter);
        $response = $client->sendRequest(
            new Request(
                'POST',
                'http://localhost:8080/request.php',
                new Stream($this->createSocket('field=payload')),
                ['Content-Type' => 'application/x-www-form-urlencoded'],
            ),
        );
        $contents = (string)$response->getBody();

        $this->assertStringStartsWith('POST', $contents);
        $this->assertStringContainsString('[Content-Length] => 13', $contents);
        $this->assertStringEndsWith('payload', $contents);
    }

    /**
     * @return resource
     */
    private function createSocket(string $contents)
    {
        [$reader, $writer] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        fwrite($writer, $contents);
        fclose($writer);

        return $reader;
    }

    public function testRetry()
    {
        $retry = 0;
        $test = function ($request) use (&$retry) {
            if ($retry++ < 2) {
                throw new NetworkException(message: 'Error', request: $request);
            }

            return new Response();
        };
        $client = new Client(options: ['retry' => false], adapter: new FakeAdapter($test));
        $response = $client->get('', options: ['retry' => 3, 'retryTime' => 0]);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(3, $retry);
    }

    public function testRetry_disabled()
    {
        $this->expectException(NetworkException::class);

        $retry = 0;
        $test = function ($request) use (&$retry) {
            if ($retry++ < 2) {
                throw new NetworkException(message: 'Error', request: $request);
            }

            return new Response();
        };
        $client = new Client(adapter: new FakeAdapter($test));
        $client->get('', options: ['retry' => false]);
    }

    public function testSendRequest_clientRetriesDisabled(): void
    {
        $request = new Request('POST', 'https://example.test/orders');
        $failure = new NetworkException(message: 'Connection lost', request: $request);
        $attempts = 0;
        $adapter = new FakeAdapter(function () use (&$attempts, $failure): Response {
            if (++$attempts === 1) {
                throw $failure;
            }

            return new Response();
        });
        $client = new Client(options: ['retry' => false], adapter: $adapter);

        try {
            $client->sendRequest($request);
            self::fail('The failed POST should not have been retried.');
        } catch (NetworkException $exception) {
            self::assertSame($failure, $exception);
        }
        self::assertSame(1, $attempts);
    }

    public function testRetry_tooMuch()
    {
        $this->expectException(NetworkException::class);

        $test = function ($request): void {
            throw new NetworkException(message: 'Error', request: $request);
        };
        $client = new Client(adapter: new FakeAdapter($test));
        $client->get('', options: ['retryTime' => 10]);
    }

    public function testQuery()
    {
        $sent = null;
        $client = new Client(adapter: new FakeAdapter(function (RequestInterface $request) use (&$sent) {
            $sent = $request;

            return new Response();
        }));
        $client->query(
            'https://api.example.test/contacts',
            '{"limit":10}',
            ['headers' => ['Content-Type' => 'application/json']]
        );

        $this->assertSame(Request::HTTP_METHOD_QUERY, $sent->getMethod());
        $this->assertSame('{"limit":10}', (string)$sent->getBody());
        $this->assertSame('application/json', $sent->getHeaderLine('Content-Type'));
    }
}
