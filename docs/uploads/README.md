# File Uploads — Easy Form Builder Documentation

> [Docs index](../README.md)

راهنمای کاربر نهایی برای محدودکردن بارگذاری فایل در فرم‌های Easy Form Builder: سهمیهٔ خودکار بر اساس تعداد فیلدهای فایلِ هر فرم، سقف حجم که روی سرور اعمال می‌شود، بررسی نوع فایل بر اساس محتوا، محدودیت نرخ، و پاک‌سازی خودکار فایل‌های رهاشده.

- Persian (فارسی) — [چگونه تعداد فایل‌های بارگذاری‌شده را در فرم ساز آسان محدود کنیم](EFB-File-Upload-Limits-Guide.fa.md)
- English — [How to Limit the Number of File Uploads in Easy Form Builder](EFB-File-Upload-Limits-Guide.en.md)

## امنیت بارگذاری

مقالهٔ دوم این پوشه به‌جای «چقدر»، به «چطور امن» می‌پردازد: تهدیدهای واقعی یک فیلد بارگذاری و لایه‌هایی که افزونه به‌صورت خودکار جلویشان را می‌گیرد.

- English — [How to Secure File Uploads on a WordPress Form](EFB-Secure-File-Uploads-Guide.en.md)

پوشش: بلاک‌لیست دائمی پسوندها (شامل `html` و `svg` و دلیلش)، بررسی محتوا در برابر پسوند، تغییرنام تصادفی فایل، اعتبارسنجی دوبارهٔ URL هنگام ثبت فرم، سهمیهٔ هر بازدیدکننده، پاک‌سازی ۲۴ساعته، قواعد پیوست کادر پاسخ، چهار تنظیم مهم، و افزودنی **Form Security & Spam Protection** برای محدودیت نرخ بر پایهٔ IP و تشخیص ربات.

هر دو نسخه یک محتوا را کامل پوشش می‌دهند: قاعدهٔ «۳ فایل به ازای هر فیلد بارگذاری»، سهمیهٔ ۳تایی کادر پاسخ، پنجرهٔ یک‌ساعتهٔ بازنشانی، تنظیمات **File upload budget** در صفحهٔ Form Security & Spam Protection، تنظیم **Max File Size** در فرم‌ساز و ترتیب اولویت آن با محدودیت هاست، فهرست **Acceptable file types** و دلیل رد شدن فایلِ نام‌عوض‌شده، پاک‌سازی ۲۴ساعتهٔ فایل‌های مطالبه‌نشده، جدول انتخاب عدد مناسب، رفع اشکال و پرسش‌های متداول — به‌همراه نمونه‌کد همهٔ فیلترها.

## مرجع فنی

پیاده‌سازی در `includes/class-Emsfb-upload-guard.php` (کلاس `Emsfb\Upload_Guard`) است و از سه handler بارگذاری فراخوانی می‌شود: `file_upload_api()` و `file_upload_public()` در `includes/class-Emsfb-public.php` و `file_upload_public()` در `includes/admin/class-Emsfb-admin.php`.

فیلترهای عمومی:

| فیلتر | کاربرد |
| --- | --- |
| `emsfb_upload_quota_limit` | مجموع بارگذاری مجاز هر بازدیدکننده در هر پنجره |
| `emsfb_upload_retry_allowance` | تعداد بارگذاری به ازای هر جایگاه فایل (پیش‌فرض ۳؛ فیلدی با «حداکثر تعداد فایل» ۵، پنج جایگاه است) |
| `emsfb_upload_quota_cap` | سقف سهمیهٔ محاسبه‌شده در هر پنجره (پیش‌فرض ۶۰؛ ۰ = بدون سقف) |
| `emsfb_upload_ip_quota_limit` | سقف بارگذاری هر IP در هر پنجره، همهٔ فرم‌ها و نشست‌ها با هم (پیش‌فرض ۲۰۰) |
| `emsfb_upload_require_token` | ردکردن فایل بدون توکن آپلود (پیش‌فرض `true`؛ برای صفحه‌ای که پیش از به‌روزرسانی باز یا کش شده، توکن در بخش `#ut=` نشانی فایل می‌رود) |
| `emsfb_upload_max_files_cap` | سقف «حداکثر تعداد فایل» یک فیلد (پیش‌فرض ۲۰) |
| `emsfb_private_upload_dir` | پوشهٔ فایل‌های خصوصی (پیش‌فرض `uploads/efb-private`؛ بیرون از webroot امن‌تر است) |
| `emsfb_email_attach_max_bytes` | سقف حجم پیوست‌های ایمیل مدیر (پیش‌فرض ۱۰ مگابایت) |
| `emsfb_signed_file_per_minute` | درخواست مجاز لینک امضاشده برای هر IP در دقیقه (پیش‌فرض ۳۰) |
| `efb_upload_plan_ok` | دسترسی هر بخش F07 بر اساس پلن (`multi`، `resize`، `media`، `private`، `capture`، `attach`) |
| `emsfb_upload_quota_window` | طول پنجرهٔ بازنشانی بر حسب ثانیه (پیش‌فرض ۳۶۰۰، کف ۶۰) |
| `emsfb_upload_quota_enabled` | خاموش‌کردن کامل لایهٔ سهمیه |
| `emsfb_upload_quota_message` | پیام نمایش‌داده‌شده هنگام پرشدن سهمیه |
| `emsfb_upload_max_bytes` | سقف حجم هر فایل بر حسب بایت |
| `emsfb_upload_blocked_extensions` | پسوندهایی که هرگز پذیرفته نمی‌شوند |
| `emsfb_upload_allowed_extension_mimes` | نگاشت پسوند به MIMEهای مجاز آن |
| `emsfb_upload_preset_extensions` | پسوندهای پشت هر گزینهٔ «نوع فایل‌های قابل قبول» (Image/Media/Document/Zip) |
| `emsfb_upload_response_box_extensions` | محدودکردن نوع فایل کادر پاسخ (پیش‌فرض خالی = فهرست سراسری) |
| `emsfb_upload_orphan_ttl` | مهلت نگهداری فایل مطالبه‌نشده پیش از حذف (پیش‌فرض ۸۶۴۰۰) |

تست‌های مرتبط:

- `tests/test-upload-guard.php` — منطق پایه (بلاک‌لیست، نگاشت MIME، سقف حجم، ریاضیات سهمیه، دفتر فایل‌های معلق)
- `tests/test-upload-report-scenarios.php` — بازپخش دو سناریوی گزارش امنیتی تیر ۱۴۰۵ (سیل ۵۰ درخواستی و دور زدن `.pht`)
- `tests/test-upload-guard-humanshield-bridge.php` — قرارداد override بین هستهٔ افزونه و افزودنی Human Shield
- `tests/test-upload-multifield-form.php` — فرم چندفیلدی سرتاسر: شمارش فیلد، سهمیه، تنظیمات هر فیلد، و هم‌خوانی سقف دقیقه‌ای Human Shield با عرض فرم
- F07 (چند فایل در یک فیلد، توکن آپلود، جایگاه‌ها، حالت‌های ذخیره): `tests/test-upload-token.php`، `tests/test-upload-keys-roundtrip.php`، `tests/test-upload-keys-parity.js`، `tests/test-upload-queue-browser.js`، `tests/test-upload-viewer-csv.js`، `tests/test-upload-plan-gating.js` و `tests/test-upload-multi-submit-http.php` (وردپرس واقعی)
- `tests/test-upload-field-presets.php` — اعمال سمت سرور گزینه‌های «نوع فایل‌های قابل قبول» و معافیت کادر پاسخ
- `tests/test-upload-html-blocklist.php` — رگرسیون قدیمی‌تر بلاک‌لیست پسوند
