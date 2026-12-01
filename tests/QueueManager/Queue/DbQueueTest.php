<?php
/*
 * This file is part of Berlioz framework.
 *
 * @license   https://opensource.org/licenses/MIT MIT License
 * @copyright 2024 Ronan GIRON
 * @author    Ronan GIRON <https://github.com/ElGigi>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code, to the root.
 */

declare(strict_types=1);

namespace Berlioz\QueueManager\Tests\Queue;

use Berlioz\QueueManager\Job\JobDescriptor;
use Berlioz\QueueManager\Queue\DbQueue;
use Berlioz\QueueManager\Queue\MonitorableQueueInterface;
use Berlioz\QueueManager\Queue\QueueInterface;
use Berlioz\QueueManager\RateLimiter\NullRateLimiter;
use Berlioz\QueueManager\RateLimiter\RateLimiterInterface;
use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use Hector\Connection\Connection;
use Hector\Connection\Driver\DriverInfo;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

#[RequiresPhpExtension('pdo_sqlite')]
#[RequiresMethod(Connection::class, '__construct')]
class DbQueueTest extends QueueTestCase
{
    public static function newQueue(RateLimiterInterface $limiter = new NullRateLimiter()): QueueInterface
    {
        $connection = new Connection('sqlite::memory:');
        $connection->execute(file_get_contents(__DIR__ . '/schema-jobs-sqlite.sql'));

        return new DbQueue(
            connection: $connection,
            name: 'default',
            limiter: $limiter,
        );
    }

    public function testMonitorableStats(): void
    {
        $queue = static::newQueue();
        $this->assertInstanceOf(MonitorableQueueInterface::class, $queue);

        $queue->push(new JobDescriptor('test', ['foo' => 'value']));
        $queue->push(new JobDescriptor('test', ['foo' => 'value']), 3);

        sleep(1);

        $this->assertSame(1, $queue->size());
        $this->assertNotNull($queue->waitTime());
        $this->assertGreaterThanOrEqual(1, $queue->waitTime());
        $this->assertSame(1, $queue->delayed());
    }

    public function testPushStoresTheSameInstantAcrossTimezones(): void
    {
        $connection = new Connection('sqlite::memory:');
        $connection->execute(file_get_contents(__DIR__ . '/schema-jobs-sqlite.sql'));
        $queue = new DbQueue($connection);
        $originalTimezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Paris');

        try {
            $availableAt = new DateTimeImmutable('tomorrow noon');
            foreach (['Europe/Paris', 'UTC', 'Asia/Tokyo'] as $timezone) {
                $delay = DateTime::createFromImmutable($availableAt)->setTimezone(new DateTimeZone($timezone));
                $id = $queue->push(new JobDescriptor('test', []), $delay);
                $row = $connection->fetchOne('SELECT availability_time FROM queue_jobs WHERE job_id = ?', [$id]);

                $this->assertSame($availableAt->format('Y-m-d H:i:s'), $row['availability_time']);
                $this->assertSame($timezone, $delay->getTimezone()->getName());
            }

            $this->assertSame(0, $queue->size());
            $this->assertSame(3, $queue->delayed());
        } finally {
            date_default_timezone_set($originalTimezone);
        }
    }

    public function testWaitTimeUsesAvailabilityTime(): void
    {
        /** @var DbQueue $queue */
        $queue = static::newQueue();

        $queue->push(new JobDescriptor('delayed', ['foo' => 'value']), 5);

        sleep(1);

        $queue->push(new JobDescriptor('ready', ['foo' => 'value']));

        sleep(1);

        $this->assertLessThanOrEqual(2, $queue->waitTime());
    }

    public function testConsumeOrdersByAvailabilityTimeThenJobId(): void
    {
        /** @var DbQueue $queue */
        $queue = static::newQueue();

        $firstJobId = $queue->push(new JobDescriptor('first', ['foo' => 'value']), 3);
        $secondJobId = $queue->push(new JobDescriptor('second', ['foo' => 'value']), 1);

        sleep(2);

        $job = $queue->consume();

        $this->assertNotNull($job);
        $this->assertSame($secondJobId, $job->getId());
        $this->assertSame('second', $job->getName());
        $this->assertNotSame($firstJobId, $job->getId());
    }

    public function testConsumeLocksWithSkipLocked(): void
    {
        $statements = [];
        $connection = $this->createMock(Connection::class);
        $connection->method('inTransaction')->willReturn(false);
        $connection->method('getDriverInfo')->willReturn(new DriverInfo('mysql', '8.4.0'));
        $connection
            ->method('fetchOne')
            ->willReturnCallback(function (string $statement) use (&$statements): ?array {
                $statements[] = $statement;
                return null;
            });

        $queue = new DbQueue(connection: $connection);

        $this->assertNull($queue->consume());
        $this->assertCount(1, $statements);
        $this->assertStringEndsWith(' FOR UPDATE SKIP LOCKED', $statements[0]);
    }

    public function testGetRetryTime(): void
    {
        $this->assertSame(30, static::newQueue()->getRetryTime());
        $this->assertSame(10, (new DbQueue(new Connection('sqlite::memory:'), retryTime: 10))->getRetryTime());
    }
}
