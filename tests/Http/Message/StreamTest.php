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

namespace Berlioz\Http\Message\Tests;

use Berlioz\Http\Message\HttpFactory;
use Berlioz\Http\Message\Stream;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class StreamTest extends TestCase
{
    public function testEof()
    {
        $stream = new Stream(fopen(__DIR__ . '/test.txt', 'r+'));
        $this->assertFalse($stream->eof());
        $stream->read($stream->getSize() + 1);
        $this->assertTrue($stream->eof());
    }

    public function testRead()
    {
        $stream = new Stream(fopen($file = __DIR__ . '/test.txt', 'r+'));

        $this->assertEquals(
            substr(file_get_contents($file), 0, 5),
            $stream->read(5)
        );
    }

    public function testWrite()
    {
        $stream = new Stream(tmpfile());

        $this->assertEquals(4, $stream->write('Test'));
        $this->assertEquals(4, $stream->getSize());
        $this->assertEquals(9, $stream->write('Test é a'));
        $this->assertEquals(13, $stream->getSize());
    }

    public function testWriteFail()
    {
        $stream = new Stream(fopen(__DIR__ . '/test.txt', 'r'));

        $this->expectException(RuntimeException::class);
        $stream->write('Test');
    }

    public function testGetMetadata()
    {
        $stream = new Stream($resource = fopen(__DIR__ . '/test.txt', 'r'));
        $this->assertEquals(stream_get_meta_data($resource), $stream->getMetadata());
    }

    public function testContents()
    {
        $stream = new Stream(fopen($file = __DIR__ . '/test.txt', 'r+'));

        $this->assertEquals(file_get_contents($file), (string)$stream);
        $this->assertEquals(file_get_contents($file), $stream->getContents());
    }

    public function testGetContentsConsumesOnlyRemainingBytes(): void
    {
        $stream = (new HttpFactory())->createStream('abcdef');
        $this->assertSame('ab', $stream->read(2));
        $this->assertSame('abcdef', (string)$stream);
        $this->assertSame('cdef', $stream->getContents());
        $this->assertSame(6, $stream->tell());
        $this->assertSame('', $stream->getContents());
        $this->assertSame('abcdef', (string)$stream);
    }

    public function testGetContentsAfterWrite(): void
    {
        $stream = new Stream();
        $stream->write('x');

        $this->assertSame('', $stream->getContents());
        $this->assertSame('x', (string)$stream);
        $stream->rewind();
        $this->assertSame('x', $stream->getContents());
    }

    public function testOneWayStreamConsumesOnlyAvailableBytes(): void
    {
        [$reader, $writer] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        fwrite($writer, 'abcdef');
        fclose($writer);
        $stream = new Stream($reader);

        $this->assertFalse($stream->isSeekable());
        $this->assertSame('ab', $stream->read(2));
        $this->assertSame('cdef', (string)$stream);
        $this->assertSame('', $stream->getContents());
    }

    public function testIsWritable()
    {
        $stream = new Stream(fopen(__DIR__ . '/test.txt', 'r'));
        $this->assertFalse($stream->isWritable());

        $stream = new Stream(fopen(__DIR__ . '/test.txt', 'r+'));
        $this->assertTrue($stream->isWritable());
    }

    public function testIsReadable()
    {
        $stream = new Stream(fopen(__DIR__ . '/test.txt', 'a'));
        $this->assertFalse($stream->isReadable());

        $stream = new Stream(fopen(__DIR__ . '/test.txt', 'a+'));
        $this->assertTrue($stream->isReadable());
    }

    public function testClose()
    {
        $stream = new Stream(fopen(__DIR__ . '/test.txt', 'r+'));
        $stream->close();
        $this->assertFalse($stream->isSeekable());
    }

    public function testDetach()
    {
        $stream = new Stream($resource = fopen(__DIR__ . '/test.txt', 'r+'));
        $detachedResource = $stream->detach();

        $this->assertFalse($stream->isSeekable());
        $this->assertSame($resource, $detachedResource);
    }

    public function testGetSize()
    {
        $stream = new Stream(fopen(__DIR__ . '/test.txt', 'r'));

        $this->assertSame(filesize(__DIR__ . '/test.txt'), $stream->getSize());
    }

    public function testGetSize_socket()
    {
        [$reader, $writer] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        fwrite($writer, 'payload');
        fclose($writer);
        $stream = new Stream($reader);

        $this->assertNull($stream->getSize());
        $this->assertSame('payload', $stream->getContents());
    }

    public function testGetSize_pipe()
    {
        $process = proc_open([PHP_BINARY, '-r', 'echo "payload";'], [1 => ['pipe', 'w']], $pipes);
        $stream = new Stream($pipes[1]);

        $this->assertNull($stream->getSize());
        $this->assertSame('payload', $stream->read(8192));

        $stream->close();
        proc_close($process);
    }

    public function testGetSize_characterDevice()
    {
        $stream = new Stream(fopen('/dev/null', 'r'));

        $this->assertNull($stream->getSize());
    }

    public function testTellSeekRewind()
    {
        $stream = new Stream($resource = fopen(__DIR__ . '/test.txt', 'r+'));

        $this->assertTrue($stream->isSeekable());
        $this->assertEquals(ftell($resource), $stream->tell());

        fseek($resource, 2);
        $this->assertEquals(2, $stream->tell());

        $stream->seek(6);
        $this->assertEquals(6, ftell($resource));
        $this->assertEquals(ftell($resource), $stream->tell());

        $stream->rewind();
        $this->assertEquals(0, ftell($resource));
    }
}
