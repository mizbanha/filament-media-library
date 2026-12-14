# Folders, access & tenancy

## Folder access

Each folder's **Access** dialog:

| Rule | Who sees and uses it |
|---|---|
| Same as the parent | the nearest ancestor's rule (the top level is public) |
| Everyone | everyone who can use the library |
| Chosen people and roles | listed users and roles, each with **view**, **upload** or **manage** |
| Only me | whoever created it |
| Password | anyone who enters the password (remembered for the session) |

The creator always has full access; admins can skip the rules with

```php
Gate::define('media-library.bypass-folder-access', fn ($user) => $user->isAdmin());
```

(super admins passing every ability through `Gate::before` already do). Files in hidden folders never appear in
lists, searches or pickers. Roles are checked with `$user->hasRole()` (spatie/laravel-permission, Filament Shield).

## Private files

**Private file** in a file's details moves it (and its conversions) to `private.disk`; its URLs become signed and
expire after `private.url_ttl` minutes. Use them anywhere the public URL was used.

## Multi-tenancy

```php
'tenancy' => ['enabled' => true],
```

Files, folders, tags and the audit log belong to the current tenant — Filament's (`$panel->tenant(Team::class)`)
or whatever `tenancy.resolver` returns (stancl/tenancy, a subdomain…). Searches, duplicates and quotas are per
tenant. Directory tokens: `'directory' => 'tenants/{tenant}/media'`.

## Tags

```php
'tags' => ['driver' => 'native'],   // 'native' | 'spatie' | a Support\Tags\TagDriver class
```

`native` keeps tags in the library's own translatable tables. `spatie` keeps them in
[spatie/laravel-tags](https://github.com/spatie/laravel-tags) — the same `tags` as the rest of your project, kept
apart by a type (`tags.type`, plus `:{tenant}` with tenancy). Move existing tags either way with
`php artisan media-library:tags-migrate --to=spatie` (or `--to=native`).

## Trash

With a soft-deleting model, deleting moves files to the **Trash** (sidebar): restore or delete for good; emptied
after `trash.days`. Files still in use are never deleted.

## Audit log

Every upload, change, replacement, move, deletion, restore and folder change is recorded with who and when —
per file in the **History** tab, and on the **Media audit log** page. `audit.driver => 'activitylog'` writes to
spatie/laravel-activitylog instead.
