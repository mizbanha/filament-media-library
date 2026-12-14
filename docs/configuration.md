# Configuration

`config/media-library.php` is merged over the package defaults **key by key** — set only what you change.
The published file documents every key; the main groups:

| Key | |
|---|---|
| `model`, `storer`, `user_model`, `tables`, `extend_host_table` | [storage modes](./modes) |
| `disk`, `directory`, `filename`, `private`, `routes` | where files go; tokens `{Y} {m} {d} {tenant} {folder}` |
| `accepted_types`, `max_size_kb`, `duplicates`, `uploads`, `remote` | [uploads](./uploads) |
| `security` | [security](./security) |
| `folders`, `folder_access`, `tags`, `trash`, `versions`, `focal_point`, `require_alt`, `license`, `audit`, `tenancy` | features |
| `navigation`, `toolbar_button`, `widget`, `schedule`, `default_view`, `per_page` | the panel |
| `translations`, `date_formatter`, `date_format` | languages and dates |
| `processing`, `watermark` | on upload |
| `conversions`, `conversions_queue`, `responsive`, `render`, `ffmpeg` | [conversions](./conversions) |
| `editor` | [editor](./editor): ratios, named crops, fonts |
| `field_hook`, `usage`, `attach` | host integration |

Every feature switch also has an `.env` variable where it matters
(`MEDIA_LIBRARY_DISK`, `MEDIA_LIBRARY_ACCEPT`, `MEDIA_LIBRARY_TENANCY`, `MEDIA_LIBRARY_SCANNER`,
`MEDIA_LIBRARY_S3_DIRECT`, `MEDIA_LIBRARY_REQUIRE_ALT`, `MEDIA_LIBRARY_NAVIGATION`, …).
