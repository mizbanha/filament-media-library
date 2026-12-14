<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Mizbanha\FilamentMediaLibrary\Contracts\VirusScanner;
use RuntimeException;

/**
 * ClamAV over clamd's socket (INSTREAM), so the daemon needs no access to the
 * file: `security.clamav.socket` is "unix:///var/run/clamav/clamd.ctl" or
 * "tcp://127.0.0.1:3310".
 */
final class ClamAvScanner implements VirusScanner
{
    public function scan(string $path): ?string
    {
        $socket = (string) config('media-library.security.clamav.socket', 'unix:///var/run/clamav/clamd.ctl');
        $timeout = (int) config('media-library.security.clamav.timeout', 30);

        $stream = @stream_socket_client($socket, $errno, $error, $timeout);

        if ($stream === false) {
            throw new RuntimeException("ClamAV is not reachable at {$socket}: {$error}");
        }

        stream_set_timeout($stream, $timeout);
        fwrite($stream, "zINSTREAM\0");

        $file = fopen($path, 'rb');

        if ($file === false) {
            throw new RuntimeException('The file to scan could not be opened.');
        }

        while (! feof($file)) {
            $chunk = (string) fread($file, 8192);

            if ($chunk === '') {
                break;
            }

            fwrite($stream, pack('N', strlen($chunk)).$chunk);
        }

        fclose($file);
        fwrite($stream, pack('N', 0));

        $reply = trim((string) stream_get_contents($stream));
        fclose($stream);

        // "stream: OK" | "stream: Eicar-Signature FOUND" | "... ERROR"
        if (str_ends_with($reply, 'OK')) {
            return null;
        }

        if (preg_match('/:\s*(.+)\s+FOUND/', $reply, $m) === 1) {
            return $m[1];
        }

        throw new RuntimeException('ClamAV answered: '.$reply);
    }
}
