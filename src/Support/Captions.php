<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;

/**
 * Subtitle tracks (WebVTT) of a video or audio file. Each language is one file
 * under the media's conversions directory (conversions/{uuid}/captions/{lang}.vtt),
 * listed in custom_properties.captions as [{lang, label, path, default}]. SRT is
 * converted on upload. Living beside the conversions, the tracks are deleted with
 * the file and survive regenerating its thumbnails.
 */
final class Captions
{
    public static function enabled(): bool
    {
        return (bool) config('media-library.captions.enabled', true) && MediaLibrary::hasColumn('custom_properties');
    }

    public static function transcriptsEnabled(): bool
    {
        return (bool) config('media-library.transcripts.enabled', true) && MediaLibrary::hasColumn('transcript');
    }

    public static function supports(Model $media): bool
    {
        return in_array(MediaLibrary::kind($media), ['video', 'audio'], true);
    }

    /** @return list<array{lang: string, label: string, path: string|null, url: string|null, default: bool}> */
    public static function all(Model $media): array
    {
        return array_values(array_map(fn (array $c): array => [
            'lang' => (string) ($c['lang'] ?? ''),
            'label' => (string) ($c['label'] ?? ($c['lang'] ?? '')),
            'path' => isset($c['path']) ? (string) $c['path'] : null,
            'url' => isset($c['url']) ? (string) $c['url'] : null,
            'default' => (bool) ($c['default'] ?? false),
        ], array_filter((array) (self::props($media)['captions'] ?? []), 'is_array')));
    }

    /** Tracks with a URL a browser may load (signed for private files). */
    public static function forDisplay(Model $media): array
    {
        return array_values(array_filter(array_map(function (array $c) use ($media): array {
            if ($c['path'] !== null) {
                $c['url'] = MediaLibrary::isPrivate($media)
                    ? MediaLibrary::signedFileUrl($media, 'caption-'.$c['lang'])
                    : MediaLibrary::diskUrl((string) $media->getAttribute('disk'), $c['path'], $media);
            }

            return $c;
        }, self::all($media)), fn (array $c): bool => filled($c['url'])));
    }

    public static function path(Model $media, string $lang): ?string
    {
        foreach (self::all($media) as $c) {
            if ($c['lang'] === $lang) {
                return $c['path'];
            }
        }

        return null;
    }

    /**
     * Store (or replace) the track of one language.
     *
     * @throws UploadRejected
     */
    public function add(Model $media, UploadedFile $file, string $lang, ?string $label = null, bool $default = false): void
    {
        $lang = strtolower(trim($lang));
        $extension = strtolower($file->getClientOriginalExtension());

        if (! preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/', $lang)) {
            throw new UploadRejected(trans('media-library::media-library.captions.bad_language'));
        }

        if (! in_array($extension, (array) config('media-library.captions.formats', ['vtt', 'srt']), true)
            || $file->getSize() > (int) config('media-library.captions.max_kb', 512) * 1024) {
            throw new UploadRejected(trans('media-library::media-library.captions.bad_file'));
        }

        $vtt = self::toVtt((string) file_get_contents((string) $file->getRealPath()), $extension);

        if ($vtt === null) {
            throw new UploadRejected(trans('media-library::media-library.captions.bad_file'));
        }

        $path = app(Conversions::class)->directory($media).'/captions/'.$lang.'.vtt';
        Storage::disk((string) $media->getAttribute('disk'))->put($path, $vtt, MediaLibrary::isPrivate($media) ? 'private' : 'public');

        $tracks = array_values(array_filter(self::all($media), fn (array $c): bool => $c['lang'] !== $lang));
        $tracks[] = ['lang' => $lang, 'label' => trim((string) $label) ?: (MediaLibrary::locales()[$lang]['native'] ?? $lang), 'path' => $path, 'url' => null, 'default' => $default];

        $this->save($media, $tracks, $default ? $lang : null);

        if (config('media-library.transcripts.from_captions', true) && self::transcriptsEnabled()) {
            $this->fillTranscript($media, $lang, $vtt);
        }
    }

    public function remove(Model $media, string $lang): void
    {
        if (($path = self::path($media, $lang)) !== null) {
            Storage::disk((string) $media->getAttribute('disk'))->delete($path);
        }

        $this->save($media, array_values(array_filter(self::all($media), fn (array $c): bool => $c['lang'] !== $lang)));
    }

    public function makeDefault(Model $media, string $lang): void
    {
        $this->save($media, self::all($media), $lang);
    }

    /** Copy every track to another disk (the file changed visibility). */
    public function move(Model $media, string $fromDisk, string $toDisk, string $visibility): void
    {
        foreach (self::all($media) as $c) {
            if ($c['path'] !== null && Storage::disk($fromDisk)->exists($c['path'])) {
                Storage::disk($toDisk)->put($c['path'], (string) Storage::disk($fromDisk)->get($c['path']), $visibility);
            }
        }
    }

    /**
     * WebVTT from a .vtt or .srt file: cue text keeps only the tags WebVTT
     * defines (b, i, u, c, v, lang, ruby, rt); null when nothing is a cue.
     */
    public static function toVtt(string $content, string $extension = 'vtt'): ?string
    {
        $content = str_replace(["\r\n", "\r"], "\n", (string) preg_replace('/^\xEF\xBB\xBF/', '', $content));

        if ($extension === 'srt') {
            $content = (string) preg_replace('/(\d{2}:\d{2}:\d{2}),(\d{3})/', '$1.$2', $content);
            $content = "WEBVTT\n\n".ltrim($content);
        }

        if (! str_starts_with($content, 'WEBVTT') || ! preg_match('/\d{2}:\d{2}(:\d{2})?\.\d{3}\s+-->\s+/', $content)) {
            return null;
        }

        $content = (string) preg_replace('/<(?!\/?(b|i|u|c|v|lang|ruby|rt)\b|\d)[^>]*>/i', '', $content);

        return rtrim($content)."\n";
    }

    /** The spoken text of a track, without timings or tags. */
    public static function text(string $vtt): string
    {
        $lines = [];

        foreach (explode("\n", str_replace("\r", '', $vtt)) as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, 'WEBVTT') || str_starts_with($line, 'NOTE') || str_contains($line, '-->') || ctype_digit($line)) {
                continue;
            }

            $line = trim(strip_tags($line));

            if ($line !== '' && end($lines) !== $line) {
                $lines[] = $line;
            }
        }

        return implode("\n", $lines);
    }

    /** @param  list<array{lang: string, label: string, path: string|null, url: string|null, default: bool}>  $tracks */
    private function save(Model $media, array $tracks, ?string $defaultLang = null): void
    {
        $props = self::props($media);
        $props['captions'] = array_map(fn (array $c): array => array_filter([
            'lang' => $c['lang'],
            'label' => $c['label'],
            'path' => $c['path'],
            'url' => $c['path'] === null ? $c['url'] : null,
            'default' => $defaultLang !== null ? $c['lang'] === $defaultLang : $c['default'],
        ], fn ($v): bool => $v !== null && $v !== false), $tracks);

        if ($props['captions'] === []) {
            unset($props['captions']);
        }

        // A host model may keep the column uncast.
        $media->forceFill(['custom_properties' => $media->hasCast('custom_properties') ? $props : json_encode($props, JSON_UNESCAPED_UNICODE)])->save();
    }

    private function fillTranscript(Model $media, string $lang, string $vtt): void
    {
        $current = MediaLibrary::isTranslatable($media, 'transcript')
            ? $media->getTranslation('transcript', $lang, false)
            : $media->getAttribute('transcript');

        if (filled($current) || ($text = self::text($vtt)) === '') {
            return;
        }

        MediaLibrary::isTranslatable($media, 'transcript')
            ? $media->setTranslation('transcript', $lang, $text)
            : $media->setAttribute('transcript', $text);

        $media->save();
    }

    /** @return array<string, mixed> */
    private static function props(Model $media): array
    {
        $value = $media->getAttribute('custom_properties');

        return is_array($value) ? $value : (json_decode((string) $value, true) ?: []);
    }
}
