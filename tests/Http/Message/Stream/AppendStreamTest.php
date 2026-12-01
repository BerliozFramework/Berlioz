<?php
/*
 * This file is part of Berlioz framework.
 *
 * @license   https://opensource.org/licenses/MIT MIT License
 * @copyright 2022 Ronan GIRON
 * @author    Ronan GIRON <https://github.com/ElGigi>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code, to the root.
 */

declare(strict_types=1);

namespace Berlioz\Http\Message\Tests\Stream;

use Berlioz\Http\Message\Stream;
use Berlioz\Http\Message\Stream\AppendStream;
use Berlioz\Http\Message\Stream\MemoryStream;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

class AppendStreamTest extends TestCase
{
    public function testAddStream()
    {
        $append = new AppendStream();

        $this->assertEquals('', $append->getContents());

        $append->addStream(new MemoryStream('Foo'), new MemoryStream('Bar'));

        $this->assertEquals('FooBar', $append->getContents());
    }

    public function testGetContentsAfterSeekingPastFirstStream(): void
    {
        $append = new AppendStream([new MemoryStream('Foo'), new MemoryStream('Bar')]);
        $append->seek(4);
        $this->assertSame('ar', $append->getContents());
        $this->assertSame(6, $append->tell());
        $this->assertTrue($append->eof());
        $this->assertSame('', $append->getContents());
        $this->assertSame('FooBar', (string)$append);
    }

    public function testGetContents()
    {
        $append = new AppendStream([new MemoryStream('Foo'), new MemoryStream('Bar')]);

        $this->assertEquals('FooBar', $append->getContents());
    }

    public function testToString()
    {
        $append = new AppendStream([new MemoryStream('Foo'), new MemoryStream('Bar')]);

        $this->assertEquals($append->getContents(), $append->__toString());
        $this->assertEquals('FooBar', $append->__toString());
    }

    public function testDetach()
    {
        $append = new AppendStream([
            new MemoryStream('Foo'),
            new MemoryStream('Bar'),
        ]);

        $this->assertTrue($append->isReadable());
        $this->assertNull($append->detach());
        $this->assertFalse($append->isReadable());
    }

    public function testIsSeekable()
    {
        $append = new AppendStream([new MemoryStream('Foo'), new MemoryStream('Bar')]);

        $this->assertTrue($append->isSeekable());
    }

    public function testIsSeekable_false()
    {
        $stream = new MemoryStream('Foo');
        $stream->detach();
        $append = new AppendStream([$stream, new MemoryStream('Bar')]);

        $this->assertFalse($append->isSeekable());
    }

    public function testIsSeekable_nestedStream()
    {
        $inner = new AppendStream();
        $outer = new AppendStream([new MemoryStream('Foo'), $inner]);

        $this->assertTrue($outer->isSeekable());

        $inner->addStream($this->createNonSeekableStream('Bar'));

        $this->assertFalse($inner->isSeekable());
        $this->assertFalse($outer->isSeekable());
    }

    public function testIsWritable()
    {
        $append = new AppendStream();

        $this->assertFalse($append->isWritable());
    }

    public function testIsReadable()
    {
        $append = new AppendStream([
            new MemoryStream('Foo'),
            new MemoryStream('Bar'),
        ]);

        $this->assertTrue($append->isReadable());
    }

    public function testIsReadable_false()
    {
        $stream = new MemoryStream('Foo');
        $stream->detach();
        $append = new AppendStream([$stream, new MemoryStream('Bar')]);

        $this->assertFalse($append->isReadable());
    }

    public function testGetMetaData()
    {
        $append = new AppendStream([
            new MemoryStream('FooBar'),
            new MemoryStream('BazQux'),
        ]);

        $this->assertSame([], $append->getMetadata());
        $this->assertSame(null, $append->getMetadata('FOO'));
    }

    public function testClose()
    {
        $append = new AppendStream([
            new MemoryStream('Foo'),
            new MemoryStream('Bar'),
        ]);

        $this->assertTrue($append->isReadable());
        $append->close();
        $this->assertFalse($append->isReadable());
    }

    public function testGetSize()
    {
        $append = new AppendStream([
            new MemoryStream('Foo'),
            new MemoryStream('Bar'),
        ]);

        $this->assertEquals(6, $append->getSize());
    }

    public function testGetSize_false()
    {
        $stream = new MemoryStream('Foo');
        $stream->detach();
        $append = new AppendStream([$stream, new MemoryStream('Bar')]);

        $this->assertNull($append->getSize());
    }

    public function testGetSize_nonSeekable()
    {
        [$reader, $writer] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        fwrite($writer, 'Bar');
        fclose($writer);
        $append = new AppendStream([new MemoryStream('Foo'), new Stream($reader)]);

        $this->assertNull($append->getSize());
    }

    public function testTell()
    {
        $append = new AppendStream([
            new MemoryStream('FooBar'),
            new MemoryStream('BazQux'),
        ]);

        $this->assertEquals(0, $append->tell());
        $this->assertEquals('Fo', $append->read(2));
        $this->assertEquals(2, $append->tell());
        $this->assertEquals('oBa', $append->read(3));
        $this->assertEquals(5, $append->tell());
        $this->assertEquals('rBazQux', $append->read(10));
        $this->assertEquals(12, $append->tell());
    }

    public function testTell_failed()
    {
        $this->expectException(RuntimeException::class);

        $append = new AppendStream([
            $stream = new MemoryStream('FooBar'),
            new MemoryStream('BazQux'),
        ]);
        $stream->detach();
        $append->tell();
    }

    public function testEof()
    {
        $append = new AppendStream([
            new MemoryStream('FooBar'),
            new MemoryStream('BazQux'),
        ]);

        $this->assertFalse($append->eof());
        $this->assertEquals('FooBarBazQux', $append->read(12));
        $this->assertFalse($append->eof());
        $append->read(1);
        $this->assertTrue($append->eof());
    }

    public function testEof_failed()
    {
        $append = new AppendStream([
            $stream = new MemoryStream('FooBar'),
            new MemoryStream('BazQux'),
        ]);
        $stream->detach();

        $this->assertFalse($append->eof());
    }

    public function testSeek_set()
    {
        $append = new AppendStream([
            new MemoryStream('FooBar'),
            new MemoryStream('BazQux'),
        ]);

        $this->assertEquals(0, $append->tell());
        $this->assertEquals('Foo', $append->read(3));
        $this->assertEquals(3, $append->tell());

        $append->seek(9, SEEK_SET);

        $this->assertEquals('Qux', $append->read(3));

        $append->seek(3, SEEK_SET);

        $this->assertEquals('Bar', $append->read(3));
    }

    public function testSeek_set_failed()
    {
        $this->expectException(RuntimeException::class);

        $append = new AppendStream([
            $stream = new MemoryStream('FooBar'),
            new MemoryStream('BazQux'),
        ]);
        $stream->detach();

        $append->seek(9, SEEK_SET);
    }

    public function testSeek_end()
    {
        $this->expectException(RuntimeException::class);

        $append = new AppendStream([
            new MemoryStream('FooBar'),
            new MemoryStream('BazQux'),
        ]);

        $append->seek(3, SEEK_END);
    }

    public function testSeek_cur()
    {
        $this->expectException(RuntimeException::class);

        $append = new AppendStream([
            new MemoryStream('FooBar'),
            new MemoryStream('BazQux'),
        ]);

        $append->seek(3, SEEK_CUR);
    }

    public function testRewind()
    {
        $append = new AppendStream([
            new MemoryStream('FooBar'),
            new MemoryStream('BazQux'),
        ]);

        $this->assertEquals(0, $append->tell());
        $this->assertEquals('FooBarBaz', $append->read(9));
        $this->assertEquals(9, $append->tell());

        $append->rewind();

        $this->assertEquals(0, $append->tell());
        $this->assertEquals('Foo', $append->read(3));
    }

    public function testRewind_failed()
    {
        $this->expectException(RuntimeException::class);

        $append = new AppendStream([
            $stream = new MemoryStream('FooBar'),
            new MemoryStream('BazQux'),
        ]);
        $stream->detach();

        $append->rewind();
    }

    public function testRewind_nestedNonSeekableStream()
    {
        $inner = new AppendStream();
        $outer = new AppendStream([new MemoryStream('Foo'), $inner]);
        $inner->addStream($this->createNonSeekableStream('Bar'));
        $outer->read(2);

        try {
            $outer->rewind();
            $this->fail('A stream with a non-seekable stream must not be rewound');
        } catch (RuntimeException) {
        }

        $this->assertEquals(2, $outer->tell());
        $this->assertEquals('o', $outer->read(1));
    }

    public function testSeek_nestedNonSeekableStream()
    {
        $this->expectException(RuntimeException::class);

        $inner = new AppendStream();
        $outer = new AppendStream([new MemoryStream('Foo'), $inner]);
        $inner->addStream($this->createNonSeekableStream('Bar'));

        $outer->seek(1);
    }

    public function testWrite()
    {
        $this->expectException(RuntimeException::class);

        $append = new AppendStream([
            new MemoryStream('FooBar'),
            new MemoryStream('BazQux'),
        ]);
        $append->write('test');
    }

    public function testRead()
    {
        $append = new AppendStream([
            new MemoryStream('FooBar'),
            new MemoryStream('BazQux'),
        ]);

        $this->assertEquals('Foo', $append->read(3));
        $this->assertEquals('Bar', $append->read(3));
        $this->assertEquals('Baz', $append->read(3));
        $this->assertEquals('Qux', $append->read(3));
        $this->assertEquals('', $append->read(3));
    }

    public function testRead_nonSeekableStream()
    {
        [$reader, $writer] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        fwrite($writer, 'Bar');
        fclose($writer);
        $append = new AppendStream([new MemoryStream('Foo'), new Stream($reader)]);

        $this->assertFalse($append->isSeekable());
        $this->assertEquals('FooBar', $append->read(10));
        $this->assertEquals(6, $append->tell());
        $this->assertTrue($append->eof());
        $this->assertEquals('', $append->read(1));
    }

    public function testRead_emptyStreams()
    {
        $append = new AppendStream([
            new MemoryStream(''),
            new MemoryStream('Foo'),
            new MemoryStream(''),
            new MemoryStream('Bar'),
            new MemoryStream(''),
        ]);

        $this->assertEquals('FooB', $append->read(4));
        $this->assertFalse($append->eof());
        $this->assertEquals('ar', $append->read(4));
        $this->assertEquals(6, $append->tell());
        $this->assertTrue($append->eof());
    }

    public function testRead_noStream()
    {
        $append = new AppendStream();

        $this->assertTrue($append->eof());
        $this->assertEquals('', $append->read(1));
        $this->assertEquals(0, $append->tell());
    }

    public function testRead_byChunk()
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('isSeekable')->willReturn(false);
        $stream->method('isReadable')->willReturn(true);
        $stream->method('eof')->willReturn(true);
        $stream
            ->expects($this->once())
            ->method('read')
            ->with(8192)
            ->willReturn('FooBar');
        $append = new AppendStream([$stream]);

        $this->assertEquals('FooBar', $append->read(8192));
        $this->assertEquals(6, $append->tell());
    }

    public function testRead_noDataAvailable()
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('isSeekable')->willReturn(false);
        $stream->method('isReadable')->willReturn(true);
        $stream->method('eof')->willReturn(false);
        $stream
            ->expects($this->once())
            ->method('read')
            ->with(10)
            ->willReturn('');
        $append = new AppendStream([$stream, new MemoryStream('Foo')]);

        $this->assertEquals('', $append->read(10));
        $this->assertFalse($append->eof());
        $this->assertEquals(0, $append->tell());
    }

    public function testRead_afterSeekBeyondSize()
    {
        $append = new AppendStream([new MemoryStream('Foo'), new MemoryStream('Bar')]);
        $append->seek(10);

        $this->assertTrue($append->eof());
        $this->assertEquals('', $append->read(1));
        $this->assertEquals(6, $append->tell());
    }

    public function testRead_failed()
    {
        $this->expectException(RuntimeException::class);

        $append = new AppendStream([
            $stream = new MemoryStream('FooBar'),
            new MemoryStream('BazQux'),
        ]);
        $stream->detach();

        $append->read(3);
    }

    private function createNonSeekableStream(string $contents): Stream
    {
        [$reader, $writer] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        fwrite($writer, $contents);
        fclose($writer);

        return new Stream($reader);
    }
}
