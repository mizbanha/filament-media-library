<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Events;

/** Details (title, alt text, tags, focal point, visibility…) were saved; changes holds the new values. */
final class MediaUpdated extends MediaLibraryEvent {}
