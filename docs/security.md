# Security

Before anything is stored (`security.*`, each switchable):

| Check | |
|---|---|
| Real type | the file's content, not its name, against `accepted_types` (and the field's own limit) |
| Size | `max_size_kb`; images also `max_pixels` (decompression bombs; also checked before the editor or a rendition decodes an image) |
| Executable extensions | `shell.php`, `page.html`… never stored, whatever the type rules say (always on); hidden ones such as `photo.php.jpg` too (`block_double_extensions`) |
| SVG | scripts, event handlers, `javascript:` links, `<foreignObject>`, external references and DTDs stripped; served with a sandboxing CSP when private |
| Office macros | `.docm`/`.xlsm`/… and OOXML files containing `vbaProject.bin`, legacy files with VBA streams |
| Zip bombs | entry count, unpacked size, compression ratio, nested archives |
| Rate limit | `uploads_per_minute` per user; `max_open_uploads` unfinished chunked uploads per user; five wrong folder passwords a minute |
| Quotas | `quota_per_user_mb`, `quota_per_tenant_mb` |
| Virus scan | `scanner` — `ClamAvScanner` (clamd over a socket) or your own `Contracts\VirusScanner`; `scanner_fail_closed` refuses uploads while the scanner is down |
| Your own rules | listen to `MediaUploading` and call `$event->reject('reason')` |

Upload from a link is protected against SSRF: only http(s), only hosts resolving to public addresses (checked on
every redirect, and the connection pinned to the checked address against DNS rebinding), size cap, timeout.

Optimising images strips camera metadata, including GPS location.

Rendering and private-file URLs are signed (a private file's renditions are stored private and their links expire); chunk endpoints need the panel's session and the `create` ability, and
a chunk session belongs to the user who started it. The library, picker fields and duplicate check never hand out a
file in a folder the person cannot see.
