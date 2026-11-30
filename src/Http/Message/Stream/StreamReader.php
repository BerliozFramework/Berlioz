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

namespace Berlioz\Http\Message\Stream;

use Psr\Http\Message\StreamInterface;

/** @internal */
final class StreamReader
{
    /** Read a snapshot without moving a seekable cursor, or consume the remaining bytes of a one-way stream. */
    public static function readAll(StreamInterface $stream): string
    {
        if (!$stream->isSeekable()) {
            return $stream->getContents();
        }

        $position = $stream->tell();
        $stream->rewind();
        try {
            return $stream->getContents();
        } finally {
            $stream->seek($position);
        }
    }
}
