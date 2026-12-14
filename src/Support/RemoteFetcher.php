<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Symfony\Component\Mime\MimeTypes;

/**
 * "Upload from a link": fetches a public URL into a temporary file, refusing
 * anything that would let the server be used to reach places it should not
 * (SSRF): only http(s), only hosts that resolve to public addresses (checked
 * again on every redirect), a size cap and a timeout.
 */
final class RemoteFetcher
{
    public function fetch(string $url): UploadedFile
    {
        $redirects = 0;

        while (true) {
            $ip = $this->assertPublic($url);
            $parts = (array) parse_url($url);
            $port = (int) ($parts['port'] ?? (strtolower((string) $parts['scheme']) === 'https' ? 443 : 80));
            // Connect to the address that was checked: resolving again would let DNS rebinding point it inward.
            $pin = ! defined('CURLOPT_RESOLVE') ? [] : [CURLOPT_RESOLVE => [$parts['host'].':'.$port.':'.(str_contains($ip, ':') ? '['.$ip.']' : $ip)]];

            $response = Http::withOptions(['allow_redirects' => false, 'stream' => true, 'curl' => $pin])
                ->timeout((int) config('media-library.remote.timeout', 20))
                ->withHeaders(['User-Agent' => 'MediaLibraryFetcher/1.0'])
                ->get($url);

            if ($response->redirect() && $redirects++ < 3) {
                $url = (string) $response->header('Location');

                continue;
            }

            break;
        }

        if (! $response->successful()) {
            throw new UploadRejected(trans('media-library::media-library.remote.failed'));
        }

        $max = MediaLibrary::maxSizeKb() * 1024;
        $path = tempnam(sys_get_temp_dir(), 'mlurl');
        $out = fopen((string) $path, 'wb');
        $body = $response->toPsrResponse()->getBody();
        $read = 0;

        while (! $body->eof()) {
            $chunk = $body->read(65536);
            $read += strlen($chunk);

            if ($read > $max) {
                fclose($out);
                @unlink((string) $path);

                throw new UploadRejected(trans('media-library::media-library.too_large', ['max' => MediaLibrary::maxSizeKb()]));
            }

            fwrite($out, $chunk);
        }

        fclose($out);

        $name = basename((string) parse_url($url, PHP_URL_PATH)) ?: 'download';

        if (! str_contains($name, '.')) {
            $guess = (new MimeTypes)->getExtensions((string) mime_content_type((string) $path))[0] ?? 'bin';
            $name .= '.'.$guess;
        }

        return new UploadedFile((string) $path, urldecode($name), null, null, true);
    }

    /** The address the host resolved to, once every one of them is public. */
    private function assertPublic(string $url): string
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user'])) {
            throw new UploadRejected(trans('media-library::media-library.remote.invalid'));
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : array_merge(
            gethostbynamel($host) ?: [],
            array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'),
        );

        if ($ips === []) {
            throw new UploadRejected(trans('media-library::media-library.remote.invalid'));
        }

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new UploadRejected(trans('media-library::media-library.remote.blocked'));
            }
        }

        return $ips[0];
    }
}
