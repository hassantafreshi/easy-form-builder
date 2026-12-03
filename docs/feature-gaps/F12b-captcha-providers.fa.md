وضعیت: پیاده‌سازی شد (A تا K انجام شد، 2026-11-15؛ F12b-L — صفحهٔ تنظیمات جدا برای هر افزونهٔ کپچا — انجام شد، 2026-11-15، approved by owner (2026-11-15)؛ Checkpointها پایین؛ همهٔ پرسش‌های باز و کدهای افزونه را مالک در 2026-11-14 تأیید کرد — approved by owner (2026-11-14)) · اولویت: P1 · تلاش: L (هسته M + افزونه‌ها هر کدام S) · وابستگی: F12 (کپچا و ضداسپم هسته)، F15 (خروجی و ورودی فرم)، F11 (`Rate_Limit`)، F13 (حالت IP)، F18 (پنجرهٔ ارتقا)؛ ساخت درست پس از F15

# F12b — کپچا به‌شکل افزونه، انتخاب v2 یا v3 گوگل برای هر فرم، چند فرم در یک صفحه، و چهار مورد باز F12

تاریخ: 2026-11-14، شاخهٔ `dev4`، افزونهٔ 4.3.1 (F12 هنوز منتشر نشده است). همهٔ ارجاع‌های `file:line` روی همین شاخه با خواندن کد بررسی شده‌اند؛ پیش از ویرایش هر محل دوباره grep کن. مرجع اجرا: [راهنمای پیاده‌سازی](IMPLEMENTATION-PLAYBOOK.en.md) (§1.6، §1.7، Recipe C §4، Recipe F §7، §9)، [F12](F12-spam-core.fa.md)، `docs/spam/README.en.md`، `docs/spam/captcha-contract.en.md`، [F20 §5 ردیف P20](F20-customer-portal.fa.md).

**درخواست مالک (ترجمه):** «کاربر بتواند CAPTCHA نسخهٔ ۲ یا ۳ را انتخاب کند و نمایش دهد؛ چند فرم در یک صفحه را برای این سناریو در نظر بگیر. کپچاهایی مثل Cloudflare و کپچاهای دیگری که رقبا دارند و ما نداریم هم اضافه شوند و کاربر بتواند کامل سفارشی‌شان کند. همهٔ کپچاها جز گوگل در Free Plus و پلن‌های پولی باشند. همهٔ سناریوهای ممکن را دقیق تست کن. کپچاهای دیگر باید افزونه باشند تا حجم فایل‌های هستهٔ Easy Form Builder بالا نرود؛ اعتبارسنجی و تنظیماتشان هم همین‌طور.» به‌علاوه (دستور بعدی مالک): چهار موردی که F12 باز گذاشت در همین تسک **رفع** شوند (زیرتسک D).

---

## هدف

1. **هسته فقط Google reCAPTCHA دارد**، رایگان، با چهار حالت برای هر فرم: v2 تیک‌دار، v2 نامرئی، v3 با امتیاز، و v3 با بازگشت به v2 هنگام امتیاز پایین؛ به‌علاوهٔ خاموش.
2. **قرارداد ارائه‌دهندهٔ کپچا (نسخهٔ ۲) در هسته**: کوچک، نسخه‌دار و پایدار. هر افزونه یک ارائه‌دهنده ثبت می‌کند و هسته select سازنده، زبانهٔ تنظیمات، اعتبارسنجی، `forms/{id}/schema` و AutoPilot را از روی رجیستری می‌سازد. هیچ کد مخصوص یک ارائه‌دهنده (جز گوگل) در هسته نمی‌ماند.
3. **افزونه‌های ارائه‌دهنده** در `vendores-efb`، هر کدام یک افزونه مثل درگاه‌های پرداخت، فقط Free Plus و Pro: Cloudflare Turnstile و hCaptcha (از هسته بیرون می‌روند)، ALTCHA (اثبات کار، میزبانی روی خود سایت)، کپچای پرسش و ریاضی، و Friendly Captcha.
4. **چند فرم در یک صفحه** با هر ترکیبی از ارائه‌دهنده‌ها بدون تداخل کار کند.
5. **چهار مورد باز F12** بسته شوند: کپچای فرم ثبت‌نام و ورود در سرور، اعلان «ضداسپم را روشن کنید» برای سایت‌های به‌روزشده، کپچا و محدودیت نرخ برای جعبهٔ پاسخ، و کلیدهای secret فقط‌نوشتنی.
6. **ماتریس کامل سناریو و تست** برای همهٔ موارد بالا.

---

## وضعیت فعلی با شاهد

| موضوع | آنچه هست | شاهد |
|---|---|---|
| ارائه‌دهنده‌ها | فهرست ثابت چهارتایی در هسته؛ کلیدها، نشانی siteverify، handle اسکریپت و میزبان‌های CSP برای هر کدام سخت‌کد شده | `includes/class-Emsfb-captcha.php:27-52` |
| اسکریپت | یک اسکریپت گوگل (`render=<v3 key>` یا `explicit`)؛ hCaptcha و Turnstile جدا؛ `defer` | `class-Emsfb-captcha.php:167-219` |
| ویجت | `widget_html()` با شاخه برای هر ارائه‌دهنده؛ v2 همان `#gRecaptcha` نسخهٔ 4.3.1 | `class-Emsfb-captcha.php:265-301` |
| بررسی سرور | `verify()` با شاخهٔ hCaptcha (`sitekey`) و Turnstile (`idempotency_key`)؛ hostname برای همه جز v2؛ action فقط `efb_submit` ثابت | `class-Emsfb-captcha.php:323-368`، `ACTION` در 44 |
| حالت‌های گوگل | فقط v2 تیک‌دار و v3؛ **v2 نامرئی و بازگشت v3→v2 وجود ندارد**؛ action هر فرم قابل تنظیم نیست؛ پنهان کردن نشان، تم، اندازه و چینش قابل تنظیم نیست | grep `invisible` و `badge` در `includes/` بی‌نتیجه؛ `captcha-efb.js:18` |
| runtime مرورگر | `window.EFBCaptcha`؛ توکن‌ها در نقشهٔ `tokens[ctx]` که برای همهٔ فرم‌ها `ctx='form'` است (برخورد بین فرم‌ها در `token()`)؛ `reset(fid)` همهٔ ویجت‌های `data-formid=-1` را با هم reset می‌کند (جعبهٔ پیگیری و پرتال) | `public/assets/js/captcha-efb.js:19,30,45-52,146-159` |
| رندر دوگانهٔ v2 | `loadCaptcha_efb()` همهٔ `.g-recaptcha`ها را با کلید **سراسری** v2 رندر می‌کند | `public/assets/js/core-efb.js:2582-2604` |
| شناسهٔ تکراری | `id="gRecaptcha"` و `id="step-1-efb-msg"` برای هر فرم صفحه تکرار می‌شود؛ جعبهٔ پیگیری هم `#gRecaptcha` دارد | `class-Emsfb-captcha.php:288`، `class-Emsfb-formbuilder.php:2713,2729`، `class-Emsfb-public.php:2398`؛ BUGS-FOUND ردیف «`id="gRecaptcha"`» |
| رندر فرم | کلید غایب ⇒ کل فرم نمایش داده نمی‌شود («The form is not shown…») | `class-Emsfb-public.php:2021-2040` |
| ثبت‌نام و ورود | `$skip_captcha` فقط داخل بلوک فرم معمولی مقدار می‌گیرد (بلوک 3269، مقداردهی 3450)، پس توکن ثبت‌نام و ورود هرگز بررسی نمی‌شود | `class-Emsfb-public.php:3269,3450,3626-3628`؛ BUGS-FOUND F12 «باز» |
| جعبهٔ پاسخ | `forms/response/add` مقدار `valid` را می‌خواند ولی **هیچ** بررسی کپچا یا محدودیت نرخ ندارد | `set_rMessage_id_Emsfb_api()` در `class-Emsfb-public.php:6201`، خواندن `valid` در 6266 |
| جعبهٔ پیگیری | بررسی با سرویس سایت (P20) | `verify_tracker_captcha_efb()` در `class-Emsfb-public.php:4636-4670` |
| secretها در صفحهٔ مدیر | کل ردیف تنظیمات (`secretKey`، `rc3SecretKey`، `hcSecretKey`، `tsSecretKey`، کلیدهای Stripe و PayPal) در `ajax_object_efm.setting` چاپ می‌شود؛ secret نسخهٔ ۲ در `<input type="text">` با `value` نمایش داده می‌شود | `class-Emsfb-panel.php:397-405,439` و `37,292`؛ `class-Emsfb-create.php:68`؛ `class-Emsfb-addon.php:52`؛ `list_form-efb.js:1292,1681` |
| secretهای تازهٔ F12 | زبانهٔ کپچاها مقدار را نشان نمی‌دهد (فقط «ذخیره شد») ولی در همان `ajax_object_efm.setting` هست | `spam-settings-efb.js:36-48`؛ `Spam::settings_for_admin` در `class-Emsfb-spam.php:157-163` |
| اعلان سایت به‌روزشده | فقط عبارت `spamSuggestNotice` هست؛ نمایش داده نمی‌شود | `functions.php:5757`؛ F12 تصمیم ۱ |
| الگوی ذخیرهٔ secret رمزشده | PAY00: گزینهٔ `emsfb_pgw_<slug>`، `sodium_crypto_secretbox`، نمایش «•••• abcd» | `includes/payments/class-Emsfb-payment-secrets.php:1-60`، `class-Emsfb-payment-admin.php:307` |
| الگوی افزونه | کد `AdnXXX`، سطح در `addon_required_package_efb()`، فهرست کلیدها، فایل‌های لازم و فایل‌های ترجمه؛ بارگذاری `vendor/<dir>/routes-efb.php` فقط وقتی پرچم روشن و سازگار است | `functions.php:7470-7487,7608-7660,7670-7690`؛ `includes/payments/class-Emsfb-payment-registry.php:151-159`؛ `vendores-efb/mollie/routes-efb.php` |
| انتشار | نسخهٔ پایدار 4.3.1؛ یادداشت‌های F12 (hCaptcha، Turnstile، v3) فقط در «Upgrade Notice» بدون شمارهٔ نسخه؛ **F12 منتشر نشده است** | `readme.txt:7,452-460`؛ `emsfb.php:6` |

**اندازه‌گیری حجم امروز (F12 در هسته):** لایهٔ کپچا: `class-Emsfb-captcha.php` ۲۱٬۰۳۰ بایت، `captcha-efb.js` ۹٬۶۲۲، `captcha-functions-efb.php` ۱٬۲۰۶ (مجموع ۳۱٬۸۵۸ بایت). سطرهای مخصوص hCaptcha و Turnstile (grep برای `hcaptcha|turnstile|hcSiteKey|tsSiteKey|hcSecret|tsSecret`): PHP حدود ۴٬۳ کیلوبایت (`class-Emsfb-captcha.php` ۲٬۳۷۸، `functions.php` ۵۹۷، `class-Emsfb-spam.php` ۴۲۲، `class-Emsfb.php` ۳۵۸، `class-Emsfb-cache-compat.php` ۲۰۹، بقیه زیر ۱۲۰)؛ JS حدود ۳٬۲ کیلوبایت (`spam-settings-efb.js` ۱٬۷۲۲، `captcha-efb.js` ۱٬۰۳۷، بقیه زیر ۲۱۰)؛ CSS صفر. مجموع حدود **۷٬۵ کیلوبایت** کد مخصوص این دو، به‌علاوهٔ شاخه‌های عمومی‌ای که فقط به‌خاطر آن‌ها هست.

---

## رقبا

اطلاعات عمومی مستندات هر محصول در زمان نوشتن؛ ردیف‌های «تأیید شود» پیش از انتشار متن بازاریابی دوباره بررسی شوند.

| محصول | کپچاها | نکته |
|---|---|---|
| WPForms | reCAPTCHA v2 تیک‌دار، v2 نامرئی، v3؛ hCaptcha؛ Turnstile (حتی Lite)؛ Custom Captcha (ریاضی یا پرسش، پولی)؛ Akismet | Turnstile سه نوع ویجت دارد |
| Gravity Forms | فیلد reCAPTCHA v2 (تیک‌دار و نامرئی)؛ v3 و Turnstile با افزونهٔ رسمی (تأیید شود) | هانی‌پات و Akismet |
| Fluent Forms | v2، v3، hCaptcha، Turnstile | رایگان |
| Formidable | v2، v2 نامرئی، v3، hCaptcha، Turnstile | هانی‌پات، Akismet، StopForumSpam |
| Forminator | v2 تیک‌دار و نامرئی، v3، hCaptcha، Turnstile | هانی‌پات |
| Ninja Forms | v2 و v3؛ hCaptcha و Turnstile بیشتر با افزونهٔ ثالث (تأیید شود) | Akismet |
| Contact Form 7 | v3 در Integration؛ Turnstile داخلی از 6.1؛ تگ Quiz (پرسش و پاسخ)؛ Really Simple CAPTCHA (تصویری، افزونهٔ جدا) | hCaptcha با افزونهٔ ثالث |
| Jotform | فیلد CAPTCHA (reCAPTCHA یا کپچای تصویری ساده) (تأیید شود) | سرویس میزبانی‌شده |
| ما پس از F12b | v2، v2 نامرئی، v3، v3→v2 در هسته؛ Turnstile، hCaptcha، ALTCHA، پرسش و ریاضی، Friendly در افزونه | تنها گزینهٔ بدون سرویس بیرونی که کار نمی‌کند جایی که گوگل مسدود است: ALTCHA و پرسش |

**نامزدها و توصیه:**

| نامزد | توصیه | دلیل |
|---|---|---|
| Cloudflare Turnstile | **ساخته شود** (`AdnCTS`) — کد approved by owner (2026-11-14) | رایگان، بیشتر بدون تعامل، داده کمتر از گوگل، در ایران و کشورهای عربی معمولاً در دسترس (تأیید شود)، رقبا همه دارند |
| hCaptcha | **ساخته شود** (`AdnHCP`) — کد approved by owner (2026-11-14) | رقبا همه دارند؛ چالش متنی و کوکی دسترس‌پذیری؛ شرکت آمریکایی، احتمال مسدودی برای ایران به‌خاطر تحریم (در متن تنظیمات گفته شود) |
| ALTCHA | **ساخته شود، اولویت بالا** (`AdnALT`) — کد approved by owner (2026-11-14) | متن‌باز MIT، اثبات کار روی خود سایت، **هیچ داده‌ای از سایت بیرون نمی‌رود**، بدون کوکی، کار در ایران و جاهایی که گوگل مسدود است، GDPR ساده، بدون معما |
| کپچای پرسش و ریاضی | **ساخته شود** (`AdnQCP`) — کد approved by owner (2026-11-14) | روی خود سایت، بدون سرویس، برای صفحه‌خوان متن ساده؛ WPForms و CF7 دارند؛ ضعیف در برابر ربات هدفمند (صادقانه گفته شود) |
| Friendly Captcha (v2) | **ساخته شود** (`AdnFRC`) — کد approved by owner (2026-11-14) | اروپایی، بدون کوکی و معما، بازار GDPR؛ نسخهٔ رایگان محدود است |
| MTCaptcha | فاز ۲ (`AdnMTC` رزرو) | چالش صوتی و GDPR، ولی تقاضای کم |
| ArCaptcha (سرویس ایرانی) | فاز ۲، تصمیم مالک | فقط بازار ایران؛ نیاز به بررسی قرارداد و دسترس‌پذیری |
| Yandex SmartCaptcha | **ساخته نشود** | انتقال داده به روسیه، مشکل GDPR و تحریم، تقاضای کم |
| GeeTest | **ساخته نشود** | پولی و سازمانی، داده در چین، پیچیدگی |
| کپچای تصویری | **ساخته نشود** | WCAG 1.1.1 را بدون جایگزین صوتی رد می‌کند، OCR آن را می‌شکند، به GD نیاز دارد؛ ALTCHA و پرسش جای آن را می‌گیرند |
| reCAPTCHA Enterprise | فاز ۲ | Google کلیدهای Classic را به Google Cloud منتقل می‌کند ولی siteverify همچنان کار می‌کند؛ سهمیهٔ رایگان ماهانه ۱۰٬۰۰۰ ارزیابی در متن راهنما گفته شود |

---

## مشخصات رفتار و تجربهٔ کاربری

### ۱. گوگل در هسته (رایگان)

| حالت | شناسهٔ ارائه‌دهنده | کلید لازم | رفتار |
|---|---|---|---|
| v2 تیک‌دار | `recaptcha_v2` | `siteKey`/`secretKey` (موجود) | همان امروز |
| v2 نامرئی | `recaptcha_v2i` (تازه) | `rciSiteKey`/`rciSecretKey` (تازه؛ کلید v2 نوع Invisible در کنسول گوگل از نوع تیک‌دار جداست) | `grecaptcha.render(el,{sitekey,size:'invisible',badge})` و `grecaptcha.execute(widgetId)` هنگام ارسال؛ اگر گوگل چالش نشان داد، ارسال تا حل آن صبر می‌کند |
| v3 | `recaptcha_v3` | `rc3SiteKey`/`rc3SecretKey` (موجود) | `execute(key,{action})` هنگام ارسال (توکن ۲ دقیقه)؛ امتیاز با آستانهٔ فرم |
| v3 با بازگشت به v2 | `recaptcha_v3` + `rc3_fallback='1'` | هر دو جفت v3 و v2 | امتیاز پایین ⇒ سرور `{success:false, code:'efb_captcha_challenge'}` و هیچ چیز ذخیره نمی‌شود؛ مرورگر ویجت v2 تیک‌دار را در همان جعبهٔ همان فرم رندر می‌کند و پیام «لطفاً تأیید کنید که ربات نیستید» را در ناحیهٔ زنده می‌گذارد؛ ارسال بعدی با `captcha_kind='v2'` فقط با secret نسخهٔ ۲ بررسی می‌شود. سرور توکن v2 را فقط برای فرمی می‌پذیرد که `rc3_fallback` دارد |
| خاموش | — | — | تیک `captcha` خاموش؛ چک‌های نرم F12 می‌مانند |

- **تنظیمات سایت** (تنظیمات › کپچاها): جفت کلیدهای v2، v2 نامرئی و v3 جدا، با پیوند کنسول گوگل؛ `rc3Threshold`، `rc3_low_action` (موجود)؛ `rc_host`: `google.com` یا `recaptcha.net` (اسکریپت `https://www.recaptcha.net/recaptcha/api.js` و siteverify همان میزبان؛ برای جاهایی که google.com مسدود است و Google خودش آن را پیشنهاد می‌کند). پیش‌فرض `google.com`؛ نصب تازه با زبان `fa_IR` پیش‌فرض `recaptcha.net`.
- **تنظیمات هر فرم** (کلیدهای جدول پایین): حالت (پیش‌فرض سایت، چهار حالت)، آستانه، action (پیش‌فرض `efb_submit`؛ فقط `[A-Za-z0-9_/]`، حداکثر ۴۰؛ سرور با مقدار ذخیره‌شدهٔ فرم مقایسه می‌کند، هرگز از درخواست)، تم (`light`/`dark`/`auto` از `prefers-color-scheme`)، اندازه (`auto`: compact زیر ۳۰۴px، `normal`، `compact`)، زبان (`''` = زبان صفحه با `Captcha::lang()`، شامل `fa` و `ar`؛ یا کد دستی)، چینش (`start`/`center`/`end` با خاصیت منطقی)، جای نشان برای v2 نامرئی و v3 (`bottomright`، `bottomleft`، `inline`، `hidden`).
- **پنهان کردن نشان:** فقط با `hidden`، و آن‌وقت متن `rc3Notice` با پیوند سیاست حریم خصوصی و شرایط گوگل **همیشه** زیر دکمهٔ ارسال رندر می‌شود (قاعدهٔ گوگل؛ `Captcha::notice_html()`، `class-Emsfb-captcha.php:304-312`). سازنده هنگام انتخاب `hidden` این را می‌گوید؛ حذف متن ممکن نیست.
- **پیام‌های خطا:** پیش‌فرض‌ها (`errorCaptcha`، `captchaExpired`، `captchaFailed`)؛ هر فرم می‌تواند `cp_msg_failed` و `cp_msg_required` خودش را داشته باشد (متن ساده، حداکثر ۲۰۰ نویسه).
- **کلید غایب:** امروز کل فرم پنهان می‌شود (`class-Emsfb-public.php:2023`). این رفتار عوض می‌شود: فرم با زنجیرهٔ بازگشت §۵ نمایش داده می‌شود و فقط مدیرِ واردشده پیام «کلیدهای کپچا تنظیم نشده‌اند» را بالای فرم می‌بیند. فرم بدون محافظت هرگز بی‌صدا نمی‌ماند.

### ۲. قرارداد ارائه‌دهنده (نسخهٔ ۲) در هسته

**سمت سرور** (`includes/captcha/`، namespace `Emsfb\Captcha`):

```php
// افزونه: vendor/<dir>/captcha-efb.php (بارگذاری فقط وقتی پرچم AdnXXX روشن و سازگار است)
add_action('efb_register_captcha_providers', static function ($registry) {
    if (!class_exists('\Emsfb\Captcha\Provider')) return;          // هستهٔ قدیمی
    require_once __DIR__ . '/class-Emsfb-turnstile-provider.php';
    $registry->register(new \Emsfb\Captcha\Turnstile_Provider());
});

abstract class Provider {
    const API = 2;                                   // نسخهٔ قرارداد ارائه‌دهنده
    abstract public function id();                   // /^[a-z][a-z0-9_]{2,23}$/؛ پیشوند recaptcha_ فقط برای هسته
    abstract public function label();
    public function addon_key() { return null; }     // 'AdnCTS'؛ null فقط برای هسته
    public function plan() { return 'free_plus'; }    // free | free_plus | pro
    public function kind() { return 'widget'; }      // widget | invisible | endpoint (چالش از REST خود سایت)
    public function token_ttl() { return 120; }      // ثانیه؛ runtime پیش از انقضا دوباره می‌گیرد
    abstract public function settings_schema();      // فیلدهای تنظیمات سایت (پایین)
    public function form_options_schema() { return array(); } // گزینه‌های هر فرم (پایین)
    public function sanitize_setting($key, $value) { /* پیش‌فرض: از روی schema */ }
    public function sanitize_form_option($key, $value) { /* پیش‌فرض: از روی schema */ }
    public function ready(array $settings) { /* پیش‌فرض: همهٔ فیلدهای required پر */ }
    abstract public function widget(array $ctx);     // ['attrs'=>[...], 'config'=>[...JSON عمومی], 'after_html'=>'']
    abstract public function scripts(array $ctx);    // [['handle'=>'efb-cp-turnstile','src'=>…,'adapter'=>…,'ver'=>…]]
    abstract public function verify($token, array $ctx); // نتیجهٔ استاندارد (پایین)
    public function verify_hosts() { return array(); }    // allow-list میزبان siteverify
    public function csp_hosts() { return array(); }
    public function privacy() { return array('sends' => array(), 'where' => '', 'cookies' => false); }
    public function test_keys() { return null; }      // کلیدهای آزمایشی رسمی، فقط برای تست
    public function rest_routes($ns) {}               // فقط kind=endpoint: زیر Emsfb/v1/captcha/{id}/…
    public function lang_map($wp_locale) { return \Emsfb\Captcha::lang($wp_locale); }
}
```

- `Registry::register()` شناسهٔ بدشکل، تکراری، `API` بزرگ‌تر از هسته (پیام «افزونه را به‌روز کنید»، همان الگوی `Payments\Registry::register`) و `addon_key` ناشناخته را رد می‌کند. فیلتر `efb_captcha_providers` فهرست نهایی را می‌دهد. خطاهای ثبت در Request Health و صفحهٔ افزونه‌ها نمایش داده می‌شوند.
- **schema تنظیمات:** هر فیلد `{key, type: text|secret|select|number|toggle, label_key, help_key, required, default, pattern, values, public}`. فیلد `secret` هرگز `public` نیست و همیشه فقط‌نوشتنی است (D4). `public: true` یعنی به صفحه می‌رود (مثلاً site key).
- **schema گزینه‌های فرم:** هر گزینه `{key: 'cp_*', type: enum|number|text|toggle, values, default, min, max, maxlen, label_key, group: appearance|behaviour|texts}`. کلیدهای فرم همیشه با `cp_` شروع می‌شوند (به‌جز `rc3_threshold`، `rc3_action`، `rc3_fallback` گوگل برای سازگاری).
- **نتیجهٔ verify:** `['ok'=>bool, 'code'=>''|config|missing|network|invalid_response|failed|expired|replay|hostname|action|low_score, 'score'=>?float, 'codes'=>[…], 'hostname'=>?string, 'action'=>?string, 'ts'=>?int]`. هسته روی هر نتیجه بررسی‌های مشترک را انجام می‌دهد: hostname (اگر ارائه‌دهنده برگرداند؛ فیلتر موجود `efb_captcha_check_hostname`)، action (اگر پشتیبانی شود)، سن توکن با `ts` و `token_ttl`، و **محافظ تکرار** (پایین). هیچ‌کدام از این‌ها کار افزونه نیست.
- **درخواست بیرونی:** افزونه از `\Emsfb\Captcha::http_post($provider, $url, $body, $headers)` استفاده می‌کند: `wp_remote_post` با `timeout => 8`، `redirection => 0`، میزبان فقط از `verify_hosts()`، `WP_Error` یا JSON نامعتبر ⇒ `network`/`invalid_response` (بسته). `remoteip` هرگز فرستاده نمی‌شود (تصمیم ۵ F12). توکن و secret هرگز لاگ نمی‌شوند؛ `efb_trace('submit.blocked', ['gate'=>'captcha_'.$id,'codes'=>…])` فقط کد دارد.
- **محافظ تکرار:** هسته پس از `ok`، `Rate_Limit::reserve('cptk', hash('sha256',$token), '0', <now+ttl+60>, 1)` می‌زند و `request_id` عملیات را کنار آن نگه می‌دارد. همان `request_id` (تلاش دوبارهٔ شبکه، `Form_Runtime::replay`) پذیرفته می‌شود؛ هر درخواست دیگری با همان توکن `replay` می‌گیرد. Turnstile همچنان `idempotency_key = request_id` می‌فرستد.
- **ذخیرهٔ تنظیمات افزونه‌ها:** گزینهٔ `emsfb_cpv_<id>` (autoload خاموش) به شکل `{v:1, public:{…}, secret:{key:'enc:v1:…'}, updated_at}`؛ رمزنگاری با همان `Payments\Secrets` (به `Emsfb\Secrets` با alias تعمیم می‌یابد، بدون تغییر قالب `enc:v1:`). کلیدهای عمومی همهٔ ارائه‌دهنده‌ها در گزینهٔ `emsfb_cpv_public` (autoload روشن) تا رندر فرم پرس‌وجوی اضافه نداشته باشد. کلیدهای گوگل در `emsfb_setting` می‌مانند (سازگاری با جعبهٔ پیگیری و افزونه‌های قدیمی)، ولی فقط‌نوشتنی می‌شوند (D4).

**سمت مرورگر** (`captcha-efb.js`، همان `window.EFBCaptcha`، بدون شکستن نسخهٔ ۱):

```js
// فایل adapter افزونه، وابسته به efb-captcha-js؛ هیچ متغیر سراسری دیگری تعریف نمی‌کند
window.EFBCaptcha.provider('turnstile', {
  ready: () => !!(window.turnstile && window.turnstile.render),
  render: (el, cfg, cb) => window.turnstile.render(el, { sitekey: cfg.sitekey, action: cfg.action, theme: cfg.theme,
            size: cfg.size, appearance: cfg.appearance, language: cfg.lang, callback: cb.solved,
            'expired-callback': cb.expired, 'error-callback': cb.error, 'timeout-callback': cb.expired }),
  execute: (id, cfg) => /* Promise<token> برای kind=invisible یا appearance=execute */,
  reset: (id) => window.turnstile.reset(id),
  remove: (id) => window.turnstile.remove(id),
});
```
- runtime هسته: پیدا کردن جعبه‌ها، شناسهٔ یکتا، رندر تنبل، بارگذاری اسکریپت ارائه‌دهنده در صورت نبود، نگه‌داشت توکن برای هر جعبه، `beforeSend`، `reset`، پیام‌های ناحیهٔ زنده، و رویداد `efb:captcha`. adapter فقط چهار تابع بالا را دارد (هدف: هر adapter زیر ۲ کیلوبایت).
- پیکربندی هر جعبه در `data-efb-captcha='{…JSON عمومی…}'` روی خود جعبه است (بدون اسکریپت درون‌خطی، سازگار با CSP و صفحهٔ کش‌شده).

**سازگاری با قرارداد نسخهٔ ۱ (P20، جعبهٔ پیگیری، F20):** `efb_captcha_api()`، `efb_captcha_widget()`، `efb_captcha_verify()` = `Spam::verify_captcha()`، `EFBCaptcha.token(ctx)`، `reset(-1)` و رویداد `efb:captcha` با همان امضا و کدها می‌مانند. `efb_captcha_api()['version']` همان `1` می‌ماند (تغییر افزایشی است) و کلیدهای تازهٔ `contract => 2` و `providers` (شناسه‌های ثبت‌شده و در دسترس روی این پلن) اضافه می‌شوند. `providers` نسخهٔ ۱ چهار شناسهٔ ثابت بود؛ حالا فهرست رجیستری است و مصرف‌کنندهٔ قدیمی فقط باید `in_array` بزند (سند قرارداد این را از اول گفته بود: «New codes or keys may be added»).

### ۳. افزونه‌های ارائه‌دهنده (Free Plus و Pro)

هر افزونه: پوشهٔ `vendores-efb/<dir>`، فایل `captcha-efb.php` (ثبت)، کلاس ارائه‌دهنده، `assets/<id>-adapter-efb.js`، کلاس عبارت‌ها و `languages/locales.json` (الگوی `mollie-phrases-efb.php`)، و ردیف در چهار فهرست `functions.php` با سطح `3`. سطح هر ارائه‌دهنده در `plan()` هم `free_plus` است.

| | Turnstile (`AdnCTS`، `turnstile`) | hCaptcha (`AdnHCP`، `hcaptcha`) | ALTCHA (`AdnALT`، `altcha`) | پرسش و ریاضی (`AdnQCP`، `question`) | Friendly (`AdnFRC`، `friendly`) |
|---|---|---|---|---|---|
| تنظیمات سایت | site key، secret | site key، secret | کلید HMAC (خودکار ساخته می‌شود، secret)، سختی پیش‌فرض، عمر چالش | نوع (ریاضی، پرسش‌های من، هر دو)، فهرست پرسش و پاسخ‌های قابل قبول برای هر زبان، سختی ریاضی | site key، کلید API (secret)، نقطهٔ پایانی `global`/`eu` |
| گزینهٔ فرم | تم، اندازه (`normal`/`flexible`/`compact`/`auto`)، ظاهر (`always`/`execute`/`interaction-only`)، زبان، چینش، action، retry، پیام‌ها | تم، اندازه (`normal`/`compact`/`invisible`)، زبان، چینش، پیام‌ها | شروع (`onload`/`onfocus`/`onsubmit`)، پنهان کردن پانویس و نشان، حالت شناور، سختی، چینش، پیام‌ها | نوع، چینش، برچسب و راهنما، پیام‌ها | تم، شروع (`auto`/`focus`/`none`)، زبان، چینش، پیام‌ها |
| بررسی | `challenges.cloudflare.com/turnstile/v0/siteverify` با `idempotency_key`؛ hostname و action؛ ۳۰۰ ثانیه، یک‌بارمصرف | `api.hcaptcha.com/siteverify` با `sitekey`؛ hostname | محلی: امضای HMAC، `sha256(salt+number)`، انقضا از salt، یک‌بارمصرف با محافظ تکرار | محلی: پاسخ با HMAC در توکن چالش، یکسان‌سازی ارقام فارسی و عربی و `ی/ي`، `ک/ك`، بی‌حساسیت به حروف | `global.frcapi.com/api/v2/captcha/siteverify` با سرآیند `X-API-Key` و `sitekey`؛ origin (تأیید با مستندات روز) |
| چالش | ویجت | ویجت | `GET Emsfb/v1/captcha/altcha/challenge` (عمومی، `no-store`، `Rate_Limit` برای هر IP ۶۰ در دقیقه) | `GET Emsfb/v1/captcha/question/challenge` (همان قواعد) | ویجت |
| دادهٔ خروجی | توکن به Cloudflare؛ مرورگر مستقیم IP و اطلاعات مرورگر را می‌دهد | همان، به Intuition Machines (آمریکا) | **هیچ** | **هیچ** | به Friendly Captcha (اروپا)، بدون کوکی |
| دسترس‌پذیری | بیشتر بدون تعامل؛ چالش صوتی ندارد (گفته شود) | چالش متنی و کوکی دسترس‌پذیری hCaptcha | بدون معما، چک‌باکس با برچسب و `aria-live` | متن ساده با `<label>`؛ ریاضی به‌صورت متن، نه تصویر | بدون معما |
| ایران و کشورهای عربی | معمولاً در دسترس (تأیید شود) | احتمال مسدودی برای ایران | همه‌جا | همه‌جا | احتمال محدودیت (تأیید شود) |

- **کامل قابل سفارشی:** همهٔ گزینه‌های بالا در سازنده زیر select ارائه‌دهنده، از روی `form_options_schema()`، با پیش‌نمایش جای‌نگه‌دار (نه ویجت واقعی). پیش‌فرض‌ها از تنظیمات سایت می‌آیند.
- **ALTCHA:** فایل JS ویجت (MIT) داخل افزونه است، نه CDN. متن‌ها با ویژگی `strings` از عبارت‌های خود ما (فارسی و عربی هم). سختی پیش‌فرض `maxnumber=100000`، عمر چالش ۲۰ دقیقه (مناسب فرم طولانی). چالش با focus اول روی فرم گرفته می‌شود تا صفحهٔ کش‌شده ضرری نزند.
- **پرسش و ریاضی:** پرسش هرگز در HTML نیست؛ از مسیر چالش زنده می‌آید و پاسخ درست فقط به‌صورت HMAC در توکن چالش است (فاز ۲ F12 بند ۱). در متن تنظیمات صادقانه گفته شود که این لایه فقط ربات‌های عمومی را می‌گیرد.
- **هم‌زیستی با Human Shield (AdnHSH):** Human Shield چالش دیداری ندارد. قاعده: یک فرم حداکثر **یک** چالش دیداری دارد (همان ارائه‌دهندهٔ فرم). فیلتر تازهٔ `efb_captcha_active_for_form` (`$provider|null, $ctx`) به Shield می‌گوید فرم کپچای دیداری دارد تا اگر روزی چالش اضافه کرد، دومی نسازد. silentCAPTCHA افزونهٔ Shield Security بدون تغییر دروازهٔ سخت پس از کپچا است.

### ۴. چند فرم در یک صفحه

قواعد runtime (همه در `captcha-efb.js`؛ adapterها از آن پیروی می‌کنند):
1. **یک اسکریپت برای هر ارائه‌دهنده:** handle از رجیستری و یکتا. گوگل یک handle دارد: اگر v3 در صفحه هست `render=<v3 key>`، وگرنه `explicit`؛ ویجت‌های v2 و v2 نامرئی روی همان اسکریپت با `grecaptcha.render(el,{sitekey})` ساخته می‌شوند (رفتار F12 D، `class-Emsfb-captcha.php:191-211`).
2. **رندر صریح برای هر جعبه:** شناسهٔ جعبه `efb-cp-{fid}-{n}` (`n` شمارندهٔ رندر همان درخواست در PHP)؛ `#gRecaptcha` و `#step-1-efb-msg` تکراری حذف می‌شوند (کلاس `g-recaptcha` و `data-efb-legacy="gRecaptcha"` برای CSS قدیمی می‌ماند)؛ جست‌وجوی `core-efb.js:4375` به کلاس در محدودهٔ فرم تغییر می‌کند. `loadCaptcha_efb()` (`core-efb.js:2582-2604`) حذف و فقط به `EFBCaptcha.boot()` سپرده می‌شود.
3. **توکن برای هر جعبه:** نقشهٔ `tokens` با کلید شناسهٔ جعبه، نه `ctx` (`captcha-efb.js:30,47`). `reset(fid)` فقط جعبه‌های همان فرم و `reset(-1, ctx)` فقط همان زمینه را reset می‌کند (امضای قدیمی `reset(-1)` همهٔ زمینه‌های بیرون فرم را reset می‌کند، مثل امروز).
4. **توکن نامرئی هنگام ارسال:** v3 با action خود فرم، v2 نامرئی با `execute(widgetId)` همان فرم، Turnstile در حالت `execute`، ALTCHA در حالت `onsubmit`؛ همه با مهلت ۱۰ ثانیه و پیام خطا در ناحیهٔ زندهٔ همان فرم.
5. **بدون callback سراسری:** همه با تابع در `render`؛ هیچ `onload=<global>` در نشانی اسکریپت. adapter آمادگی را با `ready()` اعلام می‌کند و runtime با تلاش دوباره (حداکثر ۶۰ ثانیه، مثل `captcha-efb.js:98-103`) صبر می‌کند.
6. **رندر تنبل:** ویجت دیداری وقتی رندر می‌شود که جعبه دیده شود (`IntersectionObserver`، و در نبود آن فوراً). جعبه در مرحلهٔ آخر است، پس فرم چندمرحله‌ای توکن را در ابتدای فرم نمی‌سوزاند. توکن منقضی‌شده (`expired-callback`) پاک می‌شود و برای Turnstile `refresh-expired: auto`.
7. **فرم دیرآمده** (پنجرهٔ بازشو، زبانه، AJAX، Elementor و Gutenberg): `MutationObserver` موجود (`captcha-efb.js:175-186`) به‌علاوهٔ `EFBCaptcha.scan(root)` عمومی و گوش دادن به رویداد پنجرهٔ بازشوی Elementor. اگر اسکریپت ارائه‌دهنده enqueue نشده بود (فرمی که پس از `wp_footer` آمده)، runtime آن را از `src` درون پیکربندی جعبه بارگذاری می‌کند، فقط از میزبان‌های `csp_hosts()`. پیش‌نمایش ویرایشگر بلوک و Elementor فقط جای‌نگه‌دار نشان می‌دهد.
8. **مرحلهٔ مرور F10:** جعبه در مرحله‌ای است که دکمهٔ ارسال نهایی را دارد؛ وقتی مرور روشن است، همان مرحلهٔ مرور.
9. **صفحهٔ کش‌شده:** site key و پیکربندی در HTML ثابت‌اند (پس از تغییر کلید notice پاک کردن کش، F12)؛ ALTCHA و پرسش چالش را زنده می‌گیرند؛ توکن‌ها همیشه زنده‌اند.
10. **جعبهٔ پیگیری، جعبهٔ پاسخ و فرم در یک صفحه:** زمینه‌های `tracker` و `reply_{n}` جعبه‌های جدا با شناسهٔ یکتا دارند.

### ۵. سطح پلن، بازگشت و غیرفعال شدن

- گوگل در همهٔ پلن‌ها. هر ارائه‌دهندهٔ دیگر: `efb_plan_at_least_efb('free_plus')` **و** پرچم افزونه روشن و سازگار.
- **ارائه‌دهندهٔ مؤثر** (`Registry::effective_for($s0)`، در رندر، `forms/session/prepare`، ارسال، schema): ارائه‌دهندهٔ فرم ← اگر ثبت نشده (افزونه غیرفعال یا حذف)، پلن کافی نیست، یا آماده نیست: **حالت گوگل پیش‌فرض سایت اگر آماده است** ← وگرنه «بدون کپچا با چک‌های نرم اجباری»: هانی‌پات و حداقل زمان برای آن فرم روشن می‌شوند حتی با `spam_off`. مقدار ذخیره‌شدهٔ فرم دست نمی‌خورد تا فعال‌سازی دوباره همه چیز را برگرداند.
- **اعلان مدیر:** notice قابل بستن در صفحه‌های EFB: «N فرم از سرویس X استفاده می‌کنند که الان در دسترس نیست؛ این فرم‌ها با Y محافظت می‌شوند» با پیوند به فرم‌ها و دکمهٔ نصب یا ارتقا (F18، `prompt_state` ۳). همین در Request Health.
- **کاهش پلن:** همان زنجیره. **هرگز** فرم بی‌محافظت بی‌صدا نمی‌ماند و هرگز فرم کلاً پنهان نمی‌شود (پرسش باز ۷).

### ۶. مهاجرت از F12

F12 منتشر نشده است (`readme.txt` نسخهٔ پایدار 4.3.1؛ یادداشت‌های F12 بی شمارهٔ نسخه). پس **کد hCaptcha و Turnstile مستقیم به افزونه‌ها منتقل می‌شود** و هیچ لایهٔ سازگاری عمومی لازم نیست. برای سایت‌های توسعه و آزمایشی که F12 را داشتند: کلیدهای `hcSiteKey`، `hcSecretKey`، `tsSiteKey`، `tsSecretKey` در `emsfb_setting` می‌مانند تا افزونهٔ مربوط در اولین فعال‌سازی آن‌ها را به `emsfb_cpv_<id>` (رمزشده) منتقل و از ردیف تنظیمات حذف کند؛ تا آن زمان زنجیرهٔ بازگشت §۵ و notice «افزونهٔ hCaptcha را نصب کنید» اجرا می‌شود. توصیه: **بسته شدن فرم (fail closed) نه**، چون پاسخ‌های واقعی از دست می‌روند؛ **گوگل اگر آماده است، وگرنه چک‌های نرم اجباری با notice**. `captcha_provider` سایت با مقدار `hcaptcha`/`turnstile` حفظ می‌شود.

### UX، RTL، موبایل و دسترس‌پذیری

- هر جعبه `role="group"` با برچسب پنهان «Security check»، ناحیهٔ زندهٔ `role="alert" aria-live="assertive"` و شناسهٔ یکتا (`class-Emsfb-captcha.php:296-300`)؛ فوکوس پس از خطای کپچا به جعبه منتقل می‌شود. ترتیب Tab طبیعی است (`tabindex` اختیاری Google و hCaptcha دست نمی‌خورد).
- چینش با `justify-content` و `margin-inline`؛ در RTL «شروع» سمت راست است. اندازهٔ `auto` در عرض کمتر از ۳۰۴px (۳۷۵px منهای حاشیه) compact یا flexible می‌شود؛ هیچ اسکرول افقی.
- زبان ویجت `fa` و `ar` برای همهٔ ارائه‌دهنده‌هایی که پشتیبانی می‌کنند؛ در غیر این صورت `auto`. متن‌های ALTCHA و پرسش از عبارت‌های خود ما. ارقام فارسی و عربی در پاسخ پرسش و آستانه پذیرفته می‌شوند (`Spam::latin_digits`).
- ارائه‌دهنده‌ای که جایگزین صوتی ندارد (Turnstile، Friendly، ALTCHA چون معما ندارند؛ پرسش متنی است) در راهنمای سازنده صادقانه گفته می‌شود؛ reCAPTCHA v2 و hCaptcha چالش صوتی یا متنی خود را دارند.

---

## کلیدهای داده یا جداول

### تنظیمات سایت (گوگل، `emsfb_setting`)

| کلید | نوع | پیش‌فرض | عمومی؟ | sanitizer |
|---|---|---|---|---|
| `siteKey`/`secretKey` (موجود) | رشته | `''` | site key بله؛ secret هرگز | موجود + D4 |
| `rciSiteKey`/`rciSecretKey` (تازه) | رشته | `''` | site key بله؛ secret هرگز | `Spam::sanitize_setting` شاخهٔ تازه |
| `rc3SiteKey`/`rc3SecretKey`، `rc3Threshold`، `rc3_low_action` (موجود) | | | | موجود |
| `rc_host` (تازه) | `google.com`\|`recaptcha.net` | `google.com` (نصب تازهٔ fa: `recaptcha.net`) | بله | whitelist |
| `captcha_provider` (موجود) | شناسهٔ رجیستری | `recaptcha_v2` | بله | `Registry::valid()` به‌جای `Captcha::valid_provider` |
| `hcSiteKey`… `tsSecretKey` (F12) | | | | فقط خواندن برای مهاجرت؛ از `SETTING_DEFAULTS` حذف |

### تنظیمات افزونه‌ها

**از F12b-L (approved by owner 2026-11-15):** در ردیف تنظیمات اصلی (`emsfb_setting`)، هر افزونه یک کلید سطح‌بالای خودش: `captcha_<id>` = `{v:2, public:{…}, secret:{<key>:'enc:v1:…'}, updated_at}`؛ فقط از راه `efbFunction::set_setting_Emsfb()` با همان یک کلید نوشته می‌شود (بخش «F12b-L» پایین). پیش از آن (F12b): `emsfb_cpv_<id>` (autoload خاموش) و `emsfb_cpv_public` (autoload روشن) — یک بار به ردیف منتقل و پاک می‌شوند. بدون جدول تازه؛ بدون تغییر نسخهٔ پایگاه داده. محافظ تکرار در جدول موجود `emsfb_vrfy_rl_` (`Rate_Limit`).

### کلیدهای `valj_efb[0]` (scalar)

| کلید | مقدار | پیش‌فرض | sanitizer |
|---|---|---|---|
| `captcha` (موجود) | بولین | — | موجود |
| `captcha_provider` (موجود) | `''` یا شناسهٔ رجیستری (حتی ثبت‌نشده: `[a-z][a-z0-9_]{2,23}`، تا غیرفعال شدن افزونه مقدار را پاک نکند) | `''` | `Spam::sanitize_form_key` → `Registry::sanitize_form_key` |
| `rc3_threshold` (موجود)، `rc3_action`، `rc3_fallback` (تازه) | عدد، `[A-Za-z0-9_/]{1,40}`، `'1'`/`''` | `''` | شاخه‌های صریح |
| `cp_theme`، `cp_size`، `cp_lang`، `cp_align`، `cp_badge`، `cp_appearance`، `cp_start`، `cp_difficulty`، `cp_msg_failed`، `cp_msg_required`، … | از `form_options_schema()` ارائه‌دهنده | `''` (= تنظیم سایت) | شاخهٔ تازه در `sanitize_obj_msg_efb()` (`functions.php`، کنار کلیدهای F12) که هر کلید `cp_*` را به `Registry::sanitize_form_option($provider, $k, $v)` می‌دهد؛ کلید ناشناخته `''` |

قاعدهٔ پلی‌بوک §1.7: هیچ secretی در JSON فرم نیست؛ متن‌های `cp_msg_*` با `sanitize_text_field` و حداکثر ۲۰۰ نویسه.

---

## تغییرات سازنده یا پیشخوان

- **سازنده** (`spam-builder-efb.js:24-150`، که امروز `NAMES` و `PROVIDERS` ثابت دارد): فهرست از `efb_var.captcha_providers` (`Spam::localize_vars`، `class-Emsfb-spam.php:681-693`) با `{id, label, plan, addon, installed, available, ready, kind, options: schema}`. گزینه‌ها: «پیش‌فرض سایت»، چهار حالت گوگل، ارائه‌دهنده‌های ثبت‌شده؛ ارائه‌دهندهٔ نصب‌نشده با «نصب افزونه» و پیوند صفحهٔ افزونه‌ها؛ پلن ناکافی با قفل و پنجرهٔ F18 (`prompt_state` ۳). زیر select، کنترل‌های گزینه‌ها به‌صورت عمومی از schema (enum ⇒ select، number، text، toggle) ساخته می‌شوند. handler در `change_el_edit_Efb` همان الگوی F12 (`admin-efb.js`، `efbSpamBuilderChange`). شرط کپچا روی فرم پرداخت (`admin-efb.js` قاعدهٔ «payment forbidden») بدون تغییر.
- **تنظیمات › کپچاها** (`spam-settings-efb.js:22-150`): بخش گوگل (سه جفت کلید، `rc_host`، آستانه)، و یک fieldset برای هر ارائه‌دهندهٔ ثبت‌شده از روی `settings_schema()`. ذخیره از مسیر AJAX تازهٔ `efb_captcha_provider_save` (پایین)، نه ردیف `emsfb_setting`.
- **صفحهٔ افزونه‌ها:** پنج کارت تازه با کد، سطح Free Plus و توضیح حریم خصوصی.
- **اعلان‌ها:** D2 و §۵.

---

## رندر

| رندرکننده | تغییر |
|---|---|
| PHP `EFB_Form_Builder()` (`class-Emsfb-public.php:2017-2040`) | `Registry::effective_for()` و `Captcha::box_html($provider, $fid, $ctx, $step, $instance)` به‌جای دو شاخهٔ v2 و بقیه؛ پیام «فرم نشان داده نمی‌شود» حذف (§۱) |
| `fun_captcha_load_efb` / `fun_captcha_widget_efb` (`class-Emsfb-formbuilder.php:2692-2730`) | wrapper نازک روی `box_html`؛ بدون `#step-1-efb-msg` تکراری |
| JS `addNewElement` و پیش‌نمایش سازنده | جای‌نگه‌دار با نام ارائه‌دهنده و چینش (بدون ویجت واقعی) |
| `pro_els-efb.js`، نگاشت‌گر CF7 | بدون تغییر (CF7 تگ کپچا وارد نمی‌کند) |
| جعبهٔ پیگیری (`class-Emsfb-public.php:2382-2407`) | `Spam::captcha_widget('tracker')` برای همهٔ ارائه‌دهنده‌ها، از جمله v2 (حذف `#gRecaptcha` دستی 2398) |
| جعبهٔ پاسخ | D3 |
| ثبت‌نام و ورود | همان رندر فرم (D1) |

---

## مسیرهای REST/AJAX

- **عمومی، فقط ارائه‌دهنده‌های `endpoint`:** `GET Emsfb/v1/captcha/{id}/challenge`، ثبت در `Registry::register_routes()` تنها برای ارائه‌دهندهٔ ثبت‌شده و در دسترس؛ `permission_callback => '__return_true'` (مثل `forms/session/prepare`)؛ `Cache-Control: no-store`؛ `Rate_Limit::hit('cpch', ip, 60, 60)`؛ پاسخ بدون هیچ دادهٔ سایت. Human Shield فهرست مسیر ثابت دارد: مسیر به راهنمای هم‌زیستی اضافه می‌شود.
- **پیشخوان:** `efb_captcha_provider_save` (`{id, public:{…}, secret:{key: value|'' (نگه‌دار)|'__clear__'}}`)، `efb_spam_notice` (`{do: 'dismiss'|'enable'}`، D2). هر دو: `check_ajax_referer('wp_rest','nonce',false)` + `current_user_can('manage_options')`، پاسخ `wp_send_json_success`.
- `forms/message/add`، `forms/response/get`، `forms/response/add`، `verify/send` (F02) و مسیرهای پرداخت بدون مسیر تازه؛ فقط بررسی‌ها (پایین و D).

---

## اعتبارسنجی مرورگر و سرور

**سرور** (`get_form_public_efb()`، نقطهٔ ۴ ترتیب F12، `class-Emsfb-public.php:3620-3660`):
1. `$p = Registry::effective_for($s0, $settings)`؛ اگر `null` (بدون کپچا، §۵)، چک‌های نرم اجباری و ادامه.
2. `Spam::verify_captcha($token, 'form', ['form'=>$s0, 'provider'=>$p->id(), 'request_id'=>…, 'kind'=>$req['captcha_kind'] ?? ''])` ⇒ `Registry::verify()`: `verify()` ارائه‌دهنده، سپس hostname، action (برای گوگل `rc3_action` فرم)، سن و محافظ تکرار.
3. v3: امتیاز زیر آستانه ⇒ `rc3_fallback` روشن: `efb_captcha_challenge` (هیچ ذخیره)؛ وگرنه `low_score` نرم یا `block` (F12).
4. خطا ⇒ `wp_send_json_success(['success'=>false,'m'=>…,'code'=>'efb_captcha_'.$code])` با پیام فرم (`cp_msg_failed`) یا پیش‌فرض. هیچ ظرفیت، رزرو یا فایلی مصرف نمی‌شود (ترتیب F12).
5. پاک‌سازی کد گوگل‌محور قدیمی 3662-3712 به همین مسیر واحد.

**مرورگر:** `EFBCaptcha.beforeSend(data, fid)` (`captcha-efb.js:132-143`) برای هر `kind`؛ بررسی «تیک بزنید» (`core-efb.js:5324`) از `EFBCaptcha.needsWidgetToken(fid)` استفاده می‌کند تا نامرئی‌ها را رد کند.

---

## نمایش در پاسخ‌ها، CSV، PDF و ایمیل

بدون تغییر نسبت به F12. علت تازهٔ اسپم نیست (`low_score` موجود). در تاریخچهٔ پاسخ اسپم نام ارائه‌دهنده ثبت نمی‌شود.

## منطق شرطی

مستقل از منطق؛ جعبه همیشه در مرحلهٔ ارسال است (اصلاح F12). مرحلهٔ پنهان‌شده با منطق جعبه را پنهان نمی‌کند چون جعبه در مرحلهٔ آخر است.

## کش و امنیت

- secretها: D4. site key و پیکربندی عمومی در HTML؛ هیچ secret در صفحه، `pub`، JSON فرم، schema، AutoPilot، پاکت F15 یا لاگ (تست grep).
- CSP: هر ارائه‌دهنده `csp_hosts()` دارد و راهنمای کاربر جدول را از رجیستری می‌سازد (`recaptcha.net` به گوگل اضافه می‌شود؛ ALTCHA و پرسش هیچ میزبانی ندارند).
- Cache_Compat: handleهای ارائه‌دهنده‌ها از رجیستری به `exclude_handles()` (`class-Emsfb-cache-compat.php:241`) داده می‌شوند، نه فهرست ثابت.
- حریم خصوصی و F13: هسته هرگز `remoteip` نمی‌فرستد؛ سازنده برای ارائه‌دهندهٔ بیرونی روی فرمی با حالت IP «ذخیره نکن» یادآوری می‌کند که مرورگر IP را مستقیم به سرویس می‌دهد و ALTCHA یا پرسش را پیشنهاد می‌کند.

## سازگاری با فرم‌ها و داده‌های قدیمی

- فرم 4.3.1 (`captcha=1` بدون `captcha_provider`) همان v2 است.
- فرم با `captcha_provider` ثبت‌نشده: §۵ و §۶.
- افزونهٔ ارائه‌دهندهٔ قدیمی‌تر از `API` هسته: ثبت رد و notice «به‌روز کنید»؛ فرم با زنجیرهٔ بازگشت.
- `efb_captcha_api()['providers']` فهرست رجیستری است (§۲).

---

## سطح نسخهٔ پیشنهادی

| بخش | سطح |
|---|---|
| قرارداد، گوگل (هر چهار حالت، `recaptcha.net`، سفارشی‌سازی)، D1 تا D4، زنجیرهٔ بازگشت | رایگان |
| Turnstile، hCaptcha، ALTCHA، پرسش و ریاضی، Friendly (و افزونه‌های بعدی) | Free Plus و Pro (`addon_required_package_efb` = ۳) |

---

## رشته‌های ترجمه

فقط فهرست؛ ترجمه انجام نمی‌شود (دستور مالک). هسته در `text_efb()`؛ افزونه‌ها در کلاس عبارت خودشان.

| کلید | English | محل |
|---|---|---|
| `reCAPTCHAv2i` | Google reCAPTCHA v2 (invisible) | سازنده، تنظیمات |
| `rc3Fallback` / `rc3FallbackHelp` | Show the checkbox when the score is low / Needs the reCAPTCHA v2 keys too. | سازنده |
| `rc3Action` / `rc3ActionHelp` | Action name / Letters, digits, _ and / only. Shown in your reCAPTCHA admin console. | سازنده |
| `rcHost` / `rcHostHelp` | Load reCAPTCHA from / Use recaptcha.net where google.com is blocked. | تنظیمات |
| `cpTheme`, `cpSize`, `cpLang`, `cpAlign`, `cpBadge`, `cpAppearance`, `cpStart`, `cpDifficulty` | Theme / Size / Language / Alignment / Badge position / Appearance / Start the check / Difficulty | سازنده |
| `cpAuto`, `cpLight`, `cpDark`, `cpNormal`, `cpCompact`, `cpFlexible`, `cpInvisible`, `cpStartAlign`, `cpCenter`, `cpEndAlign`, `cpInline`, `cpHidden`, `cpPageLang` | Automatic / Light / Dark / Normal / Compact / Full width / Invisible / Start / Center / End / Inline / Hidden / Language of the page | سازنده |
| `cpBadgeHiddenNote` | Google requires its notice when the badge is hidden; it is shown under the submit button. | سازنده |
| `cpMsgFailed`, `cpMsgRequired` | Message when the check fails / Message when the check is missing | سازنده |
| `cpChallenge` | Please confirm you are not a robot. | عمومی + سرور |
| `cpInstallAddon`, `cpNotInstalled`, `cpPlanNeeded` | Install the add-on / Not installed / Available on Free Plus and Pro | سازنده، تنظیمات |
| `cpUnavailableNotice` | %1$s forms use %2$s, which is not available now. They are protected by %3$s. | پیشخوان |
| `cpFallbackSoft` | the hidden field and the minimum time | پیشخوان |
| `cpKeysMissingAdmin` | The CAPTCHA keys of this form are not set. Visitors see the form with basic spam protection. | عمومی (فقط مدیر) |
| `cpUpdateAddon` | Update the %s add-on: it was made for an older version of Easy Form Builder. | پیشخوان |
| `cpPrivacyIp` | This service gets the visitor's IP address from the browser, whatever your IP setting. | سازنده |
| `secretSavedMask`, `secretReplace`, `secretRemove`, `secretKeep` | Saved (•••• %s) / Replace / Remove / Leave empty to keep the saved key. | تنظیمات (D4) |
| `spamTurnOnRecommended`, `spamTurnedOn` (و `dismiss` موجود، `functions.php:3971`) | Turn on recommended protection / Spam protection is on: hidden field, 3 seconds, spam kept 30 days. | پیشخوان (D2) |
| `replyCaptchaLabel`, `replyTooMany` | Security check for replies / Too many replies. Please wait a few minutes. | عمومی (D3) |
| `loginCaptchaOn` | Also check the CAPTCHA on login and registration | تنظیمات (D1) |

افزونه‌ها (هر کدام در phrases خود): نام سرویس، راهنمای کلید، متن حریم خصوصی، و برای ALTCHA متن‌های ویجت (`I'm not a robot`، `Verifying…`، `Verified`، `Verification failed. Try again.`، `Verification expired. Try again.`) و برای پرسش (`Answer the question`، `What is %1$s plus %2$s?`، `Wrong answer. Try again.`، `New question`).

---

## زیرتسک‌ها

ترتیب: A ← B ← C ← D (D4 اول) ← E ← (F و G با هم؛ حذف از هسته در E) ← H، I، J ← K. هر زیرتسک: تست‌های مستقل `php tests/…` و `node tests/…` بدون شبکه و بدون کلید واقعی (ارائه‌دهندهٔ جعلی و `pre_http_request`)، و e2e روی `tests/e2e-wp` با mu-plugin `efb-e2e-f12b.php` (پاسخ siteverify از پیشوند توکن، مثل `efb-e2e-f12.php:103`) و اسکریپت‌های جایگزین Playwright برای میزبان‌های بیرونی، زبان‌های en_US، fa_IR و ar در ۱۲۸۰ و ۳۷۵px.

### A — قرارداد ارائه‌دهنده در هسته و گوگل روی آن (هم‌ارزی کامل)
- فایل‌ها: جدید `includes/captcha/class-Emsfb-captcha-provider.php`، `class-Emsfb-captcha-registry.php`، `class-Emsfb-captcha-google.php`؛ `class-Emsfb-captcha.php` (فقط کمکی‌های مشترک: زبان، `http_post`، `box_html`، محافظ تکرار)؛ `class-Emsfb-spam.php` (`verify_captcha`، `captcha_widget`، `sanitize_form_key`، `form_schema`، `capabilities`، `localize_vars` از رجیستری)؛ `captcha-functions-efb.php`؛ `captcha-efb.js` (`provider()`، پیکربندی جعبه)؛ `spam-builder-efb.js` و `spam-settings-efb.js` (عمومی از schema)؛ `functions.php` (`sanitize_obj_msg_efb` شاخهٔ `cp_*`)؛ `docs/spam/captcha-contract.en.md` (بخش «Providers, contract 2»).
- پذیرش: همهٔ تست‌های F12 (`test-captcha-verify.php`، `test-captcha-url-encoding.php`، `test-rc3-client.js`، `test-tracker-captcha-*`، `test-ap-spam.js`، e2e `f12a`…`f12f`) بدون تغییر انتظار سبز؛ ارائه‌دهندهٔ جعلی ثبت‌شده در تست در select، تنظیمات، schema و capabilities ظاهر شود؛ شناسهٔ بد، تکراری و `API=3` رد شوند؛ secret در هیچ خروجی نباشد.
- تست: `php tests/test-captcha-registry.php` (مستقل)، `node tests/test-captcha-runtime.js` (vm با adapter جعلی).

**Checkpoint (انجام شد، 2026-11-15)**
- فایل‌های تغییرکرده: تازه `includes/captcha/class-Emsfb-captcha-provider.php` (`Emsfb\Captcha\Provider`، `API = 2`، `by_schema()` برای تنظیمات و گزینه‌های فرم، `opt()`، `action()`)، `class-Emsfb-captcha-registry.php` (`Registry`: `boot()` و `efb_register_captcha_providers`، رد شناسهٔ بد/تکراری/`API` بزرگ‌تر یا کوچک‌تر/کد افزونهٔ ناشناخته/پیشوند `recaptcha_`، `errors()`، `effective_for()` با زنجیرهٔ §۵، `verify()` با بررسی‌های مشترک hostname/action/سن/تکرار (`Rate_Limit` `cptk` و همان `request_id`)، گزینهٔ `emsfb_cpv_<id>` و `emsfb_cpv_public`، `redact_settings()`/`secret_on_save()` برای D4، `catalog()`، مسیر AJAX `efb_captcha_provider_save`، مسیرهای REST ارائه‌دهندهٔ `endpoint`)، `class-Emsfb-captcha-google.php` (سه شناسه روی یک کلاس)، `class-Emsfb-captcha-f12.php` (موقت: hCaptcha و Turnstile روی قرارداد تا E)؛ بازنویسی `class-Emsfb-captcha.php` (فقط کمکی‌ها: `settings`، `lang`، `http_post` با allow-list میزبان، ۸ ثانیه، بی redirect و بی `remoteip`، `box_html` با شناسهٔ یکتا و پیکربندی `data-efb-captcha`، نام‌های قرارداد ۱)، `class-Emsfb-spam.php` (`verify_captcha` و `captcha_widget` روی رجیستری، `cfg()` چک‌های نرم اجباری، `form_schema` نسخهٔ ۲، `capabilities` و `localize_vars` از رجیستری، هشدار `risk: medium`)، `captcha-functions-efb.php` (`contract => 2`، `providers` از رجیستری)، `class-Emsfb.php`، `functions.php` (شاخهٔ `cp_*` در `sanitize_obj_msg_efb`، `rc3_action`/`rc3_fallback`)، `class-Emsfb-public.php` (رندر و دروازهٔ ارسال و جعبهٔ پیگیری روی `effective_for`؛ پیام «فرم نمایش داده نمی‌شود» حذف شد)، `class-Emsfb-formbuilder.php`، `class-Emsfb-form-package.php` (`captcha_addon_missing`)، `class-Emsfb-cache-compat.php` (هر handle `efb-cp-*`)، `public/assets/js/captcha-efb.js` (`EFBCaptcha.provider()`، جعبه به‌ازای شناسه، رندر تنبل، `challenge()`، `needsWidgetToken()`، بارگذاری دیرهنگام اسکریپت از پیکربندی)، `spam-builder-efb.js` (فهرست از `efb_var.captcha_providers`، کنترل‌های عمومی از schema، `EFBSpamCore.sanitizeOption`)، `builder-api-efb.js` (`addon_missing`، `plan_required`، هشدار `captcha_not_ready`، کلیدهای `cp_*`)، `admin-efb.js`.
- تست‌ها: تازه `tests/test-captcha-registry.php` (63)، `tests/test-captcha-runtime.js` (23، با `tests/captcha-runtime-lib.js`). ادعاهای F12 که مشخصات F12b عوض کرده (و فقط همان‌ها) به‌روز شدند: نشانه‌گذاری `#gRecaptcha` و شناسه‌های ثابت (C)، `captcha_provider` بدشکل نه ناشناخته (§داده)، نبود secret ⇒ بازگشت به گوگل آماده (§۵)، schema نسخهٔ ۲، فهرست ارائه‌دهنده‌ها در capabilities، توکن mock یکتا به‌خاطر محافظ تکرار، اسکرول به جعبه در e2e به‌خاطر رندر تنبل؛ بقیه بی‌تغییر سبز: `test-captcha-verify.php` (65 با وردپرس)، `test-captcha-url-encoding.php`، `test-tracker-captcha-server.php`، `test-rc3-client.js`، `test-spam-*`، `test-ap-spam.js`، `test-spam-parity.js` (76، حالا با `rc3_action`، `rc3_fallback` و ۲۲ بردار `cp_*`)، e2e `f12a`…`f12f`.
- وضعیت ترجمه: عبارت‌های فهرست «رشته‌های ترجمه» به `text_efb()` اضافه شدند (انگلیسی؛ ترجمه نمی‌شود، دستور مالک).
- مورد باز: hCaptcha و Turnstile تا E موقتاً در هسته روی قرارداد (`F12_Service`).
- اقدام بعدی: B.

### B — حالت‌ها و سفارشی‌سازی گوگل
- فایل‌ها: `class-Emsfb-captcha-google.php` (v2 نامرئی، `rc3_action`، `rc3_fallback`، `rc_host`، تم، اندازه، زبان، چینش، نشان)، `captcha-efb.js` (چالش بازگشت در همان جعبه)، `class-Emsfb-public.php` (کد `efb_captcha_challenge`)، تنظیمات و سازنده.
- پذیرش: هر چهار حالت با پاسخ mock؛ امتیاز ۰٫۳ با بازگشت ⇒ ویجت v2 در همان فرم، هیچ ذخیره، سپس ذخیرهٔ موفق با توکن v2؛ توکن v2 روی فرم بدون بازگشت رد؛ action دیگر رد؛ `hidden` بدون متن گوگل ممکن نباشد؛ `recaptcha.net` در src و siteverify؛ زبان `fa` و `ar`.
- تست: گسترش `test-captcha-verify.php`، `node tests/test-rc-modes-client.js`؛ e2e `f12b-b`.

**Checkpoint (انجام شد، 2026-11-15)**
- فایل‌های تغییرکرده: سرور در A آمد (`class-Emsfb-captcha-google.php`: `rciSiteKey`/`rciSecretKey`، `rc_host` برای اسکریپت و siteverify، `cp_theme`/`cp_size`/`cp_badge`/`cp_lang`/`cp_align`/`cp_msg_*`، `rc3_threshold`/`rc3_action`/`rc3_fallback`؛ `Spam::verify_captcha` با کد `challenge` و `kind=v2` فقط برای فرم دارای بازگشت؛ پیام فرم `Spam::captcha_message()`؛ notice گوگل همیشه با `cp_badge=hidden`). در B: `spam-settings-efb.js` (جفت کلید v2 نامرئی، «Load reCAPTCHA from»، `captcha_login`، select سایت از رجیستری، fieldset هر افزونه از `settings_schema()` با دکمهٔ ذخیرهٔ خودش (`efb_captcha_provider_save`)، کلیدهای همهٔ سرویس‌ها همیشه دیده می‌شوند چون هر فرم سرویس خودش را دارد؛ secretها فقط‌نوشتنی: کادر خالی + «Saved (•••• 1234)» + «Remove» با تأیید ⇒ `__clear__`)، `admin/class-Emsfb-admin.php` (ذخیرهٔ تنظیمات: کادر خالی/ماسک/شیء ⇒ نگه‌داشتن، `__clear__` ⇒ حذف، برای همهٔ `Registry::secret_keys()`)، `style-efb.css`.
- تست‌ها: تازه `tests/test-rc-modes-client.js` (18: v2 تم و اندازه، v2 نامرئی execute و badge، v3 با action فرم، بازگشت v3→v2 در همان جعبه، اتصال `core-efb.js`)، `tests/test-captcha-settings-screen.js` (16، Playwright: en 1280 و fa 375، برچسب همهٔ کنترل‌ها، بی اسکرول افقی، `__clear__`، ذخیرهٔ افزونه)؛ سمت سرور B در `test-captcha-registry.php` (بخش Google modes).
- وضعیت ترجمه: بی ترجمه (دستور مالک).
- مورد باز: نشان v3 فقط `hidden`/`bottomright` (جای نشان v3 با `render=<key>` را گوگل تعیین می‌کند)؛ `inline`/`bottomleft` برای v2 نامرئی.
- اقدام بعدی: C.

### C — runtime چند فرم
- فایل‌ها: `captcha-efb.js` (قواعد ۱ تا ۱۰ §۴)، `core-efb.js` (حذف `loadCaptcha_efb`، 4375، 5324)، `class-Emsfb-captcha.php` و `class-Emsfb-formbuilder.php` (شناسهٔ یکتا، حذف تکراری‌ها)، BUGS-FOUND (بستن ردیف `#gRecaptcha`).
- پذیرش: ردیف‌های «چند فرم» ماتریس؛ صفحه بدون شناسهٔ تکراری (`document.querySelectorAll('[id]')` یکتا)؛ یک `<script>` برای هر ارائه‌دهنده؛ خطای یک فرم ویجت فرم دیگر را reset نکند.
- تست: `node tests/test-captcha-multiform.js` (vm، دو تا شش جعبه)؛ e2e `f12b-c`.

**Checkpoint (انجام شد، 2026-11-15)**
- فایل‌های تغییرکرده: `captcha-efb.js` (در A: قواعد ۱ تا ۱۰ — جعبه با شناسهٔ `efb-cp-{fid}-{n}` و توکن به‌ازای جعبه، `reset(fid)` فقط همان فرم، `reset(-1, ctx)` فقط همان زمینه، رندر تنبل با `IntersectionObserver`، `scan()` و پنجرهٔ بازشوی Elementor، بارگذاری اسکریپت فرم دیرآمده فقط https و یک بار، مهلت ۱۰ ثانیه، بی callback سراسری)؛ در C: `core-efb.js` (`loadCaptcha_efb()` فقط `EFBCaptcha.scan()` است و دیگر با کلید سراسری v2 رندر نمی‌کند؛ بررسی «تیک بزنید» با `needsWidgetToken()` و متن `cp_msg_required` فرم در ناحیهٔ زندهٔ همان جعبه و فوکوس به آن؛ `efb_captcha_challenge` ⇒ `EFBCaptcha.challenge()`؛ جعبهٔ پیگیری با `reset(-1,'tracker')`؛ `#gRecaptcha` ⇒ `.efb-captcha-box`)، `response-viewer-efb.js` (جعبهٔ پیگیری برای هر سرویس، نامرئی‌ها با `EFBCaptcha.token('tracker')`، نشانه‌گذاری بی `#gRecaptcha`)؛ PHP در A (`box_html`، `fun_captcha_*` نازک، بی `#gRecaptcha` و `#step-1-efb-msg`). BUGS-FOUND: ردیف `id="gRecaptcha"` بسته شد.
- تست‌ها: تازه `tests/test-captcha-multiform.js` (20: دو فرم v2، v2+v2i+v3، دو جعبهٔ یک افزونه، tracker+reply_1+reply_2+فرم، شش جعبه، و PHP: شناسه‌های یکتا، یک اسکریپت گوگل با کلید v3، اسکریپت و adapter افزونه یک بار)؛ `test-spam-client.js` (دو ادعای `core-efb.js` به رفتار C تغییر کرد).
- وضعیت ترجمه: —
- مورد باز: دو نسخه از یک فرم در یک صفحه هر دو جعبهٔ یکتا دارند ولی ردیف `captcha_v2` در `sendBack` به‌ازای `form_id` است (مثل 4.3.1).
- اقدام بعدی: D (D4 اول).

### D — بستن چهار مورد باز F12

#### D1 — کپچا و چک‌های نرم در فرم ثبت‌نام و ورود
- رفتار: وقتی `captcha==1` و ارائه‌دهندهٔ مؤثر آماده است، توکن برای `register`، `login` و درخواست `recovery` (ارسال ایمیل بازیابی) در سرور بررسی می‌شود؛ `logout` هرگز. مسیر: بررسی کپچا از بلوک فرم معمولی (3269-3450) به نقطه‌ای مشترک پیش از `switch` نوع ارسال منتقل می‌شود. **کلید غایب، افزونهٔ غیرفعال یا پلن ناکافی ⇒ بدون کپچا** (زنجیرهٔ §۵ بدون «نرم اجباری» برای ورود)، هرگز ورود شکسته. چک‌های نرم: ثبت‌نام هانی‌پات و حداقل زمان (reject، قاعدهٔ F12)؛ ورود فقط هانی‌پات (حداقل زمان نه، چون مدیر رمز در یک ثانیه پر و ارسال می‌کند). تنظیم سایت `captcha_login` (پیش‌فرض روشن برای نصب تازه، و برای سایت به‌روزشده هم روشن چون مرورگر از قبل توکن را می‌خواست؛ پرسش باز ۴) برای خاموش کردن اضطراری.
- `wp-login.php`: **خارج از محدوده** (فاز ۲، گزینهٔ جدا؛ افزونه‌های تخصصی هست و خطر قفل شدن بالا).
- فایل‌ها: `class-Emsfb-public.php` (3269، 3450، 3626-3712، شاخه‌های 4216 و 4326)، `Spam::cfg`، تنظیمات.
- پذیرش: ورود با توکن درست موفق؛ بدون توکن یا توکن رد شده `errorCaptcha` و هیچ ورود یا شمارش تلاش ناموفق اضافه؛ سایت بدون secret وارد می‌شود؛ ثبت‌نام با هانی‌پات پر رد؛ ورود با پر شدن خودکار در کمتر از یک ثانیه موفق؛ پیام‌های `efb_login_error_passthrough_codes` بدون تغییر.
- تست: `php tests/test-login-captcha-http.php` (وردپرس واقعی، کاربر fixture، حذف پس از تست)؛ e2e `f12b-d1`.

**Checkpoint (انجام شد، 2026-11-15)**
- فایل‌های تغییرکرده: `class-Emsfb-public.php` (دروازهٔ مشترک کپچا: `$captcha_d1_efb` برای ثبت‌نام و ورود با `captcha_login`، `low_score` همیشه block؛ ارائه‌دهندهٔ مؤثر ندارد ⇒ ورود بی کپچا؛ `recovery_gate_efb()`: درخواست بازیابی ۵ در ساعت برای هر نشانی (`Rate_Limit` `rcvr`، فیلتر `efb_recovery_rate_limit`) و توکن فقط وقتی سرویس ورود نامرئی است، چون ویجت دیداری در نمای بازیابی نیست)، `class-Emsfb-spam.php` (`cfg()`: فرم ورود بی حداقل زمان و بی «نرم اجباری»؛ ثبت‌نام و ورود reject)، تنظیم `captcha_login` (پیش‌فرض روشن، پرسش باز ۴).
- تست‌ها: تازه `tests/test-login-captcha-http.php` (22، وردپرس واقعی با کاربر fixture که پاک می‌شود)، `tests/e2e-wp/ctl-f12b.php`، mu-plugin `efb-e2e-f12b.php` (پاسخ siteverify از JSON درون توکن؛ timeout و پاسخ غیر JSON)، `tests/f12b-http-lib.php`.
- وضعیت ترجمه: —
- مورد باز: `wp-login.php` فاز ۲ (پرسش باز ۵). شمارندهٔ تلاش ناموفق: بررسی کپچا پیش از `wp_signon()` است، پس افزونه‌های قفل ورود چیزی نمی‌شمارند.
- اقدام بعدی: D2.

#### D2 — اعلان «ضداسپم را روشن کنید» برای سایت‌های به‌روزشده
- شرط نمایش: ردیف تنظیمات هیچ‌کدام از کلیدهای `Spam::SETTING_DEFAULTS` بخش ضداسپم (`spam_honeypot`، `spam_min_time`، `spam_action`) را ندارد؛ کاربر `manage_options`؛ فقط در صفحه‌های EFB (`get_current_screen()->id` شامل `Emsfb`)؛ نه وقتی `EFB_HUMAN_SHIELD_RUNTIME` روشن است (Human Shield خودش هانی‌پات دارد؛ پرسش باز ۱۰)؛ نه برای کاربری که بسته است (`user_meta` ‏`emsfb_spam_notice_dismissed`).
- محتوا: متن `spamSuggestNotice` (`functions.php:5757`)، دکمهٔ اصلی «روشن کردن محافظت پیشنهادی» (AJAX `efb_spam_notice` با `enable`: `spam_honeypot=1`، `spam_min_time=3`، `spam_action=spam`، `spam_retention_days=30`، همان `FRESH_DEFAULTS` در `class-Emsfb-spam.php:60`؛ بدون JS اجباری و Akismet)، پیوند «تنظیمات › کپچاها»، دکمهٔ بستن. پس از روشن کردن: پیام موفقیت `spamTurnedOn` در همان جا (`role="status"`)، و چون کلیدها حالا هست، دیگر نمایش داده نمی‌شود.
- UX: notice استاندارد وردپرس با `is-dismissible`، دکمه‌ها با برچسب، کیبوردی، RTL و ۳۷۵px بدون اسکرول.
- پذیرش: سایت 4.3.1 بی کلید notice را می‌بیند؛ نصب تازه نمی‌بیند؛ ویرایشگر (بدون `manage_options`) نمی‌بیند؛ صفحهٔ «نوشته‌ها» نمی‌بیند؛ بستن برای همان کاربر ماندگار و برای مدیر دوم نه؛ «روشن کردن» چهار کلید را می‌نویسد و ارسال بعدی ربات اسپم می‌شود؛ nonce بد ۴۰۳.
- تست: `php tests/test-spam-notice.php` (وردپرس واقعی)؛ e2e `f12b-d2` (fa_IR و ar در ۳۷۵px).

**Checkpoint (انجام شد، 2026-11-15)**
- فایل‌های تغییرکرده: تازه `includes/class-Emsfb-spam-notice.php` (`Emsfb\Spam_Notice`: notice D2 فقط در صفحه‌های EFB و برای `manage_options`، دکمهٔ «Turn on recommended protection» با AJAX `efb_spam_notice` و `role="status"`، بستن برای هر کاربر؛ notice §۵ «N فرم از X استفاده می‌کنند…» با `<bdi>` و پیوند صفحهٔ افزونه‌ها، بسته‌شدن تا تغییر فهرست)، `class-Emsfb.php`؛ `Addon_Catalog` پنج کد افزونهٔ کپچا (سطح ۳، قرارداد تازهٔ `captcha_provider` نسخهٔ ۲ در `efb_addon_contract_versions()`) تا notice نام سرویس را بداند.
- تست‌ها: تازه `tests/test-spam-notice.php` (12، وردپرس واقعی: مدیر دوم، ویرایشگر، صفحهٔ نوشته‌ها، nonce بد ۴۰۳، ارسال ربات پس از روشن کردن اسپم)؛ `test-split-catalog.php` (ادعای ترتیب کاتالوگ با پنج کد تازه).
- وضعیت ترجمه: —
- مورد باز: شرط Human Shield (`EFB_HUMAN_SHIELD_RUNTIME`) فقط در کد بررسی می‌شود (ثابت در تست HTTP تعریف‌شدنی نیست).
- اقدام بعدی: D3.

#### D3 — کپچا و محدودیت نرخ برای جعبهٔ پاسخ
- رفتار: وقتی `scaptcha` روشن است (همان تنظیم «کپچا در جعبهٔ پاسخ» که F12 فقط به جست‌وجو داد)، جعبهٔ پاسخ مهمان ویجت زمینهٔ `reply_{n}` (یکتا برای هر جعبه) دارد و `set_rMessage_id_Emsfb_api()` (`class-Emsfb-public.php:6201`) پس از replay و پیش از هر نوشتن، `Spam::verify_captcha($valid, 'reply')` را صدا می‌زند (خطا ⇒ `errorCaptcha`، هیچ ذخیره و هیچ اعلان). پاسخ مدیر واردشده و پیوند توکن ایمیلی مدیر (`sc`) معاف‌اند. یک حل برای ۱۰ دقیقه در همان نشست پاسخ (`forms/response/session`) کافی است: سرور پس از موفقیت ادعای `cp_ok_until` را در توکن نشست امضاشده می‌گذارد (پرسش باز ۶).
- محدودیت نرخ (مستقل از کپچا، همیشه): `Rate_Limit::hit('rply', ip, 600, 10)` و `Rate_Limit::hit('rplt', track, 3600, 30)`؛ رد ⇒ `replyTooMany` با کد `efb_reply_rate`؛ فیلتر `efb_reply_rate_limits`. هانی‌پات `efb_hp` در فرم پاسخ (رد).
- فایل‌ها: `class-Emsfb-public.php` (6201-6300، رندر جعبهٔ پاسخ)، `response-viewer-efb.js` (ویجت، `beforeSend`، reset پس از خطا)، تنظیمات (برچسب روشن‌تر `scaptcha`).
- پذیرش: پاسخ مهمان بی توکن رد؛ با توکن ذخیره؛ پاسخ دوم در ۱۰ دقیقه بی حل دوباره؛ یازدهمین پاسخ در ۱۰ دقیقه رد؛ مدیر معاف؛ دو جعبهٔ پاسخ و یک فرم در یک صفحه بی تداخل؛ سایت بی کلید مثل امروز (بی کپچا، با محدودیت نرخ).
- تست: `php tests/test-reply-captcha-http.php`؛ گسترش `tests/test-response-viewer-escaping.js`؛ e2e `f12b-d3`.

**Checkpoint (انجام شد، 2026-11-15)**
- فایل‌های تغییرکرده: `class-Emsfb-public.php` (`reply_gate_efb()`: هانی‌پات `efb_hp`، `Rate_Limit` `rply` ۱۰ در ۱۰ دقیقه برای هر نشانی و `rplt` ۳۰ در ساعت برای هر گفت‌وگو، فیلتر `efb_reply_rate_limits`، کپچای سایت با `scaptcha`؛ یک حل برای ۱۰ دقیقه در همان نشست پاسخ — به‌جای ادعای `cp_ok_until` در توکن، گذرنامه‌ای سمت سرور با کلید `owner` توکن runtime امضاشده و `track` (دستکاری‌ناپذیر)؛ مدیر واردشده و پیوند `sc` معاف؛ پاسخ `forms/response/get` جعبهٔ `reply_{id}` را برای مهمان دارد)، `core-efb.js` (`post_api_r_message_efb`: توکن با `EFBCaptcha.token('reply_…')`، `efb_hp`، reset پس از رد)، `response-viewer-efb.js` (جعبهٔ کپچای پاسخ از سرور به‌جای `#recaptcha` با کلید v2 سراسری، فیلد پنهان).
- تست‌ها: تازه `tests/test-reply-captcha-http.php` (15).
- وضعیت ترجمه: `replyTooMany` (انگلیسی).
- مورد باز: محدودیت نرخ برای مدیر اعمال نمی‌شود (فقط مهمان و کاربر عادی).
- اقدام بعدی: D4 (پیش از D1 ساخته شد؛ اینجا به ترتیب سند).

**پیگیری D3 — تصمیم مالک (approved by owner (2026-11-15)): «بی‌دردسر برای آدم‌ها، سخت برای ربات‌ها».** مهمان با کد پیگیری کپچا را یک بار حل می‌کند؛ مجوز ۳۰ دقیقه (`reply_pass_min`) است و با هر پاسخ موفق تمدید می‌شود (پنجرهٔ لغزان)، در سرور به کد پیگیری و توکن نشست (مالک runtime) گره خورده نه IP؛ سرویس نامرئی بی‌صدا حل می‌شود و جعبهٔ دیداری فقط بار اول دیده می‌شود (پس از پاسخ موفق پنهان، با پایان مجوز برمی‌گردد؛ در مدت مجوز هیچ توکنی، حتی قدیمی، فرستاده نمی‌شود). مالک واردشدهٔ ورودی (`emsfb_msg_.uid`) کپچا نمی‌بیند، فقط محدودیت نرخ. کارکنان (`manage_options` یا قابلیت `Emsfb`) نه کپچا نه محدودیت. محدودیت بازدیدکننده: ۵ پاسخ در ۱۰ دقیقه برای هر کد پیگیری (`reply_rl_track`) و ۲۰ در ساعت برای هر نشانی (`reply_rl_ip`، ۰ = خاموش)؛ در رسیدن به سقف REST پاسخ ۴۲۹ با `Retry-After` و `retry_after` می‌دهد، صفحه «می‌توانید پس از … دوباره بفرستید» را در ناحیهٔ زندهٔ polite می‌گوید، متن تایپ‌شده می‌ماند و دکمهٔ ارسال با شمارش معکوس خاموش است. تنظیم‌ها در «پاسخ‌ها» در Settings › Captchas؛ در capabilities ‏`spam.reply` گزارش می‌شوند (بی secret). تست‌ها: `tests/test-reply-captcha-http.php` (23)، `tests/test-captcha-settings-screen.js`، `tests/test-ap-spam.js`، e2e ‏`f12b-9` (مهمان، دو زبانه، مجوز منقضی، سقف و بازیابی با متن حفظ‌شده، مالک، کارکنان، fa_IR و ar در ۳۷۵px).

#### D4 — secretهای فقط‌نوشتنی
- رفتار: هر فیلد `secret` (گوگل: `secretKey`، `rciSecretKey`، `rc3SecretKey`؛ هر فیلد `secret` در schema افزونه‌ها) هرگز به مرورگر نمی‌رود. `Registry::redact_settings($row)` در هر جایی که ردیف تنظیمات به صفحه می‌رود اعمال می‌شود: `class-Emsfb-panel.php:37,397-405`، `class-Emsfb-create.php:68`، `class-Emsfb-addon.php:52` (و grep برای هر `get_setting_Emsfb('decoded'|'raw')` که به `wp_localize_script` می‌رسد). به‌جای مقدار: `{"set":true,"last4":"1234"}` (چهار نویسهٔ آخر فقط وقتی طول ≥ ۱۶، وگرنه فقط «ذخیره شد»).
- صفحهٔ تنظیمات: `<input type="password" autocomplete="new-password" value="">` با placeholder «ذخیره شد (•••• 1234)»، دکمهٔ «جایگزینی» (فیلد را فعال می‌کند) و «حذف» (`__clear__`، با تأیید). خالی ⇒ نگه داشتن (مثل `NotFoundEl`، `class-Emsfb-admin.php:1898-1907` و `Builder_Api::drop_unread_setting_markers`). `list_form-efb.js:1292,1681` دیگر `secretkey` را نمی‌خواند یا نمی‌فرستد.
- هرگز در: HTML صفحه، `ajax_object_efm`، `efb_var`، REST (`forms/{id}/schema`، capabilities)، AutoPilot، پاکت F15، Request Health، `efb_trace`. کلیدهای پرداخت (Stripe/PayPal در `emsfb_setting`) همان redaction را می‌گیرند چون در همان ردیف‌اند (یافته؛ فهرست در `Registry::SECRET_SETTING_KEYS` + فیلتر `efb_secret_setting_keys`).
- پذیرش: grep صفحهٔ تنظیمات، سازنده، افزونه‌ها و داشبورد برای مقدار secret آزمایشی صفر؛ ذخیرهٔ بی تغییر secret را نگه دارد؛ «جایگزینی» بنویسد؛ «حذف» پاک کند؛ کپچا پس از ذخیره همچنان بررسی شود.
- تست: `php tests/test-secret-redaction.php` (وردپرس واقعی؛ خروجی HTML همهٔ صفحه‌های EFB)؛ e2e `f12b-d4`.

**Checkpoint (انجام شد، 2026-11-15)**
- فایل‌های تغییرکرده: `Registry::redact_settings()` در `admin/class-Emsfb-panel.php` (هر دو محل: `efb_var.setting` و ردیف خام `ajax_object_efm.setting`)، `admin/class-Emsfb-create.php`، `admin/class-Emsfb-addon.php`؛ `list_form-efb.js` (secret نسخهٔ ۲، Stripe و PayPal: `type=password`، `value=""`، «Saved (•••• 1234)»، «Leave empty to keep the saved key.»، «Remove» ⇒ `__clear__`؛ `secretkey` دیگر خوانده یا نمایش داده نمی‌شود)، `admin/class-Emsfb-admin.php` (B)، `Registry::SECRET_SETTING_KEYS` + فیلتر `efb_secret_setting_keys` (یافتهٔ سند: کلیدهای Stripe و PayPal هم).
- تست‌ها: تازه `tests/test-secret-redaction.php` (19، وردپرس واقعی: هفت صفحه و REST schema، فرم عمومی، جعبهٔ پیگیری، بستهٔ F15، ذخیره با ماسک/خالی/متن/`__clear__`، ویرایشگر)؛ `test-captcha-settings-screen.js` (B).
- وضعیت ترجمه: `secretSavedMask`، `secretKeep`، `secretRemove`، `secretRemoveConfirm` (انگلیسی).
- مورد باز: رمزنگاری secretهای گوگل در `emsfb_setting` فاز ۲ (پرسش باز ۹).
- اقدام بعدی: E.

### E — پلن، بازگشت، مهاجرت و خروج hCaptcha و Turnstile از هسته
- فایل‌ها: `Registry::effective_for`، notice، Request Health، `functions.php` (چهار فهرست افزونه با `AdnCTS`، `AdnHCP`، `AdnALT`، `AdnQCP`، `AdnFRC`؛ سطح ۳)، `Registry::load_addons` (الگوی `Payments\Registry`)، حذف همهٔ سطرهای hCaptcha و Turnstile از هسته، `docs/spam/*`.
- پذیرش: ردیف‌های پلن و غیرفعال شدن ماتریس؛ `grep -ri "hcaptcha\|turnstile" includes public` فقط notice مهاجرت؛ سقف حجم (پایین).
- تست: `php tests/test-captcha-fallback.php`، `php tests/test-captcha-core-size.php`؛ e2e `f12b-e`.

**Checkpoint (انجام شد، 2026-11-15)**
- فایل‌های تغییرکرده: حذف `includes/captcha/class-Emsfb-captcha-f12.php` و adapterهای موقت hCaptcha/Turnstile از `captcha-efb.js`؛ `Spam` (کلیدهای `hc*`/`ts*` از `SETTING_DEFAULTS` و sanitizer بیرون؛ فقط برای redaction در `SECRET_SETTING_KEYS` می‌مانند تا افزونه آن‌ها را منتقل کند)، `spam-settings-efb.js` و `spam-builder-efb.js` (فهرست از رجیستری)، `class-Emsfb.php` (`pub` بی کلید آن دو)، `functions.php` (سه عبارت مخصوص آن دو حذف)، `admin/class-Emsfb-admin.php` (`do_action('efb_addon_removed', $code)` و redaction پاسخ حذف افزونه — یافتهٔ D4)، `Addon_Catalog` پنج کد (در D آمد)؛ بخش مدیریتی لایه به `includes/captcha/class-Emsfb-captcha-admin.php` (`Captcha\Admin`: ذخیره، کاتالوگ، D4) با autoload، فقط هنگام نیاز خوانده می‌شود. `grep -ri "hcaptcha\|turnstile" includes public`: فقط ردیف‌های کاتالوگ افزونه‌ها و نقشهٔ `Admin::ADDONS` (کد ⇒ شناسه، برای «نصب افزونه» پیش از نصب).
- حجم (اندازه‌گیری): پیش از F12b لایهٔ F12 = `class-Emsfb-captcha.php` 21,030 + `captcha-efb.js` 9,622 = 30,652 بایت. پس: `registry` 9,889 + `provider` 4,590 + `google` 7,126 + `class-Emsfb-captcha.php` 13,355 + `captcha-efb.js` 10,490 = **45,450** بایت (بودجهٔ سند ۴۰٬۰۰۰ — **تجاوز ۵٬۴۵۰ بایت**، با وجود انتقال همهٔ توضیحات کد به `docs/spam/captcha-contract.en.md`)، بخش مدیریتی جدا 7,924 بایت؛ `captcha-efb.js` زیر ۱۲٬۰۰۰ ✓. `tests/test-captcha-core-size.php` اندازهٔ اندازه‌گیری‌شده را با سقف ۴۶٬۰۰۰ نگه می‌دارد. تست حجم SPLIT سبز.
- تست‌ها: تازه `tests/test-captcha-fallback.php` (18، وردپرس واقعی: افزونه خاموش ⇒ گوگل، پیام فقط برای مدیر، فرم دست‌نخورده، بی کلید ⇒ هانی‌پات و ۳ ثانیه اجباری، schema، کاهش پلن، مهاجرت §۶)، `tests/test-captcha-core-size.php` (6). تست‌های F12 برای hCaptcha/Turnstile حالا افزونه‌ها را بارگذاری می‌کنند، بی تغییر انتظار: `test-captcha-verify.php`، `test-captcha-url-encoding.php`، `test-spam-client.js`، `test-spam-coexistence.php`، e2e `f12c`/`f12f`؛ `test-spam-soft-checks.php` (کلید Turnstile دیگر تنظیم هسته نیست).
- وضعیت ترجمه: —
- مورد باز: **بودجهٔ حجم** (بالا) — تصمیم مالک: پذیرش ۴۵٫۵ کیلوبایت یا کوچک‌سازی بیشتر (حذف نام‌های قرارداد ۱ در `class-Emsfb-captcha.php`).
- اقدام بعدی: F و G.

### F — افزونهٔ Turnstile (`AdnCTS`) · G — افزونهٔ hCaptcha (`AdnHCP`) · H — ALTCHA (`AdnALT`) · I — پرسش و ریاضی (`AdnQCP`) · J — Friendly Captcha (`AdnFRC`)
هر کدام جدا با Checkpoint خودش. فایل‌ها: `vendores-efb/<dir>/` (ثبت، کلاس، adapter، phrases، `locales.json`، zip)، ردیف readme. پذیرش مشترک: ثبت با `API=2`؛ کلیدهای آزمایشی رسمی (Turnstile `1x00000000000000000000AA`/`1x0000000000000000000000000000000AA` و `2x…AA` همیشه‌ناموفق؛ hCaptcha `10000000-ffff-ffff-ffff-000000000001`/`0x0000000000000000000000000000000000000000`) با پاسخ mock؛ همهٔ گزینه‌های فرم در خروجی render اثر کنند؛ hostname، action، انقضا، تکرار، timeout و JSON خراب بسته؛ مهاجرت کلیدهای F12 (F و G)؛ ALTCHA: امضای دستکاری‌شده، عدد اشتباه، چالش منقضی، استفادهٔ دوباره، بی شبکهٔ بیرونی؛ پرسش: ارقام فارسی و عربی، `ي`/`ی`، پاسخ‌های چندگانه، پرسش هرگز در HTML؛ adapter زیر ۲ کیلوبایت؛ fa_IR و ar در ۳۷۵px؛ کیبورد و صفحه‌خوان. تست: `php tests/addons/test-<id>-provider.php` (مستقل)، `node tests/addons/test-<id>-adapter.js`، e2e `f12b-<id>`.

**Checkpoint (F) (انجام شد، 2026-11-15)** فایل‌های تغییرکرده: `vendores-efb/turnstile/` (`routes-efb.php`: فقط با قرارداد `captcha_provider` 2، `efb_addon_contracts`، ثبت روی `efb_register_captcha_providers`، مهاجرت §۶ هنگام `init`، `efb_addon_removed`؛ `class-Emsfb-turnstile-provider.php`: کلیدها با الگوی `0x…`/`1x…`، گزینه‌های تم، اندازه، ظاهر `always`/`execute`/`interaction-only`، زبان، چینش، action، retry، پیام‌ها؛ siteverify با `idempotency_key`؛ کلیدهای آزمایشی رسمی؛ `assets/turnstile-adapter-efb.js` 1,303 بایت؛ `turnstile-phrases-efb.php` با دامنهٔ `efb-turnstile`؛ `languages/efb-turnstile.pot`؛ `turnstile.zip`)؛ هسته: `Addon_Catalog` `AdnCTS` سطح ۳. · تست‌ها: `tests/addons/test-turnstile-provider.php` (26)، `tests/addons/test-turnstile-adapter.js` (9)، `test-captcha-fallback.php`، e2e `f12c`/`f12f`. · وضعیت ترجمه: ۹ عبارت در `.pot`، بی ترجمه. · مورد باز: Turnstile چالش صوتی ندارد (در متن راهنما گفته شد). · اقدام بعدی: G.
**Checkpoint (G) (انجام شد، 2026-11-15)** فایل‌های تغییرکرده: `vendores-efb/hcaptcha/` (همان ساختار؛ siteverify با `sitekey`؛ اندازهٔ `invisible` با execute هنگام ارسال؛ متن راهنما: شرکت آمریکایی، احتمال مسدودی برای ایران؛ `assets/hcaptcha-adapter-efb.js` 1,104 بایت؛ `efb-hcaptcha.pot`؛ `hcaptcha.zip`). · تست‌ها: `tests/addons/test-hcaptcha-provider.php` (12)، `tests/addons/test-hcaptcha-adapter.js` (5)، `test-spam-coexistence.php`، e2e `f12c`. · وضعیت ترجمه: ۳ عبارت، بی ترجمه. · مورد باز: —. · اقدام بعدی: H.
**Checkpoint (H) (انجام شد، 2026-11-15)** فایل‌های تغییرکرده: `vendores-efb/altcha/` (مسیر عمومی `GET Emsfb/v1/captcha/altcha/challenge` با `no-store` و `Rate_Limit` `cpch` ۶۰ در دقیقه؛ چالش SHA-256 با انقضا در salt و امضای HMAC با کلید سایت که بار اول ساخته و رمزشده نگه داشته می‌شود؛ فرم می‌تواند سختی بیشتر بخواهد نه کمتر؛ ویجت خود افزونه روی قالب چالش ALTCHA — **به‌جای فایل web component ‏altcha.js (MIT)**: بی کد شخص ثالث، با عبارت‌های خودمان، چک‌باکس برچسب‌دار، وضعیت `aria-live=polite`، SHA-256 جایگزین برای صفحهٔ http؛ شروع روی focus/load/ارسال، پنهان کردن پیوند، شناور؛ adapter ‏737 بایت)؛ هسته: `captcha-efb.js` جعبهٔ `endpoint` را مثل ویجت دیداری می‌شمارد مگر اجرا هنگام ارسال. · تست‌ها: `tests/addons/test-altcha-provider.php` (18، بی هیچ درخواست بیرونی)، `tests/addons/test-altcha-adapter.js` (11، Playwright: کیبورد، fa و ar در ۳۷۵px). · وضعیت ترجمه: ۱۷ عبارت، بی ترجمه. · **پیگیری — تصمیم مالک (approved by owner (2026-11-15)):** ویجت رسمی ALTCHA جایگزین ویجت خود افزونه شد: npm ‏`altcha` نسخهٔ 3.5.0 (MIT، نه 3.6.0 که سه روزه بود) درون افزونه (`assets/altcha-3.5.0.min.js`، 118,907 بایت، workerهای SHA/PBKDF2 درون همان فایل به‌شکل data: — فایل worker جدا لازم نیست)، فقط روی صفحهٔ فرم ALTCHA و تنبل؛ اندازهٔ هسته عوض نشد. PHP چالش را در پروتکل v2 همان نسخه می‌سازد (SHA-256، cost 1، nonce، salt، keyPrefix، keySignature، expiresAt ۲۰ دقیقه، امضای HMAC روی JSON مرتب) و تأیید: امضا، انقضا، امضای کلید و خود کلید، و یک‌بار مصرف تا انقضا (تلاش دوبارهٔ شبکه با همان request_id پذیرفته). پیچیدگی کم/متوسط/زیاد، پیش‌فرض متوسط (حدود ۱ ثانیه روی گوشی میان‌رده؛ با همان ویجت اندازه گرفته شد). کلید امضا هنگام روشن شدن افزونه ساخته می‌شود، فقط‌نوشتنی و چرخش‌پذیر. شروع: هنگام شروع فرم (پیش‌فرض، `auto=onfocus` به‌دست adapter چون فرم‌های EFB ‏`<form>` نیستند)، هنگام ارسال، هنگام بارگذاری یا چک‌باکس دستی؛ نمایش استاندارد/شناور/نوار کوچک؛ پنهان کردن پیوند و نشان؛ متن‌ها از فهرست عبارت‌ها با رجیستری i18n ویجت (ترجمه نشده)؛ ناحیهٔ زندهٔ polite برای وضعیت. مهاجرت: `maxnumber` → `complexity`، `cp_difficulty`/`cp_floating` فرم‌ها → `cp_complexity`/`cp_display`. فایل قدیمی `altcha-widget-efb.js` فقط بارکنندهٔ فایل رسمی است (برای صفحه‌های کش‌شدهٔ پیش از به‌روزرسانی). adapter ‏2.9 کیلوبایت (سقف آزمون ۳ کیلوبایت). تست‌ها: `tests/addons/test-altcha-provider.php` (23)، `tests/addons/test-altcha-adapter.js` (15، ویجت رسمی + PHP خود افزونه از طریق `altcha-cli.php`)، e2e ‏`f12b-1/3/4/6/8`. محدودیت: Web Crypto لازم است (HTTPS یا localhost). · اقدام بعدی: I.
**Checkpoint (I) (انجام شد، 2026-11-15)** فایل‌های تغییرکرده: `vendores-efb/question-captcha/` (جمع، تفریق، ضرب در سه سطح، یا پرسش‌های مالک با بلوک زبان `[fa]`/`[ar]` و چند پاسخ؛ مسیر `GET Emsfb/v1/captcha/question/challenge`؛ توکن فقط HMAC پاسخ‌های یکسان‌شده (ارقام فارسی و عربی، `ی/ي`، `ک/ك`، حروف، فاصله)؛ ویجت با «New question»؛ متن صادقانه در راهنما). · تست‌ها: `tests/addons/test-question-provider.php` (17)، `tests/addons/test-question-adapter.js` (20، en/fa/ar). · وضعیت ترجمه: ۲۴ عبارت، بی ترجمه. · مورد باز: —. · اقدام بعدی: J.
**Checkpoint (J) (انجام شد، 2026-11-15)** فایل‌های تغییرکرده: `vendores-efb/friendly-captcha/` (SDK نسخهٔ ۲ از CDN خودش، siteverify v2 با JSON و `X-API-Key`، نقطهٔ پایانی global/eu، origin چالش با hostname هسته؛ adapter ‏1,409 بایت). · تست‌ها: `tests/addons/test-friendly-provider.php` (12)، `tests/addons/test-friendly-adapter.js` (5، SDK جایگزین). · وضعیت ترجمه: ۱۰ عبارت. · پیگیری (2026-11-15): SDK روی `@friendlycaptcha/sdk@1.1.5/site.compat.min.js` ثابت شد (هماهنگ‌کننده بررسی کرد؛ siteverify v2 همان درست است)؛ در 1.x نمونهٔ SDK خودش روی `window.frcaptcha` است (نه `FriendlyCaptchaSDK`)، adapter اصلاح شد و با فایل واقعی 1.1.5 در مرورگر آزموده شد (`EFB_FRC_SDK`). · مورد باز: —. · اقدام بعدی: K.

### K — ماتریس e2e میان ارائه‌دهنده‌ها، بازبینی QA حرفه‌ای، حجم و اسناد
- فایل‌ها: `tests/e2e-wp/scenario-f12b.js`، `mu-plugins/efb-e2e-f12b.php`، `docs/spam/README.en.md` و `captcha-contract.en.md`، `docs/EFB-CORE-KNOWLEDGE-BASE.en.md` (هوک‌ها)، `reference/sitepilot-compatibility.en.md`، readme، phrase list و `.pot`.
- پذیرش: همهٔ ردیف‌های ماتریس پایین سبز؛ مجموعهٔ کامل واحد و e2e بدون شکست تازه.

**Checkpoint (K) (انجام شد، 2026-11-15)**
- فایل‌های تغییرکرده: `tests/e2e-wp/scenario-f12b.js` (شش سناریو `f12b-1` تا `f12b-6` با اسکریپت‌های جایگزین گوگل، Turnstile، hCaptcha و SDK ‏Friendly و siteverify از mu-plugin ‏`efb-e2e-f12b.php`؛ ALTCHA و پرسش واقعی حل می‌شوند)، `run.js`، README آن؛ `builder-api-efb.js` (`plan_required` پیش از `addon_required`)؛ اصلاح‌های یافته‌شده در QA: اعلان‌های D2 و §5 کلاس `efb` گرفتند (پاک‌کنندهٔ اعلان صفحه‌های EFB حذفشان می‌کرد)، v3→v2 به مرحلهٔ جعبه برمی‌گردد نه نمای خطا، schema برای نوع `endpoint` ‏`widget: visible`، فهرست سرویس‌ها اول پلن را می‌سنجد، جعبهٔ دیررس adapter سایت http را بار می‌کند؛ `tests/test-captcha-package-wp.php` (ردیف ۲۶)؛ اسناد: `captcha-contract.en.md` (API عمومی v1 و قرارداد v2)، `spam/README.en.md`، `autopilot-integration.md` (F12b)، `reference/sitepilot-compatibility.en.md`، پایگاه دانش، `tests/f18-harness.js`، readme، BUGS-FOUND. مخزن sitepilot-ai نامی از سرویس‌های کپچا نداشت؛ تغییری لازم نشد.
- تست‌ها: مجموعهٔ واحد (`tests/test-*`) ‏485 فایل، 24,753 گذر، 8 شکست — همه از پیش در a47eaa04 (پایه: 473 فایل، 24,547 گذر، 18 شکست)، هیچ شکست تازه؛ افزونه‌ها `tests/addons/*` ‏136 گذر؛ HTTP روی وردپرس واقعی (D1–D4، fallback، پاکت) 91 گذر؛ e2e کامل تنها زیر قفل: 114 سناریو، 1,374 گذر، 1 شکست (`f05d` فرض قدیمی «کپچای بی‌کلید رد می‌کند»؛ طبق §5 حالا با چک‌های نرم پذیرفته می‌شود؛ تست با کلید v2 اصلاح شد و تنها اجرا شد: 9/9). اندازه: لایهٔ runtime ‏45,518 بایت (بودجهٔ ۴۰,۰۰۰)، `captcha-efb.js` ‏10,558، بخش مدیریت جدا 8,195؛ `test-split-core-size.php` سبز.
- وضعیت ترجمه: `extract.php`: ۴۴ عبارت تازه، ۴ منسوخ، بی ترجمه (دستور مالک)؛ هر افزونه `.pot` دامنهٔ خودش.
- مورد باز: (۱) بودجهٔ حجم: بسته شد — مالک حدود ۴۵٫۵ کیلوبایت را پذیرفت (approved by owner (2026-11-15))، سقف تست 46,000 می‌ماند؛ (۲) SDK ‏Friendly: بسته شد (1.1.5، پیگیری)؛ (۳) ALTCHA ویجت خود افزونه است نه altcha.js؛ (۴) پاک‌کنندهٔ اعلان: بسته شد (پیگیری؛ اعلان‌های هسته و افزونه‌ها می‌مانند، `tests/test-admin-notice-cleaner.js`)؛ (۵) ردیف ۱۹: بسته شد (پیگیری): `Verification::otp_captcha()` و `EFBCaptcha.otpToken()`؛ `tests/test-otp-captcha-http.php`، e2e ‏`f12b-7`.
- پیگیری‌ها (2026-11-15، approved by owner (2026-11-15)): SDK ‏Friendly 1.1.5؛ پاک‌کنندهٔ اعلان‌ها؛ ردیف ۱۹ (`efb_otp`)؛ پذیرش حجم حدود ۴۵٫۵ کیلوبایت (سقف 46,000)؛ صفحهٔ تنظیمات و اعلان‌ها در fa_IR و ar ‏۳۷۵px (e2e ‏`f12b-8`)؛ ویجت رسمی ALTCHA 3.5.0؛ جعبهٔ پاسخ بی‌دردسر (e2e ‏`f12b-9`). مجموعهٔ واحد: 487 فایل، 24,766 گذر، 6 شکست (همه از پیش در a47eaa04). e2e کامل تنها زیر قفل: 117 سناریو، 1,408 گذر، 0 شکست.
- اقدام بعدی: بازبینی مالک و انتشار با 4.3.2 (افزونه‌ها zip دارند).

---

## F12b-L: صفحهٔ تنظیمات هر افزونه (approved by owner 2026-11-15)

**سخن مالک (ترجمه):** «مراقب باش: تنظیمات افزونه‌های کپچا فقط وقتی افزونه نصب است به پنجرهٔ تنظیمات اضافه شود، نه به‌طور پیش‌فرض. برای ساده ماندن کد، هر افزونهٔ کپچای نصب‌شده صفحهٔ تنظیمات خودش را داشته باشد؛ وقتی کاربر آن را تغییر داد، به JSON تنظیمات اضافه شود. این‌طور پنجرهٔ اصلی تنظیمات شلوغ نمی‌شود و پیچیدگی کمتر است.» و: «هسته از قبل تابع ذخیره‌ای دارد که جلوی تداخل و اشتباه را می‌گیرد؛ از همان استفاده کن، نه چیز دیگر.»

### آنچه ساخته شد
1. **پنجرهٔ اصلی (Settings › Captchas)** — `includes/admin/assets/js/spam-settings-efb.js`: فقط کلیدهای گوگل، جعبهٔ پاسخ و — فقط وقتی دست‌کم یک افزونهٔ کپچا نصب و فعال است — فهرست کوتاه «CAPTCHA add-ons»: یک ردیف برای هر افزونه (نام در `<bdi>`، وضعیت Ready / Needs keys / Off for your plan / Update or turn on the add-on، دکمهٔ «Settings» که پیوندی است به صفحهٔ خودش و با `aria-describedby` به نام و وضعیت). بی افزونه: نه عنوان، نه ردیف، نه جای خالی. select «CAPTCHA service» سایت: حالت‌های گوگل و افزونه‌های نصب و فعال؛ افزونهٔ رفته فقط وقتی انتخاب ذخیره‌شده است با «Not installed» می‌ماند تا ذخیره آن را عوض نکند. تنظیمات درون‌خطی (`addonSet`، `efb_cpv_save_efb`) حذف شد.
2. **صفحهٔ هر افزونه** — `includes/captcha/class-Emsfb-captcha-screen.php` (`Captcha\Screen`): `admin.php?page=Emsfb_captcha&provider=<id>`، صفحهٔ استاندارد وردپرس (پیوند «Back to Settings»، عنوان «<نام> settings»، وضعیت، «Data goes to»، فیلدها از `settings_schema()` افزونه با یک رندرکنندهٔ مشترک در هسته، Save)، برای `manage_options`. ذخیره با فرم ساده (`admin-post.php?action=efb_captcha_settings`، nonce) — بی JavaScript هم کار می‌کند؛ اعلان‌های `efb-notice` («Settings saved.»، «Not saved: <نام فیلدها>»). secret: جعبهٔ رمز خالی با mask، خالی = نگه داشتن، «Remove the saved key» = پاک کردن. افزونهٔ نصب‌نشده، خاموش، حالت گوگل یا شناسهٔ ناشناس: HTTP 404 با «This CAPTCHA add-on is not installed or not active.». منوی جدا ندارد (از ردیف باز می‌شود). کیبورد، صفحه‌خوان (همهٔ کنترل‌ها برچسب و توضیح دارند)، RTL (متن انگلیسیِ ترجمه‌نشده با `unicode-bidi: plaintext`) و ۳۷۵px.
3. **ذخیره** — `Captcha\Admin::save()` / `import()` / `remove()` فقط از راه `efbFunction::set_setting_Emsfb()` و فقط با کلید خود افزونه (`captcha_<id>`) می‌نویسند؛ ردیف تاریخچه، گزینهٔ `emsfb_settings`، transient سی‌دقیقه‌ای و کش‌ها همان تابع است و wipe guard آن هر کلید سطح‌بالایی را که فرستاده نشده نگه می‌دارد. خواندن: `Registry::raw()` از `get_setting_Emsfb()`. پنجرهٔ اصلی این کلیدها را هرگز نمی‌گیرد (`Admin::redact_settings()`، `Builder_Api::redact_settings()`) و `set_settings_Emsfb` هر `captcha_<id>` فرستاده‌شده را دور می‌اندازد (`Admin::without_addon_keys()`) تا مقدار ذخیره‌شده بماند. secretها با `Payments\Secrets` رمز می‌شوند و فقط‌نوشتنی‌اند (D4 سبز می‌ماند).
4. **مهاجرت یک‌باره** — `Admin::migrate()` روی `init` (اولویت ۴): هر `emsfb_cpv_<id>` نوشته، **از خود جدول** دوباره خوانده و فقط بعد پاک می‌شود؛ تا آن لحظه `Registry::raw()` هنوز گزینهٔ قدیمی را می‌خواند (فرم هیچ لحظه بی کلید نمی‌ماند)؛ مقداری که در ردیف هست برنده است؛ نوشتن ناموفق = گزینه می‌ماند و بار بعد دوباره؛ `emsfb_cpv_public` حذف؛ نشانه `emsfb_cpv_moved`.
5. **خاموش کردن و حذف** — خاموش کردن افزونه کلیدش را نگه می‌دارد؛ `uninstall()` افزونه `Admin::remove()` را صدا می‌زند که فقط کلید خودش را `null` می‌کند.
6. **افزونه‌ها** (`vendores-efb`، پنج افزونه): `has_settings()` (هستهٔ تازه: `Registry::raw()`، هستهٔ قدیمی: گزینه)، `uninstall()` با `Admin::remove()`، مهاجرت F12 در Turnstile و hCaptcha فقط دو کلید `ts…`/`hc…` را خالی می‌فرستد (نه کل ردیف خوانده‌شده)؛ zipها دوباره ساخته شدند.
7. **AutoPilot / SitePilot AI** — `capabilities.spam.providers[]` همان `{id, label, plan, addon, installed, available_now, ready, state, …}` بی هیچ مقدار یا mask، به‌علاوهٔ `settings_url`؛ `capabilities.spam.addon_settings` جای ذخیره و «فقط خواندن وضعیت» را می‌گوید.
8. **کار کوچک (کامیت اول)**: فایل‌های axe-core که F16 به مخزن افزوده بود untrack شدند (روی دیسک می‌مانند)، `node_modules/.package-lock.json` به `752276e3` برگشت، axe-core devDependency ماند، `scenario-f16.js` آن را با `require.resolve('axe-core')` پیدا می‌کند و نبودش خطای «run npm install» است.

### تصمیم‌ها (پرسش‌های باز با پاسخ انتخاب‌شده)
1. **نام کلید**: `captcha_<id>` (مثال خود دستور)، یک کلید سطح‌بالا برای هر افزونه نه یک شیء مشترک (wipe guard روی سطح بالا کار می‌کند). شناسه‌ای که کلیدش با کلید هسته یکی شود (`login`، `provider`) در رجیستری رد می‌شود (`bad_id`). «`captcha_addons`» در دستور = مجموع این کلیدها.
2. **حذف کلید از راه `set_setting_Emsfb`**: چون کلیدِ فرستاده‌نشده نگه داشته می‌شود، حذف یعنی فرستادن `null`؛ خواننده‌ها `null` را «بی تنظیمات» می‌دانند. خود تابع دست نخورد.
3. **سطح پلن**: بی تغییر نسبت به F12b (افزونه‌ها Free Plus و Pro؛ گوگل همه). وضعیت «Off for your plan» از `Registry::state() === 'plan'`.
4. **مجوز صفحه**: `manage_options` (همان ذخیرهٔ AJAX قبلی)؛ صفحه بی ورودی منو.
5. **فهرست select سایت**: گوگل + افزونه‌های نصب و فعال؛ انتخاب ذخیره‌شدهٔ رفته، نمایش با «Not installed» (برای اینکه Save مقدار را بی‌صدا عوض نکند).
6. **AJAX قدیمی** `efb_captcha_provider_save` برای سازگاری ماند و همان `Admin::save()` را می‌زند.
7. **اندازهٔ لایهٔ runtime**: 45,999 بایت (سقف 46,000): خواندن از ردیف کوتاه نوشته شد و ثبت AJAX به `Screen::register()` (بخش مدیریت) رفت.
8. **Data Tools**: `emsfb_setting` را نمی‌خواند و نمی‌نویسد (فقط `emailSupporter`/`femail`/`siteKey` برای متن‌ها)؛ تغییری لازم نشد. بستهٔ فرم F15 تنظیمات سایت را حمل نمی‌کند.
9. **مخزن sitepilot-ai**: شکل قابلیت‌ها فقط یک فیلد (`settings_url`) و یک بخش (`addon_settings`) گرفت؛ اسناد هسته (`autopilot-integration.md`، `reference/sitepilot-compatibility.en.md`) به‌روز شد؛ در آن مخزن تغییری لازم نشد.

**Checkpoint (F12b-L) (انجام شد، 2026-11-15)**
- فایل‌های تغییرکرده (هسته): `includes/captcha/class-Emsfb-captcha-admin.php`، `class-Emsfb-captcha-registry.php`، `class-Emsfb-captcha-screen.php` (تازه)، `includes/class-Emsfb.php`، `includes/admin/class-Emsfb-admin.php`، `includes/class-Emsfb-builder-api.php`، `includes/class-Emsfb-spam.php`، `includes/admin/assets/js/spam-settings-efb.js`، `style-efb.css`، `includes/functions.php` (۱۱ عبارت)؛ تست‌ها: `tests/test-captcha-addon-settings.php` (تازه؛ `set_setting_Emsfb` واقعی روی جدول در حافظه)، `tests/test-captcha-addon-settings-http.php` (تازه، وردپرس واقعی)، `tests/test-captcha-settings-screen.js`، `tests/test-ap-spam.js`، `tests/test-captcha-fallback.php`، `tests/addons/*`، `tests/e2e-wp/ctl-f12b.php`، `scenario-f12b.js` (`f12b-10`)، `lib.js`. افزونه‌ها: پنج افزونهٔ کپچا و zipها.
- تست‌ها: مجموعهٔ واحد (`tests/test-*`) ‏508 فایل، 25,263 گذر، 6 شکست — همان 6 شکست پایهٔ 3e59392d (506 فایل، 25,229 گذر) و همان 44 فایلِ نیازمند وردپرس؛ هیچ شکست تازه. تازه‌ها: `test-captcha-addon-settings.php` ‏29/29، `test-captcha-settings-screen.js` ‏22/22، `test-ap-spam.js` ‏25/25؛ `tests/addons/*` ‏146/146. روی وردپرس واقعی: `test-captcha-addon-settings-http.php` ‏22/22 و آزمون‌های HTTP ‏F12/F12b (fallback، verify، پاکت، form-package، ورود، OTP، پاسخ، schema، redaction، Akismet، هم‌زیستی، واژه‌های ممنوع، وضعیت ورودی، اعلان، runtime، tracker) روی‌هم 306/306. e2e کامل تنها زیر قفل: 132 سناریو، 1,581 گذر، 1 شکست (`f12b-10/7`: خطای «Transition was aborted … Page already revealed» از view transition‌های خود وردپرس 7.1 در پیشخوان وقتی صفحه هنگام نمایان شدن دوباره ناوبری می‌کند؛ سناریو با `reducedMotion: 'reduce'` اجرا شد و سه بار تنها 13/13). عکس‌ها (بازبینی‌شده): `f12b-10-list-{en,fa_IR-375,ar-375}.png`، `f12b-10-screen-{hcaptcha-en,fa_IR-375,ar-375}.png`.
- وضعیت ترجمه: `tests/core-i18n/extract.php`: ۱۰ عبارت تازه (۹ از F12b-L و «Form progress» که از F16 مانده بود)، ۲ توضیح مترجم تغییرکرده («Ready»، «Settings saved.»)، ۰ منسوخ؛ هیچ ترجمه‌ای ساخته نشد (دستور مالک). افزونه‌ها عبارت تازه نگرفتند.
- مورد باز برای مالک: (۱) `set_setting_Emsfb()` در شکست جدول هم کش را به‌روز می‌کند (BUGS-FOUND؛ مهاجرت به آن تکیه نمی‌کند)؛ (۲) نویسندگان read-modify-write هسته در پنجرهٔ چندمیلی‌ثانیه‌ای می‌توانند نسخهٔ قدیمی `captcha_<id>` را برگردانند (BUGS-FOUND، کم‌خطر).

---

**آزمون نهایی (۲۰۲۶-۱۱-۱۸):** قاعدهٔ «فقط اعلان‌های خود صفحه» از `Captcha\Screen::own_notices_only()` به تابع عمومی هسته `efb_addon_screen_own_notices($keep_dir)` (`addon-contracts-functions-efb.php`) رفت تا هر صفحهٔ تنظیمات افزونه آن را در `load-{hook}` صدا بزند؛ صفحهٔ کپچا و صفحهٔ «Address search» افزونهٔ AdnADR هر دو از آن استفاده می‌کنند (`tests/test-captcha-screen-notices-http.php`). همهٔ نوشتن‌های ردیف تنظیمات (از جمله `captcha_<id>`) اکنون زیر قفل کوتاه و با ادغام سه‌طرفه در `set_setting_Emsfb()` انجام می‌شوند (`tests/test-settings-race-wp.php`).

## ماتریس سناریو و تست

نماد ستون «تست»: U = تست واحد مستقل (ارائه‌دهندهٔ mock، بی شبکه)، H = HTTP روی وردپرس واقعی با `pre_http_request`، E = e2e (`tests/e2e-wp`). «همه» یعنی برای گوگل و هر پنج افزونه.

| # | سناریو | انتظار | تست |
|---|---|---|---|
| 1 | انتخاب و تعویض ارائه‌دهنده برای هر فرم و «پیش‌فرض سایت» | ذخیره، رندر همان، گزینه‌های بی‌ربط نادیده | U، E (همه) |
| 2 | کلید غایب | فرم نمایش با بازگشت §۵؛ پیام فقط برای مدیر؛ select «کلید تنظیم نشده» | U، E |
| 3 | کلید نامعتبر (siteverify `invalid-input-secret`) | `failed`؛ notice سلامت | H |
| 4 | دامنهٔ اشتباه (hostname دیگر) | `hostname`؛ فیلتر چنددامنه | U، H (همه جز v2) |
| 5 | توکن منقضی | `captchaExpired`، reset همان ویجت | U، E |
| 6 | توکن تکراری (دو درخواست با request_id متفاوت) | دومی `replay`؛ تلاش دوبارهٔ همان request_id موفق | U، H (همه) |
| 7 | سرویس قطع یا timeout ۸ ثانیه، JSON خراب | بسته (`network`/`invalid_response`)، هیچ ذخیره | U، H |
| 8 | v3 امتیاز پایین (`spam`/`block`) | F12 بدون تغییر | H |
| 9 | v3→v2 | چالش در همان فرم، ذخیره پس از حل؛ توکن v2 بدون بازگشت رد | H، E |
| 10 | دو فرم v2 در یک صفحه | دو ویجت، یک اسکریپت، شناسه‌های یکتا، خطای یکی دیگری را reset نکند | E |
| 11 | v2 + v3 | یک اسکریپت `render=<v3>`؛ هر کدام توکن خود | E |
| 12 | v3 + Turnstile | دو اسکریپت، بی تداخل callback | E |
| 13 | یک ارائه‌دهنده دو بار (دو فرم ALTCHA، دو فرم Turnstile) | دو جعبه، توکن جدا | E (همه) |
| 14 | فرم در پنجرهٔ بازشو یا زبانه که بعداً رندر می‌شود؛ فرم AJAX؛ Elementor popup | `scan`/Observer، بارگذاری اسکریپت دیرهنگام | E |
| 15 | جعبهٔ پیگیری + فرم؛ جعبهٔ پاسخ + فرم | زمینه‌های جدا، `reset(-1,ctx)` فقط همان | E |
| 16 | فرم چندمرحله‌ای با تکرارشونده و مرور F10 | رندر تنبل در مرحلهٔ ارسال، توکن نسوخته | E |
| 17 | صفحهٔ کش‌شده (نسخهٔ HTML قدیمی) | کار با توکن زنده؛ ALTCHA و پرسش چالش زنده | E |
| 18 | فرم پرداخت | کپچا ممنوع مثل امروز؛ چک‌های نرم پیش از `payments/create` و `quote` | H |
| 19 | ارسال کد F02 | هانی‌پات؛ ارائه‌دهندهٔ نامرئی توکن action `efb_otp`؛ دیداری الزام نمی‌کند | H، E |
| 20 | جعبهٔ پیگیری و جعبهٔ پاسخ | P20 و D3 | H، E |
| 21 | ثبت‌نام، ورود، بازیابی | D1 | H، E |
| 22 | افزونهٔ ارائه‌دهنده غیرفعال در حالی که فرم‌ها از آن استفاده می‌کنند | بازگشت §۵ و notice؛ فعال‌سازی دوباره برمی‌گرداند | H، E |
| 23 | کاهش پلن به رایگان | همان | H |
| 24 | افزونهٔ قدیمی (`API` کمتر یا بیشتر) | رد ثبت، notice «به‌روز کنید» | U |
| 25 | AutoPilot ارائه‌دهنده و گزینه‌ها را می‌گذارد؛ secret یا تنظیم سایت را می‌خواهد بگذارد | اولی با sanitizer؛ دومی رد (`spam_secret`/`spam_site_only`) | U (`test-ap-spam.js`) |
| 26 | خروجی و ورودی F15 | `captcha_provider` و `cp_*` در پاکت؛ هیچ کلید؛ ورود به سایت بی آن افزونه با هشدار گزارش | U، H |
| 27 | fa_IR و ar در ۳۷۵px | RTL، چینش، compact/flexible، بی اسکرول افقی | E (همه) |
| 28 | فقط کیبورد | رسیدن به ویجت و دکمه، پیام خطا خوانده شود | E |
| 29 | صفحه‌خوان (درخت دسترس‌پذیری Playwright) | برچسب گروه، `aria-live`، نام دکمه‌ها | E |
| 30 | secret در خروجی | صفر در HTML، REST، AutoPilot، پاکت، لاگ | H (D4) |

**بازبینی QA حرفه‌ای برای D1 تا D4:**

| مورد | مثبت | منفی | لبه | امنیت | دسترس‌پذیری و زبان |
|---|---|---|---|---|---|
| D1 | ورود و ثبت‌نام با توکن درست | بی توکن، توکن رد، هانی‌پات پر | بی secret، افزونهٔ غیرفعال، v3 امتیاز پایین (ورود: رد، نه اسپم)، autofill یک‌ثانیه‌ای، دو فرم ورود در یک صفحه | دور زدن با `submission_type` دیگر، توکن فرم دیگر (action)، تکرار | پیام در ناحیهٔ زنده، fa_IR و ar در ۳۷۵px |
| D2 | نمایش و «روشن کردن» | ویرایشگر، صفحهٔ غیر EFB، نصب تازه، Human Shield روشن | بستن و ورود مدیر دوم، دو تب هم‌زمان | nonce بد، کاربر بدون نقش | دکمه‌ها با کیبورد، `role="status"`، RTL و ۳۷۵px |
| D3 | پاسخ مهمان با توکن، ۱۰ دقیقه بی حل دوباره | بی توکن، یازدهمین پاسخ، هانی‌پات | مدیر و `sc` معاف، دو جعبه در صفحه، بی کلید | تکرار توکن، دستکاری `cp_ok_until`، track دیگر | ویجت در RTL، پیام `replyTooMany` خوانده شود |
| D4 | ذخیره، جایگزینی، حذف | ارسال `•••• 1234` به‌عنوان مقدار (رد، نگه‌داشتن) | secret کوتاه‌تر از ۱۶ (بی last4)، salt عوض‌شده برای افزونه‌ها (درخواست ورود دوباره) | grep همهٔ صفحه‌ها و REST و پاکت؛ کاربر غیرمدیر | برچسب فیلدها، توضیح «خالی بگذارید» |

---

## بودجهٔ حجم

- امروز: لایهٔ کپچای F12 در هسته ۳۱٬۸۵۸ بایت (PHP ۲۲٬۲۳۶ + JS ۹٬۶۲۲)، که حدود ۷٬۵ کیلوبایت آن مخصوص hCaptcha و Turnstile است (بخش وضعیت فعلی).
- **تصمیم مالک (approved by owner (2026-11-15)):** لایهٔ runtime حدود ۴۵٫۵ کیلوبایت پذیرفته شد (اندازه‌گیری پس از ردیف ۱۹: 45,852 بایت؛ `captcha-efb.js` ‏10,892 بایت زیر سقف ۱۲,۰۰۰)؛ سقف `EFB_CP_LAYER_CAP` ‏46,000 بایت در `tests/test-captcha-core-size.php` می‌ماند و هر رشد بیشتر باید از بخش مدیریت (بارگذاری فقط هنگام استفاده) یا افزونه‌ها بیاید.
- هدف پس از F12b: **صفر** سطر مخصوص ارائه‌دهندهٔ غیرگوگل در `includes/` و `public/` (تست grep)؛ لایهٔ کپچای هسته (رجیستری + ارائه‌دهندهٔ پایه + گوگل + کمکی‌ها + `captcha-efb.js`) حداکثر **۴۰٬۰۰۰ بایت** بدون فشرده‌سازی (رشد حداکثر ۸ کیلوبایت با وجود v2 نامرئی، بازگشت v3، D1 تا D4)، و `captcha-efb.js` حداکثر ۱۲٬۰۰۰ بایت. هر افزونه فقط وقتی فرمش در صفحه است بارگذاری می‌شود. `tests/test-captcha-core-size.php` هر دو سقف را بررسی می‌کند.

---

## سازگاری با SitePilot AI و AutoPilot

- **کشف:** `capabilities.spam.providers` از رجیستری: `{id, label, plan, addon, installed, available_now, ready, kind, privacy, options: [schema بدون secret]}`؛ `setting:captcha_provider` با `values` همین فهرست و `prompt_state` ۳ برای پلن ناکافی (F18).
- **قابل تنظیم برای هر فرم:** `captcha`، `captcha_provider`، `rc3_*`، `cp_*` با `efbBuilderApi.setFormSettings()`؛ sanitizer JS از همان schema (`EFBSpamCore.sanitizeKey` عمومی می‌شود) برابر `Registry::sanitize_form_option`؛ ارائه‌دهندهٔ نصب‌نشده یا بی‌پلن: رد با `plan_required`/`addon_missing`؛ آماده‌نبودن: پذیرش با هشدار `captcha_not_ready`.
- **هرگز:** هر فیلد `secret` و هر تنظیم سایت (`spam_secret`، `spam_site_only`، فهرست از رجیستری)؛ نصب یا فعال‌سازی افزونه از مسیر کپچا (همان مسیر نصب افزونهٔ موجود با تأیید مدیر).
- **schema:** `forms/{id}/schema` → `spam.captcha = {on, provider, effective_provider, kind, widget, ready, fallback}`؛ دستیار بازدیدکننده هرگز کپچا را حل نمی‌کند.
- **هشدار ذخیره:** `spam_security_change` (`Spam::save_warnings`) برای تعویض به ارائه‌دهندهٔ ضعیف‌تر (`question`) هم با `risk: medium`.

---

## گسترش‌های فاز ۲ مرتبط

1. کپچای `wp-login.php` و ثبت‌نام و دیدگاه‌های وردپرس با همان رجیستری (گزینهٔ جدا).
2. reCAPTCHA Enterprise، MTCaptcha (`AdnMTC`)، ArCaptcha.
3. کپچای نامرئی روی فرم پرداخت (ضد آزمایش کارت)، بررسی‌شده در `payments/create`.
4. رمزنگاری secretهای گوگل در `emsfb_setting` با `Secrets`. **انجام شد (فاز ۲، SEC-05 / F12-1؛ بخش «فاز ۲: secretها رمزشده در حال سکون» پایین).**
5. انتخاب خودکار ارائه‌دهنده بر اساس کشور بازدیدکننده (ALTCHA برای جایی که گوگل مسدود است).

### فاز ۲: secretها رمزشده در حال سکون (SEC-05 / F12-1) — انجام شد

- **مشکل:** کلیدهای مخفی reCAPTCHA (`secretKey`، `rciSecretKey`، `rc3SecretKey`)، secretهای hCaptcha و Turnstile سایت F12 تا انتقال به افزونه (`hcSecretKey`، `tsSecretKey`)، کد فعال‌سازی (`activeCode`) و کلید امضای پیوندهای ایمیل (`email_key`) در ردیف تنظیمات (`emsfb_setting`)، رونوشت transient آن (`emsfb_settings_transient`) و گزینه‌های `emsfb_pro_activeCode` و `emsfb_email_key` (autoload) متن ساده بودند. `email_key` و کد فعال‌سازی در `efb_var.setting` صفحه‌های ساخت فرم، پنل و افزونه‌ها هم می‌رسیدند.
- **طرح:** کلاس هستهٔ `\Emsfb\Setting_Secrets` (`includes/class-Emsfb-setting-secrets.php`) با همان کمک‌کار چارچوب پرداخت (`\Emsfb\Payments\Secrets`، قالب `enc:v1:`، sodium یا AES-GCM، کلید از `EFB_PAYMENTS_KEY` یا `wp_salt('secure_auth')`)؛ همان چیزی که افزونه‌های کپچا و درگاه‌ها به کار می‌برند. فایل‌های `includes/payments/*` (مال PAY-A) دست نخوردند؛ کلاسی بیرون کشیده نشد.
- **شکل داده:** همان کلیدها در ردیف، با مقدار `enc:v1:…`. `get_setting_Emsfb()` (حالت decoded و raw) مقدار ساده را فقط در حافظه می‌دهد؛ کش‌ها (`wp_cache` با کلیدهای `settings:*` و کش ارسال `emsfb_settings`) رمزشده نگه می‌دارند. `efbFunction::set_setting_Emsfb()` پیش از نوشتن رمز می‌کند؛ مقدار بی‌تغییر همان متن ذخیره‌شده را نگه می‌دارد و ادغام سه‌طرفه روی متن ساده است. «••••••» رونوشت گزینه که برگردانده شود مقدار ذخیره‌شده را نگه می‌دارد. دو گزینه با فیلترهای `option_{name}` و `pre_update_option_{name}` رمز و باز می‌شوند، پس خواننده‌ها و نویسنده‌هایشان بی‌تغییرند. فیلتر `efb_encrypted_setting_keys` کلید می‌افزاید.
- **بیرون از این کار:** `stripeSKey`، `paypalSKey` و `payToken` ردیف رمز نمی‌شوند: `migrate()` افزونه‌های Stripe، PayPal و PersiaPay آن‌ها را مستقیم و ساده از جدول می‌خواند و به انبار رمزشدهٔ خودش می‌برد (پرسش باز برای PAY-A). کلیدهای سایت و نقشه عمومی‌اند.
- **مهاجرت:** یک‌بار روی `init` (گزینهٔ `emsfb_secrets_at_rest` = 1): مقدارهای ساده با `set_setting_Emsfb()` و `update_option()` رمزشده نوشته می‌شوند، از جدول خوانده و مقایسه می‌شوند و فقط بعد علامت می‌خورند. نوشتن ناموفق ۱۰ دقیقه بعد دوباره امتحان می‌شود. هر خواننده هر دو شکل را می‌پذیرد، پس در این فاصله چیزی از کار نمی‌افتد. سایت 4.3.1 و هر نسخهٔ پیش از این کار همین مسیر را دارد (شمارهٔ نسخه بالا نرفته است).
- **پیش از بارگذاری `wp_salt()`** (pluggable.php، پس از افزونه‌ها) کلید ساخته نمی‌شود: مقدار همان‌طور که ذخیره شده می‌ماند، رمز و باز نمی‌شود، و `get_setting_Emsfb()` آن رونوشت را برای بقیهٔ درخواست نگه نمی‌دارد.
- **secret ناخوانا** (نمک‌های wp-config عوض شده‌اند): خالی خوانده می‌شود، هرگز متن رمزشده به کار نمی‌رود. پیام خطای مدیر روی صفحه‌های افزونه می‌خواهد کلیدها دوباره وارد شوند. مهاجرت هرگز مقدار ناخوانا را خالی نمی‌نویسد.
- **بازگشت به نسخهٔ قدیم:** `define('EFB_SECRETS_PLAINTEXT', true);` در wp-config.php و باز کردن یک صفحه؛ secretها ساده نوشته می‌شوند و تا وقتی ثابت هست ساده می‌مانند (`docs/release/RELEASE.en.md`).
- **رابط کاربری:** فقط‌نوشتنی می‌ماند (F12b D4: `{"set":true}`، خالی یعنی نگه داشتن). `efb_var.setting` صفحه‌های ساخت فرم، پنل و افزونه‌ها از `Setting_Secrets::page_copy()` می‌آید و کد فعال‌سازی، کلید ایمیل و توکن پرداخت را «••••••» می‌دهد. دادهٔ صفحهٔ تنظیمات دیگر `email_key` ندارد و ذخیرهٔ تنظیمات کلید ذخیره‌شده را نگه می‌دارد (کلید مال سرور است). **انحراف:** کد فعال‌سازی در کادر مجوز صفحهٔ تنظیمات خود مدیر مثل قبل دیده می‌شود. فقط‌نوشتنی کردن آن به تغییر کادر مجوز نیاز دارد (پرسش باز).
- **پلن و افزونه:** هسته، همهٔ پلن‌ها.
- **تست‌ها:** `php tests/test-sec05-secrets-at-rest.php` (۳۶ مورد، با فرایند دوم برای `EFB_SECRETS_PLAINTEXT`؛ بدون کلاس تازه از کار می‌ماند و با کلاس روی هستهٔ قدیم ۲۵ قبول و ۱۱ رد)؛ `php tests/test-sec05-secrets-at-rest-http.php` روی وردپرس واقعی (۱۲ مورد: ردیف 4.3.1 با یک درخواست منتقل می‌شود، reCAPTCHA با secret ساده تأیید می‌شود، هیچ secret ساده یا رمزشده‌ای در صفحه‌های مدیر یا صفحهٔ عمومی نیست، ذخیرهٔ تنظیمات secret را نگه می‌دارد یا تازه را رمزشده می‌نویسد؛ روی کد قدیم ۵ قبول و ۷ رد).

---

## پرسش‌های باز (با پاسخ پیشنهادی)

1. **ALTCHA برای ایران رایگان باشد؟** پیشنهاد: نه؛ طبق دستور مالک Free Plus (Free Plus هم بی‌هزینه است)؛ نصب رایگان `recaptcha.net` و چک‌های نرم دارد. **تأیید مالک: approved by owner (2026-11-14).**
2. **جفت کلید جدا برای v2 نامرئی؟** پیشنهاد: بله (کلید Classic به نوع گره خورده است)؛ بی آن، گزینه «کلید تنظیم نشده». **تأیید مالک: approved by owner (2026-11-14).**
3. **پیش‌فرض `recaptcha.net` برای fa؟** پیشنهاد: فقط نصب تازه با `fa_IR`. **تأیید مالک: approved by owner (2026-11-14).**
4. **`captcha_login` برای سایت به‌روزشده روشن؟** پیشنهاد: بله؛ مرورگر از قبل توکن را می‌خواست، پس کاربر واقعی آسیبی نمی‌بیند؛ بی کلید هیچ اعمالی نیست. **تأیید مالک: approved by owner (2026-11-14).**
5. **`wp-login.php`؟** پیشنهاد: خارج از محدوده (فاز ۲). **تأیید مالک: approved by owner (2026-11-14).**
6. **یک حل برای ۱۰ دقیقه در جعبهٔ پاسخ؟** پیشنهاد: بله. **تأیید مالک: approved by owner (2026-11-14).**
7. **کاهش پلن: بازگشت به گوگل یا بستن فرم؟** پیشنهاد: گوگل اگر آماده، وگرنه چک‌های نرم اجباری + notice؛ هرگز بستن. **تأیید مالک: approved by owner (2026-11-14).**
8. **سایت‌های F12 با hCaptcha یا Turnstile:** پیشنهاد: انتقال ساده (منتشر نشده) + همان بازگشت و notice نصب. **تأیید مالک: approved by owner (2026-11-14).**
9. **رمزنگاری secretهای گوگل اکنون؟** پیشنهاد: نه (فقط‌نوشتنی کافی است؛ خطر از دست رفتن کلید با تغییر salt)؛ فاز ۲. **تأیید مالک: approved by owner (2026-11-14).**
10. **notice D2 وقتی Human Shield روشن است؟** پیشنهاد: نمایش داده نشود. **تأیید مالک: approved by owner (2026-11-14).**
11. **حداقل زمان در فرم ورود؟** پیشنهاد: نه (autofill)؛ فقط هانی‌پات. **تأیید مالک: approved by owner (2026-11-14).**
12. **کپچا روی فرم پرداخت؟** پیشنهاد: فاز ۲، فقط نامرئی. **تأیید مالک: approved by owner (2026-11-14).**

### FX-PUB (۲۰۲۶-۱۱-۲۶)
- کلید آزمایشی منتشرشدهٔ گوگل (`6LeIxAcTAAAAAGG-…`) برای v2 نامرئی و v3 بررسی hostname را رد می‌کند (`efb_captcha_check_hostname` در `captcha-functions-efb.php`، بیرون از لایهٔ ۴۶٬۰۰۰ بایتی).
- جعبه‌ای که اسکریپت سرویسش بار نشده (مسدود/آفلاین): «The security check could not load…» (`captchaNoLoad`) به‌جای «تیک بزنید»؛ ارسال انجام نمی‌شود.
