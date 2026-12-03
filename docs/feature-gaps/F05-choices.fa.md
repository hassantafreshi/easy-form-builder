# F05 — گزینه‌ها و انتخاب‌ها (Choices: bulk add, value vs label, randomize, Other, select all, limits, inventory, dynamic choices, ranking)

وضعیت: پیاده‌سازی شد (A تا G، ۲۰۲۶-۱۱-۱۴؛ H فقط فهرست عبارت‌ها، ترجمه‌ها طبق دستور مالک انجام نشده‌اند؛ `EMSFB_DB_VERSION = 1.9`) · اولویت: P1 · تلاش: M (با موجودی اتمیک و گزینهٔ پویا نزدیک L) · وابستگی: — (F04 کلید `calc` گزینه را روی ستون «ویژگی‌ها»ی همین تسک می‌گذارد؛ F08 برای `{field:id.value}` از `opt_value` استفاده می‌کند)

> شاخهٔ مبنا `dev4`، نسخهٔ 4.3.1، `EMSFB_DB_VERSION = 1.3`، بررسی ۲۰ آبان ۱۴۰۵ (2026-11-11). شماره‌خط‌ها جابه‌جا می‌شوند؛ پیش از ویرایش دوباره grep کن.
> مرجع‌ها: [راهنمای پیاده‌سازی](IMPLEMENTATION-PLAYBOOK.en.md) (§۱.۲ ردیف گزینه، §۱.۳ معنای `mlen` در رزرو، §۱.۶ sanitizer، §۲ Recipe A، §۳ Recipe B، §۵ endpoint، §۷ Recipe F، §۱۰ دام‌های ۱، ۲، ۸، ۱۲)، [امکانات فعلی](reference/current-capabilities.en.md) §۲ و §۴، [ماتریس رقبا](reference/competitor-matrix.en.md) §۲ (موجودی) و §۳.

---

## ۰. خلاصهٔ تصمیم‌ها

1. ردیف گزینه شکل امروزش را نگه می‌دارد: **`value` همچنان برچسب نمایشی است**. یک کلید اختیاری تازه، `opt_value`، «مقدار ذخیره و خروجی» را نگه می‌دارد. پاسخ‌های قدیمی و همهٔ خواننده‌های فعلی (نمایشگر، ایمیل، منطق شرطی با `id_ob`) بدون تغییر کار می‌کنند.
2. همهٔ کلیدهای تازه **اسکالر و تخت** هستند. ورودی آرایه یا شیء ساخته نمی‌شود، پس `sanitize_obj_msg_efb()` (`functions.php:3977`) فقط برای اعتبارسنجی شکل دو case تازه می‌گیرد، نه برای زنده ماندن داده.
3. «سایر» (`op_other`) برای radio و checkbox، «انتخاب همه» برای checkbox، و حداقل و حداکثر انتخاب برای checkbox با **همان نام‌های موجود `minSelect`/`maxSelect`** multiselect (`val-efb.js:1475-1478`) پیاده می‌شوند. سرور برای اولین بار این حدها را برای multiselect هم اجرا می‌کند.
4. ترتیب تصادفی **در مرورگر** اعمال می‌شود، نه در HTML سرور. فرم در ابزارک یا پاپ‌آپ کش می‌شود (playbook §۲.۸) و ترتیب ثابت برای همه کش می‌شد.
5. موجودی هر گزینه از حالت رزرو تعمیم داده می‌شود، ولی شمارنده **از JSON فرم بیرون می‌آید** و به جدول `emsfb_stock_` می‌رود. رزرو با یک `UPDATE … WHERE used < cap` اتمیک انجام می‌شود. نوشتن کل `form_structer` در هر ارسال (`class-Emsfb-public.php:3472-3477`) حذف می‌شود.
6. گزینهٔ پویا (نوشته‌ها، دسته‌ها، کاربران، CSV) در رندر و دوباره در ارسال، در سرور گسترش داده می‌شود. شناسهٔ گزینه‌ها پایدار و قطعی است، پس اعتبارسنجی فعلی گزینه‌ها بدون تغییر کار می‌کند.
7. نوع تازهٔ **`ranking`** (رتبه‌بندی) با کشیدن، دکمه‌های بالا و پایین و صفحه‌کلید ساخته می‌شود. سرور بررسی می‌کند که مقدار یک جایگشت معتبر از گزینه‌های ذخیره‌شده باشد.
8. افزودن گروهی با نحو `برچسب|مقدار|عدد محاسبه` ساخته می‌شود و فهرست‌های آمادهٔ انگلیسی، فارسی و عربی همراه افزونه منتشر می‌شوند (بدون CDN).

---

## ۱. هدف

ادمین بتواند فهرست ۳۱ استان را در یک کلیک بسازد، به هر گزینه کد جدا برای خروجی بدهد، ترتیب را تصادفی کند ولی «هیچ‌کدام» را آخر نگه دارد، «سایر» با متن آزاد داشته باشد، تعداد انتخاب را محدود کند، ظرفیت هر گزینه را بدون فروش بیش از ظرفیت تعیین کند، فهرست را از محتوای سایت بسازد و رتبه‌بندی بپرسد. همهٔ این‌ها در سرور دوباره بررسی شوند.

---

## ۲. وضعیت فعلی با شاهد

| موضوع | کد فعلی | شاهد |
|---|---|---|
| ردیف گزینه | `{id_, dataId, parent, type:'option', value, id_op, step, amount}` به‌اضافهٔ `price` برای `pay*` و `src`/`sub_value` برای `imgRadio` | `optionElpush_efb`، `admin-efb.js:4371-4396` |
| افزودن گزینه | یکی‌یکی با دکمهٔ «+» | `add_option_edit_pro_efb`، `admin-efb.js:4662-4673`؛ دکمه در `val-efb.js:1607` و 2639 |
| پنل گزینه | عنوان، قیمت، تصویر، رزرو، و با «نمایش ویژگی‌ها» شناسهٔ دلخواه (`ElIdOptions`) | `efb_add_opt_setting` و `add_option_edit_admin_efb`، `val-efb.js:2539-2648`؛ `funShowAttrElsEfb` 2650 |
| شناسهٔ دلخواه گزینه | ذخیره `id_` را بازنویسی و قبلی را در `id_old` نگه می‌دارد | `functions.php:4047-4080`؛ handler در `admin-efb.js:3508` |
| مقدار و برچسب | یکی هستند. سرور متن ذخیره‌شدهٔ گزینه را جایگزین متن مرورگر می‌کند | `class-Emsfb-public.php:2903` (radio)، 2991 (option)، 3111 (select)، 3091 (multiselect) |
| CF7 pipes | `Label|value` وارد نمی‌شود و یادداشت می‌گذارد | `class-Emsfb-cf7-mapper.php:1216-1222, 1242-1249` |
| CF7 free_text | به فیلد متنی جدا تبدیل می‌شود | `class-Emsfb-cf7-mapper.php:1015-1027` |
| حداقل و حداکثر | فقط multiselect، و فقط حداقل در کلاینت (`core-efb.js:4491`). **سرور هیچ‌کدام را بررسی نمی‌کند** | `val-efb.js:1475-1478`؛ `admin-efb.js:3573-3581`؛ case `multiselect` در `class-Emsfb-public.php:3081-3101` |
| ستون‌بندی | `op_style` با ۱، ۲ یا ۳ ستون | `class-Emsfb-formbuilder.php:2726` |
| رندر PHP radio/checkbox | حلقه روی گزینه‌ها با `value="%s"` بدون escape (پاک‌سازی هنگام ذخیره انجام شده) | `class-Emsfb-formbuilder.php:2717-2790` |
| رندر select | `generate_select_efb`، `value` و متن بدون `esc_attr`/`esc_html` | `class-Emsfb-formbuilder.php:2068-2095` |
| رزرو | فقط از قالب «booking» (`valj_efb[0].booking`)؛ گزینه `dateExp` و `mlen` (ظرفیت) و `registered_count` دارد | `admin-efb.js:1682-1683, 2141`؛ `val-efb.js:2590-2604` |
| رزرو در کلاینت | `fun_booking_avilable` تاریخ را **رشته‌ای و با قالب محلی** مقایسه می‌کند و پیام‌ها انگلیسی hard-coded هستند | `core-efb.js:2179-2208` (2187، 2197، 2199، 2204) |
| رزرو در سرور | بررسی `mlen <= registered_count`، افزایش در آرایهٔ حافظه، سپس **بازنویسی کل `form_structer`** با `json_encode` ساده | `class-Emsfb-public.php:2917-2933, 2998-3015, 3114-3131, 3472-3477` |
| مشکلات این بازنویسی | (۱) قفل ندارد، پس دو ارسال هم‌زمان هر دو آخرین صندلی را می‌گیرند. (۲) پیش از بررسی کپچا (3580) و پیش از درج پیام (4667) اجرا می‌شود، پس ارسال ردشده هم ظرفیت را مصرف می‌کند. (۳) `$form_fields_array` را با `required`/`disabled` تغییریافته توسط منطق شرطی (2632-2645) ذخیره می‌کند و آن تغییر دائمی می‌شود. (۴) کش فرم تازه نمی‌شود. (۵) فرمت escape-شدهٔ ذخیرهٔ ادمین (`class-Emsfb-admin.php:364-371`) رعایت نمی‌شود. (۶) ذخیرهٔ هم‌زمان ادمین را پاک می‌کند | همان خطوط |
| نتایج نظرسنجی | شمارش گزینه‌ها از پاسخ‌ها | `class-Emsfb-public.php:10494-10584` |
| رتبه‌بندی | وجود ندارد | — |
| optgroup، آیکون گزینه | وجود ندارد | — |

---

## ۳. رقبا

| قابلیت | رقبا |
|---|---|
| افزودن گروهی و فهرست آماده | GF، WPF (+AI)، FF، FRM (کشورها، استان‌ها، سن، رضایت، اهمیت، موافقت، احتمال)، FMN (+CSV)، NF |
| جدایی مقدار از برچسب | GF، FF، FRM Pro (`Label|value`)، NF، FMN، CF7 pipes |
| ترتیب تصادفی | WPF، FF، FMN، Typeform؛ قفل ترتیب در Microsoft Forms |
| «سایر» | GF، WPF، FF، FRM Pro، FMN، CF7 `free_text`، Typeform |
| انتخاب همه | GF |
| حداقل و حداکثر انتخاب | GF، FF، FRM، WPF (فقط حداکثر)، FMN، Tally |
| موجودی هر گزینه | FF Pro (ساده یا سراسری، پنهان یا غیرفعال، نمایش باقی‌مانده)، FRM، FMN، Jotform |
| گزینهٔ پویا | WPF (نوشته و دسته)، FF Pro (نوشته، دسته، کاربر، پاسخ‌ها، CSV)، FRM Pro Lookup |
| زنجیره‌ای | GF Elite، FF Pro (CSV)، FRM Pro، Jotform |
| رتبه‌بندی | WPF، FF، FRM، GF Survey، Typeform، Tally، Fillout، Paperform، MS Forms |
| optgroup | FF |
| آیکون گزینه | WPF |

---

## ۴. رفتار و تجربهٔ کاربری

### ۴.۱ افزودن گروهی و فهرست آماده (سازنده)

- دکمهٔ «افزودن گروهی» (`bulkAddOptEl`) کنار «+» در `val-efb.js:1606-1610` قرار می‌گیرد. یک modal با `show_modal_efb` (الگوی `admin-efb.js:4681`) باز می‌کند که یک textarea دارد (هر خط یک گزینه، `dir="auto"`)، یک select فهرست آماده، و دو حالت «جایگزینی» یا «افزودن به انتها».
- نحو هر خط: `برچسب`، `برچسب|مقدار`، یا `برچسب|مقدار|عدد محاسبه` (ستون سوم فقط اگر F04 نصب باشد). `\|` یعنی خود نویسهٔ `|`. خط خالی نادیده گرفته می‌شود. خطی که با `## ` شروع شود عنوان گروه است (optgroup، §۱۷.۱). حداکثر ۵۰۰ خط پذیرفته می‌شود.
- پیش‌نمایش زنده تعداد و تکراری‌ها را نشان می‌دهد. برچسب تکراری مجاز است ولی هشدار می‌گیرد. **`opt_value` تکراری مجاز نیست.**
- نویسه‌های `"`، `<` و `>` در هر خط حذف و گزارش می‌شوند، مطابق قید `change_el_edit_Efb` (`admin-efb.js:2047-2050`).
- فهرست‌های آماده در `includes/data/choice-presets.php` به شکل آرایهٔ PHP قرار می‌گیرند و با `efb_admin_localize_vars` (`class-Emsfb-create.php:289`) یا AJAX تنبل (§۸) فقط در سازنده بارگذاری می‌شوند. محتوای فهرست ترجمه نمی‌شود، چون هر فهرست به زبان خودش است. نام فهرست ترجمه می‌شود.

| زبان | فهرست‌ها (تعداد) | `opt_value` |
|---|---|---|
| fa | استان‌های ایران (۳۱)؛ ماه‌های خورشیدی (۱۲)؛ روزهای هفته از شنبه (۷)؛ مقطع تحصیلی (زیر دیپلم تا دکتری، ۷)؛ وضعیت تأهل (۴)؛ وضعیت نظام‌وظیفه (۵)؛ رضایت پنج‌سطحی (۵)؛ موافقت لیکرت (۵)؛ بازهٔ سنی (۶)؛ استان‌های افغانستان (۳۴) | کد ISO 3166-2 برای استان‌ها (`IR-23` و مانند آن)؛ عدد برای مقیاس‌ها |
| ar | الدول العربية (۲۲، اعضای اتحادیهٔ عرب)؛ مناطق السعودية (۱۳)؛ إمارات الدولة (۷)؛ محافظات مصر (۲۷)؛ دول الخليج (۶)؛ الأشهر الهجرية (۱۲)؛ الأشهر الميلادية با دو نام‌گذاری (يناير… / كانون الثاني…) (۱۲)؛ أيام الأسبوع از الأحد (۷)؛ المؤهل الدراسي؛ مقياس الرضا (۵) | ISO 3166-1 alpha-2 برای کشورها، ISO 3166-2 برای مناطق |
| en | U.S. states (۵۰ + DC)؛ Canadian provinces and territories (۱۳)؛ UK nations (۴)؛ Australian states and territories (۸)؛ months (۱۲)؛ weekdays (۷)؛ age ranges (۶)؛ satisfaction، agreement، importance، likelihood (هر کدام ۵)؛ yes / no / not sure (۳)؛ education (۶) | کد پستی USPS، کد ISO، یا عدد |

فهرست کشورهای جهان نیامده است، چون نوع `conturyList` وجود دارد. سازنده برای آن پیوند «از فیلد فهرست کشورها استفاده کن» نشان می‌دهد. منبع و تاریخ هر فهرست در سربرگ همان فایل PHP ثبت شود. داده پیش از انتشار با منبع رسمی تطبیق داده شود، و تغییر تقسیمات کشوری (مثلاً استان تازه) با یک PR ساده اضافه شود.

### ۴.۲ مقدار جدا از برچسب

- در ستون «ویژگی‌ها» (`elIds`، `val-efb.js:2608-2612`) کنار شناسه، یک ورودی «مقدار» (`ElValueOptions`) اضافه می‌شود. خالی یعنی «همان برچسب».
- بازدیدکننده همیشه برچسب را می‌بیند. ایمیل و نمایشگر هم برچسب را نشان می‌دهند. CSV به‌طور پیش‌فرض برچسب را می‌گذارد و گزینه‌ای در صفحهٔ خروجی برای «مقدار» دارد. وب‌هوک و Google Sheet هر دو را می‌گیرند. توکن F08 `{field:id.value}` مقدار را می‌دهد.

### ۴.۳ ترتیب تصادفی

- تنظیم والد `op_random` (toggle) در نوع‌های radio، checkbox، select، multiselect، imgRadio، payRadio و payCheckbox. گزینه با `op_lock` (toggle در ردیف ویژگی‌ها) جای خود را نگه می‌دارد، مثلاً «هیچ‌کدام» یا «سایر» آخر می‌ماند. «سایر» همیشه قفل است.
- اجرا در `createStepsOfPublic` (`core-efb.js:578`) پس از رندر انجام می‌شود: الگوریتم Fisher–Yates روی گره‌های DOM والد، فقط بین جایگاه‌های غیرقفل. در select، گره‌های `<option>` جابه‌جا می‌شوند. ترتیب برای همان بازدیدکننده در `sessionStorage` (کلید `efb_ord_{formId}_{fieldId}`) ثابت می‌ماند تا با رفت و برگشت بین مرحله‌ها یا بارگذاری دوباره عوض نشود. ترتیب نمایش‌داده‌شده ذخیره نمی‌شود (پرسش باز ۵).
- پیش‌نمایش سازنده ترتیب را عوض نمی‌کند و فقط نشان «تصادفی» نمایش می‌دهد.

### ۴.۴ «سایر»

- تنظیم والد `op_other` در radio، checkbox، payRadio، payCheckbox، chlRadio و chlCheckBox، به‌اضافهٔ `op_other_label` (پیش‌فرض: متن `otherOpt`) و `op_other_max` (پیش‌فرض ۲۰۰ نویسه).
- رندر: یک گزینهٔ آخر با شناسهٔ ثابت `{fieldId}_oth` و یک ورودی متنی `{fieldId}_oth_t` که تا انتخاب نشده `disabled` است. با انتخاب، فوکوس به آن می‌رود. اگر فیلد اجباری باشد و «سایر» انتخاب شده باشد، متن خالی خطای `otherReq` می‌گیرد.
- ردیف ارسالی: `{id_, id_ob:'{fieldId}_oth', type, value:<متن تایپ‌شده>, other:'1'}`. در payRadio یا payCheckbox، «سایر» قیمت ندارد.
- در منطق شرطی، مقدار این ردیف `{fieldId}_oth` است، همان شکل شناسهٔ گزینه. شرط «برابر با سایر» کار می‌کند و متن آزاد با عملگر «شامل است» روی مقدار ردیف سنجیده می‌شود. برای این کار، افزونه باید `other` را بشناسد (پیگیری).

### ۴.۵ انتخاب همه

- `op_select_all` فقط برای checkbox و payCheckbox است. یک چک‌باکس اول با برچسب `selectAll` و `aria-controls` به شناسه‌های همهٔ گزینه‌ها رندر می‌شود. این چک‌باکس کلاس `emsFormBuilder_v` ندارد و ارسال نمی‌شود. وضعیت «نیمه» با `indeterminate` و `aria-checked="mixed"` نشان داده می‌شود.
- اگر `maxSelect` کمتر از تعداد گزینه‌ها باشد، «انتخاب همه» رندر نمی‌شود و سازنده هشدار `selAllMax` می‌دهد. گزینهٔ «سایر» با «انتخاب همه» انتخاب نمی‌شود.

### ۴.۶ حداقل و حداکثر انتخاب برای checkbox

- همان کنترل `selectMultiSelectEls` (`val-efb.js:1475`) برای checkbox، payCheckbox و chlCheckBox نشان داده می‌شود، **ولی پیش‌فرض این نوع‌ها «بدون حد» است**. نبود کلید یا مقدار `0` یعنی بدون حد. پیش‌فرض ۲ مخصوص multiselect است (`admin-efb.js:4293`) و برای چک‌باکس کپی نشود.
- وقتی به حداکثر برسیم، چک‌باکس‌های انتخاب‌نشده `disabled` و `aria-disabled` می‌شوند، و پیام زنده `maxSelM_` («حداکثر %s گزینه») در `${id}_-message` با `aria-live` نمایش داده می‌شود. حداقل هنگام Next یا Submit در `fun_validation_efb_v4` (4343) بررسی می‌شود، با همان الگوی multiselect در 4491-4496.

### ۴.۷ موجودی هر گزینه

- تنظیم والد `inv_on` (toggle)، `inv_show` (`disable` پیش‌فرض، `hide` یا `label` به معنای «تمام شد» کنار متن) و `inv_left` (نمایش «۳ باقی‌مانده»). گزینه `inv_cap` (عدد صحیح ≥ ۰) دارد. برای گزینهٔ بی‌ظرفیت، کلید نباشد.
- در حالت رزرو قدیمی (`booking`)، `mlen` گزینه همان `inv_cap` خوانده می‌شود و `dateExp` همچنان بررسی می‌شود. سازندهٔ رزرو تغییری لازم ندارد.
- بازدیدکننده: گزینهٔ پرشده با متن `soldOut` غیرفعال می‌شود. اگر در فاصلهٔ باز بودن صفحه پر شود، ارسال خطای `bkFlM_` با نام گزینه و `field_id` می‌دهد و فرم داده‌های دیگر را نگه می‌دارد.
- شمار باقی‌مانده هنگام آماده‌سازی نشست (`forms/session/prepare`، §۸) تازه می‌شود تا صفحهٔ کش‌شده عدد کهنه نشان ندهد.

### ۴.۸ گزینهٔ پویا

- تنظیم والد `dyn_src`: `""` (دستی) یا `posts`، `terms`، `users`، `csv`. با انتخاب هر کدام کنترل‌های مربوط ظاهر می‌شوند و فهرست دستی گزینه‌ها خاکستری و فقط‌خواندنی می‌شود. گزینه‌های دستی پاک نمی‌شوند و با برگشت به حالت دستی دوباره فعال‌اند.
- پیش‌نمایش در سازنده با AJAX §۸ انجام می‌شود و حداکثر ۵۰ مورد اول را نشان می‌دهد.
- در select و multiselect با بیش از ۲۰ گزینه، جست‌وجوی موجود (`search` در زیرمجموعهٔ عمومی، `class-Emsfb-public.php:1183`) فعال می‌ماند.

### ۴.۹ رتبه‌بندی (`ranking`)

- فهرست مرتب `<ol role="list">` که هر آیتم `<li tabindex="0">` با دستگیرهٔ کشیدن (`bi-grip-vertical`) و دو دکمهٔ «بالا» و «پایین» (`aria-label` با کلیدهای `rnkUp`/`rnkDown` و نام آیتم) دارد.
- صفحه‌کلید: روی آیتم، `Alt+↑`/`Alt+↓` جابه‌جا می‌کند و `Home`/`End` به ابتدا یا انتها می‌برد. پس از هر جابه‌جایی، `aria-live` اعلام می‌کند «%1$s، جایگاه %2$s از %3$s» (`rnkMoved`). کشیدن با Pointer Events روی موبایل و دسکتاپ کار می‌کند، با آستانهٔ ۸ پیکسل تا اسکرول صفحه با کشیدن اشتباه گرفته نشود.
- RTL: شماره‌ها با ارقام زبان نمایش داده می‌شوند (`Intl.NumberFormat(wp_lan)`) و دستگیره در سمت آغاز منطقی می‌نشیند.
- تنظیم‌ها: `rank_top` (فقط N مورد اول رتبه‌بندی شوند، ۰ یعنی همه) و `rank_touch` (اگر فیلد اجباری باشد، بازدیدکننده باید دست‌کم یک جابه‌جایی کرده یا «همین ترتیب را تأیید می‌کنم» (`rnkConfirm`) را زده باشد؛ پیش‌فرض ۱). ترتیب اولیه تصادفی است مگر `op_random:"0"`.

### ۴.۱۰ موبایل، RTL، ارقام و دسترس‌پذیری (مشترک)

- همهٔ کنترل‌های تازه هدف لمسی ۴۴ پیکسلی دارند. ورودی «سایر» `dir="auto"` است. شمار باقی‌مانده و جایگاه رتبه با ارقام زبان نمایش داده می‌شوند.
- گروه radio و checkbox امروز `fieldset` ندارد. برای این تسک، wrapper گزینه‌ها (`{id}_options`) `role="group"` (برای radio `role="radiogroup"`) و `aria-labelledby="{id}_labG"` می‌گیرد. این تغییر کوچک و بی‌خطر است و F16 کامل‌ترش می‌کند.

---

## ۵. کلیدهای داده

### ۵.۱ روی ردیف گزینه (`type:"option"`)

| کلید | نوع | پیش‌فرض | sanitizer |
|---|---|---|---|
| `opt_value` | string ≤ ۲۰۰ | نبود = برچسب | default، به‌اضافهٔ بررسی یکتایی در handler |
| `op_lock` | `"1"` | نبود | default |
| `inv_cap` | string عدد صحیح | نبود | default، به‌اضافهٔ `absint` در خواننده |
| `group` | string ≤ ۸۰ (فاز ۲) | نبود | default |
| `icon` | `bi-…` (فاز ۲) | نبود | **case تازه `icon`**: `preg_match('/^bi-[a-z0-9-]{1,40}$/')` وگرنه `""`. توجه: کلید `icon` در ردیف مرحله و دکمه‌ها هم هست، پس شکل `bi-*` برای همه درست است |
| `calc` | از F04 | | |

### ۵.۲ روی فیلد والد

| کلید | نوع | پیش‌فرض | نوع‌ها |
|---|---|---|---|
| `op_random` | `"1"` | نبود | انتخابی‌ها و `ranking` |
| `op_other`، `op_other_label`، `op_other_max` | `"1"`، string، string عددی | نبود، `otherOpt`، `200` | radio، checkbox، pay*، chl* |
| `op_select_all` | `"1"` | نبود | checkbox، payCheckbox |
| `minSelect`، `maxSelect` | string عددی | نبود = بی‌حد (برای checkbox) | checkbox، payCheckbox، chlCheckBox (به‌اضافهٔ multiselect موجود) |
| `inv_on`، `inv_show`، `inv_left` | `"1"`، `disable\|hide\|label`، `"1"` | نبود | radio، checkbox، select، multiselect، imgRadio، pay* |
| `dyn_src` | `""\|posts\|terms\|users\|csv` | `""` | radio، checkbox، select، multiselect |
| `dyn_post_type`، `dyn_tax`، `dyn_term`، `dyn_role`، `dyn_orderby`، `dyn_order`، `dyn_limit`، `dyn_csv` | string | `post`، `""`، `""`، `""`، `title`، `ASC`، `100`، `""` (شناسهٔ پیوست) | همان؛ `dyn_limit` حداکثر ۵۰۰ |
| `rank_top`، `rank_touch` | string عددی، `"0"\|"1"` | `0`، `1` | `ranking` |

همهٔ این‌ها اسکالرند و از `default:` (`functions.php:4104-4107`) سالم عبور می‌کنند. **case تازهٔ `opt_value`** در `sanitize_obj_msg_efb` لازم است فقط برای اینکه `opt_value` تکراری در یک والد به `""` تبدیل شود، چون اعتماد به سازنده کافی نیست.

### ۵.۳ ردیف ارسالی (پاسخ)

| نوع | ویژگی تازه | allow-list (`class-Emsfb-public.php:9087`) |
|---|---|---|
| radio، select، imgRadio، option (checkbox) | `ov` = `opt_value` گزینهٔ ذخیره‌شده (سرور می‌گذارد، از مرورگر پذیرفته نمی‌شود) | `ov` به همهٔ این نوع‌ها و `option` اضافه شود |
| «سایر» | `other:'1'` | همان |
| multiselect | `ov` = مقدارها با `@efb!` | `'multiselect' => ['ov'=>true]` |
| `ranking` | `value` = برچسب‌ها به ترتیب با `@efb!`، `ov` = مقدارها به ترتیب، `ids` = شناسه‌ها با `,` | `'ranking' => ['ov'=>true,'ids'=>true]` |

### ۵.۴ جدول موجودی (DDL و migration)

```sql
CREATE TABLE {$wpdb->prefix}emsfb_stock_ (
  `form_id`   int(11)     NOT NULL,
  `field_id`  varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `option_id` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `used`      int(11)     NOT NULL DEFAULT 0,
  `updated`   datetime    NOT NULL,
  PRIMARY KEY (`form_id`,`field_id`,`option_id`)
) {$charset_collate};
```

- فایل `includes/class-Emsfb-install.php`: در `install()` با `create_table_if_absent` (33)، و در `upgrade_schema()` (258) **پیش از `return` زودهنگام 279-281** با `SHOW TABLES LIKE`. `EMSFB_DB_VERSION` (`emsfb.php:34`) به نسخهٔ بعدی برود. F02 هم 1.4 را پیشنهاد داده است، پس هر کدام زودتر ادغام شد 1.4 را می‌گیرد و دیگری 1.5. یادداشت در `docs/migrations/<date>-stock-table.md` به سبک جدول playbook §۷ نوشته شود.
- مقدار اولیه **تنبل** است: نخستین رزرو هر گزینه `INSERT IGNORE … used = registered_count فرم ذخیره‌شده` می‌زند. پس فرم‌های رزرو قدیمی عدد فعلی را ادامه می‌دهند و migration جدا لازم نیست. `registered_count` در JSON دیگر نوشته نمی‌شود ولی خوانده می‌شود، و سازنده آن را فقط‌خواندنی نشان می‌دهد.
- **رزرو اتمیک** (کلاس `includes/class-Emsfb-stock.php`، `Emsfb\Stock::reserve(array $claims)`):
  ```php
  $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$t} (form_id,field_id,option_id,used,updated) VALUES (%d,%s,%s,%d,%s)", $fid,$field,$opt,$seed,current_time('mysql',1)));
  $ok = $wpdb->query($wpdb->prepare("UPDATE {$t} SET used=used+1, updated=%s WHERE form_id=%d AND field_id=%s AND option_id=%s AND used < %d", current_time('mysql',1),$fid,$field,$opt,$cap));
  // $ok === 1 یعنی رزرو شد؛ 0 یعنی پر است.
  ```
  همهٔ ادعاهای یک ارسال به ترتیب ثابت (مرتب‌شده بر اساس کلید) رزرو می‌شوند. اگر یکی شکست بخورد، `Stock::release($taken)` (`used=used-1 WHERE used>0`) اجرا می‌شود. ترتیب ثابت از بن‌بست جلوگیری می‌کند.
- **محل فراخوانی:** پس از بررسی کپچا و Shield (`efb_submit_bot_decision`، 3607-3623) و درست پیش از `insert_message_db` (4667). اگر درج شکست خورد، release. `Form_Runtime::replay` (2514) نباید دوباره رزرو کند: نتیجهٔ رزرو در دادهٔ عملیات ذخیره می‌شود.
- **آزادسازی هنگام حذف پاسخ:** تنظیم والد `inv_release:"1"` (پیش‌فرض خاموش). `delete_message_id_public` (`class-Emsfb-admin.php:268`، اکشن `remove_message_id_Emsfb`) و `delete_messages_Emsfb` (3676، اکشن `remove_messages_Emsfb`) پیش از حذف، `content` را decode و گزینه‌های رزروشده را release می‌کنند.
- حذف نوشتن فرم در `class-Emsfb-public.php:3472-3477` و افزایش‌های 2931، 3012 و 3128. بررسی `dateExp` در سرور با `wp_date('Y-m-d')` می‌ماند.
- پاک‌سازی: ردیف‌های فرم حذف‌شده در حذف فرم پاک شوند (مسیر حذف فرم در `class-Emsfb-admin.php`).

---

## ۶. تغییرات سازنده (val-efb.js و admin-efb.js)

| کنترل | محل | handler (`change_el_edit_Efb`، `admin-efb.js:2045`) |
|---|---|---|
| `bulkAddOptEl` | `val-efb.js:1606-1610` | تابع تازهٔ `efb_bulk_options_modal(parentId, tag)`؛ ساخت ردیف‌ها با `optionElpush_efb` (4371)؛ رسم دوباره با `efb_add_opt_setting` (`val-efb.js:2539`)؛ برای بیش از ۵۰ گزینه، کار در یک `requestAnimationFrame` دسته‌ای انجام شود تا سازنده قفل نشود (`calPLenEfb`، 4664، در حلقه مناسب نیست) |
| `ElValueOptions` | `add_option_edit_admin_efb`، داخل `id_v` (`val-efb.js:2608`) | یافتن گزینه با `id_op == el.dataset.id` (الگوی `EditOption` 3412)؛ رد مقدار تکراری با `optValDup` |
| `ElLockOptions` (toggle) | همان | `op_lock` |
| `ElCapOptions` | همان، وقتی `inv_on` روشن است؛ در حالت booking همان `mLenEl` موجود (2599) | `inv_cap` |
| `opRandomEl`، `opOtherEl`، `opOtherLabelEl`، `opSelectAllEl`، `invOnEl`، `invShowEl`، `invLeftEl`، `invReleaseEl` | بخش پیشرفتهٔ case انتخابی‌ها (`val-efb.js:1632-1660`) بر اساس نوع | toggleها با `fun_switch_form_efb` (playbook §۲.۱) |
| `selectMultiSelectEls` | شرط 1604 به checkbox، payCheckbox و chlCheckBox گسترش یابد | `selectMultiSelectMaxEl`/`MinEl` (3573-3581) بدون تغییر؛ فقط اگر کلید نبود پیش‌فرض ۲ نگذارد |
| `dynSrcEl` و کنترل‌های `dyn_*` | زیر عنوان «گزینه‌ها» | انتخاب نوع نوشته و طبقه‌بندی از فهرست بارگذاری‌شده با AJAX؛ CSV با `wp.media` (کتابخانهٔ رسانه) و فیلتر `text/csv` |
| پالت `ranking` | `fields_efb` (`val-efb.js:141-197`): `{ id:'ranking', icon:'bi-sort-numeric-down', pro:true, tag:'advance all' }` | `sampleElpush_efb` (4209) پیش‌فرض‌ها را می‌سازد و `genertate_ops_select_Efb` (6834) سه گزینه |

- `requiredEl` در نقشهٔ `aId` (`admin-efb.js:2265-2270`) مقدار `ranking: "_options"` بگیرد.
- `fun_el_check_radio_in_efb` (`new-efb.js:724`) شامل `ranking` نشود. یک تابع تازهٔ `fun_el_rank_in_efb` بساز.

---

## ۷. رندر (هر چهار رندرکننده)

| # | رندرکننده | تغییر |
|---|---|---|
| 1 | PHP radio/checkbox (`class-Emsfb-formbuilder.php:2717-2800`) | `data-lock`، `data-cap-left`، کلاس `efb-soldout` و `disabled` برای گزینهٔ پر؛ گزینهٔ «سایر» با ورودی متنی؛ «انتخاب همه» پیش از حلقه؛ `role="group"`/`radiogroup` روی `{id}_options`. **در کد تازه از `esc_attr`/`esc_html` استفاده کن** (2753 امروز `$i->value` خام است) |
| 1 | PHP `generate_select_efb` (2068) | `data-lock`؛ گزینهٔ پر `disabled`؛ `esc_attr`/`esc_html` |
| 1 | PHP multiselect (2966، 804-805) | `data-cap-left`، و `data-min`/`data-no` برای حد (موجود) |
| 1 | PHP `case 'ranking'` تازه در `addNewElement_efb` (2489) | wrapper `-f`، `<ol>`، `<input type="hidden" class="efb emsFormBuilder_v" data-type="ranking" data-vid="{id}" id="{id}_">`؛ نشانه‌گذاری با `<div>` شروع شود؛ Pro با `public_pro_message_efb` |
| 1 | `EFB_Form_Builder` (`class-Emsfb-public.php:1393`) | پس از decode، `Choices::expand_dynamic($valj_efb)` ردیف‌های گزینهٔ مجازی را اضافه و `$value` را دوباره encode می‌کند (الگوی بلوک `rdrct` در 1400-1404). ظرفیت باقی‌مانده با `Stock::left($fid)` روی ردیف‌ها به‌صورت `inv_left_n` گذاشته می‌شود؛ این مقدار فقط نمایشی است و در صفحهٔ کش‌شده با §۸ تازه می‌شود |
| 2 | JS `addNewElement` (`admin-efb.js:7013` radio/checkbox، 7172 select، 7378 multiselect، case تازهٔ `ranking`) | همان نشانه‌گذاری برای بوم و پیش‌نمایش |
| 3 | `pro_els-efb.js` | تغییری ندارد |
| 4 | CF7 `choices()`/`choice_notes()` (`class-Emsfb-cf7-mapper.php:1197-1250`) | pipes به `opt_value` نگاشت شوند و یادداشت 1242 حذف شود. `free_text` به `op_other:"1"` تبدیل شود به‌جای فیلد متنی جدا (1015-1027)، و یادداشت تغییر کند. پیش‌فرض‌های `opt_value` در `Mapper::field()` (1710) لازم نیست |

- رفتار کلاینت (`core-efb.js`): در `createStepsOfPublic` (578) پس از رسم، `efb_choices_init_efb(form_id)` ترتیب تصادفی، «انتخاب همه»، قفل حداکثر و فعال‌سازی ورودی «سایر» را راه می‌اندازد. ردیف «سایر» در `handle_change_event_efb_v4` (شاخهٔ checkbox/radio، 4116) با `id_ob` ثابت ساخته می‌شود. `fun_booking_avilable` (2179) به خواندن `inv_left_n` و تاریخ ISO (`row.dateExp < new Date().toISOString().slice(0,10)`) تغییر کند و پیام‌ها از `bkXpM_`/`bkFlM_` بیایند.

---

## ۸. مسیرهای REST و AJAX

| مسیر | نوع | دسترسی | کار |
|---|---|---|---|
| `forms/session/prepare` (موجود، `prepare_form_session_api`، `class-Emsfb-public.php:220-248`) | REST عمومی | همان | اگر فرم `inv_on` یا `booking` دارد، پاسخ کلید `stock: {optionId: left}` هم بگیرد. فقط عدد، بدون داده شخصی. این پاسخ از قبل no-store است و برای صفحهٔ کش‌شده تازه است. بدون مسیر تازه و بدون نیاز به Shield |
| `efb_choice_presets_Emsfb` | admin AJAX | `check_ajax_referer('wp_rest','nonce')` + `user_permission_efb_admin_dashboard()` (الگوی playbook §۵.۲) | فهرست آمادهٔ درخواستی |
| `efb_dyn_preview_Emsfb` | admin AJAX | همان | پیش‌نمایش ۵۰ مورد اول؛ فهرست نوع نوشته‌ها و طبقه‌بندی‌های **عمومی** |

`wp_ajax_nopriv_*` اضافه نشود (playbook §۵.۱).

**کلاس `includes/class-Emsfb-choices.php`** (`Emsfb\Choices`):
- `expand_dynamic(array &$rows)` برای هر والد با `dyn_src` یک فهرست می‌سازد:
  - `posts`: `get_posts(['post_type'=>…, 'post_status'=>'publish', 'has_password'=>false, 'numberposts'=>limit, 'orderby'=>…, 'tax_query'=>…, 'suppress_filters'=>false])`، فقط برای `post_type` که در `get_post_types(['public'=>true])` باشد. برچسب: `get_the_title`، `opt_value`: ID.
  - `terms`: `get_terms(['taxonomy'=>…, 'hide_empty'=>true])`، فقط برای طبقه‌بندی عمومی. برچسب: name، مقدار: slug.
  - `users`: `get_users(['role__in'=>…, 'number'=>limit, 'fields'=>['ID','display_name']])`. **هرگز ایمیل یا نام کاربری.** سازنده هشدار `dynUsersPublic` بدهد که نام‌ها برای همهٔ بازدیدکننده‌ها دیده می‌شوند.
  - `csv`: پیوست با `get_attached_file`، mime `text/csv`، حداکثر ۲۰۰۰ ردیف و ۱ مگابایت، ستون‌های `label,value[,calc][,group]`، UTF-8 با حذف BOM.
- شناسهٔ قطعی هر گزینه: `{fieldId}_` + `p{ID}` / `t{term_id}` / `u{ID}` / `c` + ۸ نویسهٔ اول `md5(value)`. این شناسه در ارسال دوباره همان است.
- نتیجه در transient `efb_dyn_{formId}_{fieldId}_{md5(args)}` به مدت ۱۰ دقیقه ذخیره می‌شود. در ذخیرهٔ فرم (`update_form_id_Emsfb`، `class-Emsfb-admin.php:299`) پاک شود. فیلتر `efb_dynamic_choices` (`$items, $field, $form_id`) برای توسعه‌دهنده‌ها.
- ارسال: در `get_form_public_efb` پس از decode در 2600، همان `expand_dynamic` روی `$form_fields_array` اجرا می‌شود. بعد از آن، شاخه‌های فعلی radio، select، option و multiselect گزینهٔ مجازی را مثل گزینهٔ عادی پیدا می‌کنند. گزینه‌ای که پس از بارگذاری صفحه حذف یا پیش‌نویس شده باشد رد می‌شود و پیام `mnvvXXX_` می‌گیرد.

---

## ۹. اعتبارسنجی مرورگر و سرور

| قاعده | کلاینت | سرور (`get_form_public_efb`، `class-Emsfb-public.php`) |
|---|---|---|
| `opt_value` | — | در شاخه‌های 2903، 2991، 3111 و 3091 پس از جایگزینی متن، `$item['ov'] = $fr['opt_value']` اگر وجود داشت. `ov` ارسالی مرورگر پیش از آن `unset` شود |
| «سایر» | متن خالی با `otherReq`؛ طول با `op_other_max` | radio (2888) و option (2958): اگر `id_ob === $f['id_'].'_oth'` و `op_other` روشن بود، مقدار `sanitize_text_field` و `mb_substr` به `op_other_max` می‌شود، `other='1'`، و قیمت حذف می‌شود. اگر `op_other` خاموش بود، رد شود |
| حداقل و حداکثر checkbox | قفل حداکثر؛ حداقل در `fun_validation_efb_v4` (4343) | پس از حلقهٔ فیلدها (پیش از 3450): شمارش ردیف‌های تأییدشده برای هر والد checkbox با `minSelect`/`maxSelect`. پیام‌های `minSelM_`/`maxSelM_` با `field_id`. فیلد نادیده‌گرفته‌شدهٔ منطق شرطی بررسی نشود |
| حداقل و حداکثر multiselect | موجود (حداقل) | در case 3081 پس از ساخت `$validated_item`: تعداد `@efb!`. **رفع کمبود فعلی** |
| موجودی | `inv_left_n` و پاسخ prepare | جمع‌آوری ادعاها در شاخه‌ها (به‌جای افزایش در آرایه)، و `Stock::reserve` پیش از درج (§۵.۴) |
| `dateExp` | مقایسهٔ ISO | موجود (2918، 2999، 3115) |
| `ranking` | `rank_touch`؛ ترتیب کامل | `case 'ranking'` تازه: `ids` باید جایگشتی از شناسه‌های گزینه‌های ذخیره‌شده باشد (یا N مورد اول آن با `rank_top`) و بدون تکرار. `value` و `ov` از روی فرم ذخیره‌شده دوباره ساخته شوند. `filter_attributes_by_type_efb` شامل `'ranking'` شود |
| گزینهٔ پویا | — | `expand_dynamic` پیش از حلقه |
| ترتیب تصادفی، «انتخاب همه» | فقط کلاینت | اثری در سرور ندارد |

کلیدهای پیام تازه در `$translation_keys` (2402-2407) و `$this->text_` (1183): `minSelM_`، `maxSelM_`، `otherReq`، `soldOut`، `rnkReq`، و کلیدهای موجود `bkXpM_`/`bkFlM_` (که از قبل در `$translation_keys` هستند) به زیرمجموعهٔ عمومی هم اضافه شوند.

---

## ۱۰. نمایش در پاسخ‌ها، CSV، PDF و ایمیل

- نمایشگر (`fun_emsFormBuilder_show_messages`، `response-viewer-efb.js:853`؛ checkbox در 1009-1025): برچسب مثل امروز. اگر `ov` با برچسب فرق داشت، با فونت کوچک و `textContent` نمایش داده شود. «سایر» با پیشوند `otherOpt: ` نمایش داده شود. `ranking` به‌صورت فهرست شماره‌دار `<ol>` با `textContent` نمایش داده شود.
- ایمیل (`email_get_content_efb`، `class-Emsfb-public.php:7735`؛ checkbox در 7959): همان، با `esc_html`. `ranking` به شکل `1. … 2. …`.
- CSV فرم (`fun_export_rows_for_Subscribe_emsFormBuilder`، `list_form-efb.js:3607`): کلید سراسری تازهٔ تنظیم خروجی `csvOptVal` (`label` | `value`). `ranking` به‌صورت `A > B > C`. سقف ۱۰۰ ستون (3612) تغییری نمی‌کند، و آن را در مورد باز F14 ثبت کن.
- CSV تکی (`generateCSV_EFB`، 1650) و PDF (1226) از کارت نمایشگر ساخته می‌شوند و خودکار درست‌اند.
- نتایج نظرسنجی (10494-10584): گزینه‌های «سایر» زیر یک سطر «سایر» جمع شوند و `ranking` میانگین جایگاه بگیرد (اختیاری، زیرتسک G).

---

## ۱۱. منطق شرطی

- شرط‌ها روی شناسهٔ گزینه (`id_ob`) کار می‌کنند (`efb_conditional_values_map`، `class-Emsfb-public.php:5986-6005`). جدایی مقدار از برچسب اثری ندارد. گزینهٔ پویا شناسهٔ قطعی دارد، پس قاعده روی آن ممکن است، ولی سازندهٔ افزونه باید فهرست را از `efb_dyn_preview_Emsfb` بگیرد (پیگیری در مخزن افزونه).
- «سایر»: شناسهٔ `{id}_oth`. fallback هسته برای checkbox `id_ob` را جمع می‌کند (5991-5994)، پس کار می‌کند.
- `ranking`: مقدار آرایه است. یک شاخهٔ `strpos($type,'ranking')` در `efb_conditional_values_map` (5988-6012) باید فهرست `ids` را بدهد، و افزونه عملگر «در جایگاه اول است» را بعداً اضافه کند (پیگیری).
- **باگ دیده‌شده:** `efb_replace_field_tokens` (6309) برای radio و checkbox از همین نقشهٔ مقدار استفاده می‌کند، پس `{color}` در موضوع ایمیل یا نشانی بازگشت **شناسهٔ گزینه** را می‌گذارد، نه برچسب. F08 این را با توکن یکپارچه رفع می‌کند. اینجا فقط ثبت می‌شود.

---

## ۱۲. کش و امنیت

- ترتیب تصادفی و شمار باقی‌مانده در HTML کش‌شده معتبر نیستند. اولی در مرورگر انجام می‌شود و دومی از prepare می‌آید. **منبع حقیقت موجودی فقط `Stock::reserve` در ارسال است.**
- گزینهٔ پویا: فقط محتوای عمومی منتشرشده. برای کاربران، فقط `display_name` و هشدار به ادمین. CSV فقط از پیوستی که ادمین بارگذاری کرده خوانده می‌شود، نه از URL دلخواه.
- `opt_value` در JSON فرم عمومی است. سازنده زیر ورودی آن یادآوری `optValPublic` نشان می‌دهد که «مقدار برای بازدیدکننده دیده می‌شود؛ راز نگذارید».
- XSS: برچسب و مقدار گزینه در کد تازه با `esc_html`/`esc_attr` و در JS با `textContent` درج شوند. متن «سایر» از بازدیدکننده می‌آید و در نمایشگر و ایمیل escape می‌شود (تمدید `tests/test-response-viewer-escaping.js`).
- کش شیء فرم: `expand_dynamic` روی دادهٔ کش‌شده اجرا می‌شود و transient خودش را دارد. چون نوشتن فرم در ارسال حذف شده، مشکل «کش بی‌اعتبار پس از رزرو» (playbook §۱۰ مورد ۱۲) هم از بین می‌رود.

---

## ۱۳. سازگاری با فرم‌ها و داده‌های قدیمی

- گزینهٔ بدون `opt_value` همان برچسب را دارد. پاسخ قدیمی `ov` ندارد و نمایشگر فقط برچسب نشان می‌دهد.
- فرم رزرو قدیمی: ظرفیت از `mlen`، شمارش اولیه از `registered_count`، تاریخ از `dateExp`. پس از ارتقا، اولین ارسال عدد را به جدول می‌برد. اگر جدول ساخته نشده باشد (ارتقای ناقص)، `Stock::reserve` به‌جای افتادن به مسیر غیرامن قدیمی، پاسخ `efb_stock_unavailable` (503) برمی‌گرداند و به ادمین هشدار می‌دهد (پرسش باز ۳).
- multiselectهایی که امروز با حداکثر ۲ ذخیره شده‌اند و کاربر بیشتر انتخاب می‌کرده: اجرای سرور ممکن است ارسال‌هایی را رد کند که امروز پذیرفته می‌شوند. کلاینت امروز حداکثر را با `data-no` اجرا می‌کند، پس ارسال عادی تحت تأثیر نیست. این را در یادداشت انتشار بنویس.
- `ranking` نوع تازه است و فرم قدیمی آن را ندارد.

---

## ۱۴. سطح نسخهٔ پیشنهادی

| بخش | سطح |
|---|---|
| افزودن گروهی، فهرست‌های آماده، جدایی مقدار از برچسب، ترتیب تصادفی، «سایر»، «انتخاب همه»، حداقل و حداکثر checkbox | رایگان |
| رتبه‌بندی | Free Plus |
| موجودی هر گزینه (به‌جز رزرو قدیمی، که همان سطح امروز را دارد) | Pro |
| گزینهٔ پویا (نوشته، دسته، CSV) | Pro؛ کاربران هم Pro |
| فاز ۲: optgroup رایگان؛ آیکون Free Plus؛ زنجیره‌ای و Lookup Pro | |

**تصمیم اجرا (۲۰۲۶-۱۱-۱۴، برای تأیید مالک):** همین جدول اعمال شد، در `Choices::PLAN` و قابل تغییر با فیلتر `efb_choices_plan($need, $part)`، با `efb_plan_at_least_efb()` (نه `is_efb_pro(1)`، تعارض C3). زیر سطح لازم، کلیدها ذخیره می‌مانند ولی اعمال نمی‌شوند: موجودی شمرده نمی‌شود، گزینهٔ پویا به گزینه‌های ثابت فیلد برمی‌گردد، فیلد ranking مثل دیگر فیلدهای قفل (`plan_locked_field_types_efb`) رندر و پذیرفته نمی‌شود. رزرو قدیمی (`booking` با `mlen`) در همهٔ سطح‌ها مثل امروز شمرده می‌شود، ولی حالا اتمیک. سازنده الماس طرح را کنار کنترل‌ها نشان می‌دهد و `capabilities.features['setting:choice_*']` و `field:ranking` سطح را گزارش می‌کنند.

---

## ۱۵. رشته‌های ترجمه

| کلید | English |
|---|---|
| `bulkAdd` | Add in bulk |
| `bulkHelp` | One choice per line. Use “Label\|value” to store a different value. |
| `bulkReplace` / `bulkAppend` | Replace current choices / Add to the end |
| `presetLists` | Ready-made lists |
| `optValue` | Stored value |
| `optValDup` | Two choices cannot have the same stored value. |
| `optValPublic` | Visitors can see this value in the page source. |
| `opRandom` | Shuffle choices |
| `opLock` | Keep in place |
| `otherOpt` | Other |
| `otherAllow` | Add an “Other” choice |
| `otherReq` | Please describe your “Other” answer for %s. |
| `selectAll` | Select all |
| `selAllMax` | “Select all” is hidden because the maximum is lower than the number of choices. |
| `minSelM_` | Choose at least %2$s options in %1$s. |
| `maxSelM_` | Choose at most %2$s options in %1$s. |
| `invTrack` | Limit how many times each choice can be picked |
| `invCap` | Available |
| `invShowMode` | When a choice is used up |
| `invShowLeft` | Show how many are left |
| `invLeftN` | %s left |
| `soldOut` | Fully booked |
| `invRelease` | Free the place when an entry is deleted |
| `dynSource` | Choices come from |
| `dynManual` / `dynPosts` / `dynTerms` / `dynUsers` / `dynCsv` | Typed here / Posts or pages / Categories or tags / Users / CSV file |
| `dynUsersPublic` | User display names will be visible to everyone who opens the form. |
| `ranking` | Ranking |
| `rnkUp` / `rnkDown` | Move %s up / Move %s down |
| `rnkMoved` | %1$s, position %2$s of %3$s |
| `rnkConfirm` | Keep this order |
| `rnkReq` | Please put the items in %s in order. |
| `csvOptVal` | Export choices as |

نام‌های فهرست‌های آماده (`plIrProv` «Provinces of Iran»، `plArabStates` «Arab League member states»، `plSaRegions` «Regions of Saudi Arabia»، `plAeEmirates` «Emirates of the UAE»، `plEgGov` «Governorates of Egypt»، `plGcc` «GCC countries»، `plHijriMonths` «Hijri months»، `plJalaliMonths` «Solar Hijri months»، `plUsStates` «U.S. states»، `plCaProv` «Canadian provinces and territories»، `plLikert` «Agreement scale»، `plSatisf` «Satisfaction scale» و …) هم کلید ترجمه می‌گیرند. قالب کلیدها، زیرمجموعه‌ها و مسیر ترجمهٔ همهٔ زبان‌ها طبق playbook §۸ و `docs/tasks/CLAUDE-HANDOFF.fa.md` است.

---

## ۱۶. زیرتسک‌ها

### A. افزودن گروهی و فهرست‌های آماده
- فایل‌ها: `val-efb.js` (دکمه و modal)، `admin-efb.js` (`efb_bulk_options_modal`، تجزیهٔ خط)، `includes/data/choice-presets.php`، `class-Emsfb-admin.php` (AJAX `efb_choice_presets_Emsfb`)، `functions.php` (عبارت‌ها).
- پذیرش: ۳۱ استان با کد ISO در یک کلیک ساخته شوند. `\|` درست تجزیه شود. ۵۰۰ خط در کمتر از ۲ ثانیه بدون قفل شدن سازنده افزوده شود. نویسه‌های `"<>` حذف و گزارش شوند. ذخیره و بازخوانی همه را حفظ کند. AJAX بدون nonce یا مجوز 403 بدهد.
- آزمون: `node tests/test-bulk-options-parse.js` (تابع تجزیه با regex بیرون کشیده شود)، `php tests/test-choice-presets.php` (هر فهرست: تعداد، یکتایی `opt_value`، نبود `"<>`)، `php tests/test-choices-save-roundtrip.php` (stub آرایه‌وفادار، الگوی `tests/test-conditional-logic-save-roundtrip.php`).

**Checkpoint** (۲۰۲۶-۱۱-۱۴، انجام شد)
- فایل‌های تغییرکرده: `includes/class-Emsfb-choices.php` (تازه، `Emsfb\Choices`: `presets`، `preset_lines`، AJAX `efb_choice_presets_Emsfb` با nonce و مجوز، `sanitize_key`، `normalize_rows`)، `includes/data/choice-presets.php` (تازه، ۳۳ فهرست: ۳۱ استان ایران با ISO، ۳۴ ولایت افغانستان، ماه‌ها و روزها، تحصیلات، تأهل، نظام وظیفه، طیف‌ها؛ عربی: ۲۲ کشور اتحادیهٔ عرب، مناطق عربستان، امارات، مصر، GCC، ماه‌های هجری؛ انگلیسی: ایالت‌های آمریکا، کانادا، بریتانیا، استرالیا و طیف‌ها)، `includes/admin/assets/js/choices-builder-efb.js` (تازه: دکمهٔ «Add in bulk»، modal با فهرست آماده، textarea با `unicode-bidi: plaintext`، پیش‌نمایش، append/replace، افزودن در دسته‌های ۱۰۰تایی با `requestAnimationFrame`)، `public/assets/js/choices-efb.js` (`parseBulk` و قواعد همزاد)، `val-efb.js`، `class-Emsfb-create.php`، `class-Emsfb-panel.php`، `functions.php` (عبارت‌ها).
- تست‌ها: `node tests/test-bulk-options-parse.js` (۱۶)، `php tests/test-choice-presets.php` (۲۵۱)، `php tests/test-choices-save-roundtrip.php` (۵۴)، e2e `f05a` (۱۱: ۳۱ استان در یک کلیک زیر ۲ ثانیه، `\|`، گزارش `" < >`، 403 بدون nonce).
- وضعیت ترجمه: عبارت‌ها فقط انگلیسی (دستور مالک)؛ فهرست با `extract.php` تازه شد.
- مورد باز: خط `## گروه` (فاز ۲، §۱۷.۱) فعلاً نادیده گرفته می‌شود و در پیش‌نمایش گزارش می‌شود. محتوای فهرست‌ها (به‌ویژه نام‌گذاری الدول العربیة، پرسش باز ۶) را مالک تأیید کند.
- اقدام بعدی: B.

### B. جدایی مقدار از برچسب
- فایل‌ها: `val-efb.js` (2608)، `admin-efb.js` (handler)، `functions.php` (case `opt_value`)، `class-Emsfb-public.php` (شاخه‌ها و allow-list)، نمایشگر، ایمیل، CSV، و CF7 mapper (pipes).
- پذیرش: ردیف ذخیره‌شده `value` برابر برچسب و `ov` برابر مقدار داشته باشد. `ov` جعلی مرورگر دور ریخته شود. CSV با `csvOptVal=value` مقدار را بدهد. CF7 `[select s "Tehran|THR"]` به `opt_value:"THR"` تبدیل شود. پاسخ‌های قدیمی بدون تغییر نمایش داده شوند.
- آزمون: `php tests/test-option-value-submit.php` (بلوک استخراج‌شده از سورس)، `php tests/test-cf7-importer.php` (تمدید)، `node tests/test-response-viewer-escaping.js` (تمدید با `ov` خصمانه).

**Checkpoint** (۲۰۲۶-۱۱-۱۴، انجام شد)
- فایل‌های تغییرکرده: `choices-builder-efb.js` (کنترل «Stored value» هر گزینه با رد مقدار تکراری)، `functions.php` (case صریح `opt_value`/`op_lock`/`inv_cap` → `Choices::sanitize_key`، `normalize_rows` پس از `Smart_Tags`، رفع پیش‌فرض والد پس از تغییر شناسهٔ گزینه)، `class-Emsfb-public.php` (`Choices::add_ov` پس از حلقه: `ov` را سرور می‌نویسد و `ov`/`other` مرورگر دور ریخته می‌شود؛ allow-list؛ گزینهٔ فیلد دیگر رد می‌شود؛ ایمیل با مقدار کنار برچسب)، `class-Emsfb-formbuilder.php` (escape برچسب و مقدار)، `response-viewer-efb.js` (`efbChoiceTextEfb`: مقدار کوچک کنار برچسب، متن ساده)، `list_form-efb.js` (CSV با انتخاب «Labels / Stored values»، `efbCsvOptVal` در `localStorage`)، `smart-tags-efb.js` و `class-Emsfb-smart-tags.php` (`{field:id.value}` از `ovals`)، `payments/class-Emsfb-payment-pricing.php` (ردیف `_oth` هرگز قیمت ندارد)، CF7 mapper (`"Label|value"` → `opt_value`، `free_text` → `op_other`)، افزونهٔ Google Sheets (ستون «(value)»).
- تست‌ها: `php tests/test-option-value-submit.php` (۲۱)، `php tests/test-cf7-importer.php` روی وردپرس e2e (۱۸۲)، `node tests/test-response-viewer-escaping.js` (۵۹، `ov` خصمانه)، `php tests/test-addon-googlesheet-choices.php` (۶)، بردارهای مشترک `smart-tag-vectors.json` (۴ بردار تازه)، `php tests/test-choices-submit-http.php` (۱۵، روی وردپرس واقعی)، e2e `f05b` (۸).
- وضعیت ترجمه: انگلیسی (دستور مالک).
- مورد باز: پاسخ‌های قدیمی `ov` ندارند و مثل قبل نمایش داده می‌شوند؛ CSV در حالت «Stored values» برای آن‌ها برچسب را می‌دهد. پیامک و تلگرام فقط قالب ثابت می‌فرستند، پس تغییری نگرفتند.
- اقدام بعدی: C.

### C. ترتیب تصادفی، «سایر»، «انتخاب همه»، حداقل و حداکثر
- فایل‌ها: `val-efb.js`، `admin-efb.js` (کنترل‌ها و `addNewElement`)، `class-Emsfb-formbuilder.php` (2717-2800، 2068)، `core-efb.js` (`efb_choices_init_efb`، شاخهٔ 4116، `fun_validation_efb_v4` 4343)، `class-Emsfb-public.php` (2888، 2958، 3081، بررسی پس از حلقه)، و CF7 (`free_text` به `op_other`).
- پذیرش: ترتیب در هر بارگذاری عوض شود ولی در همان نشست ثابت بماند، و گزینهٔ قفل جای خود را نگه دارد. «سایر» با متن ذخیره شود و بدون `op_other` رد شود. حداکثر ۳ در چک‌باکس جلوی چهارمی را بگیرد و سرور ۴ ردیف جعلی را رد کند. multiselect با حداقل ۲ و یک انتخاب در سرور رد شود. «انتخاب همه» ارسال نشود و `indeterminate` درست باشد. RTL و صفحه‌خوان بررسی شوند.
- آزمون: `node tests/test-choices-runtime.js` (vm و DOM ساختگی، الگوی `tests/test-core-multiform-validation-scope.js`)، `php tests/test-choices-limits-submit.php`، Playwright `tests/test-choices-browser.js` (fa و en، 375px)، و رگرسیون `php tests/test-submission-row-hardening-e2e.php`.

**Checkpoint** (۲۰۲۶-۱۱-۱۴، انجام شد)
- فایل‌های تغییرکرده: `Choices` (`render_parts`: wrapper با `role=radiogroup|group` و `aria-labelledby`، «Other» با برچسب و جعبهٔ ۴۴px، «Select all»؛ `other_row`، `count_check`، `limit_check`)، `class-Emsfb-formbuilder.php` (radio و checkbox از `render_parts`، select/multiselect با `data-random` و `data-lock`)، `choices-efb.js` (ترتیب تصادفی Fisher–Yates با ترتیب ذخیره‌شده در `sessionStorage` برای هر فیلد، قفل جای گزینه، «Other» با متن لازم، «Select all» با `indeterminate` و ارسال‌نشدن، خاموش کردن گزینهٔ بیش از حداکثر، پیام کنار فیلد با `unicode-bidi: plaintext` و نام در `<bdi>`، `serverError` که پاسخ سرور را کنار فیلد می‌گذارد)، `public/assets/css/choices-efb.css` (تازه)، `core-efb.js` (هوک اعتبارسنجی و بازیابی پیش‌نویس)، `class-Emsfb-public.php` (شاخهٔ «Other» در radio و checkbox، حد multiselect و checkbox پس از حلقه، کدهای `efb_choice_*` در پاسخ)، `choices-builder-efb.js` و `admin-efb.js` (کنترل‌ها و پیش‌نمایش روی بوم)، `bootstrap-select.min-efb.js`.
- تست‌ها: `node tests/test-choices-runtime.js` (۲۵، Chromium: ثبات ترتیب در نشست، قفل، Select all، حداکثر، Other)، `php tests/test-choices-limits-submit.php` (۲۲)، `node tests/test-choices-parity.js` (۶)، `test-choices-submit-http.php` (بخش‌های ۳ و ۴)، e2e `f05c` (۲۱، شامل fa_IR و ar در ۳۷۵px). سناریوی Playwright جداگانهٔ `test-choices-browser.js` ساخته نشد؛ همان رفتارها در `test-choices-runtime.js` و e2e روی وردپرس واقعی پوشش داده شده‌اند.
- وضعیت ترجمه: انگلیسی (دستور مالک).
- مورد باز: متن «Other» در مرورگر هم `" < >` را به نویسهٔ تمام‌عرض تبدیل می‌کند (انتقال سازنده و ذخیره)؛ سرور متن ساده را با `op_other_max` (پیش‌فرض ۲۰۰) کوتاه می‌کند.
- اقدام بعدی: D.

### D. جدول موجودی و رزرو اتمیک (شامل مهاجرت رزرو قدیمی)
- فایل‌ها: `class-Emsfb-install.php`، `emsfb.php` (`EMSFB_DB_VERSION`)، `includes/class-Emsfb-stock.php`، `class-Emsfb-public.php` (حذف 3472-3477 و افزایش‌ها؛ جمع ادعا؛ reserve و release در 4667؛ prepare 220-248)، `class-Emsfb-admin.php` (release در حذف)، `core-efb.js` (`fun_booking_avilable` 2179)، و `docs/migrations/<date>-stock-table.md`.
- پذیرش: ۲۰ درخواست هم‌زمان روی ظرفیت ۵ دقیقاً ۵ پاسخ ثبت‌شده بدهد. ارسالی که در کپچا رد شود ظرفیت مصرف نکند. `form_structer` پس از ارسال بایت‌به‌بایت تغییر نکند، یعنی `required` تغییریافته توسط منطق شرطی دیگر ذخیره نمی‌شود. فرم رزرو قدیمی با `registered_count=3` و `mlen=4` فقط یک ارسال دیگر بپذیرد. replay دوباره رزرو نکند. اجرای دوبارهٔ ارتقا بی‌اثر باشد و جدول پیش از `return` زودهنگام ساخته شود.
- آزمون: `php tests/test-stock-schema.php` (stub `$wpdb` که SQL را ضبط می‌کند، الگوی F02 زیرتسک B)، `php tests/test-stock-reserve.php` (stub با شبیه‌سازی `affected_rows`)، `php tests/test-stock-concurrency-wp.php` (WP، `curl_multi` با ۲۰ درخواست، `[SKIP]` بدون وردپرس)، و `node tests/test-booking-client-date.js`.

**Checkpoint** (۲۰۲۶-۱۱-۱۴، انجام شد)
- فایل‌های تغییرکرده: `includes/class-Emsfb-stock.php` (تازه، `Emsfb\Stock`: `ddl`، `claims` مرتب، `reserve` همه‌یا‌هیچ با `INSERT IGNORE` + `UPDATE … SET used = used + 1 WHERE … AND used < cap`، `release`، `force` برای پرداخت دیرهنگام، نگه‌داشت پرداخت `efb_stkh_<msg>`، `on_payment_status` روی `efb_payment_status_changed`، `retry_gate` با اولویت ۹، `on_message_deleted`، `forget_form`، `migrate_booking_counts`)، `class-Emsfb-install.php` (`f05_ddl`، `upgrade_f05_schema` پس از F02 و پیش از `return` زودهنگام)، `emsfb.php` (`EMSFB_DB_VERSION = 1.9`)، `class-Emsfb-public.php` (حذف نوشتن `form_structer` و افزایش `registered_count`؛ `stock_reserve_efb` در `insert_message_db` به ترتیب F11 → F03 → F05 → F06 → F02 و آزادسازی در هر شکست بعدی، در مسیر «ذخیره نکن» F13 و در مسیرهای پرداخت؛ `prepare` عدد باقی‌مانده را می‌دهد)، `core-efb.js` (`fun_booking_avilable` بازنویسی: فقط ردیف گزینه، تاریخ ISO، `bkXpM_`/`bkFlM_` با FSI/PDI)، `docs/migrations/f05-stock-table-2026-11-14.md`.
- تست‌ها: `php tests/test-stock-schema.php` (۹)، `php tests/test-stock-reserve.php` (۲۷، شامل دورهای oversell با `pcntl_fork`)، `php tests/test-stock-concurrency-wp.php` (۱۰، روی وردپرس واقعی: ۲۰ درخواست هم‌زمان روی ظرفیت ۵ = دقیقاً ۵ پاسخ)، `test-privacy-schema.php` و `test-privacy-nostore-submit.php` (متدهای تازه به فهرست استخراج اضافه شدند)، e2e `f05d` (۹: رزرو قدیمی ۳ از ۴، md5 فرم پیش و پس از ارسال، ارسال موازی، کپچای ردشده) و `f05pay` (۷: پرداخت ناموفق جا را پس می‌دهد، بازدیدکنندهٔ بعدی آن را می‌گیرد). `test-booking-client-date.js` جداگانه ساخته نشد؛ پیام‌ها و تاریخ در `f05d` دیده می‌شوند.
- وضعیت ترجمه: انگلیسی (دستور مالک).
- مورد باز: پرسش‌های باز ۱ و ۳ (پاسخ‌ها در §۱۸).
- اقدام بعدی: E.

### E. موجودی عمومی برای غیررزرو (UI و نمایش)
- فایل‌ها: `val-efb.js` (`invOnEl` …)، `admin-efb.js`، `class-Emsfb-formbuilder.php` (`efb-soldout`، `data-cap-left`)، و `core-efb.js` (اعمال `stock` از prepare).
- پذیرش: گزینهٔ پر طبق `inv_show` غیرفعال، پنهان یا برچسب‌دار شود. «۳ باقی‌مانده» با ارقام زبان نمایش داده شود. صفحهٔ کش‌شده پس از prepare عدد تازه نشان دهد. گیت Pro در سازنده و در سرور (`is_efb_pro(1)`) اعمال شود.
- آزمون: Playwright `tests/test-stock-browser.js` (صفحه با کش، از الگوی `tests/test-cache-guest-browser.js`)، و `node tests/test-stock-plan-gating.js`.

**Checkpoint** (۲۰۲۶-۱۱-۱۴، انجام شد)
- فایل‌های تغییرکرده: `choices-builder-efb.js` (کلیدهای `inv_on`، `inv_show`، `inv_left`، `inv_release` و ظرفیت هر گزینه `inv_cap` با راهنمای «خالی = بدون حد»، الماس Pro)، `class-Emsfb-formbuilder.php` و `Choices::render_parts` (`efb-soldout`، غیرفعال، پنهان یا برچسب «Fully booked»، «N left» با ارقام زبان صفحه از `Form_Gate::locale_digits`)، `choices-efb.js` (`applyStock` از پاسخ `forms/session/prepare`، پس صفحهٔ کش‌شده عدد تازه دارد)، `class-Emsfb-public.php` (`stock` در prepare، گیت سطح با `Choices::plan_ok`)، `Choices::schema_field` (`left` فقط با `inv_left`).
- تست‌ها: e2e `f05e` (ارقام فارسی، گزینهٔ پر خاموش و پنهان، صفحهٔ کش‌شده، گیت Pro؛ تصویر `f05e-fa_IR-375.png`)، `test-stock-reserve.php`. `test-stock-browser.js` و `test-stock-plan-gating.js` جداگانه ساخته نشدند؛ همین موارد در `f05e` روی وردپرس واقعی بررسی می‌شوند.
- وضعیت ترجمه: انگلیسی (دستور مالک).
- مورد باز: موجودی سراسری بین فرم‌ها ساخته نشد (پرسش باز ۲).
- اقدام بعدی: F.

### F. گزینهٔ پویا
- فایل‌ها: `includes/class-Emsfb-choices.php`، `class-Emsfb-public.php` (1393، 2600)، `class-Emsfb-admin.php` (AJAX پیش‌نمایش، پاک کردن transient در 299)، `val-efb.js` و `admin-efb.js` (کنترل‌ها، `wp.media`).
- پذیرش: نوشتهٔ پیش‌نویس، خصوصی یا رمزدار هرگز نمایش داده نشود. نوع نوشتهٔ غیرعمومی پذیرفته نشود. کاربران فقط با `display_name` نمایش داده شوند. CSV با BOM و ارقام فارسی درست خوانده شود. شناسه‌ها در دو رندر یکسان باشند. انتخاب نوشته‌ای که پس از بارگذاری صفحه حذف شده رد شود. ۵۰۰ مورد در کمتر از ۲۰۰ میلی‌ثانیه از cache داده شوند.
- آزمون: `php tests/test-dynamic-choices.php` (stub `get_posts`/`get_terms`/`get_users`/`get_attached_file`)، `php tests/test-dynamic-choices-wp.php` (WP)، و `php tests/test-dynamic-choices-submit.php`.

**Checkpoint** (۲۰۲۶-۱۱-۱۴، انجام شد)
- فایل‌های تغییرکرده: `Choices` (`expand_dynamic` در رندر و دوباره با `fresh` در ارسال، `dynamic_build`: نوشته‌های منتشرشده بدون رمز از نوع عمومی، دسته‌های taxonomy عمومی، کاربران فقط `display_name`، CSV از پیوست رسانه با BOM و ارقام فارسی؛ شناسهٔ قطعی هر گزینه؛ کش transient `efb_dyn_*` با پاک‌سازی روی `efb_form_saved`/`efb_form_created`/`efb_form_deleted` و تغییر نوشته، دسته، کاربر و پیوست؛ AJAX پیش‌نمایش `efb_dyn_preview_Emsfb`)، `class-Emsfb-public.php` (گسترش پس از decode در رندر و ارسال، `$fs` و `$valj_efb` همان فهرست)، `choices-builder-efb.js` (کنترل‌ها، `wp.media` برای CSV، پیش‌نمایش)، `builder-api-efb.js` (`choice_dyn_users` بدون `allow.dyn_users`).
- تست‌ها: `php tests/test-dynamic-choices.php` (۲۴)، `test-choices-submit-http.php` (بخش ۶: پیش‌نویس رد، منتشرشده با شناسه به‌عنوان مقدار ذخیره)، e2e `f05f` (پیش‌نویس، خصوصی و رمزدار دیده نمی‌شوند؛ شناسه‌ها یکسان؛ نوشتهٔ حذف‌شده پس از بارگذاری رد؛ شناسهٔ جعلی رد؛ CSV با BOM). `test-dynamic-choices-wp.php` و `test-dynamic-choices-submit.php` در همان دو آزمون HTTP و e2e ادغام شدند.
- وضعیت ترجمه: انگلیسی (دستور مالک).
- مورد باز: ترتیب «تصادفی» روی فهرست پویا هم اعمال می‌شود؛ `dyn_limit` حداکثر ۵۰۰.
- اقدام بعدی: G.

### G. نوع `ranking`
- فایل‌ها: Recipe B کامل (playbook §۳، ۲۱ ردیف): `val-efb.js`، `admin-efb.js`، `class-Emsfb-formbuilder.php` (case و `$single_close_efb` در صورت نیاز، 3179)، `core-efb.js`، `class-Emsfb-public.php` (case، allow-list، `$list_pro_elements` 1494، `plan_locked_field_types_efb` 8735)، نمایشگر، ایمیل، CSV، و نتایج نظرسنجی (اختیاری).
- پذیرش: کشیدن، دکمه‌ها و صفحه‌کلید کار کنند و `aria-live` اعلام کند. ترتیب جعلی، تکراری یا شناسهٔ ناموجود در سرور رد شود. `rank_top=3` فقط سه مورد ذخیره کند. RTL و موبایل بررسی شوند. ردیف واقعاً در `emsfb_msg_.content` ذخیره شود. فیلد بعدی داخل فرم بماند (شمارش تگ‌ها).
- آزمون: `node tests/test-ranking-widget.js`، `php tests/test-ranking-submit.php`، `php tests/test-ranking-render.php`، و Playwright `tests/test-ranking-browser.js` (لمس شبیه‌سازی‌شده، صفحه‌کلید، fa و en).

**Checkpoint** (۲۰۲۶-۱۱-۱۴، انجام شد)
- فایل‌های تغییرکرده: `val-efb.js` (کاشی «Ranking» با الماس Free Plus، پنل گزینه‌ها)، `admin-efb.js` (`addNewElement` با سه گزینهٔ پیش‌فرض، پیش‌نمایش)، `class-Emsfb-formbuilder.php` (case `ranking`: `<ol>` با دکمه‌های بالا و پایین ۴۴px، دستگیره، `aria-live`)، `choices-efb.js` (صفحه‌کلید Alt+↑/↓، Home، End؛ دکمه‌ها؛ کشیدن با pointer پس از ۸px؛ اعلام «%1$s, position %2$s of %3$s»؛ بازیابی)، `class-Emsfb-public.php` (case `ranking`: جایگشت معتبر یا `rank_top` اول، `value`/`ov`/`ids` از نو ساخته می‌شوند؛ allow-list `ids`؛ `plan_locked_field_types_efb`؛ ایمیل و نقشهٔ منطق شرطی)، `response-viewer-efb.js` (`<ol class="efb-msg-ranking">`)، `list_form-efb.js` (CSV با ` > `)، افزونهٔ Conditional Logic (`ids` در `build_values_map` و JS).
- تست‌ها: `test-choices-submit-http.php` (بخش ۵: تکرار، شناسهٔ ناموجود، مورد جاافتاده رد؛ ترتیب درست با `ids` ذخیره)، `node tests/test-choices-runtime.js` (صفحه‌کلید)، e2e `f05g` (صفحه‌کلید با aria-live، دکمه‌ها، کشیدن، `rank_top` 2، ترتیب جعلی رد، ذخیره در `emsfb_msg_`، فیلد بعدی داخل فرم، fa_IR در ۳۷۵px؛ تصویر `f05g-fa_IR-375.png`). آزمون‌های جداگانهٔ `test-ranking-*` در همین‌ها ادغام شدند.
- وضعیت ترجمه: انگلیسی (دستور مالک).
- مورد باز: نتایج نظرسنجی (اختیاری) برای ranking ساخته نشد.
- اقدام بعدی: H (فقط فهرست عبارت‌ها).

### H. ترجمه و انتشار
- همهٔ کلیدهای §۱۵ در همهٔ زبان‌ها، یادداشت migration، و یادداشت انتشار (اجرای حد multiselect در سرور، تغییر CF7 `free_text`).

**Checkpoint** (۲۰۲۶-۱۱-۱۴، بخشی)
- فایل‌های تغییرکرده: `docs/core-i18n/catalog.json` و `docs/core-i18n/easy-form-builder.pot` با `php tests/core-i18n/extract.php` (۱۰۱ عبارت تازه، ۲ عبارت قدیمی CF7 کنار رفته)، `readme.txt` (Unreleased: حد multiselect در سرور، تغییر CF7 `free_text` و pipes، DB 1.9)، `docs/migrations/f05-stock-table-2026-11-14.md`، `docs/autopilot-integration.md` (F05)، `reference/sitepilot-compatibility.en.md`، `BUGS-FOUND.fa.md`، `tests/e2e-wp/README.md`.
- تست‌ها: —
- وضعیت ترجمه: **انجام نشد** (دستور مالک: هیچ ترجمه‌ای انجام نشود). اقدام بعدی برای مالک: مهارت `efb-core-i18n-translate` (فقط delta) و `build.php`.
- مورد باز: —
- اقدام بعدی: —

---

## ۱۷. گسترش‌های فاز ۲ مرتبط

پیش از اجرای هر مورد، وجودش نزد رقیب دوباره بررسی شود (README، فاز ۲).

### ۱۷.۱ گروه‌بندی گزینه‌ها (optgroup، منبع: Fluent Forms)
کلید `group` روی گزینه. در select و multiselect، گزینه‌های پشت‌سرهم با یک `group` داخل `<optgroup label>` (با `esc_attr`) قرار می‌گیرند. در radio و checkbox، یک عنوان `<div role="presentation" class="efb efb-opt-group">` می‌آید. ترتیب تصادفی فقط داخل هر گروه انجام می‌شود. نحو افزودن گروهی `## نام گروه` است (§۴.۱). هزینه کم است و می‌تواند به زیرتسک A اضافه شود.

**Checkpoint (فاز ۲، ۲۰۲۶-۱۲-۰۳؛ رایگان)**
- کلید به `optgroup` تغییر نام داد (تعارض C2 با `group` در F09). متن ساده، حداکثر ۸۰ نویسه (`Choices::sanitize_key` = `EfbChoices.rules.sanitizeKey`). انواع: radio، checkbox، select، multiselect، payRadio، payCheckbox، paySelect، payMultiselect، chlRadio، chlCheckBox (`TYPES['group']`). imgRadio و ranking کلید را نادیده می‌گیرند.
- رایگان: فقط نمایش است و دادهٔ تازه‌ای نمی‌سازد؛ مقدارها (`opt_value`) در کل فیلد یکتا می‌مانند، نه در هر گروه.
- رندر: select و paySelect با `<optgroup label>`؛ multiselect یک ردیف عنوان `aria-hidden` پیش از هر گروه، و گزینه‌های گروه با `aria-describedby` به آن عنوان؛ radio و checkbox یک `<div role="group" aria-labelledby>` با عنوان دیداری. به‌جای `role="presentation"` پیشنهادی سند، `role="group"` گذاشته شد تا صفحه‌خوان نام گروه را هنگام ورود اعلام کند. نام گروه داخل `<bdi>` است تا عنوان هم‌جهت فیلد بماند (عنوان انگلیسی در صفحهٔ راست‌به‌چپ راست‌چین است).
- فرم قدیمی (بدون کلید) دقیقاً همان HTML قبلی را می‌گیرد (تست).
- ترتیب تصادفی فقط داخل هر گروه و بین گروه‌ها ثابت (`runsOf` و `shuffleRuns` در `choices-efb.js`، کلید `sessionStorage` هر گروه `{field}_g{n}`).
- افزودن گروهی: خط `## نام` گروه را شروع می‌کند و `##` تنها آن را می‌بندد؛ پیش‌نمایش شمار گروه‌ها را نشان می‌دهد. سازنده: کادر «Group» در «Show attributes» هر گزینه.
- محدودیت ثبت‌شده: بوم سازنده گروه‌ها را نشان نمی‌دهد (فقط صفحهٔ عمومی)؛ جست‌وجوی multiselect عنوان گروهی را که متنش با عبارت جست‌وجو نمی‌خواند پنهان می‌کند.
- تست‌ها: `tests/test-choice-groups.php`، `tests/test-bulk-options-parse.js`، `tests/test-choices-runtime.js`، e2e `p2f-f05`.

### ۱۷.۲ آیکون برای گزینه‌ها (منبع: WPForms)
کلید `icon` (`bi-*`) روی گزینه. Bootstrap Icons از قبل در صفحهٔ عمومی بارگذاری می‌شود (`class-Emsfb-public.php:2219-2220`). یک انتخابگر آیکون با جست‌وجو در سازنده لازم است. رندر `<i class="efb bi {icon}" aria-hidden="true">` پیش از برچسب، و حالت «کارت آیکون» با `op_style` تازهٔ `icons`.

### ۱۷.۳ ساخت گزینه با هوش مصنوعی (منبع: WPForms، مشترک با F04)
مانند F04 §۱۸.۲، فقط فیلتر `efb_choices_suggest` (ورودی: برچسب فیلد و زبان؛ خروجی: فهرست خط‌ها با نحو §۴.۱) و دکمه‌ای در modal افزودن گروهی که فقط با وجود handler دیده می‌شود. خروجی همیشه پیش از اعمال در پیش‌نمایش modal نشان داده می‌شود.

### ۱۷.۴ لیست‌های وابستهٔ زنجیره‌ای از CSV (منبع: Fluent، Formidable)
والد دوم `chain_parent` (شناسهٔ select قبلی) و `dyn_src:"csv"` با ستون‌های سطح (`level1,level2,level3,value`). گزینه‌های فرزند در مرورگر بر اساس انتخاب والد فیلتر می‌شوند. داده با همان `expand_dynamic` ساخته می‌شود، ولی ردیف‌ها کلید `chain_key` (مقدار والد) دارند. سرور بررسی می‌کند که جفت (والد و فرزند) در CSV وجود داشته باشد. الگوی فعلی کشور، استان و شهر (`stateProvince` با `country`، `cityList` با `statePov`، `admin-efb.js:3605-3656`) نمونهٔ UX آن است.

### ۱۷.۵ گزینهٔ پویا از پاسخ‌های فرم دیگر (Lookup، منبع: Formidable، Fillout)
`dyn_src:"entries"` با `dyn_form` و `dyn_field`. مقدارهای یکتای آن فیلد از `emsfb_msg_.content` خوانده می‌شوند. این ستون JSON escape-شده است (`efb_encode_rows_for_storage_efb`، 8548)، پس خواندن کامل و decode لازم است. نتیجه با transient کش می‌شود و حداکثر ۵۰۰ مقدار دارد. **خطر حریم خصوصی:** پاسخ‌های دیگران در HTML عمومی قرار می‌گیرند. فقط با تأیید صریح ادمین و فقط برای فیلدهای غیرشخصی (نه email، tel، mobile، password، file) مجاز است. Pro. به F13 هم وابسته است.

### ۱۷.۶ قفل ترتیب سؤال‌ها هنگام ترتیب تصادفی (منبع: Microsoft Forms)
روی ردیف مرحله `fld_random:"1"` و روی فیلد `fld_lock:"1"`. جابه‌جایی wrapperهای فیلد (`#{id}` با `data-amount`) داخل همان مرحله در مرورگر، با همان Fisher–Yates و `sessionStorage` §۴.۳. فیلدهای `heading`، `html` و `link` به‌طور پیش‌فرض قفل‌اند. منطق شرطی به شناسه وابسته است نه به جایگاه، پس اثری نمی‌گیرد.

### ۱۷.۷ فیلد پسندیدن و نپسندیدن (منبع: MetForm)
نوع تازه لازم نیست. `yesNo` (`current-capabilities` §۲) سبک `yn_style:"thumbs"` می‌گیرد که دو دکمه با `bi-hand-thumbs-up`/`bi-hand-thumbs-down` و `aria-pressed` رندر می‌کند. مقدار ذخیره و منطق شرطی (`yes`/`no` در 5996-5999) بدون تغییر می‌مانند.

### ۱۷.۸ نتیجهٔ سؤال رتبه‌بندی (فاز ۲)
**Checkpoint (فاز ۲، ۲۰۲۶-۱۲-۰۳؛ Free Plus، همان سطح فیلد `ranking`)**
- `Choices::ranking_stats()`: برای هر گزینه میانگین رتبه (جمع جایگاه‌ها تقسیم بر شمار پاسخ‌هایی که آن را رتبه داده‌اند)، امتیاز Borda (هر پاسخ به گزینه «شمار گزینه‌ها منهای جایگاه» می‌دهد؛ آخر = ۰) و «رتبه‌داده‌شده توسط». ترتیب: امتیاز نزولی، سپس میانگین صعودی، سپس ترتیب فرم. پاسخ با `ids` خوانده می‌شود؛ پاسخ قدیمی بدون `ids` با برچسب‌ها. تکرار و شناسهٔ ناشناخته نادیده گرفته می‌شود. در `rank_top` گزینهٔ رتبه‌نگرفته امتیاز و میانگین ندارد.
- صفحهٔ پاسخ‌ها: دکمهٔ «Ranking results» (فقط برای فرم دارای `ranking`، از `EfbEntries.headButtons` و فهرست قدیمی)، دیالوگ با جدول و نوار CSS (عدد در جدول برای صفحه‌خوان؛ نوار `aria-hidden`)، و «Download the results (CSV)» با BOM و محافظ فرمول. AJAX `efb_ranking_results_Emsfb` (nonce و دسترسی مدیر، سطح ranking). پاسخ‌های سطل زباله و اسپم شمرده نمی‌شوند (`Entries::active_sql`)؛ خواندن ۵۰۰تایی.
- نتیجهٔ عمومی: نظرسنجی با `survey_chart_type` غیر از `none` برای فیلد ranking دستهٔ `ranking` را برمی‌گرداند و `poll-chart-efb.js` جدول امتیاز، میانگین و شمار را نشان می‌دهد (همهٔ متن‌ها escape).
- دلیل سطح: نتیجه بخشی از همان فیلد است و سطح جدا لازم نیست.
- تست‌ها: `tests/test-choice-ranking-stats.php`، `tests/test-choice-ranking-results-http.php`، `tests/test-ranking-results-js.js`، e2e `p2f-f05`.

### ۱۷.۹ موجودی مشترک بین فرم‌ها (پاسخ پرسش باز ۲)
**Checkpoint (فاز ۲، ۲۰۲۶-۱۲-۰۳؛ Pro، همان سطح موجودی هر گزینه)**
- مخزن (pool): گزینهٔ وردپرس `emsfb_stock_pools` (شناسه ← نام و ظرفیت؛ داده است نه تنظیم، مثل نگه‌داشت‌های پرداخت). شمارش در همان جدول `emsfb_stock_` با `form_id = 0`، `field_id = '@pool'` و `option_id` = شناسهٔ مخزن.
- کلید گزینه `inv_pool` (`[a-z0-9]`، حداکثر ۲۰). فقط روی فیلدی که `inv_on` دارد و با سطح Pro اثر دارد. گزینه‌ای که هم `inv_cap` و هم مخزن دارد دو جا می‌گیرد (همه یا هیچ).
- گرفتن جا: همان `UPDATE … used = used + 1 WHERE used < cap` شرطی؛ آخرین جای مخزن فقط به یک ارسال از هر فرمی می‌رسد. ادعای مخزن `f` و `o` پاسخ را نگه می‌دارد (پیام و `field_id` و `option_id` همان قبلی) و ردیف خود را با `fid`، `tf` و `to` نام می‌برد (`Stock::row_of`، `row_key`).
- پس دادن: مثل جای خود گزینه و ادعاهای F11 (`5f676c01`): حذف دائمی با `inv_release` پس می‌دهد، سطل زباله نه؛ پرداخت ناموفق یک بار؛ ویرایش پاسخ ادعاها را به‌ازای ردیف شمرده‌شده مقایسه می‌کند. حذف فرم شمارش مخزن را پاک نمی‌کند؛ حذف مخزن شمارش آن را پاک می‌کند و گزینه‌های پیوندی دیگر شمرده نمی‌شوند.
- `left()`: کمینهٔ «باقی‌ماندهٔ خود گزینه» و «باقی‌ماندهٔ مخزن».
- سازنده: دکمهٔ «Shared stock pools» زیر تنظیمات ظرفیت (دیالوگ: افزودن، تغییر، حذف؛ گرفته و باقی‌مانده)، و فهرست «Shared stock» در ویژگی‌های هر گزینه. AJAX `efb_stock_pools_Emsfb` (`list`، `save`، `delete`؛ nonce و مدیر؛ تغییر فقط با Pro). `efb_var` فقط‌خواندنی است، پس فهرست تازه در خود ماژول نگه داشته می‌شود.
- دلیل سطح: ادامهٔ موجودی هر گزینه است که Pro است؛ مخزن بدون آن معنا ندارد.
- مسابقه: `tests/test-stock-pools.php` (۲۰ پردازه با pcntl_fork از دو فرم روی مخزن ۱ و ۵ جا: دقیقاً ۱ و ۵) و `tests/test-stock-pools-http.php` (۲۰ ارسال هم‌زمان curl_multi از دو فرم روی آخرین جا: دقیقاً ۱ پاسخ، ۱۹ `efb_choice_full`). سایت آزمایشی SQLite است؛ MySQL در این محیط نبود و همان الگوی شرطی F11 و F03 است.

---

## ۱۸. پرسش‌های باز

1. شمار باقی‌مانده با «حذف پاسخ» آزاد شود یا نه؟ پیشنهاد سند: اختیاری با پیش‌فرض خاموش.
2. موجودی سراسری بین چند فرم (FF Pro) در این تسک بیاید؟ جدول با کلید `form_id=0` آماده است، ولی UI آن پیشنهاد نشده.
3. اگر جدول موجودی وجود نداشته باشد، ارسال رد شود (پیشنهاد، امن) یا به مسیر قدیمی برگردد؟
4. نحو افزودن گروهی `|` (مثل FRM و CF7) یا `:` باشد؟ پیشنهاد `|`، چون CF7 همین را دارد و واردکننده یکسان می‌ماند.
5. ترتیب نمایش‌داده‌شدهٔ گزینه‌ها برای پژوهش ذخیره شود؟ این کار ویژگی ردیف تازه و حجم بیشتر می‌خواهد.
6. فهرست «الدول العربية» با ۲۲ عضو اتحادیهٔ عرب کافی است یا فلسطین و سوریه هم برچسب جدا بگیرند؟ منبع و نام‌گذاری رسمی با مالک تأیید شود.

**پاسخ‌های اجرا (۲۰۲۶-۱۱-۱۴؛ مالک می‌تواند تغییر دهد):**
1. اختیاری با پیش‌فرض خاموش: کلید `inv_release` روی فیلد؛ پاسخی که هنوز منتظر پرداخت است با حذف جا را پس نمی‌دهد (نگه‌داشت پرداخت خودش این کار را می‌کند).
2. فاز ۲ (۲۰۲۶-۱۲-۰۳): ساخته شد (§۱۷.۹)؛ Pro، ردیف‌های `form_id = 0`.
3. رد می‌شود: فرم دارای موجودی بدون جدول با `efb_stock_unavailable` (HTTP 503) پاسخی نمی‌پذیرد؛ فرم‌های بدون موجودی اثری نمی‌گیرند.
4. `|` (با `\|` برای خود نویسه) و مقدار سوم برای `calc` F04 وقتی فعال باشد.
5. ذخیره نمی‌شود (فقط در `sessionStorage` همان نشست برای ثبات ترتیب).
6. فهرست `arab_states` همان ۲۲ عضو است و فلسطین (`PS`) و سوریه (`SY`) هر کدام یک گزینه با نام کوتاه رایج عربی‌اند (`سوريا`، `فلسطين`)؛ نام‌گذاری را مالک تأیید کند. فاز ۲ (۲۰۲۶-۱۲-۰۳): برچسب فهرست خنثی شد: «Arab League member states» (`plArabStates`)؛ اعضا همان ۲۲ تا (تست `test-choice-presets.php`).

---

## ۱۹. باگ‌های دیده‌شده در مسیر

- `class-Emsfb-public.php:3472-3477` همراه با 2632-2645: نوشتن فرم در ارسال رزرو، مقدارهای `required`/`disabled` تغییریافته توسط منطق شرطی را دائمی می‌کند، و پیش از کپچا و درج اجرا می‌شود (§۲).
- `functions.php:4062`: `if($vll==$valp[$key]['id_'])$vll=$valp[$key][$k];` به متغیر محلی می‌نویسد. پیش‌فرض تک‌مقداری والد (radio یا select) پس از تغییر شناسهٔ گزینه به‌روز نمی‌شود و فقط `id_old` آن را نجات می‌دهد. با تغییر دوم شناسه، پیش‌فرض گم می‌شود.
- `core-efb.js:2199` و `2204`: پیام‌های رزرو انگلیسی hard-coded هستند، با اینکه `bkXpM_`/`bkFlM_` وجود دارند.
- `class-Emsfb-public.php:3081-3101`: حدهای `minSelect`/`maxSelect` multiselect در سرور اجرا نمی‌شوند.
- `class-Emsfb-formbuilder.php:2088-2094` و `2753`: برچسب و مقدار گزینه بدون `esc_attr`/`esc_html` چاپ می‌شوند. پاک‌سازی ذخیره آن را محدود می‌کند، ولی `&` و `'` می‌توانند HTML را بشکنند.

**وضعیت (۲۰۲۶-۱۱-۱۴):** هر پنج مورد بالا رفع شد (جزئیات در `BUGS-FOUND.fa.md`، بخش F05). یافته‌های تازهٔ اجرا: ردیف radio یا checkbox با شناسهٔ گزینهٔ فیلد دیگر پذیرفته می‌شد (رفع شد)؛ فیلد متنی فرم رزرو «Row not Found!» می‌گرفت (رفع شد)؛ افزونهٔ Google Sheets برای checkbox فقط آخرین گزینه را می‌نوشت (رفع شد).

---

## سازگاری با SitePilot AI

قرارداد کامل: [reference/sitepilot-compatibility.en.md](reference/sitepilot-compatibility.en.md) (§۶.۲ `option` و `keys_choices`، §۶.۳، چک‌لیست F05 در §۹).

- کلیدهای گزینه (`opt_value`، `op_lock`، `inv_cap`، `icon`) و والد (`op_random`، `op_other`، `op_other_label`، `op_other_max`، `op_select_all`، `minSelect`، `maxSelect`، `inv_on`، `inv_show`، `inv_left`، `inv_release`، `dyn_*`، `rank_top`، `rank_touch`) و نوع `ranking` با همین نام‌ها در قرارداد هستند. `options[].value` در SitePilot به `opt_value` و برچسب به `value` ردیف گزینه نگاشت می‌شود.
- **تعارض C2 (حل شد):** کلید گروه گزینه `optgroup` نام گرفت، نه `group` (کلید فیلد فرزند F09). کلید `inv_pool` (Pro) و `setting:choice_groups` و `setting:choice_stock_pool` در رجیستری هستند.
- پاک کردن transientهای `efb_dyn_*` باید از هوک مشترک `efb_form_saved` انجام شود تا ذخیره از مسیر API هم آن‌ها را پاک کند.
- `dyn_src: "users"` نام کاربران را عمومی می‌کند؛ دستیار فقط با `allow.dyn_users` می‌تواند آن را بسازد. `inv_on` و `dyn_src` در `gated_keys` با سطح Pro و گیت `efb_plan_at_least_efb('pro')` گزارش شوند (تعارض C3).
- schema عمومی برای هر گزینه `id`، `label` و `value` (از `opt_value`) می‌دهد. موجودی فقط وقتی `inv_left` روشن است. `setValue` شناسهٔ گزینه، برچسب یا `opt_value` را می‌پذیرد. ردیف پاسخ `ov` را سرور می‌نویسد.

---

### بازبینی موج ۲ (P2-FIX-W2-REST، ۲۰۲۶-۱۲-۰۳)
رفتارهای تغییرکرده (جزئیات در BUGS-FOUND، بخش «P2 review 2: … بقیهٔ حوزه‌ها»):
- **انبار مشترک (S17، S18):** جدول `emsfb_stkpl_` (در اولین استفاده ساخته می‌شود) جاهایی را که هر پاسخ از انبار گرفت با `inv_release` همان زمان ثبت می‌کند. حذف یا ویرایش فقط همان را پس می‌دهد؛ حذف فرم هم جای پاسخ‌هایش را پس می‌دهد. شمارش‌های ذخیره‌شده دست نمی‌خورند.
