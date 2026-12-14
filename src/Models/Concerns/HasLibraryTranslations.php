<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\Models\Concerns;

/**
 * JSON translations without a dependency: the API the library calls on
 * spatie/laravel-translatable models (getTranslation, setTranslation,
 * forgetTranslation, getTranslations, getTranslatableAttributes), so the
 * package models and a host's Spatie model are handled the same way.
 *
 * Reading `$media->title` gives the current locale (falling back to the app's
 * fallback locale, then any language); assigning a string sets the current
 * locale, assigning an array replaces every language.
 */
trait HasLibraryTranslations
{
    /** @return list<string> */
    public function getTranslatableAttributes(): array
    {
        return property_exists($this, 'translatable') ? $this->translatable : [];
    }

    public function isTranslatableAttribute(string $key): bool
    {
        return in_array($key, $this->getTranslatableAttributes(), true);
    }

    public function getAttributeValue($key): mixed
    {
        if (! $this->isTranslatableAttribute($key)) {
            return parent::getAttributeValue($key);
        }

        return $this->getTranslation($key, app()->getLocale());
    }

    public function setAttribute($key, $value): mixed
    {
        if (! $this->isTranslatableAttribute($key)) {
            return parent::setAttribute($key, $value);
        }

        if (is_array($value)) {
            $value = array_filter($value, fn ($v): bool => $v !== null && $v !== '');

            return parent::setAttribute($key, $value === [] ? null : json_encode($value, JSON_UNESCAPED_UNICODE));
        }

        return $this->setTranslation($key, app()->getLocale(), $value);
    }

    /** @return array<string, string>|array<string, array<string, string>> */
    public function getTranslations(?string $key = null): array
    {
        if ($key === null) {
            $all = [];

            foreach ($this->getTranslatableAttributes() as $attribute) {
                $all[$attribute] = $this->getTranslations($attribute);
            }

            return $all;
        }

        $raw = $this->getAttributes()[$key] ?? null;

        if ($raw === null || $raw === '') {
            return [];
        }

        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);

        // A plain string stored before translations were on: the current locale's.
        return is_array($decoded) ? array_map('strval', $decoded) : [app()->getLocale() => (string) $raw];
    }

    public function getTranslation(string $key, string $locale, bool $useFallbackLocale = true): ?string
    {
        $translations = $this->getTranslations($key);

        if (isset($translations[$locale]) && $translations[$locale] !== '') {
            return $translations[$locale];
        }

        if (! $useFallbackLocale) {
            return null;
        }

        $fallback = (string) config('app.fallback_locale');

        return $translations[$fallback] ?? (reset($translations) ?: null);
    }

    public function setTranslation(string $key, string $locale, mixed $value): static
    {
        $translations = $this->getTranslations($key);

        if ($value === null || $value === '') {
            unset($translations[$locale]);
        } else {
            $translations[$locale] = (string) $value;
        }

        parent::setAttribute($key, $translations === [] ? null : json_encode($translations, JSON_UNESCAPED_UNICODE));

        return $this;
    }

    public function forgetTranslation(string $key, string $locale): static
    {
        return $this->setTranslation($key, $locale, null);
    }
}
