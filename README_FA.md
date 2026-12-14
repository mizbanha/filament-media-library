<div dir="rtl">

# کتابخانهٔ رسانه برای Filament — نسخهٔ ۲

یک کتابخانهٔ کامل برای همهٔ فایل‌های پنل Filament و سایتی که از آن استفاده می‌کند. برای هر نوع پروژه‌ای ساخته شده: پروژهٔ تازه، پروژه‌ای که از قبل جدول رسانهٔ خودش را دارد، یا پروژه‌ای که از Spatie Media Library استفاده می‌کند.

مستندات کامل (انگلیسی) در پوشهٔ [docs](docs/index.md) است و با `npx vitepress dev docs` به‌صورت سایت باز می‌شود.

## فهرست

- [امکانات](#امکانات)
- [پیش‌نمایش](#پیشنمایش)
- [پیش‌نیازها و نصب](#پیشنیازها-و-نصب)
- [سه حالت ذخیره‌سازی](#سه-حالت-ذخیرهسازی)
- [استفاده در فرم، جدول و صفحهٔ نمایش](#استفاده-در-فرم-جدول-و-صفحهٔ-نمایش)
- [مجموعه‌ها روی هر مدل](#مجموعهها-روی-هر-مدل)
- [ویرایشگر متن غنی](#ویرایشگر-متن-غنی)
- [استفاده در سایت (Blade)](#استفاده-در-سایت-blade)
- [آپلود](#آپلود)
- [اندازه‌ها، تصویر واکنش‌گرا، نقطهٔ کانونی و برش‌ها](#اندازهها-تصویر-واکنشگرا-نقطهٔ-کانونی-و-برشها)
- [ویرایشگر تصویر و نسخه‌ها](#ویرایشگر-تصویر-و-نسخهها)
- [پوشه‌ها، دسترسی، فایل خصوصی و چند مستأجری](#پوشهها-دسترسی-فایل-خصوصی-و-چند-مستأجری)
- [امنیت](#امنیت)
- [رویدادها و دکمه‌های سفارشی](#رویدادها-و-دکمههای-سفارشی)
- [دستورها](#دستورها)
- [ارتقا از نسخهٔ ۱](#ارتقا-از-نسخهٔ-۱)
- [تست و کیفیت](#تست-و-کیفیت)

## امکانات

| بخش | امکانات |
|---|---|
| مرور | پوشه‌های تودرتو با درخت جمع‌شونده و قابل استفاده با کیبورد، پوشهٔ خودکار برای هر مدل، رکورد یا مجموعه، برچسب (جدول‌های خود پکیج یا spatie/laravel-tags)، جست‌وجو در نام و متن جایگزین و برچسب، فیلتر بر اساس نوع، تاریخ، حجم، جهت، آپلودکننده، مجوز، «بدون Alt»، «استفاده‌نشده» و «تکراری»، نمای شبکه‌ای و فهرستی، سطل زباله |
| آپلود | تکه‌تکه و قابل ادامه با توقف و ادامه و تلاش دوباره، آپلود مستقیم به S3، آپلود از لینک، تشخیص فایل تکراری، جای‌گذاری از کلیپ‌بورد، رها کردن روی پوشه |
| تصویر | بهینه‌سازی و تبدیل فرمت هنگام آپلود، واترمارک تصویری و متنی، thumbnail و اندازه‌های نام‌دار، `srcset` با WebP و AVIF، placeholder کم‌حجم، نقطهٔ کانونی، برش دستی برای هر اندازه، ساخت لحظه‌ای با لینک امضاشده |
| ویرایشگر | برش، چرخش، صاف کردن، نور و رنگ (نوردهی تا فام)، فیلترهای آماده، متن (با شکل‌دهی درست فارسی) و شکل و فلش و قلم، واترمارک، تغییر اندازه، undo و redo؛ هر ذخیره نسخهٔ قبلی را نگه می‌دارد |
| PDF، ویدیو، صوت | پیش‌نمایش داخل پنل، تصویر کوچک صفحهٔ اول PDF (روی سرور با Imagick یا در مرورگر با pdf.js)، پوستر و مدت ویدیو با ffmpeg، زیرنویس پخش (VTT و SRT) برای هر زبان، متن پیاده‌شدهٔ چندزبانه و قابل جست‌وجو، مدت صوت، تعداد صفحه‌ها، فهرست محتوای zip، پیش‌نمایش متن و CSV |
| حاکمیت | دسترسی پوشه‌ای (همه، افراد و نقش‌ها، فقط سازنده، رمز)، فایل خصوصی با لینک موقت، Alt اجباری، گزارش تغییرات، مجوز و تاریخ انقضا با اعلان، چند مستأجری |
| امنیت | بررسی نوع واقعی، پسوند پنهان، پاک‌سازی SVG، ماکروی آفیس، zip bomb، تعداد پیکسل، محدودیت نرخ، سهمیه، اسکن ویروس با ClamAV |
| منبع‌ها | چند کتابخانه کنار هم: جدول‌های جدا (پیشوند یا دیتابیس دیگر)، Spatie، مدل خود پروژه، یا فایل‌های یک دیسک (مثلاً باکت S3) که همان‌جا مرور و مدیریت می‌شوند؛ جزئیات فایل‌های دیسک در فایل همراه یا فهرست |
| Filament | فیلد فرم، ستون جدول، infolist entry، دکمهٔ درج در RichEditor، «افزودن از کتابخانه» در Relation Manager، صفحهٔ کتابخانه، صفحهٔ گزارش، ویجت داشبورد |
| انعطاف | سه حالت ذخیره‌سازی، trait اتصال به هر مدل، رویداد برای هر تغییر، دکمهٔ سفارشی، storer و نام‌گذاری و مسیر و اسکنر و مستأجر قابل تعویض |

## پیش‌نمایش

<table>
<tr>
<td width="50%"><img src="docs/screenshots/11-list-filters.jpg" alt="نمای فهرستی و فیلترها"><br><sub>نمای فهرستی، فیلترها و پنل جزئیات</sub></td>
<td width="50%"><img src="docs/screenshots/12-editor-v2.jpg" alt="ویرایشگر"><br><sub>ویرایشگر: متن فارسی، فلش، بیضی، واترمارک و برش ۱۶:۹</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/13-uploads.jpg" alt="آپلود"><br><sub>آپلود تکه‌تکه، پوستر PDF و ویدیو، تشخیص فایل تکراری</sub></td>
<td><img src="docs/screenshots/14-table-column.jpg" alt="ستون جدول"><br><sub>ستون جدول: تصویر، گالری پشته‌ای و پیوست‌ها</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/16-widget.jpg" alt="ویجت"><br><sub>ویجت داشبورد</sub></td>
<td><img src="docs/screenshots/17-audit-log.jpg" alt="گزارش تغییرات"><br><sub>گزارش تغییرات</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/15-infolist.jpg" alt="infolist"><br><sub>صفحهٔ نمایش: گالری، PDF، ویدیو و صوت</sub></td>
<td><img src="docs/screenshots/18-website.jpg" alt="سایت"><br><sub>سایت با کامپوننت‌های Blade</sub></td>
</tr>
</table>

تصاویر نسخهٔ ۱ (حالت تاریک، چندزبانه، تنظیمات آپلود و…) هنوز در [docs/screenshots](docs/screenshots) هستند. عکس‌ها از Wikimedia Commons آمده‌اند. نام عکاس‌ها و مجوزها در [CREDITS.md](docs/screenshots/CREDITS.md) است.

## پیش‌نیازها و نصب

- PHP 8.3 به بالا، Laravel 12 به بالا، Filament 4 یا 5
- اختیاری: ffmpeg برای پوستر ویدیو، Imagick برای تصویر کوچک PDF روی سرور (بدون آن مرورگر می‌سازد)، ClamAV برای اسکن ویروس، `league/flysystem-aws-s3-v3` برای آپلود مستقیم S3، `spatie/laravel-medialibrary` برای حالت Spatie

```bash
composer require mizbanha/filament-media-library
php artisan media-library:install          # حالت را می‌پرسد، config می‌نویسد، migrate و storage:link
php artisan media-library:doctor           # چه کار می‌کند، چه خاموش است و چرا
```

افزونه خودش به همهٔ پنل‌ها اضافه می‌شود. فقط برای تنظیم آن را دستی ثبت کنید:

```php
$panel->plugin(MediaLibraryPlugin::make()->widget()->actions([...]));
```

دسترسی‌ها از Policy مدل رسانه می‌آیند: `viewAny`، `view`، `create`، `update`، `delete` و `deleteAny`.

thumbnailها در صف ساخته می‌شوند. یا `queue:work` را اجرا نگه دارید، یا `'conversions_queue' => 'sync'` بگذارید.

## سه حالت ذخیره‌سازی

| حالت | کی | تنظیم |
|---|---|---|
| **Native** (پیش‌فرض) | پروژهٔ تازه | هیچ؛ مدل و جدول‌های خود بسته. ترجمهٔ عنوان، Alt، زیرنویس و توضیحات بدون بستهٔ اضافه |
| **Custom** | پروژه‌ای که مدل رسانهٔ خودش را دارد | `'model' => App\Models\Media::class` |
| **Spatie** | پروژه‌ای که از Spatie Media Library استفاده می‌کند | `php artisan media-library:install --mode=spatie` |

در حالت Custom، migration بسته فقط ستون‌های **اختیاری** را به جدول شما اضافه می‌کند. همه nullable هستند و چیزی از داده‌های موجود تغییر نمی‌کند:

`uuid` و `checksum` (تکراری)، `focal_x` و `focal_y` (نقطهٔ کانونی)، `conversions` و `curations` و `custom_properties`، `version` (نسخه‌ها)، `visibility` (فایل خصوصی)، `credit` و `license` و `license_expires_at`، `tenant_id`، `deleted_at` (سطل زباله؛ مدل باید `SoftDeletes` داشته باشد) و `description`.

با `'extend_host_table' => false` هیچ ستونی اضافه نمی‌شود. هر امکانی که ستونش نباشد خودکار خاموش می‌ماند و `media-library:doctor` نشان می‌دهد کدام.

در حالت Spatie، فایل هر آیتم کتابخانه را Spatie ذخیره می‌کند (collection به نام `file`) و conversionها و تصاویر واکنش‌گرا را هم Spatie می‌سازد. پوشه، برچسب، ترجمه، نقطهٔ کانونی و کل رابط کاربری مال کتابخانه می‌ماند. جدول Spatie اسمش `media` است، پس جدول کتابخانه `library_media` می‌شود (نصب‌کننده تنظیمش می‌کند).

## استفاده در فرم، جدول و صفحهٔ نمایش

```php
use Mizbanha\FilamentMediaLibrary\Forms\MediaPickerField;
use Mizbanha\FilamentMediaLibrary\Tables\MediaColumn;
use Mizbanha\FilamentMediaLibrary\Infolists\MediaEntry;

MediaPickerField::make('image_id')->images()->requireAlt()->folder('محصولات');
MediaPickerField::make('gallery')->collection('gallery')->multiple()->maxItems(8);
MediaPickerField::make('brochure_id')->acceptedTypes(['application/pdf']);

MediaColumn::make('image_id')->circular()->size(48);
MediaColumn::make('gallery')->collection('gallery')->stacked()->limit(4);

MediaEntry::make('gallery')->collection('gallery')->gridColumns(4);
MediaEntry::make('documents')->collection('documents')->pdfHeight(600);
```

گزینه‌های فیلد:

| گزینه | کار |
|---|---|
| `multiple()` | چند فایل |
| `minItems()` و `maxItems()` | هم هنگام انتخاب اعمال می‌شود، هم هنگام ذخیره |
| `acceptedTypes()` و `images()` | فقط این نوع‌ها انتخاب **و آپلود** می‌شوند |
| `folder('نام' یا id, lock: true)` | باز شدن در یک پوشه (اگر نباشد ساخته می‌شود). `lock` انتخابگر را در همان پوشه نگه می‌دارد |
| `requireAlt()` | فایل بدون Alt انتخاب نمی‌شود |
| `tags([...])` | باز شدن با فیلتر برچسب |
| `previewConversion()` | اندازهٔ پیش‌نمایش |
| `reorderable(false)` | بدون تغییر ترتیب |

«افزودن از کتابخانه» در Relation Manager مثل نسخهٔ ۱ با کلید `attach` در config کار می‌کند.

## مجموعه‌ها روی هر مدل

با این روش جدول واسط جداگانه نمی‌خواهید. جدول `mediables` فایل‌ها را به هر رکوردی وصل می‌کند، در مجموعه‌های نام‌دار و با ترتیب:

```php
use Mizbanha\FilamentMediaLibrary\Concerns\HasMediaLibrary;

class Product extends Model
{
    use HasMediaLibrary;

    public function registerMediaCollections(): void
    {
        $this->mediaCollection('cover')->single()->accepts('image/*');
        $this->mediaCollection('gallery')->accepts('image/*')->max(12)->conversion('card', 600, 400);
    }
}

$product->attachMedia([4, 9], 'gallery');
$product->syncMedia([9, 4], 'gallery');
$product->getFirstMediaUrl('cover', 'thumb');
```

فایلی که جایی وصل باشد «در حال استفاده» به حساب می‌آید و حذف نمی‌شود.

## ویرایشگر متن غنی

```php
RichEditor::make('body')
    ->plugins([MediaLibraryRichContentPlugin::make()])
    ->toolbarButtons([['bold', 'italic', 'link'], ['mediaLibrary'], ['undo', 'redo']]);
```

دکمهٔ «درج از کتابخانه» تصویر را با اندازهٔ انتخابی و متن جایگزین زبان جاری درج می‌کند. فایل‌های دیگر به‌صورت لینک درج می‌شوند.

## استفاده در سایت (Blade)

```blade
<x-media-library::image :media="$post->cover_id" sizes="(min-width: 1024px) 50vw, 100vw" />
<x-media-library::image :media="$post->cover_id" curation="og" />
<x-media-library::picture :media="$hero" :lazy="false" />
<x-media-library::file :media="$lesson->video_id" player />
<x-media-library::gallery :media="$product->getMedia('gallery')" columns="4" />
```

در PHP: `MediaLibrary::url()`، `conversionUrl()`، `srcset()` و `renderUrl()`. لینک مستقیم `Storage::url()` نسازید، چون فایل خصوصی لینک امضاشده و فایل نسخه‌دار `?v=` لازم دارد.

## آپلود

- هر فایل تکه‌تکه آپلود می‌شود (`uploads.chunk_size_mb`) و چند فایل هم‌زمان (`uploads.parallel`). توقف و ادامه و تلاش دوباره و لغو دارد. با قطع شبکه خودش دوباره تلاش می‌کند و بعد از رفرش، با انتخاب همان فایل از جای قبلی ادامه می‌دهد. سقف حجم فقط `max_size_kb` است و `upload_max_filesize` در PHP دیگر محدودش نمی‌کند.
- **آپلود مستقیم S3** (AWS، آروان، لیارا، R2، MinIO): `'uploads' => ['s3_direct' => true]`. در تنظیمات CORS باکت، PUT را مجاز و هدر ETag را Expose کنید.
- **فایل تکراری**: آپلود متوقف می‌شود و دو گزینه پیشنهاد می‌دهد: «همان فایل موجود» یا «باز هم بارگذاری کن».
- **جایگزینی فایل**: شناسه و همهٔ استفاده‌ها حفظ می‌شوند و فایل قبلی به‌عنوان نسخه نگه داشته می‌شود.
- **از کد**: `MediaLibrary::store($file, $meta, $userId, $folderId, $options)`. در صورت رد شدن، `UploadRejected` با پیام مناسب کاربر پرتاب می‌شود.

## اندازه‌ها، تصویر واکنش‌گرا، نقطهٔ کانونی و برش‌ها

```php
'conversions' => [
    'thumb'  => ['width' => 400, 'height' => 400, 'fit' => 'crop', 'quality' => 75],
    'medium' => ['width' => 1024, 'fit' => 'contain'],
    'large'  => ['width' => 1920, 'fit' => 'contain'],
],
'responsive' => ['widths' => [320, 640, 960, 1280, 1920], 'formats' => ['avif', 'webp']],
'editor' => ['curations' => ['og' => ['label' => 'شبکه‌های اجتماعی', 'width' => 1200, 'height' => 630]]],
```

شبکهٔ کتابخانه، انتخابگرها و ستون جدول از `thumb` استفاده می‌کنند، پس کتابخانه با هزاران عکس هم سریع می‌ماند. با کلیک روی تصویر در پنل جزئیات، نقطهٔ کانونی تعیین می‌شود و همهٔ برش‌ها آن را در کادر نگه می‌دارند. برش‌های نام‌دار در تب «برش‌ها»ی ویرایشگر دستی تنظیم می‌شوند. بعد از تغییر config، دستور `php artisan media-library:regenerate` را اجرا کنید.

## ویرایشگر تصویر و نسخه‌ها

تب‌ها: برش و چرخش و صاف کردن، تنظیم (۱۲ کنترل نور و رنگ)، فیلترهای آماده، رسم (متن و مستطیل و بیضی و خط و فلش و قلم)، واترمارک (لوگو از `watermark.gallery` یا متن، با تکرار روی کل تصویر)، تغییر اندازه، و برش‌ها.

همه‌چیز در مرورگر و با یک pipeline رندر می‌شود، پس آنچه می‌بینید همان چیزی است که ذخیره می‌شود. «ذخیره» فایل را همه‌جا عوض می‌کند و نسخهٔ قبلی در تب «نسخه‌ها» می‌ماند، با امکان نمایش و بازگردانی و حذف. «ذخیره به‌صورت کپی» فایل تازه کنار اصلی می‌سازد.

## پوشه‌ها، دسترسی، فایل خصوصی و چند مستأجری

- **دسترسی پوشه** از دکمهٔ سپر روی پوشه تنظیم می‌شود و چند حالت دارد:
  - مثل پوشهٔ بالاتر
  - همه
  - افراد و نقش‌ها، با سطح دیدن، بارگذاری یا مدیریت
  - فقط سازنده
  - رمز

  سازندهٔ پوشه همیشه دسترسی دارد. مدیران با `Gate::define('media-library.bypass-folder-access', ...)` از قوانین عبور می‌کنند.
- **فایل خصوصی**: فایل به دیسک خصوصی منتقل می‌شود و لینک‌هایش امضاشده و موقت می‌شوند.
- **چند مستأجری**: `'tenancy' => ['enabled' => true]`. فایل‌ها، پوشه‌ها، برچسب‌ها و گزارش تغییرات مال مستأجر جاری Filament هستند، یا مستأجری که `tenancy.resolver` برگرداند.
- **سطل زباله**: برای مدل‌هایی که SoftDeletes دارند. بعد از `trash.days` روز خالی می‌شود.
- **گزارش تغییرات**: هر آپلود، تغییر، جایگزینی، جابه‌جایی، حذف و بازگردانی، با نام کاربر و زمان.
- **مجوز**: منبع، نوع مجوز و تاریخ انقضا. چند روز پیش از انقضا به آپلودکننده اعلان داده می‌شود.

## امنیت

همهٔ بررسی‌ها پیش از ذخیرهٔ فایل انجام می‌شوند:

- نوع واقعی فایل و حجم
- پسوند پنهان (مثل `photo.php.jpg`)
- پاک‌سازی SVG
- ماکروی آفیس
- zip bomb
- تعداد پیکسل (decompression bomb)
- محدودیت نرخ آپلود و سهمیه
- اسکن ویروس:

```php
'security' => ['scanner' => Mizbanha\FilamentMediaLibrary\Support\ClamAvScanner::class],
```

آپلود از لینک در برابر SSRF محافظت شده است. قانون‌های خودتان را با رویداد `MediaUploading` اضافه کنید.

## رویدادها و دکمه‌های سفارشی

رویدادها:

- `MediaUploading` (با `reject()` می‌شود آپلود را رد کرد)
- `MediaUploaded`، `MediaUpdated`، `MediaReplaced`
- `MediaDeleted`، `MediaRestored`، `MediaMoved`
- `ConversionsGenerated`، `FolderChanged`

```php
MediaLibraryPlugin::make()->actions([
    MediaAction::make('cdn')->label('پاک کردن کش CDN')->icon('heroicon-m-bolt')->bulk()
        ->action(fn (Collection $media) => Cdn::purge($media)),
]);
```

## دستورها

| دستور | کار |
|---|---|
| `media-library:install` | نصب و انتخاب حالت |
| `media-library:doctor` | بررسی تنظیمات |
| `media-library:regenerate` | ساخت دوبارهٔ اندازه‌ها |
| `media-library:prune` | خالی کردن سطل زباله و آپلودهای نیمه‌کاره (روزانه، خودکار) |
| `media-library:licenses` | اعلان مجوزهای رو به انقضا (روزانه، خودکار) |

## ارتقا از نسخهٔ ۱

۱. `composer update`، سپس `php artisan migrate`. فقط ستون‌های اختیاری و جدول‌های تازه اضافه می‌شوند.

۲. `php artisan media-library:regenerate` برای فایل‌های قبلی.

۳. اگر به مدل پیش‌فرض `App\Models\Media` تکیه داشتید، آن را صریح در config بنویسید.

۴. `accepted_types` حالا علاوه بر تصویر، ویدیو و صوت و PDF و سندها را هم می‌پذیرد. برای رفتار نسخهٔ ۱ صریح تنظیمش کنید.

جزئیات در [docs/upgrading.md](docs/upgrading.md).

## تست و کیفیت

```bash
composer install
vendor/bin/pest                 # تست مستقل با Testbench (SQLite)
vendor/bin/phpstan analyse      # Larastan سطح ۵
vendor/bin/pint --test
```

تست سازگاری با یک پروژهٔ میزبان در `tests/Host` است و از داخل پروژه اجرا می‌شود: `php artisan test packages/mizbanha/filament-media-library/tests/Host`.

CSS بسته با `node packages/mizbanha/filament-media-library/build-css.mjs` از ریشهٔ پروژهٔ میزبان ساخته می‌شود. جاوااسکریپت در `resources/js` است و بدون build، inline بارگذاری می‌شود.

</div>
