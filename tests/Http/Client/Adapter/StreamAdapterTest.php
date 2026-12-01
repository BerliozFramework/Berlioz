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
use Berlioz\Http\Client\Tests\PhpServerTrait;
use Berlioz\Http\Message\Request;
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
}
