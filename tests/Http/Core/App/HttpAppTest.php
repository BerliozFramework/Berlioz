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

namespace Berlioz\Http\Core\Tests\App;

use Berlioz\Config\Adapter\ArrayAdapter;
use Berlioz\Core\Core;
use Berlioz\Core\Debug\SnapshotLoader;
use Berlioz\Core\Debug\SnapshotStatus;
use Berlioz\Core\Event\TerminateEvent;
use Berlioz\Core\Tests\RestoresErrorHandler;
use Berlioz\Http\Core\App\HttpApp;
use Berlioz\Http\Core\App\Maintenance;
use Berlioz\Http\Core\Debug\RouterSection;
use Berlioz\Http\Core\Event\HttpTerminateEvent;
use Berlioz\Http\Core\TestProject\Controller\ControllerOne;
use Berlioz\Http\Core\TestProject\FakeDefaultDirectories;
use Berlioz\Http\Core\TestProject\Http\Middleware\AbstractMiddleware;
use Berlioz\Http\Core\TestProject\Http\Middleware\BarMiddleware;
use Berlioz\Http\Core\TestProject\Http\Middleware\BazMiddleware;
use Berlioz\Http\Core\TestProject\Http\Middleware\FooMiddleware;
use Berlioz\Http\Core\TestProject\Http\Middleware\QuxMiddleware;
use Berlioz\Http\Message\Exception\InvalidResponseException;
use Berlioz\Http\Message\Response;
use Berlioz\Http\Message\ServerRequest;
use Berlioz\Http\Message\Stream;
use Berlioz\Router\ForwardedPrefixResolver;
use Berlioz\Router\Route;
use Berlioz\Router\Router;
use Berlioz\Router\RouterInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\MiddlewareInterface;
use RuntimeException;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class HttpAppTest extends TestCase
{
    use RestoresErrorHandler;

    private const REWRITE_DEPRECATION =
        'Handling a trusted forwarded prefix without request URI rewriting is deprecated. '
        . 'Set berlioz.router.rewriteRequestUri to true; rewriting will be mandatory in v4.';

    private function handleWithDeprecations(
        HttpApp $app,
        ServerRequest $request,
        array &$deprecations,
    ): ResponseInterface {
        $deprecations = [];
        set_error_handler(static function (int $severity, string $message) use (&$deprecations): bool {
            if (E_USER_DEPRECATED !== $severity) {
                return false;
            }

            $deprecations[] = $message;

            return true;
        });

        try {
            return $app->handle($request);
        } finally {
            restore_error_handler();
        }
    }

    public function test__construct()
    {
        $app = new HttpApp($core = new Core(new FakeDefaultDirectories(), false));

        $this->assertInstanceOf(HttpApp::class, $app);
        $this->assertSame($app->getCore(), $core);
    }

    public function testGetMaintenance_disabled()
    {
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));

        $this->assertNull($app->getMaintenance());
    }

    public function testGetMaintenance_enabled()
    {
        $core = new Core(new FakeDefaultDirectories(), false);
        $core->getConfig()->addConfig(new ArrayAdapter(['berlioz' => ['maintenance' => true]]));
        $app = new HttpApp($core);

        $this->assertInstanceOf(Maintenance::class, $app->getMaintenance());
    }

    public function testGetRouter()
    {
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));

        $this->assertInstanceOf(RouterInterface::class, $app->getRouter());
        $this->assertNotEmpty(iterator_to_array($app->getRouter()->getRoutes()));
    }

    public function testGetRequest()
    {
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));
        $app->handle($request = new ServerRequest('GET', 'https://getberlioz.com'));

        $this->assertSame($request, $app->getRequest());
    }

    public function testGetRoute()
    {
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));
        $app->handle(new ServerRequest('GET', '/controller1/method1'));

        $this->assertInstanceOf(Route::class, $app->getRoute());
        $this->assertEquals(
            [
                ControllerOne::class,
                'methodOne'
            ],
            $app->getRoute()->getContext()
        );
    }

    public function testGetRoute_NULL()
    {
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));
        $app->handle(new ServerRequest('GET', '/unknown'));

        $this->assertNull($app->getRoute());
    }

    public function testHandle_withForwardedPrefix_fromTrustedProxy()
    {
        $core = new Core(new FakeDefaultDirectories(), false);
        $core->getConfig()->addConfig(new ArrayAdapter([
            'berlioz' => ['router' => ['rewriteRequestUri' => true]],
        ]));
        $app = new HttpApp($core);

        // The route is defined without the prefix and is matched on the bare path,
        // while the request URI reaching the app is rewritten with the prefix.
        $app->handle(
            new ServerRequest(
                'GET',
                'http://getberlioz.com/controller1/method1',
                serverParams: [
                    'REMOTE_ADDR' => '10.0.0.1',
                    'HTTP_X_FORWARDED_PREFIX' => '/app',
                ],
            )
        );

        // Route matching succeeded on the bare (unprefixed) path.
        $this->assertInstanceOf(Route::class, $app->getRoute());
        $this->assertEquals([ControllerOne::class, 'methodOne'], $app->getRoute()->getContext());

        // The application-wide request now carries the prefixed URI.
        $this->assertEquals('/app/controller1/method1', $app->getRequest()->getUri()->getPath());
    }

    public function testHandle_withForwardedPrefix_fromUntrustedProxy_isNoOp()
    {
        $core = new Core(new FakeDefaultDirectories(), false);
        $core->getConfig()->addConfig(new ArrayAdapter([
            'berlioz' => ['router' => ['rewriteRequestUri' => true]],
        ]));
        $app = new HttpApp($core);

        $app->handle(
            new ServerRequest(
                'GET',
                'http://getberlioz.com/controller1/method1',
                serverParams: [
                    'REMOTE_ADDR' => '203.0.113.7',
                    'HTTP_X_FORWARDED_PREFIX' => '/app',
                ],
            )
        );

        $this->assertInstanceOf(Route::class, $app->getRoute());
        $this->assertEquals('/controller1/method1', $app->getRequest()->getUri()->getPath());
    }

    public static function provideDisabledRequestRewriting(): array
    {
        return [
            'default' => [[]],
            'explicitly disabled' => [['rewriteRequestUri' => false]],
            'prefix disabled' => [['rewriteRequestUri' => true, 'X-Forwarded-Prefix' => false]],
        ];
    }

    #[DataProvider('provideDisabledRequestRewriting')]
    public function testHandle_withForwardedPrefix_rewritingDisabled(array $options): void
    {
        $core = new Core(new FakeDefaultDirectories(), false);
        $core->getConfig()->addConfig(new ArrayAdapter(
            ['berlioz' => ['router' => $options]],
            priority: PHP_INT_MAX,
        ));
        $app = new HttpApp($core);

        $request = new ServerRequest(
            'GET',
            'http://getberlioz.com/controller1/method1?page=2',
            serverParams: [
                'REMOTE_ADDR' => '10.0.0.1',
                'HTTP_X_FORWARDED_PREFIX' => '/app',
            ],
        );
        $deprecations = [];
        $response = $this->handleWithDeprecations($app, $request, $deprecations);

        $this->assertSame(
            false === ($options['X-Forwarded-Prefix'] ?? true) ? [] : [self::REWRITE_DEPRECATION],
            $deprecations,
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertInstanceOf(Route::class, $app->getRoute());
        $this->assertSame('/controller1/method1', $app->getRequest()->getUri()->getPath());
        $this->assertSame('page=2', $app->getRequest()->getUri()->getQuery());
        $this->assertNull($app->getRequest()->getAttribute('berlioz.forwarded_prefix'));
    }

    public function testHandle()
    {
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));
        $response = $app->handle($serverRequest = new ServerRequest('GET', '/controller2/foo/method1'));

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals('ControllerTwo::methodOne', (string)$response->getBody());
        $this->assertEmpty($serverRequest->getAttributes());
        $this->assertEquals(['attribute1' => 'foo'], $app->getRequest()->getAttributes());
    }

    public static function provideMalformedJsonBodies(): array
    {
        return [
            'invalid JSON' => ['{bad'],
            'scalar root' => ['"text"'],
        ];
    }

    #[DataProvider('provideMalformedJsonBodies')]
    public function testHandle_malformedJsonBodyIsBadRequest(string $body): void
    {
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));
        $stream = new Stream();
        $stream->write($body);
        $request = new ServerRequest(
            'POST',
            '/controller1/parsed-body',
            ['Content-Type' => 'application/json'],
            body: $stream,
        );
        $previousErrorLog = ini_set('error_log', $errorLog = tempnam(sys_get_temp_dir(), 'berlioz-errors-'));

        try {
            $response = $app->handle($request);
            $this->assertSame('', file_get_contents($errorLog));
        } finally {
            ini_set('error_log', $previousErrorLog);
            unlink($errorLog);
        }

        $this->assertSame(400, $response->getStatusCode());
    }

    public function testHandle_malformedUpstreamBodyIsServerError(): void
    {
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));
        $previousErrorLog = ini_set('error_log', $errorLog = tempnam(sys_get_temp_dir(), 'berlioz-errors-'));

        try {
            $response = $app->handle(new ServerRequest('GET', '/controller1/upstream-body'));
            $this->assertStringContainsString('Cannot parse JSON contents', file_get_contents($errorLog));
        } finally {
            ini_set('error_log', $previousErrorLog);
            unlink($errorLog);
        }

        $this->assertSame(500, $response->getStatusCode());
    }

    public static function provideRequestsWithoutRewriteDeprecation(): array
    {
        return [
            'no header' => [[], ['REMOTE_ADDR' => '10.0.0.1']],
            'empty header' => [[], ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_PREFIX' => '']],
            'root prefix' => [[], ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_PREFIX' => '/']],
            'invalid prefix' => [[], ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_PREFIX' => '/app#fragment']],
            'untrusted peer' => [[], ['REMOTE_ADDR' => '203.0.113.7', 'HTTP_X_FORWARDED_PREFIX' => '/app']],
            'no peer' => [[], ['HTTP_X_FORWARDED_PREFIX' => '/app']],
            'no trusted proxies' => [
                ['trustedProxies' => []],
                ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_PREFIX' => '/app'],
            ],
            'prefix disabled' => [
                ['X-Forwarded-Prefix' => false],
                ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_PREFIX' => '/app'],
            ],
        ];
    }

    #[DataProvider('provideRequestsWithoutRewriteDeprecation')]
    public function testHandle_withoutTrustedPrefixDoesNotDeprecate(array $options, array $serverParams): void
    {
        $core = new Core(new FakeDefaultDirectories(), false);
        $core->getConfig()->addConfig(new ArrayAdapter(
            ['berlioz' => ['router' => $options]],
            priority: PHP_INT_MAX,
        ));
        $app = new HttpApp($core);
        $request = new ServerRequest('GET', '/controller1/method1', serverParams: $serverParams);
        $deprecations = [];

        $response = $this->handleWithDeprecations($app, $request, $deprecations);

        $this->assertSame([], $deprecations);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('/controller1/method1', $app->getRequest()->getUri()->getPath());
    }

    public static function provideRequestContextRewriting(): array
    {
        return ['disabled' => [false], 'enabled' => [true]];
    }

    public function testHandle_overlappingPrefixPreservesRoutingAndResponseInfo(): void
    {
        $core = new Core(new FakeDefaultDirectories(), false);
        $core->getConfig()->addConfig(new ArrayAdapter(
            ['berlioz' => ['router' => ['rewriteRequestUri' => true]]],
            priority: PHP_INT_MAX,
        ));
        $app = new HttpApp($core);
        $route = new Route('/app/articles', context: [ControllerOne::class, 'methodOne']);
        $app->getRouter()->addRoute($route);

        $response = $app->handle(new ServerRequest(
            'GET',
            'http://getberlioz.com/app/articles?page=2',
            serverParams: [
                'REMOTE_ADDR' => '10.0.0.1',
                'HTTP_X_FORWARDED_PREFIX' => '/app',
            ],
        ));

        $this->assertSame($route, $app->getRoute());
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('/app/app/articles', $app->getRouter()->generate($route));
        $this->assertSame('/app/app/articles', $app->getRequest()->getUri()->getPath());
        $this->assertSame('page=2', $app->getRequest()->getUri()->getQuery());
        $this->assertSame($response->getStatusCode(), $app->getResponseInfo()['statusCode']);
        $this->assertSame($response->getHeaders(), $app->getResponseInfo()['headers']);
    }

    public function testHandle_usesRouterSpecificResolverOptions(): void
    {
        $core = new Core(new FakeDefaultDirectories(), false);
        $core->getConfig()->addConfig(new ArrayAdapter([
            'berlioz' => [
                'proxies' => ['trusted' => ['10.0.0.1']],
                'router' => [
                    'rewriteRequestUri' => true,
                    'X-Forwarded-Prefix' => 'X-Custom-Prefix',
                    'trustedProxies' => ['192.0.2.1'],
                ],
            ],
        ], priority: PHP_INT_MAX));
        $app = new HttpApp($core);
        $router = $app->get(Router::class);
        $this->assertSame($router->getForwardedPrefixResolver(), $app->get(ForwardedPrefixResolver::class));

        foreach (['192.0.2.1' => '/custom', '10.0.0.1' => ''] as $peer => $prefix) {
            $response = $app->handle(new ServerRequest(
                'GET',
                'http://getberlioz.com/controller1/method1',
                serverParams: [
                    'REMOTE_ADDR' => $peer,
                    'HTTP_X_CUSTOM_PREFIX' => '/custom',
                    'HTTP_X_FORWARDED_PREFIX' => '/ignored',
                ],
            ));
            $this->assertSame(200, $response->getStatusCode());
            $this->assertSame($prefix . '/controller1/method1', $app->getRequest()->getUri()->getPath());
            $this->assertSame($prefix . '/controller1/method1', $router->generate($app->getRoute()));
        }
    }

    #[DataProvider('provideRequestContextRewriting')]
    public function testHandle_refreshesRouterContext(bool $rewrite): void
    {
        $originalServer = $_SERVER;
        $_SERVER['REMOTE_ADDR'] = '10.0.0.1';
        $_SERVER['HTTP_X_FORWARDED_PREFIX'] = '/global';

        try {
            $core = new Core(new FakeDefaultDirectories(), false);
            $core->getConfig()->addConfig(new ArrayAdapter(
                ['berlioz' => ['router' => ['rewriteRequestUri' => $rewrite]]],
                priority: PHP_INT_MAX,
            ));
            $app = new HttpApp($core);

            foreach (['/first', '/second', null] as $prefix) {
                $params = null === $prefix ? [] : [
                    'REMOTE_ADDR' => '10.0.0.1',
                    'HTTP_X_FORWARDED_PREFIX' => $prefix,
                ];
                $request = new ServerRequest(
                    'GET',
                    'http://getberlioz.com/controller1/method1',
                    serverParams: $params,
                );
                $deprecations = [];
                $response = $this->handleWithDeprecations($app, $request, $deprecations);

                $this->assertSame(!$rewrite && null !== $prefix ? [self::REWRITE_DEPRECATION] : [], $deprecations);

                $this->assertSame(200, $response->getStatusCode());
                $this->assertSame(
                    ($prefix ?? '') . '/controller1/method1',
                    $app->getRouter()->generate($app->getRoute()),
                );
                $this->assertSame(
                    ($rewrite ? ($prefix ?? '') : '') . '/controller1/method1',
                    $app->getRequest()->getUri()->getPath(),
                );
                $this->assertSame('/global', $_SERVER['HTTP_X_FORWARDED_PREFIX']);
            }
        } finally {
            $_SERVER = $originalServer;
        }
    }

    public function testHandle_withMiddlewaresOrdered()
    {
        AbstractMiddleware::$calls = [];
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));
        $app->handle(new ServerRequest('GET', 'https://getberlioz.com'));

        $this->assertSame(
            [
                FooMiddleware::class,
                BarMiddleware::class,
                BazMiddleware::class,
                QuxMiddleware::class,
            ],
            AbstractMiddleware::$calls,
        );
    }

    public function testPrint()
    {
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));
        $response = new Response(
            $body = 'FOO BAR',
            200,
            ['MyFirstHeader' => 'Value1', 'MySecondHeader' => ['Value2', 'Value3']],
            'Hummmm OKKK!'
        );

        $this->expectOutputString($body);
        $app->print($response);
    }

    public static function provideStatusWithLocation(): array
    {
        return [
            'ok' => [200],
            'created' => [201],
            'accepted' => [202],
            'moved permanently' => [301],
            'see other' => [303],
            'not found' => [404],
        ];
    }

    #[DataProvider('provideStatusWithLocation')]
    #[RunInSeparateProcess]
    public function testPrint_keepsStatusCodeWithLocationHeader(int $statusCode): void
    {
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));
        $response = new Response('', $statusCode, ['Location' => '/jobs/1', 'X-Foo' => 'Bar']);

        $this->assertFalse(headers_sent());
        $this->expectOutputString('');
        $app->print($response);

        $this->assertSame($statusCode, http_response_code());
    }

    public static function provideCgiStatus(): array
    {
        return [
            'FPM with Location' => [
                'fpm-fcgi', 200, ['Location' => '/jobs/1'], ['Location: /jobs/1', 'Status: 200 Custom Message'],
            ],
            'CGI without Location' => ['cgi-fcgi', 200, [], ['Status: 200 Custom Message']],
            'FPM accepted' => ['fpm-fcgi', 202, [], ['Status: 202 Custom Message']],
            'FPM with Status header' => ['fpm-fcgi', 200, ['Status' => '404 Nope'], ['Status: 200 Custom Message']],
            'Apache with Location' => ['apache2handler', 200, ['Location' => '/jobs/1'], ['Location: /jobs/1']],
        ];
    }

    #[DataProvider('provideCgiStatus')]
    #[RunInSeparateProcess]
    public function testPrint_cgiStatus(string $sapi, int $code, array $headers, array $expected): void
    {
        define('Berlioz\Http\Core\App\PHP_SAPI', $sapi);
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));
        $response = new Response('', $code, $headers, 'Custom Message');

        $app->print($response);

        $this->assertSame($code, http_response_code());
        if (null === ($emitted = $this->getEmittedHeaders())) {
            $this->markTestSkipped('Xdebug is required to inspect headers in CLI.');
        }
        $this->assertSame($expected, $emitted);
    }

    /**
     * Get headers emitted by header(), only recorded by Xdebug (CLI does not record them).
     *
     * @return string[]|null
     */
    private function getEmittedHeaders(): ?array
    {
        if (!function_exists('xdebug_info') || [] === xdebug_info('mode')) {
            return null;
        }

        return xdebug_get_headers();
    }

    #[RunInSeparateProcess]
    public function testPrint_thirdPartyResponse(): void
    {
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));
        $response = $this->createMock(ResponseInterface::class);
        $response->method('getProtocolVersion')->willReturn('1.1');
        $response->method('getStatusCode')->willReturn(202);
        $response->method('getReasonPhrase')->willReturn('Queued');
        $response->method('getHeaders')->willReturn([
            'Location' => ['/jobs/1'],
            'set-cookie' => ['a=1'],
            'Set-Cookie' => ['b=2', 'c=3'],
        ]);
        $response->method('getBody')->willReturn(new Stream());

        $this->expectOutputString('');
        $app->print($response);

        $this->assertSame(202, http_response_code());
        if (null !== ($headers = $this->getEmittedHeaders())) {
            $this->assertSame(['Location: /jobs/1', 'set-cookie: a=1', 'Set-Cookie: b=2', 'Set-Cookie: c=3'], $headers);
        }
    }

    #[RunInSeparateProcess]
    public function testPrint_nativeResponseWithSurroundingWhitespace(): void
    {
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));
        $response = new Response('FOO', 200, ['Link' => ' </a>; rel=preload', 'X-Foo' => "bar \t"]);

        $this->expectOutputString('FOO');
        $app->print($response);

        $this->assertSame(200, http_response_code());
        $this->assertSame(['Link' => ['</a>; rel=preload'], 'X-Foo' => ['bar']], $app->getResponseInfo()['headers']);
        if (null !== ($headers = $this->getEmittedHeaders())) {
            $this->assertSame(['Link: </a>; rel=preload', 'X-Foo: bar'], $headers);
        }
    }

    #[RunInSeparateProcess]
    public function testPrint_nativeResponseWithControlCharacterEmitsNothing(): void
    {
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));
        $response = new Response('FOO', 200, ['X-Foo' => "a\x01b"]);

        $this->assertSame(["a\x01b"], $response->getHeader('X-Foo'));
        $this->expectOutputString('');

        try {
            $app->print($response);
            $this->fail('Expected invalid response');
        } catch (InvalidResponseException $exception) {
            $this->assertStringContainsString('X-Foo', $exception->getMessage());
        }

        $this->assertFalse(http_response_code());
        if (null !== ($headers = $this->getEmittedHeaders())) {
            $this->assertSame([], $headers);
        }
    }

    public static function provideInvalidResponses(): array
    {
        return [
            'invalid status code' => [['getStatusCode' => 1000]],
            'invalid reason phrase' => [['getReasonPhrase' => "OK\r\nX-Injected: evil"]],
            'invalid protocol version' => [['getProtocolVersion' => "1.1 200 OK\r\nX-Injected: evil\r\n"]],
            'pseudo header' => [['getHeaders' => ['X-Foo' => ['Bar'], ':status' => ['200']]]],
            'invalid last header' => [['getHeaders' => ['X-Foo' => ['Bar'], 'Set-Cookie' => ['a=1', "b=2\n"]]]],
        ];
    }

    #[DataProvider('provideInvalidResponses')]
    #[RunInSeparateProcess]
    public function testPrint_invalidResponseEmitsNothing(array $invalid): void
    {
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));
        $response = $this->createMock(ResponseInterface::class);
        $values = array_replace(
            [
                'getProtocolVersion' => '1.1',
                'getStatusCode' => 200,
                'getReasonPhrase' => 'OK',
                'getHeaders' => ['X-Foo' => ['Bar']],
            ],
            $invalid,
        );
        foreach ($values as $method => $value) {
            $response->method($method)->willReturn($value);
        }
        $response->expects($this->never())->method('getBody');

        $this->expectOutputString('VALID');

        try {
            $app->print($response);
            $this->fail('Expected invalid response');
        } catch (InvalidResponseException) {
        }

        $this->assertFalse(http_response_code());
        $this->assertNull($app->getResponseInfo());
        if (null !== ($headers = $this->getEmittedHeaders())) {
            $this->assertSame([], $headers);
        }

        // Application remains printable
        $app->print(new Response('VALID', 503));
        $this->assertSame(503, http_response_code());
    }

    public function testResponseInfo_afterMiddlewareWithoutAccessingBody(): void
    {
        $core = new Core(new FakeDefaultDirectories(), false);
        $response = $this->createMock(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn(202);
        $response->method('getReasonPhrase')->willReturn('Queued');
        $response->method('getProtocolVersion')->willReturn('2');
        $response->method('getHeaders')->willReturn(['Set-Cookie' => ['a=1', 'b=2']]);
        $response->expects($this->never())->method('getBody');
        $middleware = $this->createMock(MiddlewareInterface::class);
        $middleware->method('process')->willReturn($response);
        $core->getConfig()->addConfig(new ArrayAdapter([
            'berlioz' => ['http' => ['middlewares' => [-1000 => $middleware]]],
        ]));
        $app = new HttpApp($core);

        $this->assertNull($app->getResponseInfo());
        $this->assertSame($response, $app->handle(new ServerRequest('GET', '/unknown')));
        $this->assertSame([
            'statusCode' => 202,
            'reasonPhrase' => 'Queued',
            'protocolVersion' => '2',
            'headers' => ['Set-Cookie' => ['a=1', 'b=2']],
        ], $app->getResponseInfo());
    }

    public function testResponseInfo_errorResponse(): void
    {
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));
        $response = $app->handle(new ServerRequest('GET', '/unknown'));

        $this->assertSame(404, $app->getResponseInfo()['statusCode']);
        $this->assertSame($response->getReasonPhrase(), $app->getResponseInfo()['reasonPhrase']);
    }

    public function testResponseInfo_resetBeforeRoutingFailure(): void
    {
        $app = $this->getMockBuilder(HttpApp::class)
            ->setConstructorArgs([new Core(new FakeDefaultDirectories(), false)])
            ->onlyMethods(['findRoute'])
            ->getMock();
        $app->method('findRoute')->willThrowException(new RuntimeException('Routing failed'));
        $this->expectOutputString('');
        $app->print(new Response('', 201));
        $this->assertSame(201, $app->getResponseInfo()['statusCode']);

        try {
            $app->handle(new ServerRequest('GET', '/'));
            $this->fail('Expected routing failure');
        } catch (RuntimeException $exception) {
            $this->assertSame('Routing failed', $exception->getMessage());
        }
        $this->assertNull($app->getResponseInfo());
    }

    public function testResponseInfo_printAndSnapshot(): void
    {
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));
        $app->getDebug()->setEnabled(true);
        $response = $app->handle(new ServerRequest('GET', '/controller1/method1'));
        $response = $response->withStatus(201, 'Custom <Created>')
            ->withHeader('Set-Cookie', ['a=1', 'b=2'])
            ->withHeader('Content-Type', 'application/json');
        $body = (string)$response->getBody();
        $this->expectOutputString($body);
        $app->print($response);

        $section = new RouterSection($app);
        $section->snap($app->getDebug());
        $section = unserialize(serialize($section));
        $this->assertSame($app->getResponseInfo(), $section->getResponseInfo());
        $this->assertSame(201, $section->getResponseInfo()['statusCode']);
        $this->assertSame(
            [$app->getDebug()->getUniqid()],
            $section->getResponseInfo()['headers']['X-Berlioz-Debug'],
        );

        $loader = new FilesystemLoader();
        $loader->addPath(__DIR__ . '/../../../../src/Http/Core/resources', 'Berlioz-HttpCore');
        $twig = new Environment($loader, ['strict_variables' => true]);
        $template = $twig->load($section->getTemplateName());
        $html = $template->renderBlock('main', ['section' => $section]);
        $this->assertStringContainsString('HTTP/1.1 201 Custom &lt;Created&gt;', $html);
        $this->assertStringContainsString("Set-Cookie: a=1\nSet-Cookie: b=2\n", $html);
        $this->assertStringContainsString('Content-Type: application/json', $html);
        $this->assertStringContainsString('201 Custom &lt;Created&gt;', $template->renderBlock('widget', [
            'section' => $section,
        ]));

        $section->__unserialize([]);
        $this->assertNull($section->getResponseInfo());
        $this->assertStringContainsString(
            'No response captured.',
            $template->renderBlock('main', ['section' => $section]),
        );
    }

    public function testPrint_alreadyPrinted()
    {
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));
        $app->setPrinted(true);
        $response = new Response(
            'FOO BAR',
            200,
            ['MyFirstHeader' => 'Value1', 'MySecondHeader' => ['Value2', 'Value3']],
            'Hummmm OKKK!'
        );

        $this->expectOutputString('');
        $app->print($response);
    }

    #[RunInSeparateProcess]
    public function testPrint_finishRequest(): void
    {
        require_once __DIR__ . '/fastcgi_finish_request.php';

        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));

        $this->expectOutputString('FOO');
        $app->print(new Response('FOO'));

        $this->assertSame(1, $GLOBALS['berlioz_test_fastcgi_finish_request'] ?? 0);
    }

    #[RunInSeparateProcess]
    public function testPrint_finishRequestDisabled(): void
    {
        require_once __DIR__ . '/fastcgi_finish_request.php';

        $core = new Core(new FakeDefaultDirectories(), false);
        $core->getConfig()->addConfig(new ArrayAdapter(
            ['berlioz' => ['http' => ['finish_request' => false]]],
            priority: PHP_INT_MAX,
        ));
        $app = new HttpApp($core);

        $this->expectOutputString('FOO');
        $app->print(new Response('FOO'));

        $this->assertSame(0, $GLOBALS['berlioz_test_fastcgi_finish_request'] ?? 0);
    }

    public function testPrint_debugMarksResponseSent(): void
    {
        $core = new Core(new FakeDefaultDirectories(), false);
        $app = new HttpApp($core);
        $app->getDebug()->setEnabled(true);
        $loader = new SnapshotLoader($core->getFilesystem(), $core->getConfig());

        $this->expectOutputString('FOO');
        $app->print(new Response('FOO'));

        $this->assertNotNull($app->getDebug()->getResponseSentTime());
        $this->assertSame(SnapshotStatus::PENDING, $loader->status($app->getDebug()->getUniqid()));
        $this->assertSame(
            $app->getDebug()->getResponseTime(),
            $loader->getPending($app->getDebug()->getUniqid())['responseTime'],
        );

        // Final snapshot save replaces the marker
        $loader->save($app->getDebug()->getSnapshot());
        $this->assertSame(SnapshotStatus::READY, $loader->status($app->getDebug()->getUniqid()));
    }

    public function testPrint_debugDisabledNoMarker(): void
    {
        $core = new Core(new FakeDefaultDirectories(), false);
        $app = new HttpApp($core);
        $loader = new SnapshotLoader($core->getFilesystem(), $core->getConfig());

        $this->expectOutputString('FOO');
        $app->print(new Response('FOO'));

        $this->assertNull($app->getDebug()->getResponseSentTime());
        $this->assertNull($loader->getPending($app->getDebug()->getUniqid()));
    }

    public function testTerminate(): void
    {
        $core = new Core(new FakeDefaultDirectories(), false);
        $app = new HttpApp($core);
        $events = [];
        $core->getEventDispatcher()->addEventListener(
            TerminateEvent::class,
            function (TerminateEvent $event) use (&$events): void {
                $events[] = $event;
            }
        );

        $response = $app->handle(new ServerRequest('GET', '/controller1/method1'));
        $this->expectOutputString((string)$response->getBody());
        $app->print($response);
        $app->terminate();

        $this->assertCount(1, $events);
        $this->assertInstanceOf(HttpTerminateEvent::class, $events[0]);
        $this->assertSame($app, $events[0]->getApp());
        $this->assertSame($app->getRequest(), $events[0]->getRequest());
        $this->assertSame('/controller1/method1', $events[0]->getRequest()->getUri()->getPath());
        $this->assertSame($app->getResponseInfo(), $events[0]->getResponseInfo());
        $this->assertSame(200, $events[0]->getResponseInfo()['statusCode']);
    }

    public function testTerminate_withoutPrint(): void
    {
        $core = new Core(new FakeDefaultDirectories(), false);
        $app = new HttpApp($core);
        $events = [];
        $core->getEventDispatcher()->addEventListener(
            HttpTerminateEvent::class,
            function (HttpTerminateEvent $event) use (&$events): void {
                $events[] = $event;
            }
        );

        $app->terminate();

        $this->assertCount(1, $events);
        $this->assertNull($events[0]->getRequest());
        $this->assertNull($events[0]->getResponseInfo());
    }

    #[RunInSeparateProcess]
    public function testTerminate_closesSession(): void
    {
        ini_set('session.use_cookies', '0');
        ini_set('session.cache_limiter', '');
        session_save_path(sys_get_temp_dir());
        session_start();
        $this->assertSame(PHP_SESSION_ACTIVE, session_status());

        $core = new Core(new FakeDefaultDirectories(), false);
        $app = new HttpApp($core);
        $sessionStatus = null;
        $core->getEventDispatcher()->addEventListener(
            TerminateEvent::class,
            function () use (&$sessionStatus): void {
                $sessionStatus = session_status();
            }
        );

        $app->terminate();

        $this->assertSame(PHP_SESSION_NONE, $sessionStatus);
        $this->assertSame(PHP_SESSION_NONE, session_status());
    }

    public function testPrint_streamNotSeekable()
    {
        $app = new HttpApp(new Core(new FakeDefaultDirectories(), false));
        $response = new Response(
            popen('echo FOO BAR', 'r'),
            200,
            ['MyFirstHeader' => 'Value1', 'MySecondHeader' => ['Value2', 'Value3']],
            'Hummmm OKKK!'
        );

        $this->expectOutputString("FOO BAR\n");
        $app->print($response);
    }
}
