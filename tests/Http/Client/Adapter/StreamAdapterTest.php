<?php
/*
 * This file is part of Berlioz framework.
 *
 * @license   https://opensource.org/licenses/MIT MIT License
 * @copyright 2026 Ronan GIRON
 * @author    Ronan GIRON <https://github.com/ElGigi>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code, to the root.
 */

declare(strict_types=1);

namespace Berlioz\Http\Client\Tests\Adapter;

use Berlioz\Http\Client\Adapter\StreamAdapter;
use Berlioz\Http\Client\Exception\NetworkException;
use Berlioz\Http\Client\Tests\PhpServerTrait;
use Berlioz\Http\Message\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StreamAdapterTest extends TestCase
{
    use PhpServerTrait;

    public function testSendRequest_timings(): void
    {
        $adapter = new StreamAdapter(timeout: 10);
        $request = new Request('GET', 'http://localhost:8080/request.php?sleep=1');

        $startedAt = hrtime(true);
        $response = $adapter->sendRequest($request);
        $elapsedMs = (hrtime(true) - $startedAt) / 1_000_000;

        $this->assertSame(200, $response->getStatusCode());
        $timings = $adapter->getTimings();
        $this->assertNotNull($timings);
        $this->assertNotNull($timings->getConnect());
        $phases = [$timings->getConnect(), $timings->getSend(), $timings->getWait(), $timings->getReceive()];
        foreach ($phases as $phase) {
            $this->assertGreaterThanOrEqual(0, $phase);
        }

        // The server sleeps one second before sending its response.
        $this->assertGreaterThanOrEqual(1000, $timings->getTotal());
        $this->assertLessThanOrEqual($elapsedMs, $timings->getTotal());
        $this->assertEqualsWithDelta($timings->getTotal(), array_sum($phases), 0.000001);
    }

    public static function provideTimeoutScenarios(): array
    {
        return ['fresh adapter' => [false], 'after success' => [true]];
    }

    #[DataProvider('provideTimeoutScenarios')]
    public function testSendRequest_timeoutTimings(bool $afterSuccess): void
    {
        $adapter = new StreamAdapter(timeout: 1);
        if ($afterSuccess) {
            $adapter->sendRequest(new Request('GET', 'http://localhost:8080/request.php'));
            $this->assertNotNull($adapter->getTimings());
        }
        $previous = $adapter->getTimings();

        // The socket accepts connections but never sends response headers.
        $listener = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertIsResource($listener);
        try {
            $adapter->sendRequest(new Request('GET', 'http://' . stream_socket_get_name($listener, false)));
            $this->fail('Expected a timeout while reading the response headers');
        } catch (NetworkException) {
            $timings = $adapter->getTimings();
            $this->assertNotNull($timings);
            $this->assertNotSame($previous, $timings);
            $this->assertGreaterThanOrEqual(990, $timings->getTotal());
            $this->assertNotNull($timings->getConnect());
            $this->assertGreaterThanOrEqual(0, $timings->getConnect());
            $this->assertGreaterThanOrEqual(0, $timings->getSend());
            $this->assertSame(-1.0, $timings->getWait());
            $this->assertSame(-1.0, $timings->getReceive());
        } finally {
            fclose($listener);
        }
    }

    public function testSendRequest_connectFailureTimings(): void
    {
        $adapter = new StreamAdapter();
        // Reserve the port without listening so the connection is refused.
        $socket = stream_socket_server('tcp://127.0.0.1:0', flags: STREAM_SERVER_BIND);
        $this->assertIsResource($socket);
        try {
            $adapter->sendRequest(new Request('GET', 'http://' . stream_socket_get_name($socket, false)));
            $this->fail('Expected a refused connection');
        } catch (NetworkException) {
            $timings = $adapter->getTimings();
            $this->assertNotNull($timings);
            $this->assertGreaterThanOrEqual(0, $timings->getTotal());
            $this->assertNull($timings->getConnect());
            $this->assertSame(-1.0, $timings->getSend());
            $this->assertSame(-1.0, $timings->getWait());
            $this->assertSame(-1.0, $timings->getReceive());
        } finally {
            fclose($socket);
        }
    }
}
