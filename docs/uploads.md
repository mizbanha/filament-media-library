# Uploads

Drop files on the library or on a field, paste screenshots, use the button, or **upload from a link**.

## Chunked, resumable

Every file goes up in chunks (`uploads.chunk_size_mb`, 5 MB by default), a few files at a time
(`uploads.parallel`). Each has its own progress and **pause / resume / retry / cancel**. A dropped connection is
retried with back-off; choosing the same file again after a page reload continues where it stopped. PHP's
`upload_max_filesize` no longer limits file size — `max_size_kb` does.

## Direct to S3

With an S3-compatible disk (AWS, R2, MinIO, Arvan, Liara…), `'uploads' => ['s3_direct' => true]` sends parts
straight from the browser to the bucket through presigned URLs. Requires `league/flysystem-aws-s3-v3` and CORS
on the bucket allowing `PUT` from your panel and exposing the `ETag` header.

## Batch settings

The settings next to the upload button (when `processing.allow_override` is on): upload as is, optimise
(EXIF rotation, size cap, metadata including GPS stripped), format (WebP, AVIF, JPEG, PNG, same), quality,
watermark. Remembered per browser.

## Duplicates

Identical bytes already in the library (`duplicates => 'warn'`): the upload pauses and offers **use the existing
file** or **upload anyway**. `'reject'` refuses, `'allow'` never checks.

## Replacing a file

**Replace file** in the details panel uploads new bytes for the same record — every page using it shows the new
file; the old one is kept as a [version](./editor#versions). The new file must be of the same kind.

## Subtitles and transcripts

Video and audio files have a **Subtitles** section in the details panel: a WebVTT or SRT file per language (SRT is
converted, the text is cleaned to what WebVTT allows), one of them the default track. They are kept with the file's
derived files and deleted with it. A **Transcript** field — translatable, searchable — is filled from the subtitles
of its language when empty. On the website:

```blade
<x-media-library::file :media="$lesson->video_id" player transcript />
```

```php
'captions' => ['enabled' => true, 'formats' => ['vtt', 'srt'], 'max_kb' => 512],
'transcripts' => ['enabled' => true, 'searchable' => true, 'from_captions' => true],
```

## From code

```php
use Mizbanha\FilamentMediaLibrary\MediaLibrary;
use Mizbanha\FilamentMediaLibrary\Support\UploadRejected;

try {
    $media = MediaLibrary::store($uploadedFile, ['title' => ['en' => 'Cover'], 'alt_text' => ['en' => '…']], auth()->id(), $folderId, ['format' => 'avif']);
} catch (UploadRejected $e) {
    // $e->getMessage() is for the person; $e->duplicateOf is set for duplicates
}
```
