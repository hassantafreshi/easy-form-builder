# Easy Form Builder: full changelog

Every change of each release, with the notes for developers and add-on authors. `readme.txt` keeps a short,
user-facing summary of each release; this file keeps everything. 4.3.2 was the number of the
test builds of 4.4.0; it was never published.

## 4.4.0

Database version 1.3 → 1.15 (the steps run automatically on the first request after the update). Requires
WordPress 6.3 or later and PHP 7.4 or later. The zip is about 10 MB (4.3.1: 2.9 MB), because the fonts, the country /
state / city lists and Chart.js come with the plugin instead of from Google and a CDN. Installing and updating from
WordPress.org is not affected; to upload the zip by hand, PHP's `upload_max_filesize` and `post_max_size` have to be
larger than the file (16 MB is enough; PHP's own defaults are 2 MB and 8 MB).

* Fixed: a form larger than the host takes in one request (post_max_size) is said so on Save, with both sizes, instead of
  "session expired"; WordPress' own error page is quoted with its reason, not "WordPress › Error"; after a cut connection the window
  no longer asks to refresh the page next to "Try again". "Hide on phones" of a payment field names a word it does not know,
  and "Make read-only after prefill" is offered with a parameter only (without one it was dropped). Tests:
  `tests/test-builder-save-answers.js`, `tests/test-pay-panel-amounts.js`, `tests/test-smart-tags-builder.js`.
* Fixed, advanced date field: a Persian day typed in a Gregorian box (1405/10/25) is that day on a Persian page and said as
  not right elsewhere, instead of being stored as the year 1405; words typed there no longer vanish without a word. A default of
  a Persian or Hijri date field that is not a day of its calendar is said in the builder. Tests: `tests/test-page-date-answers.js`,
  `tests/test-builder-place-map-date.js`.
* Fixed: when the map library could not be loaded (blocked, connection cut), every field of the page was replaced by "Map Error"
  and the form could not be filled in; it is said at the map only, and two maps waiting for the library are both drawn. Test
  (add-ons): `tests/test-map-answer-browser.js`.
* Fixed: a long file name without a blank no longer makes a phone page three times as wide (Drag and Drop file field), its
  note on a refused type names the types instead of a code word, and a CSS class "tab" no longer hides a field. The builder shows
  no empty box after Undo; typing a price in a drop-down list with prices gives no script error. Tests:
  `tests/test-form-look-browser.js`, `tests/test-builder-canvas-every-type.js`, `tests/test-builder-two-same-lists.js`.
* Changed: "Suggestions while typing" holds 500 lines (it was 200, and the rest went without a word); with more, the panel says
  so and the box keeps every line to copy from. Test: `tests/test-builder-classes-values.js`.
* Fixed: a new formula of a calculation with a sign it does not know (<, a quotation mark, €) is stored as it was typed and said
  at each save, like an unfinished one. The save went through while the old formula, and an old price with it, stayed in force.
  Such signs are kept as signs that look like them. Test: `tests/test-calc-save-roundtrip.php`, `tests/test-ap-calc.js`.
* Fixed: with two country, state or city lists in a form, a choice renamed, deleted, given a price or set as default in the
  second one's panel changed the first list, without a word: both hold the same codes. Test: `tests/test-builder-two-same-lists.js`.
* Fixed: a state or city name corrected in the settings panel right after another country or state was chosen is stored; the
  old name came back without a word unless the panel was closed first. Test: `tests/test-builder-place-map-date.js`.
* Fixed: when the server refuses a form at one field, the page keeps the answer it still shows there (the stars of a Matrix or
  a rating, a signature, a map, yes / no, a list of several choices). They looked given but were forgotten, so Send asked for
  them again or left them out. Test: `tests/test-refused-answer-kept.js`.
* Fixed: a form and its duplicate (or two forms made from one template) on the same page are two forms: a tick, a list, a
  map point, a signature or a Matrix row given in the second one no longer changed or took away the answer in the first, and
  both are sent whole. A "save and continue" link of one of them no longer reads "expired" at the other.
  Test: `tests/test-two-forms-own-ids.js`.
* Changed: "Required" on a Matrix that is added new means an answer in every row; the message names the first row without
  one. A Matrix already in a form keeps its rule (one answered row is enough), also in a copy, an export and an import. The
  field's panel has a switch for it under "Required", also when only a rule of Conditional Logic makes the Matrix required:
  "Every row needs an answer". In a long Matrix the page moves to the missing row. When the form was changed after the visitor
  opened it, the message says so and the answers are still there after a refresh. Test: `tests/test-matrix-required-rows.js`.
* Changed (faster pages): no script of the plugin or an add-on stands in the head of a page of a block theme any more (star
  rating, signature, autofill), so none holds up the first picture. Every script and style of a form's page is served
  minified, also the calendars', the payment field's and those of nineteen add-ons (their zips carry `x.min.js` beside `x.js`; the
  source is used with `SCRIPT_DEBUG` or when it is newer).
* Fixed: with a speed plugin that delays, defers or combines scripts, a form in a footer, a widget or a pop-up starts whole:
  the rules the plugin gives it (WP Rocket, LiteSpeed Cache, Autoptimize, Breeze) name every script of the plugin and its
  add-ons, what they need besides and their data; a map appears also when every script waits for the visitor's first touch,
  and a visitor back from paying sees the confirmation.
  Test: `tests/test-public-page-weight-wp.php`.
* Fixed: a file, a recording or a signature is stored, or the visitor reads at the field that it is not and can go on. A
  file whose upload failed was left out of the entry without a word; a recording that could not be uploaded left "Please Wait"
  for ever; a file the server refused blocked the form. Now the reason stands at the field with "Try again" and "Remove the
  file", Send stops there, and the same file can be chosen again. An answer with another plugin's text around it counts.
* Fixed: coming back to a form (the browser's Back, a reload, a cancelled payment, a saved link), every box shows what is
  sent. A mobile number keeps the country the visitor chose (Back made another number of it); a tip or another typed price
  is there again; a chosen file is uploaded again, not only named in its box; a drawn or typed signature is back; a preset text or tick
  the visitor took away stays away; after a sent form the page starts empty. A reload keeps the answers.
  Test: `tests/test-page-back-exact.js`.
* Fixed: Undo in a drawing board that was put back (the browser's Back, a reload, a saved link) takes only the new lines away.
  It emptied the whole picture and with it the answer. Test: `tests/test-drawing-board-restored.js`.
* Changed: the places a visitor marked on a map are there again after the browser's Back, a reload and "Save and continue
  later"; before, the map was named as one to fill in again. Tests: `tests/test-drafts-types-wp.php`, `tests/test-page-back-exact.js`.
* Fixed: a form of an older version that still holds an empty row opens again; its page stopped with a server error.
  Tests: `tests/test-form-heal.php`, `tests/test-form-rows-repair-http.php`.
* Fixed: a mobile box keeps the cursor and every digit typed while its country list is still loading.
* Fixed: a switch without words of its own (a form written by an assistant or brought in by an import) is stored as On or Off,
  as the page shows it, not empty. Sending any kind of form, also a free order, leaves no PHP notice in the log.
  Test: `tests/test-visitor-rows-wp.php`.
* Fixed: Send while the files of a field of several files are on their way waits and sends by itself, also in a required
  repeater group. A file the server does not know any more is uploaded once more, and the form is sent with it.
* Fixed: a form page that was open while the site was updated no longer loses its file without a word. The file is refused
  as before when it cannot be verified; the message says how to choose the same file again, and a Send without it is held
  once to say that the file is not attached.
  Test: `tests/test-upload-old-page-http.php`.
* Fixed: Send in the first second of a page with a required map says that the field is required, not that this part of the
  form is not available. The windows of the builder ("An auto-saved version exists", delete, duplicate) stand in the middle.
* Fixed: a saved link that cannot be read at the moment (a cut line, too many requests from one address) was called expired. The
  form now says why, and reloading the page tries the link again. After Back or a reload a password to type again is named.
* Fixed: "Save and continue later" keeps the ticks of a priced checkbox and the answers of a rating table (both were lost, the
  ticks without a word), and names a signature to draw again. A tab the browser or the phone closed and opened again has its
  answers, also a file its box still names.
  Tests: `tests/test-drafts-types-wp.php`, `tests/test-page-back-exact.js`.
* Fixed: every file type a field lists is taken (`.webp`, `.m4a`, `.aac`, `.avi`, `.mkv`, `.rar`, `.7z`, `.tar`, `.tgz`, `.gz`,
  `.rtf`, `.csv`, `.bmp`, `.dotx`, `.pptm`): the browser goes by the extension, the server by the content as before.
* Fixed: a drag and drop field takes a second file of every type of its list, also after the first one was removed (with "All
  formats" it refused every picture until the page was loaded again).
* Fixed: Send with a finished recording in a required recorder works; one that still runs or is paused ends and is sent; a
  new take during the upload is the one that is sent. Recordings in MP4 (Safari's) are accepted.
* Fixed: a file taken away while it uploads does not come back, a refused second choice leaves the first file and says so, and
  an entry shows the visitor's own file name also for a field of one file.
* Fixed: a form with a file can be sent when the uploads folder has another address than the page (http in the settings and
  https on the page, a subdomain, a storage or CDN plugin).
* Fixed: a field with "Disabled" on that a rule enables opens for the visitor, whatever its type (a text, a date, a file, a
  signature, stars), its answer is stored, and it closes again when the rule no longer applies.
* Fixed: a rule or a stored setting that requires a total or a payment field no longer stops the form, nor does a rule that
  writes into a field that cannot take it (a file, a signature, words into a number); the rules screen does not offer it.
* Fixed: a choice without any text in an older form is called by its place ("#3"), so the entry says which one was chosen.
* Fixed: the CSS of a form keeps its quotes and `>` when its box is left; CSS already saved with other signs works again.
* Fixed: an unsaved form survives a reload, a closed tab or another page. Every change in the builder is kept in the
  browser within three seconds and when the page is left (adding, moving or deleting a field kept nothing), and is
  offered at the next visit; a browser that cannot keep anything asks first.
  Test: `tests/test-builder-draft-browser.js`.
* Fixed: Undo right after several quick steps takes back the last step only, and Redo brings it back.
  Test: `tests/test-builder-history.js`.
* Fixed: address lists, maps and dates in the builder. "National language" stored state and city lists without names,
  so nobody could choose; the names are there again, also in forms stored that way. A new country and its states are
  stored together, a Save waits for them, and a list that cannot be loaded leaves the old one in place and says so. A
  city list never stands empty after its country changed. A map stores a whole number of places and a readable
  position (a comma, local digits and a pasted "52.52, 13.405" are understood); a required map that takes no place no
  longer blocks its form. A date's earliest and latest day may be written 2027/01/15, 15.01.2027 or in local digits, and
  the wrong order is said at the box.
  Test: `tests/test-builder-place-map-date.js`, `tests/test-form-heal.php`.
* Fixed: forms, entries and replies are stored on a database that runs in strict mode too (they name every column, so
  nothing is refused for a missing one).
  Test: `tests/test-strict-sql-inserts.php`.
* Fixed: the date field with calendars reads closed days, holidays and times as people write them (24.12.2026,
  2027/1/5, 24.12.2026 - 26.12.2026, 9:00, 17.30, 5 pm, local digits). A line that is no date or time stays in its
  box, is named below it and after a Save, and is never dropped in silence; a number or time that cannot be used gives
  way to the last good one.
  Test: `tests/test-advdate-builder-ui.js`.
* Fixed: on a phone the builder no longer moves sideways when a map field is in the form; a map's position reads from
  left to right in right-to-left languages.
* Fixed: a stroke of a signature that ends outside its box is part of the signature.
* Changed: a form gives each visitor 7 uploads an hour more than 3 per file, so a fourth take or choice does not lock it; the
  ceilings (60 for a visitor, 200 for an address) are the same. The sentences say what is true: too many files from this
  visitor, many from this network, or that the site could not store the file (Site Health then tells the owner).
  Tests: `tests/test-file-answers-visitor.js`, `tests/test-upload-address-wp.php`.
* Builder: Undo names "Add option" again (it was an entry without a name); five functions nothing calls any more are gone.
* Fixed: a rule such as "contains <3" is found in the answer, and "greater than", "less than" and "between" understand
  numbers in Persian and Arabic digits, on the page and on the server (Conditional Logic 1.0.1, and the rules of mails
  and webhooks without it). Test: `tests/test-logic-text-signs-digits.php`, `tests/test-conditional-logic-scenarios.{js,php}`.
* Fixed: with an add-on's script missing on the page (404, blocked), a required map or drawing board says "This part of the
  form is not available right now." instead of "This field is required.", and words typed into the blanks are stored.
  Test: `tests/test-addon-script-missing.js`.
* Fixed: an entry with maps: each map has its field's name above it and its own list of places, can be moved and zoomed, and
  its places are in the CSV of the entry. A map that only shows a place no longer lets a visitor drag its marker.
  Tests: `tests/test-map-entry-viewer.js`, add-ons `tests/test-map-answer-browser.js`, `tests/test-map-field-markup.php`.
* Fixed: older Hijri and Persian date fields: the first press on Send counts while the calendar is open, a typed date that
  does not exist (or a Gregorian one) is named at the field instead of being stored as another date or dropped, a tap on Send
  no longer picks a day of the Persian calendar, and on a phone the Hijri calendar is no wider than its field.
  Tests: `tests/test-typed-date-years.js`, add-ons `tests/test-date-pickers-typing-browser.js`.
* Fixed: a form in a Shortcode block of a block theme's template or template part comes out as it was made: the Type tab of
  a signature and "Add another" of a repeater work there.
* Fixed: in the pop-up form the Persian calendar opens above the form, below its field; on a page with two forms a phone
  field reads its own list of countries; the Back button of an error never says "undefined"; the payment page opens also
  when an optimizer reads its list of scripts early.
  Tests: `tests/test-form-places-visitor.js`, `tests/test-shortcode-content-filters.php`.
* Fixed: "Other" of a Check Box or a Box Checklist keeps the whole text (it kept the first letter or one answer for every
  letter), two choices with the same text are two answers, and a Box Checklist is checked like every other field: an answered
  or optional one is never "required", a required empty one says it at itself and stops Next and Send.
  Tests: `tests/test-page-choice-answers.js`, `tests/test-visitor-rows-wp.php`.
* Fixed: every ordinary web address is taken: long endings (`.photography`), other alphabets, capitals, `[ ] | $` in it and
  spaces around it (they were refused with "Protocol is required"); that sentence now stands only when the protocol is
  missing. A password that is too short or emptied again is no answer any more (it was sent as `0`), the length limits of
  phone, password, web address and e-mail are said by the page at once, with their number, and an e-mail address is stored
  as it was typed or refused at its field, never changed into another one; an `&` in it is taken.
  Tests: `tests/test-page-typed-answers.js`, `tests/test-visitor-rows-wp.php`.
* Fixed: a number is the number that was typed, everywhere. "12,50" in a number field, a price, a slider's box, a
  calculation or a number mask with a decimal comma is 12.50 (it was stored as 125, 1250 or 1250.00), and so are
  "۱۲٫۵", "۱۲/۵" and "1.250,50", typed or pasted; a value set before (12.5) is shown with the field's own signs; a
  number mask takes its own suffix and a space as thousands sign; its message names a real example ("1.234,5 €"), not
  the field's name; the Jordanian IBAN mask takes an IBAN of Jordan.
  Tests: `tests/test-number-boxes.js`, `tests/test-numbers-one-reading.js`.
* Fixed: Min and Max of a number or price field are values on the page too. A Min of -10 or 0.5 and a Max below 0 or
  with decimals are said at the field with their exact number (they were cut or left out, and only the server
  refused), and a price may have a limit above 524288. In the builder an emptied Max is no limit and no longer blocks
  every Min, "12,50" is taken, and a limit that cannot be kept is said and the old one stays.
  Test: `tests/test-number-limits.js`.
* Fixed: tax, fees, the fixed amount, limits and suggested amounts of a payment field are read as people write them
  ("21%", "12,50", "2,9 %", "۱۲٫۵"). They were dropped without a word, with the good value from before. What is no
  such number is said under the box and the old value stays.
  Test: `tests/test-pay-panel-amounts.js`.
* Fixed: a mobile number filled in by the browser or a password manager, typed before the phone box was ready, given as a
  default or prefilled is taken as it stands; Send refused it with "Please fill in all required fields" and nothing at the
  phone. A right number is never called incorrect while the phone rules are still loading (Send waits for them a moment; when
  they never come, a number of 7 to 15 digits is sent and the server decides), 0044 is read as +44, a wrong number is said at
  the phone box, and choosing another country afterwards is enough. Next and Send also read every other box, tick and mark
  that was filled in without an event.
  Test: `tests/test-page-mobile-answer.js`.
* Fixed: a visitor who signed in or out in another tab while a form with files was open can send it: the page sends the files
  once more by itself. A required file left the form stuck, an optional one was left out unnoticed. The same goes for a file
  the server could not verify; when the page no longer has it, its field asks for it. Tests: `tests/test-file-answers-visitor.js`,
  `tests/test-upload-queue-browser.js`.
* Fixed: on a site that is closed to guests, or whose security plugin refuses the request, the upload field says that instead of
  asking the visitor to check the internet connection. Test: `tests/test-file-answers-visitor.js`.
* Fixed: a page opened with "www." when the site's address has none (or the other way round), on a site that does not redirect,
  loads the phone field, uploads files and sends the form. Tests: `tests/test-page-own-host.js`, `tests/test-request-health.php`.
* Fixed: on a site whose tables came through an import without room for emoji (utf8mb3) or for other alphabets (latin1), an answer,
  a reply or a form with them is stored as typed. It was refused, or its letters became "?". The table gets the plugin's own
  character set back when the first such text comes; where the database does not allow it, the signs are kept as codes and shown as signs.
  The same now holds for replies, notes, saved drafts, form versions and imported forms.
  Test: `tests/test-table-charset-wp.php`.
* Fixed: a form starts and is sent in a browser that blocks all cookies and site data, when a speed plugin joins the scripts to
  one file, and in a pop-up another plugin makes from a template after the page has loaded (these forms took no answer). If the
  scripts never come, a sentence with a link to refresh the page stands above the form a moment after the first tap.
  Test: `tests/test-page-start-situations.js`.
* Fixed: country, state and city lists never lock a form. A state without a city list (Ulster, all of Georgia), or a list that
  cannot load, gives a box to type the city or the state in, also outside an address group; Connacht, Concepción, Conakry
  and others show their cities. A slow list of the state or country chosen before no longer replaces the one chosen now (the entry
  could hold Texas with a city of California, or the first country).
  Test: `tests/test-page-place-lists.js`.
* Fixed: a list filled from posts, pages, categories or users takes every choice, also with an apostrophe, a dash, × or
  quotation marks in the title (they were refused, or left out of a Multiple Select without a word). A choice that has gone
  since the page was opened is said at the field: "One of your choices is no longer available. Please choose again."
* Fixed: a phone field with "allowed countries" takes the numbers of Guernsey, South Sudan, American Samoa, Guadeloupe,
  Mayotte, Sint Maarten, Saint Martin, Vatican City, and all area codes of the Dominican Republic, Puerto Rico and Jamaica,
  also in forms made before.
* Fixed: a date is said at its field, before Next and Send: half typed, only one day of a range, or outside the owner's limits
  ("Please choose June 1, 2026 or a later date."); it was left out without a word or refused after Send without the reason. A
  Gregorian date typed in an advanced date with the Persian or Hijri calendar is that day (2027-03-15 became 2648-06-05); a
  Persian date takes no 30 Esfand in a year without one and no Gregorian year.
* Fixed: a password is measured as it was typed (`<` counted as four characters).
* Fixed: when the database takes no writes, a visitor with a file reads that uploading is not available right now, not that he
  sent too many files.
  Tests: `tests/test-page-date-answers.js`, `tests/test-visitor-rows-wp.php`, `tests/test-upload-token.php`.
* Fixed: the ready-made "Support" form checks its Message on the page (it stood in a step the form does not have), choices of
  four ready-made forms no longer share an id, and a required answer the server misses is called "This field is required", not
  "invalid". Test: `tests/test-ready-forms-rows.js`.
* Fixed: on a phone the first press on Send counts after a refused field was put right (the closing message moved the button
  away under the finger); messages also close after the page was scrolled with the finger.
  Test: `tests/test-page-touch-prefill.js`.
* Fixed: a pasted value with signs that do not belong to its mask is no longer cut ("12345678-Z" lost its letter), "1:15 PM" is
  read as 01:15 PM, and a choice whose text has a comma can be ticked from the page's address.
  Tests: `tests/test-masks-browser.js`, `tests/test-masks-custom.js`, `tests/test-page-touch-prefill.js`.
* Fixed: a field shown disabled with a default value no longer stops the form. The entry holds the owner's default, whatever
  the browser sends for it, and a default that breaks the field's own rules is left out instead of refusing the visitor.
  Test: `tests/test-visitor-rows-wp.php`.
* Fixed: a slider sends what it shows. It starts at the number the owner set, also 0 or below (it stood in the middle
  and that was stored); a required one that nobody moved is sent with the number shown (it was refused as empty); an
  optional one shows a dash until it is moved, clicked or taken with Enter, as the entry has no answer then. The same
  with two handles, whose start is set as "20 – 60".
  Tests: `tests/test-slider-and-default-values.js`, `tests/test-range-dual-server.php`.
* Fixed: a default of 0, "۱۲" or "12,5" reaches the visitor and the entry (the box stayed empty), and the field's
  panel shows a default or placeholder of one character and the default of a long text again.
  Test: `tests/test-slider-and-default-values.js`.
* Fixed: after the browser's Back button the form has its answers again, and it knows them. Ticks, marks and the phone number
  were shown but Send said "This field is required" at them, and most other answers were gone ("Nothing selected" of a list
  was taken as an answer). The answers wait in the browser's tab only until the form is sent or the tab is closed; passwords,
  files and signatures are not kept, and a line over the form names what has to be given again. A saved draft now also brings
  Yes/No, switch, stars, scales, matrix, lists and the mobile number back.
  Test: `tests/test-page-back-answers.js`.
* Fixed: a calculation that can never give a result (an empty or unfinished formula, a field that is gone) is said
  with its name when the form is saved; when it is the amount to pay, the "Saved" window says that visitors cannot pay
  yet and opens the calculation. The form is saved either way.
  Test: `tests/test-calc-payment.php`.
* Fixed: Pay with an amount that cannot be calculated from the answers (a division by 0) says so beside Pay, with the
  name of the calculation, and moves to it; nothing is sent.
  Test: `tests/test-pay-nothing-chosen.js`.
* Fixed: a number that is not typed key by key is the same number. In a number mask with a decimal comma a default,
  pasted or filled in 12.50 is 12,50 (it became 1250); a saved draft, a rule of Conditional Logic, the page address
  ("?amount=12,5" was 125) and API Autofill put a number in its box with the box's own signs.
  Tests: `tests/test-number-values-by-code.js`, `tests/test-masks-runtime.js`.
* Fixed: a decimal number corrected while typing keeps its point: 12.5, one Backspace and 7 became 127, in a price box
  that was also charged. Every way of correcting (Backspace, Delete, cut, paste, the caret in the middle, a phone's
  keyboard that writes whole words) gives the number that stands in the box; ",5" is 0.5 and no longer 5.
  Test: `tests/test-number-boxes.js`.
* Fixed: text in a number or price box that is no number (5-3, 555-1234, 3+1) was dropped without a word when the
  field was optional, and a required one said "required". The field now says what is expected, with an example, and
  Send waits. A pasted "EUR 12,50" is 12.50; "5 x 10" is refused with that sentence and no longer 510.
  Test: `tests/test-number-unreadable.js`.
* Fixed (numbers): in a box with a number format or a number mask, 12.50 typed where the comma is the decimal sign
  became 1250 (and 12,50 became 1250 where the point is). It is now read as twelve and a half; 1.250 stays a thousand
  there. Something like 5-3 stays in the box and is said, it no longer becomes 53, and 12,5 in a box for whole numbers
  no longer becomes 125.
  Test: tests/test-number-formats-typing.js.
* Fixed (slider): a required slider that nobody moved counted as 0 in the amount, the calculations and the rules of
  the page while the number it shows (50) was sent and charged. Page, order and entry now use the number that is shown
  from the start; an optional slider still shows a dash and has no answer until it is moved.
  Test: tests/test-slider-and-default-values.js.
* Fixed: a read-only field stores what the visitor sees in it. A value from "URL parameter for prefill", a smart tag
  in the default ("{get:name}", "{date}") or a rule of Conditional Logic was shown in the box but stored empty, as the
  old default or as the raw tag, and a price counted from it was changed back at Pay. The server works the value out
  itself (the page's address, the default, its own run of the rules); one changed in the browser is still never taken.
  Tests: `tests/test-closed-fields-wp.php`.
* Fixed: nobody is stuck on a field they cannot change. A disabled Mobile field with a number stopped Send without a
  word. A required field that is read-only, disabled or hidden and filled only by the page's address (or whose default
  is a choice that is gone) is not required, and the builder says so; it also says that a disabled field is not filled
  from the address. A hidden date with a default is stored; a disabled Multiple Select shows the choice a rule set
  (Conditional Logic).
  Tests: `tests/test-form-heal.php`, `tests/test-form-check-builder.js`.
* Fixed (number, slider): a maximum of 0 beside a minimum below 0 (-10 to 0) is kept and checked, in the builder, on
  the page and on the server; it was emptied without a word. A maximum of 0 without such a minimum still means no
  maximum, and the builder now says so. A two-handle slider from -10 to 0 ended at 100.
  Test: tests/test-number-limits.js, tests/test-number-server-validation.php.
* Fixed (calculation): a required calculation whose formula is empty or broken could never be sent, whatever the
  visitor did. It no longer holds a visitor up (one used as the amount to pay still does), and the form in the builder
  says at the field that the formula is missing, as the message after Save does.
  Test: tests/test-calc-submit.php, tests/test-calc-parity.js.
* Fixed: a form whose name is empty, a space or "0" can be sent (the server refused every answer with "Please enter a
  valid value"). An emptied Form Name gets the former name back, and a form stored without one is called "Form" while
  it is read.
  Tests: `tests/test-form-heal.php`, `tests/test-form-heal-steps.js`, `tests/test-form-check-builder.js`.
* Fixed (phone number with a national format): "+44 07700 900123" typed into a UK number became another number,
  because the 0 after the country code was taken as a digit. The 0 is now the 0 the box already shows; the same for
  every country with such a 0.
  Test: tests/test-phone-mask-country-code.js.
* Fixed: a Dropdown filled from posts, tags or a CSV list takes a choice with "<" or ">" ("1 < 2"; every answer was
  refused with "One of your choices is no longer available"). A choice with "&" is stored as the visitor reads it:
  Multiple Select and the Support template's Dropdown stored "Tea &amp; Co".
  Tests: `tests/test-visitor-rows-wp.php`.
* Fixed: a Ranking without items has no "Keep this order" button (pressing it refused the first Submit), and 5" typed
  in the builder is kept as 5″, so it stays apart from a choice typed as 5”.
  Tests: `tests/test-qa2-render.php`, `tests/test-builder-boxes-kept.js`.
* Fixed (numbers): .5 typed into a formatted number box became 5 and .25 became 0.52; .5 in a plain one was shown but
  could not be calculated with or paid. Backspace in a number with a sign behind it (12,50 EUR) took only the sign,
  which came back.
  Test: tests/test-number-formats-typing.js, tests/test-number-unreadable.js.
* Changed (faster pages): the plugin and its add-ons read their small options together, no longer look for their tables
  on every page, and translate a phrase only when it is asked for: with every add-on a page without a form needs no more
  database queries than without the plugin. A long form looks its payment gateways up once for each field type.
  Tests: `tests/test-request-queries-wp.php`, `tests/test-pay-lookups.php`.
* Fixed: a form with a required priced multiple select can be sent (it always answered "Min selection"). Its list shows the
  prices in the form's currency (it said USD in every form). A priced select names the price of each choice, and "Nothing
  selected" of an optional select takes a choice back. The Total field follows a price box that was emptied or refused.
  Tests: `tests/test-priced-lists-visitor.js`, `tests/test-priced-lists-render.php`.
* Fixed: Conditional Logic decides the same on the page and on the server. A form with any rule and a required field in a
  repeater can be sent; a section or group a rule hides takes its required fields with it; rules know capital letters of every
  alphabet ("Да" is "да"; the page showed a field and the server dropped its answer, or refused the form); a rule that hides the
  very field it asks about no longer blocks the visitor; a PDF viewer is never "required". A field a rule hides and shows again
  has its answer back, on the page and in the entry: yes / no, stars, 0-10, matrix, files, signature, recordings, texts.
  In a form with a rule Next and Send name every empty required field, not only the first. The rules screen warns of a rule that
  hides the field it asks about.
  Tests: `tests/test-conditional-logic-scenarios.js`, `.php`, `tests/test-logic-hidden-answers-browser.js`.
* Fixed: a repeater marked "required" needs one answer in one of its rows, on the page and on the server; it was taken with
  every row empty. Test: `tests/test-repeater-required.php`.
* Fixed: a payment form whose rule hides the payment field ("I pay at the door") has its Submit button and is stored as an
  ordinary entry without a payment; it had no button at all. The server decides it from the answers; while the payment
  field is shown, nothing but a payment is accepted.
  Tests: `tests/test-pay-hidden-by-rule.php`, `tests/test-pay-visitor-page.js`.
* Added: after a cancelled or failed payment the form comes back filled in, so that one answer can be changed without typing
  everything again. The answers stay in the visitor's own tab until the payment is made, never passwords, files, signatures,
  card or national numbers; "Pay" and "Try again" still pay the stored order as long as nothing is changed. "Save and
  continue later" now also puts back multiple selects, lists, priced choices, stars, yes / no and phone numbers.
* Fixed: a priced radio or checkbox the owner ticked beforehand was shown as chosen but was missing in the total and in the
  order.
  Test: `tests/test-pay-visitor-page.js`.
* Changed: an order that costs nothing (a free choice, no extras chosen, a price that comes out as 0, a coupon for the whole
  amount) is stored as an ordinary entry without a payment; before, it could not be sent. The total reads 0, the form's own
  Submit stands in place of Pay and gives way to it as soon as there is something to pay. The entry, the mail and the exports
  say "Nothing to pay". Only the server decides, from the stored form and the answers: an empty required price or donation is
  still asked for, at its field, and a price that cannot be worked out is never taken as free. The code of a coupon counts as
  used, within its limits. Also for the older Stripe, PayPal and Persia Pay fields. A subscription is still started by Pay.
  Tests: `tests/test-pay-free-order.js`, `tests/test-pay-free-order.php`.
* Fixed: an amount that is above 0 but too small for the currency (0.001, or 0.4 in yen) and a price worked out from a number
  the visitor has not filled in are no free order: the form asks for them, at their field.
* Fixed: a price, or a number a price is worked out from, that the visitor cannot change (a disabled or hidden field) always
  counts with the value the owner gave it.
* Fixed: in a form with Conditional Logic, what the owner put into a disabled field (a fixed price, a chosen answer) is sent
  and counted also while no rule writes there, as in a form without rules; before, the field showed it and it was left out.
* Fixed: a price the owner changes while a visitor has the form open is shown in one sentence, in the total and on Pay, and the
  visitor goes on with it; before, the page went back to the old amount, or to a Pay button without one.
* Fixed: a visitor who comes back from the payment page, chooses something else and says that he has not paid pays for what is
  chosen now; before, the summary, the button and the payment were still those of the earlier order.
  Tests: `tests/test-pay-free-closed-wp.php`, `tests/test-pay-free-order.js`, `tests/test-pay-visitor-page.js`.
* Fixed: an entry of a form with the older Persia Pay field held the first answer twice.
* Fixed: Pay without an amount first shows which required fields are still empty.
* Added: saving a payment form tells the owner when a visitor's total can be 0 (a choice that costs nothing, or only optional
  priced fields): such an order is stored without a payment.
  Tests: `tests/test-pay-visitor-page.js`, `tests/test-pay-zero-total.js`.
* Fixed: the notification mail of an order names what was bought ("Entry: Student (€9.50)", not only the price) and shows a
  price the visitor typed (it read 0.00). A matrix stands in the mail under its name with one answer per row, and in the
  entries export and list each row of a matrix has its own column ("Matrix › row"), also for older entries.
  Test: `tests/test-order-mail-lines.php`.
* Fixed: the entries export holds every column ticked in its dialog; it stopped at the 50th without a word.
  Test: `tests/test-entries-export.php`.
* Fixed: `"`, `<` and `>` in a text of the form's settings (label, description, placeholder, default value, choice, matrix row,
  required message, thank-you text, the form's name) no longer lose the text. The box showed it, but nothing was stored. Such a
  text is now kept with the signs that look like them (5” ＜ 6), and a note below the box says so; an address keeps them coded.
  Test: `tests/test-builder-boxes-kept.js`.
* Fixed: the CSS classes of a total, matrix, section, PDF viewer, repeater group, calculation and "Fill in the blanks" are stored
  and stand on the page (they were lost), and several classes work with spaces or commas. A default value or placeholder of one
  character ("5", "0") and the default text of a text area are shown when the settings open again. An address key such as
  "my key!" is put right at once (my-key). A suggestion can have 200 characters (100 before) and the owner reads which line was
  cut. The text of a link field with "&" or an apostrophe is right on the page.
  Tests: `tests/test-builder-classes-values.js`, `tests/test-field-classes-page.php`.
* Fixed: the code of an HTML field keeps its quotes. An attribute with an apostrophe (`title="Bob's page"`, a font's name in a
  style) lost its value, a colour written `rgb(200, 0, 0)` took the whole style rule with it, and two words on two lines were
  joined on the page. The canvas and the preview show the code with its quotes. Test: `tests/test-html-field-save.php`.
* Fixed: a visitor's text is stored as it was typed. A message with a link that holds a lone percent sign
  ("https://example.com/caf%E9.html", "50%off") was lost without a word, "%" with two letters or digits behind it was cut out
  ("30%de descuento", coded links), empty lines between paragraphs went. The same for the owner's labels, choices and texts,
  replies and notes. A new form's name with an apostrophe is listed without a backslash. For developers: `efb_text_field()` is
  `sanitize_text_field()` without that cut. The add-ons keep such a text too (Fill in the Blanks, Typed Signature, Google Sheets,
  Auto-Populate, Favorite fields, SMS, Telegram).
  Tests: `tests/test-text-as-typed.js`, `tests/test-text-as-typed.php`, `tests/test-addon-texts-as-typed.php`.
- A stored form opened for editing has the same number reader and inline checks as a new one: a slider is drawn there, and the
  preview checks the fields. Test: `tests/test-builder-pages-same-scripts.php`.
* Fixed: nothing an owner built is lost when a save in the builder does not work. A firewall's page, an error of the host, a cut
  or slow connection, being offline: the window says what happened (it waited for ever or said only "Error"), the form is kept in
  the browser and offered again after a reload, also a stored form that was being edited, and "Try again" sends it. An expired
  security key is renewed without a word; a form deleted meanwhile is saved as a new one; a PHP message around the answer no
  longer hides a good save. A double click or a second Save on a slow host makes one form, not two (`save_key`). A restored draft
  stays until it is saved, and the drafts of several forms no longer replace each other. A stored form is never replaced by a
  version made without knowing it (an old draft, the same draft in two tabs, a form changed in another browser): the builder
  asks. "Overwrite" keeps the replaced version in Versions, "Reload" opens the stored form and keeps this version in the
  browser, offered there. The offer of a kept draft has a "Not now". After a lost answer the owner's own next Save is not asked (`save_try`, `save_tries`). Without a plan, dropping a locked field
  on the form says why, and the window of a form with locked fields says it can be saved without them. A forms table that went
  missing is put back. Tests: `tests/test-builder-save-answers.js`, `tests/test-builder-draft-browser.js`.
* Fixed: a form with several steps works after a step in the middle was deleted (visitors came to an empty step and Send did
  nothing); a step added afterwards has its own number, and a form with more than two steps keeps them on every plan. Forms
  nobody could send are put right while they are read, also those stored by older versions, without changing what is
  stored: gaps in the step numbers; "required" on a field the owner hid, disabled or made read-only when nothing fills or opens
  it, and on a list without a choice; a minimum of choices above the maximum or above the number of choices; "Redirect
  page" without an address (the thank-you text with the code is shown). `Emsfb\Form_Heal`.
  Tests: `tests/test-form-heal.php`, `tests/test-form-heal-steps.js`.
* Fixed in the builder: the copy of a Terms or Ranking field has its choices; "Max selection" 0 or empty of a Multiple Select means
  no limit (nothing could be picked) and an emptied minimum is 0 (it became 2); a Switch with its own colour no longer
  disappears when the form is opened again; deleting a Matrix deletes its rows and a Matrix without rows has an Add button;
  the text colour of Terms and Ranking; own file types may be written as ".PDF; jpg png"; an emptied choice gets its text
  back. The settings and the "Saved" dialog say when a visitor could not fill a field: no choices, a minimum that cannot be
  reached, a required field that is hidden, disabled or read-only, "Redirect page" without an address. Nothing is refused.
  Tests: `tests/test-form-check-builder.js`, `tests/test-form-heal.php`.
* Fixed: a form whose name was emptied is saved (every Save was refused without the reason, the work was not stored); it keeps
  its name in the list, a new form is called "Form", and "0" is a name. A name longer than 250 characters is cut
  instead of refused (the box takes 200), and "Duplicate" of such a form makes the copy; a copy that could not be made is no
  longer called "Done". Test: `tests/test-form-name-save.php`.
* Fixed: when the entries table went missing (removed by hand, a partial restore), the next entry puts it back and is
  stored; before, visitors read "The form could not be saved" for up to 12 hours.
* Changed (faster pages): a form's page carries only the phrases its scripts read (`Emsfb\Page_Data`): a contact page's HTML
  is 15 KB smaller. The colours of an opened response are printed only where one can be opened, and of the add-on list only
  the entry a script asks for.
* Fixed: a theme or a plugin that prints text or a PHP message around every answer of the site: the code finder, the
  payment confirmation and forms with a CAPTCHA work like the contact form. What was printed before or after the answer of a
  route of the plugin is dropped, so its status and headers arrive; what was sent before the plugin runs, the page sorts out
  (`efb_json_efb()`, also in the payment field, ALTCHA and Question CAPTCHA). An output buffer another plugin does not let
  go no longer holds an answer up. Tests: `tests/test-answer-alone.php`, `tests/test-answer-text-around.js`.
* Fixed: a form in the sidebar of a theme whose main column floats over the whole width of a phone (PopularFX) had no width
  and made the page scroll sideways; it stands below the column now.
* Fixed: two forms on one page of which the theme draws the second after the footer scripts: both open and are sent. In the
  first of two forms a star rating, a 0-10 scale and a matrix keep the visitor's answer, and after a payment the
  confirmation has the texts of its own form. Test: `tests/test-two-forms-data.js`.
* Fixed: the Persian and Hijri calendars open also in a theme that prints a jQuery of its own at the end of the page; a
  calendar that cannot start leaves a box to type the date in and never locks the form.
* Fixed: the e-mail designer for owners without the right to post unfiltered HTML (a multisite's site administrator) on
  WordPress 7.2: an own social icon keeps its size, and an HTML block leaves no markup of its Outlook-only comments as text.
* Fixed: "Password recovery" and its Send button after a wrong password are readable (contrast 4.5:1 or more); "sent" after
  a reply is not in the colour of an error; a changed password is followed by a link back to the login form; the builder's
  preview of a new one-step form draws no step names and no progress bar, as the page. Three unused functions of the
  e-mail class are gone.
* Changed: the Pay button has white text wherever that is readable (4.5:1), so also on the standard blue, like the form's
  other buttons (black before). The step names of the classic step bar are a little smaller on a phone, so a word such as
  "Information" is not broken. While an older payment add-on waits for its update, a visitor on an open page reads that
  online payment is not available right now, not the text meant for the owner.
* Added: WordPress' privacy policy guide names the copy of the answers the older Persia Pay field keeps while the visitor
  is at the bank (Persia Pay add-on).
* Fixed (payment fields): coming back from the payment page. As long as nobody knows whether a payment was made (Back, a
  reload, a new tab, the provider's cancel link while a payment is under way), the page says so, asks again and never says
  that nothing was charged. "Try again" and a form sent again after a payment ask the provider about the earlier payment
  first: when it is paid or being confirmed the visitor sees its result; an open one is closed at the provider when the
  gateway can do that, and he goes on at once; when it cannot be closed or the provider does not answer he is asked to
  wait, and a second press of "I have not paid, start again" goes on. A payment that arrives late is still taken, once
  for the entry, and a second one is named to the owner. "Try again" of a subscription starts the subscription again (it
  asked for a single payment). "Try again" in two tabs at once, or once more after its answer was lost: the page follows
  the payment that is open, and the entry and its mails are complete before another one is closed. Of several starts at the
  same moment the server lets exactly one go on, also at a gateway that cannot close an order; the second press about one
  payment says nothing about a newer one; while a payment is being prepared the page asks to wait a moment. A request that
  slept for minutes in the middle of a start looks once more before it stores one, and leaves the lock of a newer request
  alone. A payment request that ended without an answer (an empty answer, a server error) reads "Something went wrong.
  Please try again in a moment.", not that the form cannot take payments. For add-ons: `Gateway::cancel()` returns ok only when nobody can pay any more, and
  `Remote_State` has `processing`. Tests: `tests/test-pay-earlier-attempt.php`, `tests/test-pay-back-wp.js`.
  Which add-ons close the earlier payment: Stripe (the Checkout Session is expired), PayPal (an order that was closed is
  not captured), Omise (the QR code is expired), Mollie, Payplug and Xendit (as before). PayTabs, Paymob, Tap and ZarinPal
  have no way to do that: the visitor confirms with a second press. A ZarinPal payment beside one that has already paid
  the entry is not verified, so ZarinPal gives it back. Test: `tests/test-addon-pay-earlier-attempt.php`.
* Fixed (the older Stripe and Persia Pay fields): a card payment whose answer was lost is asked about for up to 42 seconds
  before the page says that nothing was charged, because a bank may confirm late. Persia Pay's kept answers come back
  whole in another browser: a text in angle brackets is not cut (it gets a space after "<"), and a long text in Persian
  letters is kept like a Latin one. Tests: `tests/test-stripe-runtime.js`, `tests/test-persiapay-kept-text.php`.
* Fixed: a page stored by a cache before the update keeps its older Stripe card field working: the field's script is
  loaded from the Stripe add-on, and when it is not there the visitor is told to refresh the page.
* Fixed: an entry sent while an update has taken the add-ons' files away (until they are downloaded again) keeps its SMS,
  Telegram message and Google Sheets row. They wait in the notification queue's table (state `addon`, up to 30 days) and
  go out once when the add-on is back (`includes/class-Emsfb-notify-hold.php`). A Telegram message goes out once also when
  the same request moves, saves or copies forms with Telegram on (core and the Telegram add-on).
* Fixed: the older rows of the settings table keep no Stripe, PayPal or Persia Pay key in plain text, also a row that
  becomes an older one after the update (the rows and their values stay; "Prepare to go back" writes them back as the
  others). While the site is prepared to go back, the ZarinPal merchant ID is masked in the page source of the plugin's
  screens like the other payment keys.
* Fixed: an SMS, Telegram message or Google Sheets row waits only while an update has taken its add-on away. An add-on that
  is there and cannot run keeps nothing back (it went out weeks later); a notice on the dashboard, Plugins and the
  plugin's screens names it and the reason. What already waits stays. Test: `tests/test-notify-hold.php`.
* Fixed: "Prepare to go back" never puts a Stripe secret key of another account next to the older card field's
  publishable key: the older pair stays and the notice says so. A payment key removed on the add-on's key screen while the
  site is prepared does not come back; that screen shows the keys that are saved and can remove them. Stripe, PayPal and
  Persia Pay add-ons. Test: `tests/test-pay-keys-goback.php`.
* Fixed: going back to an older version keeps the Stripe, PayPal and Persia Pay keys. "Prepare to go back" (now also on
  Payments › Moved forms) writes them under the names the older version reads, with or without the add-ons loaded, and the
  copy of the settings in the option `emsfb_settings` holds the keys again while the site is prepared. After the next
  update a key changed in the older version wins, also in the new payment field's settings where these still held the
  replaced key; the replaced one is kept encrypted. Older payment forms do not move by themselves while the site is
  prepared. A move that was interrupted for a while and wakes late leaves the keys whole. New:
  `includes/payments/class-Emsfb-payment-keys-back.php`; test: `tests/test-pay-keys-goback.php`.
* Fixed (payment fields that leave the page): a visitor who comes back from the bank while the site does not answer
  (connection lost, an error page, too many requests) reads that the payment is being checked. Until a real answer has
  come the reference stays in the address and in the tab, the form takes no second payment (every gateway of the form, a
  reload, Back to the form), and the page asks again by itself after 2, 4, 8 up to 60 seconds (a `Retry-After` first), when
  the connection is back, or by the "Check again" button; after a minute "I have not paid, start again" gives the form
  back, and a payment that is paid after all is still shown. An order the site does not know is said in a sentence.
  While a payment waits or has failed, the summary shows the amount of that payment. A visitor who presses Back at the
  bank reads what became of the payment instead of an empty form. Tests:
  `tests/test-pay-field-messages-browser.js`, `tests/test-pay-return-lost-answer-wp.js`.
* Fixed (the older Stripe, PayPal and Persia Pay fields): an answer that gets lost on the way. Stripe: when the answer to
  the charge is lost, the page asks Stripe itself (`retrievePaymentIntent`, five times with growing pauses) and goes on,
  or says that nothing was charged; it stayed at "may have been charged" before. PayPal: an approved payment is asked for
  five times in about 22 seconds (three times in 3 seconds before), and a payment that could not be started says that
  nothing was charged instead of a technical text. Persia Pay in another tab or browser: while the site does not answer,
  the page says so, asks again by itself and has a "Check again" button (it said that no open payment was found); a file
  that must be attached again is still named after a reload; the kept answers are at most 1 MB each and 50 MB together,
  are emptied as soon as the entry is stored, go with WordPress' eraser, on their day also while the add-on is off, and
  always when the plugin is deleted; the look-up has a limit for each address (`efb_persiapay_back_per_minute`, 60).
  A form that is filled in again shows the line breaks of a long text and the number beside a slider, and keeps `&` and
  `<` as they were typed. Tests: `tests/test-stripe-runtime.js`, `tests/test-pay-unconfirmed-r21.js`,
  `tests/test-persiapay-cancel-r21.js`, `tests/test-persiapay-file-return.js`, `tests/test-upload-pay-return-http.php`.
* Fixed (owner's screens and the visitor's finder): Messages > Chart shows each answer as it was typed, without an empty
  chart at the end; a long question wraps on a phone instead of being cut; a reply just sent shows its date like the other
  dates; the finder reads the stored dates in the site's time zone. Test: `tests/test-owner-entry-view-browser.js`.
* Fixed (Persia Pay add-on, the older field that leaves the page): the way back from the bank. The bank may open another
  tab or another browser: the answers and the files wait on the site for a day at most (an option `emsfb_ppay_…`, no
  password, not after the entry is stored) under a random key that only the bank's return address carries, and the page the
  bank opens asks for them (`POST Emsfb/v1/forms/payment/persia/back`). An order started before the update keeps the
  visitor's own answers where a field has a default value, and every file that is needed again is named at its field at
  once. A stored entry stays stored for the visitor: Back, a reload or the bank's address again show the confirmation code,
  also when the answer to the send was lost on the way, and the form's own address opens a new form. A return that no
  open payment belongs to is said in a sentence. A kiosk page keeps nothing on the site.
  A restored switch looks as it was left. Tests: `tests/test-persiapay-file-return.js`,
  `tests/test-upload-pay-return-http.php`, `tests/test-multiselect-comma-r21.js`.
* Fixed: the colour you chose in the builder for the text visitors type now also shows in themes such as Twenty
  Twenty-One and Astra, where it stayed dark grey before; a form there may look a little different after the update.
* Fixed: the page of a found request (confirmation-code finder). In themes that paint every button or field the reply
  box keeps its own look: the file field behind the paperclip is not shown, the buttons of the editor, the download and
  the Reply button are readable at rest, under the mouse and with the focus, and the focus is seen. Own CSS for these
  buttons (`.efb-editor-btn`, `.efb-attach-btn`, `.efb-reply-btn`, `.efb-msg-dl-btn`) still decides, and the colours of
  Colors & Fonts are used. The box opens on the head of the newest message (it opened on its end), shows a whole short
  message on a phone, and the Reply button no longer falls out of the card on a phone held sideways. Right to left on a
  phone the download button stays inside its message. A reply is labelled "Message" in the site's language.
  The paperclip shows again that files are attached, the button that takes a file out is part of this and names its file;
  Bold, Italic, Underline and Clear have their names in the site's language and say when they are on, the editor is a
  named text box; after a reply the focus stays in the box. A map answer shows its label and coordinates where the map
  script is not on the page; a paid list without a price of its own has no empty price mark.
  Test: `tests/test-found-request-box-browser.js`.
* Fixed (support report, also in 4.3.1.1): a signature pad did not draw on phones when a speed plugin delays
  JavaScript (Hummingbird / WP Rocket / LiteSpeed "delay JS"): the field's inline script called `fun_event_esign_efb()`
  1 s after `DOMContentLoaded`, `pro_els-efb.js` ran later, the call threw and the canvas had no touch handlers, so a
  finger scrolled the page. The inline script now queues the pad (`efb_esign_q_efb`) and `pro_els-efb.js` wires every
  queued pad when it runs (`efb_esign_flush_efb()`, once per canvas, retrying for a canvas or a Drawing Board script
  that comes later). `touch-action: none` and `user-select: none` are set from JS on the wired canvas only (a disabled pad
  keeps the page scrolling, and a theme's own size for the pad still applies); `document.body.style.overflow` is no longer set on touch, so the
  theme's own scrolling style stays. Touch listeners are non-passive, two-finger touches are left to the browser, and
  `touchcancel` ends the stroke. A copy of the form's markup (popup, AJAX) is wired again, each queued pad has its
  own retries, and an old cached `pro_els-efb.js` is still called. Mouse: a stroke started on one pad and released on
  another no longer writes into the first pad's answer. With no stylesheet, sizing the canvas on the first stroke
  keeps its box. Tests: `tests/test-esign-late-script-browser.js`.
* Fixed (same report, the site owner's workaround: EFB excluded from Hummingbird's Delay JavaScript, also in 4.3.1.1):
  `fun_efb_run()` gave up on jQuery after 10 s and replaced every form with "jQuery is not loaded"; a visitor who
  read the waiver longer before the first tap lost the form. While jQuery's `<script>` is on the page with a type
  that does not run (an optimiser holding it back), it now keeps waiting (up to 30 min). And when the forms' data
  (`ajax_object_efm`, an inline script) is delayed while `core-efb.js` is not, the forms are set up once it comes
  (`efb_hydrate_forms_efb()` / `efb_wait_data_efb()`) instead of being left without their structure (Submit threw
  "reading 'form_structer'"). Tests: `tests/test-core-jquery-wait.js` (held-back jQuery).
  The pad's inline queue script has no plugin URL in it, so Hummingbird kept delaying it under the plugin
  exclusion: a first stroke on the pad (the visitor's first touch) drew nothing and scrolled the page. The pad's
  settings are now also printed as `<script type="application/json" class="efb-sign-cfg-efb">` (optimisers leave
  data alone; `efb_esign_flush_efb()` queues them), the inline script names the plugin URL in a comment (matches the
  exclusion), and an active pad carries `data-efb-pad="1"` so the stylesheet gives it `touch-action: none` before any
  script runs. A pad wired already keeps its pen when the inline script adds it again; the second copy of a form
  shown twice drops `data-efb-pad` (it is not wired, so the finger scrolls the page as before). `core-efb.js` sets the
  forms up on `load` too, for a file loaded async after `DOMContentLoaded` (Asset Optimization), and applies '@vf'
  (PERF-01) to data that comes late. The held-back jQuery check matches jQuery's own tag only, and data-less cards
  (the members-only lock) do not wait. Tests: `tests/test-esign-late-script-browser.js` (held inline script,
  stylesheet touch-action, disabled pad).
* Security (reported by thientc through WPScan): one reading of the visitor's address for every per-visitor limit.
  `Privacy::client_ip()` uses the address of the connection; a forwarding header counts only when the connection comes
  from a trusted proxy, and only the part that proxy wrote. `trusted_proxies()` adds the `EFB_TRUSTED_PROXIES`
  constant (array or comma separated) and Human Shield's `trusted_proxy_ips` when its `trusted_proxy_headers` is on
  (with the prefixes it takes, `203.0.113.*`, `2001:db8:*`; a bare `*` is ignored) before the `efb_trusted_proxies`
  filter; Human Shield's option is read while the add-on is loaded, installed or switched on (its option is not autoloaded; no
  query without the add-on). `ip_in_range()` takes valid prefix lengths only, and IPv4-mapped IPv6 is unmapped by
  `clean_ip()` and in `ip_in_range()`. Every per-IP counter keys on `Privacy::limit_addr()` (IPv6 per /64 for global
  unicast; prefixes that stand for many people keep the full address) through the new `Client_Ip::rate_key()`, which
  does not depend on the IP mode (Rate_Limit keeps only an HMAC; with mode `none` the password lock of a form no longer
  puts every visitor in one bucket). `Client_Ip::limit_key()` in mode `store` is `limit_addr()` too, so a form's per-IP
  caps (Form_Gate `li`) for IPv6 visitors in mode `store` start from zero once after the update and then count per /64.
  Without any address (WP-CLI, cron) `rate_key()` is `''` and no per-IP counter is kept. The admin screen's `user_ip`
  uses the resolver. Shield Security silentCAPTCHA asks `test_ip_is_bot()` about Shield's own visitor (no address; ours
  only when that Shield needs one). Tests: `tests/test-client-ip-forwarding-hardening.php`.
* Hardening: the calendar routes and `forms/{id}/schema` follow the page's own rule. A form its page does not show this
  visitor (schedule, caps, password / age / list lock) answers 403 with `Form_Gate`'s code (`Calendar_Rest::access()`);
  a page opened before the close keeps its calendar for `sched_grace`; whoever manages forms still reads the schema.
  Availability of such a form is `private` for caches. Tests: `test-calendar-rest-http.php`, `test-form-access-unit.php`.
* Hardening: proxies on the same server or in a private network are recognized one by one. `Privacy::trusted_proxies($peer)`
  holds Cloudflare, `EFB_TRUSTED_PROXIES`, Human Shield's list and, for a private peer, the proxies confirmed in the
  option `emsfb_proxies` (`Proxy_Check`). When a request arrives through such an address, the site confirms the proxy by
  itself in the background (WP-Cron) and remembers it with the header it writes. If that finds nothing, a notice on the
  plugin's screens shows the address with one button (`manage_options` + nonce) that does the same from the browser.
  Until then `client_ip()` is the proxy's address, and a form's per-person limits (`limit_key()`) have no key, so nobody
  is refused for somebody else. `efb_trusted_proxies` keeps the last word. An administrator who comes through a public
  address nobody declared (a CDN, a host's load balancer) sees on the plugin's screens that all its visitors look like
  one, with the `EFB_TRUSTED_PROXIES` line for wp-config.php (what is there already plus this address), until it is
  declared or the notice is dismissed (not for Cloudflare, which is known already). `clean_ip()` gives an IPv6 address
  in its one short spelling. Tests: `tests/test-proxy-check.php`.
* Hardening: confirmation codes. `includes/class-Emsfb-track-code.php` (`Track_Code`) makes new codes with
  `random_int()` and longer tails: `yymmdd-` + 10 digits, `yymmdd` + 9 digits (15, so a spreadsheet keeps them), date +
  8 characters (letters without I and O, digits 2-9, or the site's alphabet) and 12 characters for the style without a
  date. Database version 1.15: `emsfb_msg_.track` and `emsfb_stts_.tc` become varchar(20) (`Install::
  upgrade_code_columns()`, in place, the collation kept); until that ALTER has run, codes are 12 characters. Stored
  codes work as before. The example in Settings shows the new shapes. Tests: `tests/test-track-code.php`.
* Hardening: the limits of code lookups (`efb_track_fail_max`, `efb_track_fail_window`, `efb_track_burst_max`,
  `efb_track_burst_window`) count in one step in `Rate_Limit` before the code is compared and give a found one back;
  transients only while the counter table is missing (`Rate_Limit::allow()`, `give_back()`, `full()`). The reply route
  counts an entry number that does not belong to its code the same way (not for staff, signed in or through their
  e-mailed link). `forms/response/get` returns of a reply its text, date and writer only. Tests:
  `tests/test-track-lookup-ratelimit.php`.
* Changed: behind a private proxy that is not confirmed yet, visitors do not share one small limit for the ordinary
  per-address limits (opening a form, e-mail and SMS codes, payments, replies, drafts, uploads, recovery;
  `Privacy::limit_addr()`, so every caller of `Client_Ip::rate_key()`). Limits on wrong answers (confirmation codes, the
  login form per account, the address-wide lock of a protected form, unique values) have their own counters:
  `Client_Ip::guess_key()` and `guess()`. The final submit of the older payment fields counts an order's code that is not
  found; a paid order is finished whatever the count. Tests: `test-proxy-check.php`, `test-track-lookup-ratelimit.php`,
  `test-access-browser-lock.php`.
* Fixed: on a right-to-left page the thank-you text and the entry's header show a confirmation code of digits and a dash in
  the order it is typed, and the code box does too. Tests: `tests/test-thankyou-overrides.js`.
* Fixed: a site that has both date add-ons (Jalali and Hijri) can update each of them on the Add-ons page. Test:
  `tests/test-addon-update-ux-r14.js`.
* Add-ons: the catalogue knows Human Shield 0.1.3 (it reads a visitor's address by the same rule), so a site on 0.1.2 is offered Update on the Add-ons page.
* Add-ons: the catalogue knows Persia Pay 1.0.2 (the pay box's gateway line is in the page's language, no longer
  Persian in every language; its Toman amount reads in Persian; an Arabic page names the rial), so a site on 1.0.1 is
  offered Update on the Add-ons page.
* Visitors and owners in Persian (QA r19, decision 22): the held-spam and retry-queue notices say again why (sent too
  fast; WP-Cron late) and what to do (review, then «Not spam» / «Try again»), with phrases the language pack already
  has; the e-mail verification box, the "Remind me" link, "moved back from spam" and the Entries range line no longer
  read in English. After a wrong code the focus goes back to the code box; the Add-ons page's waiting line and the list
  coming in are heard by screen readers. Arabic: an Iranian rial amount reads "٤٥٠٬٠٠٠ ريال إيراني" (was "ر.إ."), the
  same in PHP and the browser. Tests: `tests/test-phrase-existing-r19.php`, `tests/test-pay-irr-ar-r19.js`,
  `tests/test-persiapay-box-r19.php`, `tests/test-visitor-phrases-r19.js`.
* Waits and the older Persia Pay field in Arabic (QA r20, decision 22): with WordPress' and the plugin's Arabic packs
  "no more codes today" read "(ساعتين دقيقتان)" (two hours two minutes) for 21 h 30 min; every wait now keeps its real
  number in every language ("(٢١ ساعة ٣٠ دقيقة)", "(٤ دقائق)"), the same in PHP and in the browser's countdown. The older
  Persia Pay field's total and its first 0 name the rial ("١٢٥٬٠٠٠ ريال إيراني", was "ر.إ."); the catalogue knows Persia
  Pay 1.0.3. Tests: `tests/test-wait-count-r20.php`, `tests/test-persiapay-irr-ar-r20.js`.
* Right-to-left notices and Persian fallbacks (QA r20, decision 22): a label quoted in the held-spam, late and failed
  notices and in the entries' toast («Not spam», «تلاش دوباره») is isolated (`<bdi>`) and stays on one line on a phone;
  their counts use the page's digits. The code's countdown reads as a wait before sending again, not as "Send code
  (0:58)"; the toast after "Not spam" says the entry moved, from «Spam» to «همه»; the code field's label is Persian.
  English pages are unchanged. Tests: `tests/test-phrase-existing-r20.php`, `tests/test-visitor-phrases-r20.js`.
* The older Persia Pay field in other languages (QA r20, decision 22): "please wait", "going to the bank", paid, not paid
  and every refusal, and the builder panel's gateway ("زرین پال") and currency, were Persian in every language. A Persian
  page keeps them word for word; any other page reads phrases the plugin already has, with what ZarinPal said in
  brackets ("Payment could not be started. Please try again later. (ZarinPal: …)"). After a refusal the Pay button has
  the form's own label again. Stored forms and entries are not changed. The catalogue knows Persia Pay 1.0.4.
  Tests: `tests/test-persiapay-lang-r20.php`, `tests/test-persiapay-lang-r20.js`.
* The older pay boxes (QA r21, decision 22): the total of PayPal's, Stripe's and Persia Pay's older field is written like
  the choices' prices on a right-to-left page (the currency sign isolated, as `Money::isolate_sign()`): it read "$US"
  beside "US$" in Arabic, and "ریال" stood on the other side of the number in Persian. Persia Pay 1.0.6 (the catalogue
  knows it): the Toman line stays inside the total's box; what ZarinPal says is shown as text, never as markup; a failed
  connection or an unreadable answer reads a friendly sentence (the detail is in the site's error log and the browser
  console), stores no entry and changes none; the Persian minimum reads "۴٬۹۹۹ ریال"; Pay
  works where the plugin's folder is a link whose target has changed. Tests:
  `tests/test-legacy-paybox-total-r21.js`, `tests/test-persiapay-provider-text-r21.php`, `.js`.
* Add-ons: PayPal and Google Sheets declare a version (1.0.1) and the catalogue knows it (QA r21, decision 22), so a site
  with an older copy, which declared none, is offered Update for the fixes made since (PayPal's older field: a paid form
  is saved, not an error after the money was taken; Google Sheets: the paid amount). Settings, keys and stored entries
  are not touched by an Update. Test: `tests/test-addon-version-offer-r21.php`.
* Payments (QA r21, decision 23): the job that checks open payments (`emsfb_pmt_reconcile`) plans its next run as long as
  one is open, at the time it is due. It did so only when one was due at that very moment, so a paid order whose first
  checks failed could wait for the daily job without its mails. What the open page asks no longer lengthens the job's
  back-off, and payments that wait for theirs (or whose add-on is off) never hide one that is due.
  Test: `tests/test-pay-reconcile-next-r21.php`.
* Payments (QA r21, decision 22): the payment box of an entry, the Payments list and details and the
  receipt's `{payment_method}` name the method ("Mobile wallet", "Visa", "3x Oney", "ACH Direct Debit"), not its id
  ("wallet", "visa", "oney_x3_with_fees", "us_bank_account"); "all", the choice on the form of a payment that is not made
  yet, is not shown. The Payments list has the status words of the box, and "Pending" has WordPress' own translation where
  the language pack lacks it. Counts in Persian and Arabic notices have their thousands separator ("۵٬۰۰۰").
  Tests: `tests/test-pay-row-names-r21.php`, `.js`, `tests/test-notify-count-r21.php`.
* Payments, older fields (QA r21, decisions 22 and 23): a visitor who has paid but whose payment could not be checked no
  longer reads "Something went wrong. Please try again." (Persia Pay) or "Capture failed" (PayPal). Persia Pay says that
  the payment is not confirmed yet, that nothing is lost, not to pay again, and what to press. PayPal asks for the same order
  again by itself, reads the order when the answer of the capture was lost (such a paid visitor could never send the form),
  and only then says what the older Stripe field says at this moment; its button keeps working under a notice.
  Tests: `tests/test-pay-unconfirmed-r21.php`, `.js`.
* Persia Pay (QA r21, decision 22): a visitor who cancels at ZarinPal comes back to the filled-in form with "Your payment
  has not been completed" and the pay button; the form no longer sends itself and shows ZarinPal's refusal. On a Persian
  page the smallest total of a form in Toman is said in rials, as it is charged ("۴٬۹۹۹ ریال (۴۹۹٫۹ تومان)", not
  "۴٬۹۹۹ تومان"). The newer gateway reads a garbled answer of ZarinPal without a PHP warning.
  Tests: `tests/test-persiapay-cancel-r21.js`, `tests/test-payout-gateways.php`, `tests/test-persiapay-provider-text-r21.php`.
* Payment field (QA r21, decision 22): a visitor who loads the page again while his payment is still being confirmed reads
  so again and then the result; the page showed an empty form, and he could pay twice. Kept in the tab only, until the
  payment is paid, failed, cancelled or started anew. Pay cannot be pressed while the page waits for the confirmation. Tests: `tests/test-pay-field-messages-browser.js`.
* Lists of several choices (QA r21, decision 23): a choice with a comma ("Bread, basics") is one choice in the answer. It
  counted as two, so a visitor who had paid could be over the maximum and not send, and an unpaid list lost the choice.
  A restored or prefilled list keeps every choice when it is changed. A visitor back from ZarinPal with a paid dropdown can
  send (the restore stopped with an error). Too few or too many paid choices are said before the pay button of the older
  payment fields starts a payment, and no longer refused after it. Tests: `tests/test-multiselect-comma-r21.js`.
* Fixed (final regression): `bin/build-zip.sh` stopped at the asset lock on any day but the lock's (the fetched fonts
  README carried the date); the stored e-mail template keeps this site's plugin address instead of `{efb_plugin_url}`,
  so a rollback to 4.3.1 keeps its logo (QA1-023 follow-up; the sender still maps an old host to this site); Payments'
  "is there a payment" read uses `$wpdb->prepare( … %i … )` (2 Plugin Check errors).
* Fixed (FX-ADMIN, QA-1): Settings › Verification is stored by the page's own Save (its second Save, which the page
  Save ignored, is gone); every number of Settings is checked against its range in the browser (aria-invalid, the
  reason under the box, the tab opened) and on the server (invalid_<key>, nothing stored; Verification::invalid_number(),
  Admin::invalid_setting_number_efb()), never clamped; the verification limits are labelled in words (QA1-001, 010, 011).
* Fixed (QA1-004 … 006): no serious or critical axe issue on Settings › Responses, Captchas, Email, the Email Template
  designer and an open entry (labels, aria-current instead of aria-selected, decorative preview images, contrast).
* Fixed (QA1-007, 008, 026): the block's editor script comes from block.json (editorScript, editor.asset.php) with its
  text domain, so its words are translated; the shortcode is left to right; the stylesheet reaches the editor once.
* Fixed (QA1-009, 020, 028): the entry viewer is a full-width sheet on a phone; a reloaded entries URL keeps the list and
  its &efbq= filters; efb_admin_date_efb() writes the admin's dates in the site's digits.
* Fixed (QA1-012): Versions › Compare normalises types (1 / true / "1"), ignores EfbVersion and amount, names changes
  in words.
* Fixed (QA1-013, FR): a lapsed Pro site shows its "Pro paused" card, not the plan picker; an update from before 4.4.0
  ends the first-run e-mail check.
* Fixed (QA1-002, 003, 016 … 019, 022, 024, 025, 027, 029): the builder's fields are tab stops that open with Enter, with
  a "Skip to the form" link; the shared dialog manages focus (Esc, trap, return); the Jalali / Hijri tiles add Date
  (advanced) with that calendar; help "?" and doc links are real links (efb_help_link_efb()) and a topic without a page
  has no Help; the auto-save offer only on the forms list and the template chooser; one phrase per template title and
  per "deleted" message; _n() in the CAPTCHA notice; the visitor's confirmation e-mail headline; text-free Panel
  artwork; stacked plan cards on a phone; the save dialog's shortcode panel is not clipped.
* Fixed (QA1-015, I18N-05): the Pro box lists Pro-only features of the registry; the Pro price comes from the server
  (Builder_Api::pro_price(), efb_var.pro_price, filter efb_pro_price, option emsfb_pro_price; Toman on fa_IR) and the
  phrase "%s/year" keeps a placeholder.
* Fixed (QA1-023): the e-mail template names the plugin's address {efb_plugin_url} (resolved when sending and drawing);
  the update migrates stored addresses of any host once.
* Fixed (QA5-002): the builder sends base_hash with Save (update_form_Emsfb); a form saved elsewhere since it was opened
  answers stale_hash (nothing written) and the builder asks "Overwrite" (overwrite=1) or "Reload".
* Fixed (QA3-014): priced choices and totals use Payments\Money::format() / efbPayCoreEfb.format() like the payment
  summary. Settings › Payments: "Move every form back" (REST rollback-all) and the server's reason when a Move back
  is refused. capabilities.payments.migration.backup = "the form before the latest move".
* Fixed: "Unlock D&D File Upload" (the feature name was escaped twice); "1 entry will be removed".
* Fixed (FX-PUB, QA-2): the visitor runtime. A Jalali / Hijri date field whose add-on folder is missing draws the
  SPLIT §4.1 notice and is not required (addNewElement_efb() returned the whole-form wait card as a string: stray
  "<", ReferenceError, Send dead); efbBuilderApi.newItems('pdate' / 'ardate') and Builder_Api::template_addon() answer
  addon_required without the add-on (QA2-001). The mobile field starts on the site's country
  (Formbuilder::mobile_country_efb()) and a refused number stops the step (QA2-002). Persian / Arabic digits typed or
  pasted into a Number field are written as 0-9 (QA2-003). The multiselect is a button + listbox with the keyboard
  (bootstrap-select.min-efb.js), the stars and Yes / No are radio groups in the Tab order (QA2-004, QA2-005). A failed
  send that is not the visitor's offers "Try again" and resends when back online (QA2-006). After a Conditional Logic
  jump, Next on an empty required field focuses it; a jump applied during the Next check no longer reports the step it
  lands on (QA2-007, QA5-014). The same form twice on a page keeps one copy (QA2-008). Elementor / WPBakery print
  nothing for a draft (QA2-009). Google's published reCAPTCHA test secret skips the hostname check
  (efb_captcha_check_hostname, QA2-010). A CAPTCHA whose script cannot load says so (captchaNoLoad, QA2-011). RTL
  Previous / Next order and arrows (QA2-012). The code finder: Enter, a wrong code keeps the box, reply dates in words
  (QA2-014). E-mails: no trailing comma, terms links, checkbox choices on one row (QA2-015); "1 place left" and no
  stale line over a full form, left_text in forms/gate/state (QA2-016); the page-builder placeholder's mojibake
  (QA2-017); the designed template's direction "auto" and <bdi> codes (QA2-018); no weekly-report option reads and no
  response-viewer CSS on visitor pages (QA2-019); repeater rows named in the error summary (QA2-020).
* Fixed (FX-PUB): a refused file type lists the allowed types (fileTypeNotAllowed); an upload over post_max_size is
  answered "too large" with wp_max_upload_size() (QA4-008); no "Undefined property show_icon …" for 4.3.1-shape forms
  (QA4-010); with the Conditional Logic add-on off a field targeted by a rule is optional (Split::unrequire_absent());
  insertItems(newItems('steps')) adds a third step; a new File field takes all formats and the terms field links the
  site's privacy policy page (efb_var.privacy_url).

* Changed (PC-01): Plugin Check on the release zip: 282 errors and 1,791 warnings before, 5 errors after (each with a written waiver: docs/release/plugin-check-waivers.md). Translatable strings with placeholders carry translator comments and number them; output is escaped (the notices' inline scripts through wp_print_inline_script_tag()); IN (...) lists are one placeholder per value and tables %i; wp_parse_url, wp_delete_file, wp_mkdir_p, wp_is_writable and gmdate replace the PHP functions; the streaming writers (XLSX, CSV export, the upload scan) are annotated. Unused files removed: includes/class-Emsfb-webhook.php (a test route), class-Emsfb-requirement.php, integrate-wpb.php and five images.
* Fixed: an e-mail template or HTML field with a style url() pointing to a host made the save fail on PHP 8 (validate_url_efb() read a global that was never set). The add-on server's error sentence showed "%s" instead of the server and the code.
* Changed (SEC-02): the Panel's entry charts use the plugin's Chart.js (no Google Charts), and Create and the Panel read the country list (js/wp/countries.js, fetched with the other lists by bin/fetch-public-assets.sh) and the province lists from the plugin.
* Security (SEC-05): the option emsfb_settings (a copy of the settings row) holds each secret as "••••••" and is no longer autoloaded; every writer goes through Emsfb::settings_option_efb(). The settings row itself is unchanged (see docs/feature-gaps/BUGS-FOUND.fa.md, B6).
* Fixed (BUGS-FOUND 214): a gateway's own currency exponent (efb_currency_exponent with the gateway) applies to the display, the refund boxes, e-mails, messages and the page's amounts (Money::format() takes the gateway; Registry::public_info()['exponents']; payment-core-efb.js quote() ctx.exponents).
* Developers (B6): contract logic 1.1 (min 1) in efb_addon_contract_versions(); count_gte / count_lte kept by the logic save and Builder_Api::LOGIC_COMPARES (core reads them as gte / lte); efb:upload on document (detail {form_id, field_id, state, count}) when a file finishes, fails or is removed; efbFunction::send_email_state_new() passes the 8th argument (content type); the 12-hour emsfb_tables_ok check records the statistics table and the form status column (a form view asks neither).
* Fixed: the Pro gem after a field setting's label no longer covers the label (RTL and LTR); Settings › Privacy's descriptions are the size of the other descriptions; the survey template's labels and the answers of several admin and REST routes are translatable (PUB-03).

* New (LIFE-01): Settings › Privacy › "Delete all data when the plugin is deleted" (off by default). Deleting the plugin from the Plugins screen always removes its scheduled events, transients and temporary preview drafts; with the switch on it also removes the plugin's tables, options, private upload folder, the Media Library files of entries, its post and user meta, capabilities and roles. On a network each site decides for itself; user meta goes once no site keeps its data. Deactivating removes every scheduled event of the plugin and its add-ons (four named ones before) and deletes nothing else. Developers: uninstall.php, Emsfb\Lifecycle (includes/class-Emsfb-lifecycle.php), setting prv_delete_on_uninstall (registry setting:privacy_site).
* Security (SEC-04 follow-up): password answers stored before 4.4.0 (password fields, the register and login forms' password rows, and their edits in the entries' history) are replaced by the same mask (••••) once, after the update, in the background (WP-Cron, slices of 2,000 entry ids, an 8-second budget per run, continued from an administrator's screen when WP-Cron does not run). Until it has reached an entry, the CSV and Excel exports mask those answers themselves. The result is kept in the option emsfb_password_scrub and written once to the PHP error log. 1,000,000 entries on MySQL 8.4: three runs.
* Changed (FR-01): the first-run plan chooser says what each plan gets, as the add-on catalogue gives it: Free lists its free add-ons; Free Plus lists payments (Stripe, PayPal and other gateways) and conditional logic, calculations and CAPTCHA as its free add-ons and the small "Powered by Easy Form Builder" link; only the Pro add-ons are locked; Pro lists every add-on and Human Shield. One badge (Recommended); readable colours (at least 4.5:1) and a named Close button.
* Fixed (BUG-03): a field settings edit reaches the form within 150 ms on any form (on a form with a country list it took about 2 s, behind a busy overlay); Settings › Localization's inputs have their own ids (efbLoc_<key>; a phrase key could collide with another id of the screen) and names; the global search shows dates in the site's format and digits like the entries list, and a partial search works on SQLite (WordPress Playground).
* i18n (PUB-03): the ready-made form templates' texts (labels, help texts, step titles, headings, choices) are 220 phrases of the phrase list (includes/admin/template-phrases-efb.php, context "form template", efb_var.text on the Create screen), so a form made from a template follows the site's language once translated; typos in the templates fixed. The builder's Calculation tile and the e-mail subject box use phrases.
* Changed (UPG-01): the 4.4.0 schema update changes emsfb_msg_ in two statements instead of five: the eight new columns with ALGORITHM=INSTANT (no table copy), then the six keys together; a server without INSTANT gets one combined ALTER. 1,000,000 entries: 28.3 s → 5.9 s on MySQL 8.4, 6.2 s on MariaDB 10.11 (Install::upgrade_msg_table()).
* Changed (COMP-01): on WordPress older than 6.3 (a copy of 4.4.0 on a site that was not updated) the plugin loads nothing and shows "Easy Form Builder is paused" with both versions and an Update WordPress button; forms, entries and settings are kept. mb_chr(), mb_ord() and utf8_encode() are no longer called (mbstring is optional; WordPress polyfills them only from 7.1 / 6.9). Removed the workarounds for WordPress before 6.3 (block registration, CAPTCHA script loading, Cache_Compat); object-cache group flushes only where the cache supports them (wp_cache_supports).
* New: a form made by an assistant (AutoPilot) or an import can be a draft: visitors do not see it (its shortcode, block and widgets show nothing), administrators see it with a notice so they can try it. Publish it with the Publish button in the forms list.
* Fix: on a phone, the form builder's field settings panel takes the whole width (it was a narrow strip and the payment field's settings did not fit), and Settings uses the full width of the screen on every tab (texts and the "Forms moved" list wrapped word by word).
* Fix: the form builder draws a form made elsewhere (an import or an assistant) whose settings have no button texts, icons or colours, and its settings panels open; it uses the values of a new form, and the form keeps them when you save it.
* Fix: in the form builder's payment field settings, the "Gateway settings and keys" link has a line of its own (it sat beside the next field's label).
* Security (QA4-002): site-wide settings, add-ons, Development Mode, the uploads cleanup, the e-mail check and onboarding recipient, and the Telegram, Google Sheets and Auto-Populate API settings need `manage_options` (`efbFunction::user_permission_efb_site_settings()`); the `Emsfb` capability alone keeps forms and entries (and, by owner decision, the plan). `remove_addons_Emsfb` accepts only an add-on code of `Addon_Catalog` (it set any settings key to 0). Who may do what: docs/EFB-CORE-KNOWLEDGE-BASE.en.md.
* Security (QA4-004, owner decision 13): the upload token is required by default (`emsfb_upload_require_token`, filter false for the 4.3.1 rule); recordings and the single-file path send it. Tools › Site Health test `efb_private_uploads` fetches a canary file from `uploads/efb-private`: critical when it is served, with `Uploads::nginx_rule()`.
* Fixed: a form with a file, recording or drag-and-drop field is sent again from a page that was opened before the update, or whose scripts a cache, an optimiser or a CDN still has (all of them; the scripts of two versions do not work together). Such a script knows no upload token and sends back only the file's address, so for it `forms/file/upload` puts the same token in the fragment of `file.url` (`Upload_Guard::answer()`), and the submit takes it out again before anything reads the row (`Upload_Guard::take_tokens()`); the check itself (form, field, session, expiry, not in another entry) is unchanged. A script that keeps `ut` itself says so with the post field `ut=1` (new-efb.js) and gets the plain address as before. A file that was attached before the update has no token: the refusal names the field, and attaching it again in the open page works. Test: `tests/test-upload-old-page-http.php`.
* Fixed (QA4-001, QA4-011, QA4-012): with "Delete all data when the plugin is deleted" the visitors' uploads of the default storage (`uploads/<y>/<m>/efb-PLG-*`, `efb-rec-*`, the files the entries name) and the `emsfb_pending_uploads` ledger go too; a role is never removed (only the `Emsfb*` capabilities); the plugin's row on the Plugins screen says whether deleting keeps or deletes the data.
* Fixed (QA4-005): an add-on whose files are gone after an update is "missing / Install", not "Update … to keep using it" (`Addon_Catalog::files_present()`).
* Fixed (QA4-006): below WordPress 6.3 (paused) the shortcodes and the block render nothing and the plugin's screens show the pause message instead of WordPress' 403; the activation's file check no longer fatals in WP-Cron.
* Fixed (QA4-007): the conversion rate is never above 100 % ("—" when submissions exceed views after the statistics backfill, `Entries::conversion_rate()`).
* Changed (QA4-009, QA-5): the rating invitation asks after a week and three entries, never while add-ons must be reinstalled or for three days after an update (`emsfb_updated_at`), never on the first visit, in the builder or over the AI assistant's dock.
* Fixed (QA3-002): an outdated add-on updates from the Add-ons page (card "Update"): `Emsfb\Addon_Installer` unzips into a staging folder, swaps the folder in one rename (rolled back on failure) and invalidates OPcache; failures are reported; Remove deletes the add-on's files. The recovery uses the same path.
* Fixed (QA3-007, QA1-014): the add-on catalogue script's address has no port (a 404 Chrome blocked), loads async, and the page shows the catalogue built from `Addon_Catalog` (all add-ons, incl. PAY00, CAPTCHA, Persia Payment, Visitor Country) within about a second when the server is away (it waited about 30 s); the card grid stays even.
* Fixed (QA3-004, QA3-006): the Pro card's title is readable (1.02:1 before) and the Telegram screen without Pro shows it (it was blank). Human Shield (Pro) shows the Pro card on other plans; Address search leaves the menu on Free.
* Changed (QA5-001): `Form_Package::delete($form_id, $token, $force = false)` refuses with 409 `package_form_in_use` a form changed since its import, published or with entries, unless `$force`.
* Developers: 19 methods without a caller removed to keep the core size budget (none used by an add-on, Data Tools or the AI plugin).
* Developers: form package 1.2: Form_Package::read() / update() (form.update: patches to a saved form with base_hash, through the builder's own save path; refusals stale_hash, unknown_field, addon_required, plan_required; REST Emsfb/v1/admin/forms/{id}/package and /update for the plugin's admins, cookie + nonce or an application password), import() name_policy (keep | suffix | fail) and status (draft), publish() / set_status() (REST /publish, /status), action efb_form_status_changed; efb:form-saved and the efb_form_saved / efb_form_created hooks carry the save warnings; field_templates_efb() answers addon_required for an add-on's field while the add-on is not active (as efbBuilderApi.newItems()); capabilities.payment_gateways lists every gateway with installed / active / plan / addon; capabilities.save_events, form_update, form_status; EMSFB_PLUGIN_VERSION and the registry say 4.4.0 (the registry said 4.3.1). No database change (a draft is the existing emsfb_form.status column = 2).
* Changed (Conditional Logic): a jump that moves the visitor forward (for example from step 2 to step 4) because of their answers skips the steps in between: their fields are no longer required, checked, priced or stored, and Previous goes back over them. If the visitor goes back and chooses differently, those steps are asked again. A payment form whose payment field is on a skipped step takes no payment. The server applies the same rule to the answers it receives.
* Changed (payment gateways are add-ons): the Stripe, PayPal and Persia Pay code left the plugin for their add-ons. Their field settings in the builder, their keys (each add-on has its own settings page; Settings › Payments links to it; the keys moved there once, automatically, encrypted), their server-side pricing and their payments pages are the add-ons'. A site whose add-on is older than this version shows "Update … to keep using it with this version." instead of taking a payment; nothing is charged twice.
* New: the Stripe, PayPal and Persia Pay (ZarinPal) add-ons each add a payment field on the payment framework (Stripe Checkout, PayPal, ZarinPal: pay, retry, receipts, refunds from the Payments screen). Forms that used the older fields are moved to them one by one, automatically: the same amounts, earlier entries and receipts as they were. Settings › Payments lists the moved forms, with "Move back" (the form exactly as before) and "Move now". Subscription forms stay on the older field.
* Developers: the legacy_gateway contract is 2.2 and deprecated (removed in version 5.0); an older add-on calling the old members gets _doing_it_wrong() and a clear answer, never a fatal error. Filters efb_legacy_gateway_target, efb_legacy_gateway_seed, efb_legacy_gateway_same_amount, efb_legacy_migration_auto; REST Emsfb/v1/payments/legacy-migration (administrators); capabilities.legacy_gateways for AutoPilot; readiness code pay_addon_update.
* Fix: Persia Pay no longer changes the time zone of the whole request; the Stripe payments table is created by the Stripe add-on on its first request (a site that never opened its payments page had none) and is never dropped.
* New: the form builder's preview checks the fields as the published form does (the form's "Check fields" timing, the message under the field, the error summary on Next / Send).
* Fix: an Iran or Saudi address made by AutoPilot loads its province list on the page (a text box when the list cannot load) and its answer is accepted; such a form could not be sent before.
* Fix: on right-to-left sites, untranslated English sentences (the "Needs the … add-on" notice, Payments › Gateway settings, the builder's help texts, the "Address search" screen) keep their full stop at the end and start on the right.
* Fix: on a phone, the form builder's field settings open on screen (they opened far below the page).
* Changed: a new Email field now sends the visitor a confirmation e-mail to the address they type, by default (the form's first e-mail field; turn it off with the field's "Enable email notifications" switch). Forms you already saved keep their setting. The switch no longer refuses to turn on before mail delivery is confirmed; it shows the delivery check as a hint instead.
* Fix: forms made from a template lost the accessibility defaults of a new form when the builder reopened them.
* Developers: a reply stored through the portal core contract (F20-core, inert without its separate add-on) gets a complete notification e-mail (its sentences were empty).
* Fix: PHP warnings on booking forms, on forms made through the builder API, and on account recovery requests.
* Fix: two settings saved at the same moment (for example a CAPTCHA add-on's page and the plugin's own settings, or an add-on install) no longer undo each other's change.
* Fix: the Address & Postal add-on's "Address search" page shows only its own messages, like the CAPTCHA add-ons' pages (developers: efb_addon_screen_own_notices() for any add-on settings page).
* Fix: a message from the server about a field (for example "already used") no longer disappears a moment later when the visitor had just typed in that field.
* Developers: a form package's dropped[] entry for a setting of an add-on that is not active now has code addon_inactive like the other entries (reason is kept).
* Fix: a site whose licence the server ended (or does not know) no longer gets Pro back while the licence server cannot be reached; the outage grace period only keeps an active licence on.
* Changed: three files no page used are gone from the plugin package (an old copy of jQuery and two PNG flag images; the phone field uses the WebP flags): about 340 KB smaller.
* Fix: a ticket closed in the entries viewer stays closed: a reply, opening the entry again or "Mark as read" no longer reopen it (the Closed tab lists it); a visitor's reply on a read or closed entry shows as a new reply, also in the admin menu's count; a pending payment keeps its state.
* Fix: a CAPTCHA add-on's settings page shows only its own messages, not the plugin's other notices.
* Changed: the Address & Postal add-on keeps its "Address search" settings with the plugin's other settings (moved once, automatically).
* Developers: customer portal core contract v1 (`EMSFB_PORTAL_API`, `efb_portal_*()` functions, `efb_entry_stored` and related actions) for a separate portal add-on; it does nothing until that add-on is active. A private owner index lets a visitor's e-mail or phone find their own entries (built in the background, off until the add-on turns it on). Database version 1.12.
* Fix: the verification code e-mail keeps punctuation in place when an untranslated sentence appears in a right-to-left template.
* Fix: a form whose Conditional Logic rules came from an assistant (AutoPilot), an import or form.update, without the builder's logic switch, now shows and hides its fields in the browser too (only the server applied the rules).
* Security: the e-mail debug log (EMSFB_EMAIL_DEBUG, for support only) is written to the private uploads folder (uploads/efb-private/logs/, under a name no one can guess) instead of wp-content/efb-email-debug.log, which most servers serve to anyone; the old file is removed on the next debug write, and debug.log gets the recipients masked and no subject.
* Fix: the Send, Next and Previous labels (and the confirmation code's Copy button) stay readable whatever colours a form was given: a label colour with less than 4.5:1 against its button is drawn white or near-black on the page (an old or imported form could show grey text on a dark blue button). The form keeps its colours in the builder.
* Fix: a signature drawn with the mouse or a finger is saved as drawn, no longer squeezed (the pad's pixels follow its size on the page, sharp on high-density screens), and two signature fields on one page each keep their own drawing. Signatures saved before are unchanged.
* Fix: answers the form gives visitors are in the site's language: an invalid e-mail on the password recovery form, a reply to a confirmation code that cannot be found, a form that no longer exists, and an upload that failed (they were fixed English sentences such as "Track not found" or "Invalid JSON response from server").
* Fix: the Help buttons of the add-ons open that add-on's own guide in your language, or are not shown while it has none (they opened the documentation index); the builder's help for Conditional Logic and the map's points opens its guide; a card's Help no longer opens two tabs.
* Fix: in the form builder (from 992 px wide) a field's settings panel opens below the toolbar, beside the canvas, so Save, Undo and Preview stay on the screen while you edit; its head says "Done" and has a named Close button, Esc closes it and returns you to the field. Right-to-left screens get it on the right.
* Changed: Easy Form Builder's screens show one notice at a time, the most important; the others wait behind a "Notices" bell in the plugin's header (with their number), and none is shown above the form builder. Every notice has "Remind me in 7 days". Payment setup problems are a badge on each form in the forms list and a summary on Payments, no longer a red notice on every screen; red is kept for payments that fail now.
* Changed: the Data Tools card waits until the site has a form.
* Developers: Emsfb\Notices::add( $id, array( 'render' => callable, 'priority' => int|callable, 'severity' => 'error'|'warning'|'info'|'success', 'screens' => 'efb'|'admin'|callable, 'snooze' => bool ) ) registers a notice with the manager; the plugin's and its add-ons' callbacks registered straight on admin_notices are taken in too.
* Fix (accessibility): the plugin's admin screens meet WCAG 2.1 AA contrast (darker muted text, palette labels, codes, links and pink text; the public form is unchanged), its images have text alternatives, icon-only links and buttons have names, and lists no longer hold a stray line element.
* Changed: Settings › Captchas links to the Human Shield add-on's settings while it is on (its screen links back).
* Developers: Emsfb\Addon_Catalog::screen_header() and ::save_bar() draw the header (back link, title, actions, the add-on's Help, a description) and the sticky save bar of an add-on's settings screen in the plugin's screen form.
* Security: the answer to a password field of an ordinary form is used to check it and is never stored, e-mailed, exported or sent to integrations: entries, e-mails and exports show •••• instead (owner decision). Registration and login forms work as before. Notification e-mails of older entries mask it too.
* Faster form pages: a page with a form reads the add-on, privacy and SMS options in one database query instead of about twenty (a simple form page went from about 33 queries of the plugin to 12 on a site without an object cache).
* Faster pages: what the plugin and its add-ons read on every request comes in one database query, on wp-admin's screens too. On a site without an object cache a page without a form costs one query at most (14 with every add-on on before, 3 in 4.3.1), a page with a simple form about 4 (21 before) and wp-admin > Pages about 5 (41 before). Human Shield looks at its tables where it uses them, not on every page, and makes a removed one again there. The menu counts the new messages in the database instead of loading them. PHP translates only the phrases a request shows (all 3,900 before, once for each caller), and works out the add-on list and a page's own scripts once: about 15 ms less for a form page and 60 ms less for a wp-admin screen on the test machine. For developers: a phrase of `text_efb()` is a function now (`"key" => static fn() => esc_html__(...)`), called when it is asked for; the older form still works. Test: `tests/test-request-queries-wp.php`.
* Fixed: no PHP notice about translations loaded too early with a theme that schedules an event in its functions.php (such as Woostify) on a site in another language than English.
* Faster form pages: the response viewer (about 124 KB of JavaScript: the conversation, replies, PDF and CSV) loads only on the confirmation code finder and a response page, not on every form page; the form's settings are printed in the page once instead of twice (and once per form, not once per form for each form before it, on a page with several forms). A simple form page now loads about 159 KB of JavaScript (gzipped, jQuery included; was about 194 KB).
* Developers: the form page's scripts and styles load their minified twin (x.min.js / x.min.css next to x.js / x.css, made by the release build) when it is there and not older than the source, unless SCRIPT_DEBUG is on (_Public::asset_efb()); the version of each file is its time, so caches never keep an older copy. ajax_object_efm.ajax_value is "@vf" on a form page (core-efb.js reads the last of ajax_value_forms).
* Privacy: the response box's fonts, the province and city lists of address fields and the poll results chart come from the plugin itself (bundled when the release is built) instead of Google Fonts and jsDelivr, so visitors' addresses are not sent there and province lists work where those services are blocked. A PDF of a response is printed with the system's fonts (it used to load Google Fonts). A custom font address set in Settings › Response box is still loaded from where you put it.
* Fix: a file uploaded to a site whose uploads address starts with www. is accepted when the visitor opened the site without www (the check looked for "wwww.").
* Developers: EmsfbEmailHandler::send_email_state_new() takes the e-mail's content type as an eighth argument (traking_link, message_link or just_message); a state given as a string is no longer read as a list (its third letter was taken as the type). EmsfbEmailHandler::content_type_for_state().

* New: Localized names. Adding a Name field asks for its format: one field, first and last name, with a title (Mr, Mrs, Dr … in the site's language), with a middle name, or the four- and three-part Arabic names (with father's and grandfather's name). New name fields accept letters of any language, spaces, hyphens, apostrophes and the zero-width non-joiner, and refuse digits ("Letters only", per field).
* New: Address formats. Adding an Address asks for the country's layout: Iran (province, city, street, alley, plaque, floor, unit, 10-digit postal code), Saudi National Address (building number, street, district, region, city, postal code, additional number, short address; optionally "the short address or the full address"), United Arab Emirates (with Makani and P.O. Box), Egypt, United States, United Kingdom, Canada, Germany, Japan, Türkiye, or International. The site's language suggests one, and "Always use this" remembers your choice.
* New: In those addresses Persian and Arabic digits are accepted and stored as Latin digits, postal codes are checked and stored in the country's shape (1234567890, SW1A 1AA, K1A 0B1, 20500-0003, 100-0001), the city list follows the chosen province (a text box takes its place if the list cannot load), and every part gets the right browser autofill. The parts of a name or address are announced as one group to screen readers.
* New: Entries, the entries CSV, the PDF and notification e-mails show each name and address as one line in its country's order, besides its parts.
* New: Address search (Address & Postal add-on, Free Plus and Pro): a "Find address" button in an address fills its parts from OpenStreetMap, and a postal code fills the city; searches go through your site by default (cached, limited, nothing logged), never while typing; Easy Form Builder → Address search chooses through this site, from the visitor's browser, or off, and the service address.
* Fix: first and last name fields told browsers "autofill off"; they now say given-name / family-name, so browsers fill them.
* Fix: saving the settings no longer reports success (and caches the new values for half an hour) when the database refused the write.
* Developers: efb_address_display() / efb_name_display() / efb_name_address_groups() and window.EFBNameAddr (display contract version 1: docs/name-address/display-contract.en.md); the field keys cmp_grp, cmp_kind, name_format, name_part, name_strict, addr_scheme, addr_part, addr_cascade, addr_lookup, addr_req_mode; efbBuilderApi.newItems('name'|'address', {format|scheme}) and setNameAddress(); the filters efb_name_address_data, efb_geo_strict_lists, efb_addr_group_extra.

* Changed: Each CAPTCHA add-on (Cloudflare Turnstile, hCaptcha, ALTCHA, Question CAPTCHA, Friendly Captcha) has its own settings page. Settings › Captchas stays short: Google's keys, the reply box and — only while a CAPTCHA add-on is installed and active — a list with each add-on's status (Ready, Needs keys, Off for your plan) and a Settings button. With no CAPTCHA add-on there is nothing about them on the screen. Their settings are now kept with the plugin's other settings (keys still encrypted and never shown again); they move there once, automatically, and are not touched when you save the main Settings window.
* Developers: an add-on's CAPTCHA settings are the key captcha_<id> of the settings row, written only through set_setting_Emsfb() (Captcha\Admin::save() / import() / remove()); core draws the add-on's screen (admin.php?page=Emsfb_captcha&provider=<id>) from settings_schema(). docs/spam/captcha-contract.en.md.

* New: Accessible errors on every form. A field's error is written under it as text, is tied to the field for screen readers (aria-invalid, aria-describedby) and is read once; on phones it is words again (no more icon-only warning) and sits between the label and the field instead of over the label, right to left too.
* New: "Check fields when the visitor leaves a field" (Form settings, the default for new forms): no error while someone is still typing, the error when a changed field is left, gone as soon as it is right; Next / Send still check everything. Forms made before keep checking when a value changes.
* New: A list of problems at the top of the form after Next / Send (new forms), with links that take the keyboard to each field; a field the server refuses brings the visitor back to it with the same list.
* New: Keyboard and screen-reader focus follows the form: each step is announced ("Step 2 of 4"), the thank-you message gets the focus after sending, and a redirect after sending waits longer with a "Stay on this page" button.
* New: Browser autofill for every field type (name, e-mail, phone, address, country / state / city lists, amounts), and a "Browser autofill" choice per field. Older forms keep "off" on plain text fields.
* New: "Warn visitors who leave a half-filled form" (Form settings; on for new forms of several steps).
* Changed: the mobile field is a phone input (type tel), the required star is no longer read aloud, choice groups are named by their label, and Windows high contrast, "more contrast" and "reduce motion" are respected.
* Fix: on right-to-left sites labels sit on the right even when their text is English; the repeater group's help text is no longer indented; the form versions dialog shows dates in your calendar and digits; lists in the entries screen (spam reasons, addresses) are joined the language's way.
* Developers: window.EFBInline (inline validation and the error summary for any page, contract version 1: docs/a11y/inline-validation-contract.en.md) with efb_inline_api() / efb_inline_error(); efb_form_defaults_efb(); efbBuilderApi.setAutocomplete(); the event efb:submit-result.

* New: Pro renewal reminder: seven days before your Pro subscription ends, your own site tells you, with a short notice on the plugin's screens and the WordPress dashboard (administrators only) and one e-mail sent by the site, that says what stays safe and what pauses if it lapses. "Already renewed? Check again" confirms a renewal at once. After the end, one "Pro features are paused" e-mail. It needs the expiry date from the licence server, so it starts when the server sends it; nothing is shown on Persian (fa_IR) sites, on Free and Free Plus, or with automatic renewal. Settings › General shows "Pro is active until …" and the switch "Email me before my Pro subscription ends".
* Fix: the message shown when Pro is off said "Your activation code has expired!" for every cause; it now says why (the subscription ended, the code was made for another domain, or the licence could not be confirmed for a while).
* Security: renew links (the notice, the add-on pages, the licence e-mails) no longer contain your activation code.
* Fix: a translation with an apostrophe in the "Pro is off" card no longer stops the plugin's admin pages from loading.

* Fix: a paid form whose amount comes from a calculation is never charged without that part: when the calculation engine is not available the payment is refused before the payment page opens (pay_calc_unavailable), and the payment readiness says why.
* Fix: saving a form on a site where an add-on it uses is not active keeps that add-on's settings (formulas, number format, typed-signature mode, postal format, booking dates) instead of removing them; the save answer says which were kept (addon_keys_kept).
* Changed: number format, steps and decimals, two-handle sliders, calculated fields, calculation values on choices and a calculated amount to pay are now the Numbers & Calculations add-on (Free Plus and Pro). Sites that use them get the add-on installed automatically on update (a Free site that already used them keeps them). Without it, a number is the plain number box (Persian and Arabic digits are still read) and a calculated field shows a short notice; the form still sends, and its settings are kept.
* Changed: signing by typing the name (the e-signature field's "Draw or type") is now the Typed Signature add-on (Free Plus and Pro), with its fonts. Without it every signature is drawn; signatures already typed still show the name.
* Changed: the postal-code formats of 18 countries and the map field (Location Picker) are now the Address & Postal add-on, which every plan can install. It ships Leaflet itself (no request to unpkg.com any more). Without it a postal code is a plain text box and the map shows a short notice; the form still sends, and stored map answers still show.
* Changed: editing booking forms (a choice's end date and number of places, the Booking form template) is now the Booking add-on (Pro). Booking forms already on a site keep working without it: an expired choice is still refused and places are still counted.
* Changed: importing forms from Contact Form 7 now lives in the free plugin Easy Form Builder Data Tools (with form export and import, other form plugins and backups); the forms panel offers to install it.
* Fix: a site whose Easy Form Builder tables were removed while the plugin stays active gets them back once, instead of a database error on every page.
* New: the Visitor Country add-on (Free Plus and Pro) fills a hidden field with the visitor's country ({geo:country}, {geo:country_name}) when the form is sent, with the service you choose (ipinfo.io or ip-api.com) and your own API key; the IP address is not stored by it, and the form shows a short notice. The "coming soon" entry is gone from the hidden field's list.
* Changed: the Stripe, PayPal and PersiaPay code now lives in their add-ons (core keeps a small versioned bridge). A form with one of these payment fields shows "Online payment for this form is not available right now" and is not sent while its add-on is missing or from an older version; nothing is charged.
* Developers: form package contract 1.1: import() returns an import_token, Form_Package::delete($form_id, $import_token) undoes an import, Form_Package::import_entries($form_id, $rows) stores entries through the submit's own rules (docs/form-package-contract.en.md).
* Changed: after the update, the forms are read once in the background (in batches, never while a page loads); the add-ons they use are switched on and downloaded, and the forms panel lists any form that still needs an add-on, with Install (or "See the plans"), "Try again" when the add-on server could not be reached, and a badge in the forms list. The page and the core are about 500 KB smaller.
* Fix: a required map or calculated field whose add-on is not active no longer stops visitors from sending the form (it shows its notice and is not required, on the page and on the server).
* Developers: one add-on catalogue (Emsfb\Addon_Catalog, filter efb_addon_catalog) for the add-on keys, plans, required files and the builder's mirror; efb_addon_contracts() reports the contracts core keeps for features that are add-ons; capabilities.split in efb_var.capabilities.
* New: Undo and Redo in the form builder (toolbar buttons, Ctrl/Cmd+Z, Ctrl/Cmd+Shift+Z): every change — a field added, moved, duplicated or deleted, a setting, an option, a step, the form settings, a change made by the AI assistant — can be taken back; the message names what was undone.
* New: Form versions: every save keeps a version of the form (who saved it and how). The Versions dialog in the builder shows them, lists the fields of a version, compares it with the form now and restores it (it opens unsaved, so you can look before saving, and Undo takes it back). Settings › General sets how many are kept (Free 3, Free Plus 10, Pro 50).
* New: Search the field list of the builder by name or by other words (for example "phone" finds Mobile and Phone, in any language), together with the categories; Enter adds the first field found.
* New: Keyboard shortcuts in the builder (Save, Undo, Redo, search, delete / duplicate / move the selected field, close the panel, preview) that also work with Persian and Arabic keyboards, with a "Keyboard shortcuts" dialog; the one-key shortcuts / and ? can be switched off.
* Developers: a stable form package API (export, validate, import a form; add-on settings travel with it through efb_form_export_extras / efb_form_import_extras; references follow new ids through efb_form_package_remap_ids): efb_form_package_api(), see docs/form-package-contract.en.md. Database version 1.11 (table emsfb_form_rev_); efbBuilderApi.history and efbBuilderApi.revisions.
* Fixed: The "an auto-saved version exists" question could appear over the builder a few seconds after it opened.
* New: Google reCAPTCHA per form, on every plan: the v2 checkbox, v2 invisible (checked when the visitor sends), v3 with a score, and v3 that shows the v2 checkbox in the same place when the score is low. Theme, size, badge position, language, alignment, the v3 action name and your own messages per form; reCAPTCHA can load from recaptcha.net where google.com is blocked.
* New: CAPTCHA add-ons (Free Plus and Pro): Cloudflare Turnstile, hCaptcha, ALTCHA (a proof of work in the visitor's browser, nothing sent to another company), a question or sum CAPTCHA (your own questions in each language), and Friendly Captcha. Each has its own settings in Settings › Captchas and its own options in the builder.
* Changed: hCaptcha and Cloudflare Turnstile are now add-ons (Free Plus and Pro). Your keys are kept and move into the add-on when you install it; until then those forms are protected by your Google reCAPTCHA (or by the hidden field and the minimum time) and administrators see a notice listing them.
* New: Many forms on one page, each with its own CAPTCHA service, work side by side: every widget has its own id and token, each service's script loads once, widgets load when they come into view (also in popups and tabs).
* Fixed: The CAPTCHA of login and registration forms was not checked on the server; it is now (switch: "Also check the CAPTCHA on login and registration"). Password recovery is limited to 5 requests an hour per address.
* New: The reply box of a tracked entry stops bots without bothering people: with "CAPTCHA in the response box" a visitor solves the check once and is not asked again for 30 minutes (each reply renews it); the signed-in sender of the entry and your staff are never asked; a hidden trap field and limits (5 replies per conversation in 10 minutes, 20 per address in an hour; adjustable, the per-address one can be turned off). Over a limit the visitor sees when they can send again, Send counts down and the typed text is kept.
* New: A form protected by invisible reCAPTCHA (v2 invisible or v3) also checks the CAPTCHA before it sends a verification code by SMS or e-mail, so bots cannot spend your SMS credit.
* New: Sites updated from an earlier version see "Turn on recommended protection" on the plugin's screens: one click turns on the hidden field and the 3-second minimum.
* Security: CAPTCHA and payment secret keys are no longer printed in the admin pages; key fields are write-only ("Saved, ends with …", Replace, Remove).
* Developers: CAPTCHA provider contract 2 (efb_register_captcha_providers, efb_captcha_providers, efb_captcha_active_for_form, efb_reply_rate_limits, efb_secret_setting_keys; window.EFBCaptcha.provider()); efb_captcha_api() lists every service; AutoPilot answers addon_required / plan_required for a CAPTCHA service; see docs/spam/captcha-contract.en.md.

* New: Payment framework for new gateway add-ons (Mollie, Payplug, Tap, Omise, PayTabs, Paymob, Xendit, coming as separate add-ons). The amount is always computed on the server (option prices, price fields, computed prices, a fixed amount and donations with suggested amounts); a payment is recorded only after the gateway confirms it, once, whether the confirmation comes from the gateway's webhook, the visitor's return or the background check.
* New: A customizable payment field: button colour, text and icon, the order of its parts, the summary, payment methods, texts per language, phone layout (Pro). A banner tells every visitor when a gateway is in test mode.
* New: Easy Form Builder → Payments: every payment with filters and totals, its event history, re-check, refund (when the gateway supports it), and the gateway settings. Keys are stored encrypted and never shown again.
* New: For payment forms, choose when each notification goes out (after payment, when the form is sent, or both); an entry waits as "pending payment" until the payment is confirmed.
* Fixed: The builder preview of a multi-step PayPal payment form stopped with an error and its buttons did not work.
* New: Mollie add-on (iDEAL | Wero, Bancontact, cards, PayPal and more) on the new payment framework: Mollie's hosted payment page, every payment checked with Mollie before it counts, refunds from the Payments screen, separate Test and Live keys.
* New: Payplug add-on (Cartes Bancaires, Visa, Mastercard, Bancontact, Oney instalments and more, euro only) on the new payment framework: Payplug's payment page or card fields inside the form with a choice of card brand, every payment checked with Payplug before it counts, refunds from the Payments screen, separate Test and Live keys.
* New: Tap Payments add-on (Gulf: mada, KNET, BENEFIT, cards and the methods of Tap's hosted page) on the payment framework; amounts in KWD, BHD and OMR with three decimals, refunds from the Payments screen.
* New: Omise add-on (Thailand: PromptPay) on the payment framework: the visitor scans a PromptPay QR code inside the form, with a countdown, "Save QR image" and "Get a new QR code"; every payment checked with Omise before it counts, signed webhooks, separate Test and Live keys.
* New: PayTabs add-on (Saudi Arabia, UAE, Egypt, Oman, Jordan, Iraq and global: cards, mada, STC Pay, Apple Pay, KNET, Meeza QR, valU and more) on the payment framework: the PayTabs page as a redirect or inside the form, the account region per Test and Live, signed notifications checked with PayTabs, refunds, three-decimal currencies.
* New: Paymob add-on (Egypt, Saudi Arabia, UAE, Oman, Pakistan: cards, Meeza, mobile wallets, kiosk, valU, mada, STC Pay, Apple Pay and more) on the payment framework: Paymob's Unified Checkout with the methods you map to your integration IDs, callbacks checked with your HMAC secret, refunds from the Payments screen, separate Test and Live keys.
* New: Xendit add-on (Indonesia, the Philippines, Thailand, Vietnam, Malaysia, Singapore: QRIS, GCash, Maya, OVO, DANA, virtual accounts, cards and more) on the payment framework: Xendit's hosted payment page with the channels you choose, every payment checked with Xendit before it counts, refunds from the Payments screen, separate Test and Live keys.
* Improved: Payment forms explain every problem: a field the gateway needs (for example the payer's e-mail for Tap, the wallet number for Paymob, the mobile number and address for Oney) is marked required and the message appears next to that field; declined, cancelled, expired or 3-D Secure payments, insufficient funds and an unreachable gateway each have their own message with what to do next; the builder shows red the problems that stop a form from taking payments (no keys, wrong currency, two payment fields …) and the gateway settings tell you when the gateway refused your keys or its webhooks.
* Improved: Tap's payment page opens in Arabic for Arabic visitors.
* Improved: The payer's e-mail sent to a gateway is the field you chose in the payment field or the form's confirmation e-mail field, never another e-mail field of the form. Mollie can take a payer e-mail (it sends bank transfer instructions there) and no longer lists methods it cannot start from a form (Klarna, in3, Riverty, Billie, Billink, Alma, vouchers).
* Fixed: Payplug Oney instalments follow Payplug's documented rules: Italian addresses are accepted and Monaco is no longer offered, the payment is sent as an authorization that is captured once Oney accepts, with the cart and shipping details Oney requires, and an e-mail address with "+" (which Oney refuses) is caught at the field before anything is sent. While Oney reviews a request, the visitor is told so.
* Improved: A payment form that cannot take payments yet (no gateway keys, the gateway add-on switched off, a currency the gateway does not take, a payer field the gateway needs …) still saves, but visitors see "Online payment for this form is not available right now" instead of the payment field, its Send button is disabled and nothing is stored. You see what is missing with a link to fix it: in the "Saved" dialog, on the form's page while logged in, as a "Payment setup incomplete" badge in the forms list and in a notice on Easy Form Builder's screens. Adding the keys later makes the form ready without saving it again.
* Developers: database version 1.5 (payment tables); hooks efb_register_payment_gateways, efb_payment_paid, efb_payment_status_changed and more; see docs/payments/PAY00-payment-framework.fa.md.
* New: Limit how many answers a form takes; when it is full visitors see your "full" message instead of the form, and deleting an answer frees its place. Optionally show "N places left". Two visitors can never take the last place, and a payment that fails or expires gives its place back.
* New: Open and close a form on a schedule (site time) with "not open yet" and "closed" messages; a page opened just before closing can still send for the minutes you allow.
* New: Limit answers per logged-in user, IP address, browser or e-mail address, ever or per day, week, month or year (Free Plus). The IP limit follows the form's privacy setting (anonymized, or not applied when the form stores no IP).
* New: Private forms can be limited to chosen user roles; administrators always pass.
* New: "Save and continue later": visitors save their answers and get a private link (copy or e-mail) that works for the days you choose; passwords, files, signatures and payment details are never saved (Pro).
* New: Partial answers: with the visitor's consent, answers left before sending appear in a "Partial" list with progress and a masked contact (Pro).
* New: Custom CSS for one form, applied only to that form and cleaned of anything that could load content from elsewhere.
* New: Show a form in a popup: [EMS_Form_Builder id=5 popup="1" popup_label="Register"] or the block's "Show as a popup" (Free Plus).
* Fixed: A shortcode with an extra attribute (for example popup="1") showed the wrong form.
* Developers: database version 1.6 (counter and draft tables); form keys lim_*, sched_*, allowed_roles, custom_css, draft_*, partial_*; REST forms/gate, forms/draft/*, forms/partial/save; efbBuilderApi.setFormSettings() and formGate(); see docs/autopilot-integration.md (F11).
* New: Accept each value only once (for example one registration per e-mail address or ID number) in a form; answers sent before you switch it on are checked too. Two visitors can never both use the same value, a payment that fails gives the value back, and deleting an answer frees it (Free Plus).
* New: Word limits, a maximum length for text areas and a live counter ("88 characters left") that screen readers hear only near the limit; Persian and Arabic digits in the counter.
* New: A custom pattern (regular expression) for text fields, checked as you type it in the builder with a test box; patterns that could freeze a page are refused (Free Plus).
* New: Allow or block e-mail domains (example.com, *.edu, name@example.com) (Free Plus).
* New: Read-only fields, prefix and suffix ("+98", "kg"), and the description above the field, while the field is in focus, or behind a "?" help button.
* New: Passwords: ask to type the password twice, a strength meter, a minimum strength (Free Plus) and a show-password button.
* New: Your own error message for each rule (Free Plus); the server now answers with the field's own "required" message too.
* Fixed: An e-mail or website field whose maximum length was left empty refused every answer on the server.
* Fixed: A text area counted each line break as three characters, and a too-short text field did not stop Next in the browser.
* Developers: database version 1.7 (unique-value table); field keys unique, wmin, wmax, counter, pattern_b64, email_domain_mode, email_domains, readonly, prefix, suffix, message_place, pw_*, msg_*; efbBuilderApi.setFieldRules(); error codes efb_field_<rule>; see docs/autopilot-integration.md (F03).
* New: "Confirm email": ask visitors to type their e-mail address twice; the two copies are compared in the page and on the server, pasting is allowed (all plans).
* New: Verify an e-mail address with a one-time code before the form is sent: a "Send code" button next to the field, a 6-digit code by e-mail through your e-mail template (no link in it), entered in one box that accepts Persian and Arabic digits and pasted text; the form cannot be sent with an address that was not verified, and changing the address asks for a new code (Free Plus).
* New: Verify a mobile number with an SMS code, sent through the WP SMS plugin (its gateway and settings) with the SMS add-on; codes fill in by themselves on Android Chrome and iPhone; choose the countries that may receive codes (Pro).
* New: Settings → Verification: which channels can send now, countries, code length and lifetime, daily budgets and limits, a test code, the last 24 hours' numbers; you get an e-mail when the daily budget is nearly used or when many codes are sent but few are entered (possible SMS fraud).
* Security: codes are random, kept only as one-way fingerprints, valid 5 minutes (SMS) or 10 minutes (e-mail), 5 tries, single use; limits per address or number, per visitor, per form and per day stop abuse such as mail bombing and SMS pumping; when a code cannot be sent (no WP SMS, e-mail sending off, a lower plan) the form refuses instead of skipping the check. Entries show "Verified by SMS / email".
* Fixed: Correcting a mobile number after typing a first valid one sent the first number with the form.
* Developers: database version 1.8 (verification table); field keys otp_enabled, otp_countries, otp_required_when, otp_btn_label, email_confirm_mode, email_retype_label, email_otp_*; REST verify/send and verify/check; request keys verifications and email_confirms; efbBuilderApi.setVerification(); filters efb_verify_providers (a sender interface for add-ons), efb_verify_limit, efb_verify_plan; see docs/autopilot-integration.md (F02).
* New: "Date (advanced)" field: one date field for the Gregorian, Persian (Jalali) and Hijri (Umm al-Qura and tabular) calendars, plus Buddhist, ROC and Japanese; visitors type the date (Persian and Arabic digits work) or pick it in an accessible calendar (full keyboard, right to left, a bottom sheet on phones), and may switch calendars without losing the date.
* New: Date limits: earliest and latest date (fixed, days from today, or another date field), closed weekdays and dates, only some dates, holiday lists, minimum and maximum age, a time with steps and opening hours, a stay (check-in and check-out, nights or days) or several dates; "today" follows the site's time zone and every rule is checked again on the server.
* New: Answers keep the date as YYYY-MM-DD plus the calendar the visitor used; e-mails, the response viewer, CSV and PDF show it in the site's calendar with the ISO date (Settings → "Date display for admins"); CSV gets a sortable ISO column.
* New: Conditional Logic for dates: day of the week, age at least / at most, within the next N days, nights of a stay, and before / after / between "today+N" (a date can change the price of a paid form).
* New: Upgrade an existing date, Persian date or Hijri date field to the advanced field from its settings, and go back; old fields keep working unchanged.
* Fixed: An English error sentence under a field on a right-to-left page started with its full stop.
* Developers: field type advdate (keys of docs/feature-gaps/reference/calendar-engine-contract.en.md); window.EFBCalendar; REST calendar/availability, calendar/convert, calendar/check and forms/{id}/schema; hooks efb_date_constraints, efb_date_availability, efb_date_availability_range, efb_date_before_commit, efb_date_after_commit, efb_date_commit_failed, efb_date_display_value, efb_message_deleted, efb_calendar_plan_rank, efb_calendar_default_for_locale; efbBuilderApi.setDateConfig(), upgradeDateField(), rollbackDateField(); see docs/autopilot-integration.md (F06).
* New: File fields can take several files (a maximum, a minimum and a total size), chosen at once or dropped one after another: each file has its own progress, can be removed or sent again, and the field says how many files and megabytes are left (Free Plus).
* New: Ask for a photo with the phone's front or back camera, and make photos smaller in the visitor's browser before they are sent, which also removes their location data (Free Plus).
* New: Keep a field's files in the Media Library (as private attachments, Free Plus) or in a private folder that is only reachable through WordPress: you open them from the entry, and the notification e-mail gets a download link that expires (Settings > Privacy).
* New: Attach the uploaded files to the admin notification e-mail, up to 10 MB in total (Pro).
* Improved: The files of one field are shown together in the entry, the e-mail and the CSV export (one cell, separated by " | "); images get a thumbnail.
* Security: A submitted file must have been uploaded into that form field by the same visitor (a signed upload token); another visitor's file, another form's file, a file of the media library or a file already used in an entry is refused. Upload names use a secure random generator and the upload allowance is counted atomically, per visitor and per address.
* Fixed: Recordings were never cleaned up when the form was not sent, and the browser's default file size limit was 8 MB while the server allowed 20 MB.
* Developers: field keys max_files, min_files, max_total_mb, capture, img_max_px, img_quality, file_store and form key email_attach; window.EFBUpload; efbBuilderApi.setUploadConfig(); REST files/signed; error codes efb_file_max_files, efb_file_min_files, efb_file_max_total, efb_file_not_owned; filters emsfb_upload_require_token, emsfb_upload_max_files_cap, emsfb_upload_quota_cap, emsfb_upload_ip_quota_limit, emsfb_private_upload_dir, emsfb_email_attach_max_bytes, efb_upload_plan_ok; see docs/autopilot-integration.md (F07).
* New: Hidden field: keeps a value the visitor never sees, from presets (UTM parameters, gclid / fbclid / msclkid, any address parameter or cookie, referrer, page address and title, post ID, IP address, the signed-in user, date and time, a unique ID) or your own text. It is stored with the entry, shown in the entry viewer, CSV and the owner's e-mail, and in the visitor's copy only when you choose. The server rebuilds every value it can know itself, so a visitor cannot change it.
* New: Smart tags {name:argument|fallback} in default values, placeholders, e-mail subjects, thank-you messages, confirmation messages and the redirect address, for example {get:utm_source|direct}, {user:display_name}, {date:Y-m-d}, {form:title}. An "Insert smart tag" list next to each box shows what each place accepts.
* New: Show an earlier answer in a later label, description, option or heading with {field:…} (Free Plus); it updates as the visitor types and is always shown as plain text.
* New: Prefill a field from the page address: give the field a prefill key (for example email) and link to the page with ?email=…; choose whether the visitor may still change it. Text, number, date, choices, Yes/No and rating fields can be filled; passwords and files never. The old iefb / vefb parameters are removed (they did not work).
* Security: Pages stay safe in page caches: values of a visitor or a signed-in user are filled in the browser and never written into the cached HTML; the signed-in user's login is no longer printed into form pages. Values in the redirect address are encoded and cannot change its host. Tags never read WordPress or login cookies.
* Fixed: {field_id} in an e-mail subject or redirect address gave the option's ID for radio buttons and checkboxes; it now gives the option's label ({field:id.value} gives its value). The redirect address lost {…} tags when it was saved.
* Fixed (Google Sheets add-on): An answer starting with =, +, - or @ was run as a formula in the sheet; it is now kept as text.
* Developers: field type hiddenField; field keys value, hdn_visitor_mail, prefill_key, prefill_lock (st_uses is computed on save); window.EFBSmart; efbBuilderApi.setHiddenField() and setPrefill(); capabilities.smart_tags and prefill in forms/{id}/schema; filter efb_smart_cookie_denied; see docs/autopilot-integration.md (F08).
* New: Add many options at once: paste one option per line (label|value) or pick a ready list (31 Iranian provinces, Arab states, US states, months, weekdays, satisfaction and agreement scales and more, in English, Persian and Arabic); a preview shows what will be added.
* New: A stored value for each option, separate from its label (for example "Tehran" shown, "IR-23" stored). E-mails, the entry viewer, CSV (choose label or value), Google Sheets, smart tags ({field:id.value}) and payments use it; answers sent before keep showing as before.
* New: Shuffle options for each visitor (the order stays the same while the visitor stays on the page; chosen options such as "None of the above" stay in place), an "Other" option with a text box, "Select all" for checkboxes, and a minimum and maximum number of choices for checkboxes; all of them are checked again on the server.
* New: Stock for each option (Pro): set how many times an option can be chosen; a sold-out option is disabled, hidden or marked "sold out", and "3 left" can be shown. Two visitors can never take the last place, a payment that fails or expires gives the place back, and deleting an entry frees it when you choose.
* New: Options from your site (Pro): published posts or pages, categories or tags, users (display names only) or a CSV file from the Media Library; the list is checked again when the form is sent.
* New: Ranking field (Free Plus): visitors put options in order by dragging, with up and down buttons or with the keyboard (Alt + arrow keys); screen readers hear each move. Ask for the top N only if you like.
* Fixed: A multiselect's minimum and maximum number of choices were checked only in the browser; the server now refuses an answer outside them.
* Fixed: A booking form rewrote the whole form on every submit (changes made by conditional logic could stick), counted places before the captcha and could sell the last place twice; booking messages ("this date has passed", "full") were in English on every site.
* Fixed: A text field in a booking form showed "Row not Found!" when the form was sent.
* Fixed: An option of another field could be sent for a radio or checkbox field and was stored.
* Fixed: An option label with & or ' could break the form's HTML; changing an option's ID twice lost the field's default choice.
* Changed: Contact Form 7 import: a free_text option becomes the field's "Other" option, and "Label|value" pipes become the option's stored value.
* Fixed (Google Sheets add-on): Only the last checked box of a checkbox field reached the sheet.
* Developers: database version 1.9 (stock table emsfb_stock_); option keys opt_value, op_lock, inv_cap; field keys op_random, op_other, op_other_label, op_other_max, op_select_all, minSelect, maxSelect (checkbox too), inv_on, inv_show, inv_left, inv_release, dyn_src, dyn_post_type, dyn_tax, dyn_term, dyn_role, dyn_orderby, dyn_order, dyn_limit, dyn_csv, rank_top, rank_touch; field type ranking; answer keys ov, other, ids (written by the server); error codes efb_choice_other, efb_choice_min, efb_choice_max, efb_choice_invalid, efb_choice_full, efb_choice_expired, efb_choice_ranking, efb_stock_unavailable; efbBuilderApi.setOptions() and setChoices(); filter efb_choices_plan; capabilities.choices in forms/{id}/schema; see docs/autopilot-integration.md (F05).
* New: Number fields can take a step (for example 0.5), a number of decimal places, negative and decimal minimum and maximum, a thousands separator, the decimal separator and digits of your language (Persian and Arabic digits are accepted while typing and shown if you choose), a prefix or suffix, or the form's currency. The number is formatted while the visitor types (the cursor stays where it was) and is stored as a plain number (1250000.5) that sorts and exports correctly; e-mails and the response viewer show it formatted.
* New: Calculation field (Free Plus): a result computed from other answers with + - * / ( ), round, min, max, if, sum, avg and more, for example ({price} + 50) * {qty}. It updates live and is announced to screen readers; the builder shows formula errors as you type. The server computes every result again, so a value changed in the browser is never stored. Choices can carry a calculation value (Free Plus).
* New: Range sliders with two handles (for example a budget from 10 to 50), with keyboard support (arrows, Page Up / Page Down) and right-to-left layouts.
* New: A calculation result can be the amount to pay on payment forms (Pro); it is computed on the server and a lowered amount in the request is refused.
* Fixed: Setting a minimum made a field required; a maximum like 9.5 was cut to 9 in the page; the builder refused number maximums above 524288 (for fields that use the new number settings).
* Developers: field keys num_step (the step of a number; "step" stays the form step), num_decimals, num_format, num_dec_sep, num_grp_sep, num_digits, num_prefix, num_suffix, num_currency, num_max_zero, range_mode; field type calc with formula, calc_show, calc_empty, calc_as_price (formula_err is written by the server); option key calc; answer keys disp (the display, written by the server), lo and hi (two-handle sliders); codes efb_num_nan, efb_num_dec, efb_num_step, efb_num_min, efb_num_max, efb_num_order, efb_calc_required, efb_calc_error; efbBuilderApi.setCalc() and validateFormula(); filter efb_calc_plan; capabilities.calc; one formula engine in PHP and JavaScript (\Emsfb\Calc, window.EFBCalc) with shared test vectors (docs/feature-gaps/reference/calc-test-vectors.json); see docs/autopilot-integration.md (F04).
* New: Repeater group: visitors add and remove rows of the same fields (for example one row per traveller with name, age and meal), with a minimum and maximum, the rows to show at start, a row title with its number ("Traveller {n}"), rows that fold to a summary, "Ask before removing a row", or a number of rows taken from another field. Each row is checked like any field, on the page and on the server ("Name in row 2 is required."). Keyboard and screen-reader friendly, right-to-left and phone layouts, row numbers in Persian / Arabic digits. A group of fields without repeating is Free Plus; repeating rows are Pro.
* New: Calculations per row and across rows: {price}*{qty} inside a row, sum({items.line}) or count({items}) outside it; the amount to pay can come from the rows and is computed on the server.
* New: Answers with rows: the response viewer shows a block per row, the CSV has stable columns "Group › Field #1", "Group › Field #2" and "Group (count)", the e-mail shows up to 20 rows, Google Sheets writes the rows of a field in one cell; files, choices with capacity, unique values, "Save and continue later" and the offline copy all work inside rows; privacy tools (export, erase, anonymize) cover every row.
* Fixed: The CSV export dropped every column after the 100th. The phone preview in the builder was cut at the first "#" in the form.
* Developers: field type repeater with min_rows, max_rows, default_rows, rows_from, row_label, collapsible, collapse_prev, rpt_layout, btn_add_text, rmv_confirm; field key group (the group's id) on its fields; answers keep each field's own id with rg (group) and ri (row from 0); codes efb_rpt_min, efb_rpt_max, efb_rpt_count, efb_rpt_required; filters efb_repeater_plan, efb_repeater_rows_cap, efb_repeater_children_cap, efb_repeater_groups_cap, efb_submission_rows_cap, efb_email_repeater_rows, efb_logic_supports_repeater_rows; window.EFBRepeater (addRow, removeRow, rowsOf, fieldAt); efbBuilderApi.addGroup(), moveIntoGroup(), moveOutOfGroup(), setGroup(); capabilities.repeater; forms/{id}/schema shows groups and row inputs; see docs/autopilot-integration.md (F09) and docs/repeater/README.md.

* برای یکپارچگی با AutoPilot (for the AI Site Assistant AutoPilot integration, API version 1):
* New: A builder API for assistants and integrations, window.efbBuilderApi: read, replace and insert fields, field templates without the canvas, a render that resolves when the canvas is really drawn, refresh of the open settings panel, and events for every change (efb:form-changed, efb:canvas-rendered). PHP: get_efbFunction()->field_templates_efb() and capabilities_efb(), efb_logic_validate_rules(), efb_plan_efb() and efb_plan_at_least_efb(). See docs/autopilot-integration.md.
* New: One plan and add-on registry (efb_var.capabilities) used by the builder's own locks, so a lock and its upgrade message always name the same plan.
* New: Choosing "Login" or "Register" as the form type adds the fields those forms need; Register is available again; Save refuses a login form without them.
* Improved: The SMS switch of a mobile field also turns on the form's SMS, fills the default messages and checks admin phone numbers on the server.
* Improved: A price field computed by a conditional-logic rule (for example $5 per guest) is shown in the total and charged as the server computes it.
* Improved: Installing an add-on updates the page without an immediate reload when an integration asks for it; the install answer no longer contains secret keys.
* Fixed: The state list stopped following the country after a form was saved.
* Fixed: A redirect address was shown with one slash and could switch the form back to "show a message" when saved again.
* Fixed: The redirect, sender email, weekly report, colours and reply attachments showed "Pro only" although Free Plus includes them; SMS and Telegram showed two messages.
* Fixed: Saving a form with SMS or Telegram switched on failed when that add-on was not active; it is now saved with the notification off and a warning.
* Fixed: "window.intlTelInput is not a function" on pages with a mobile field behind a cache plugin that delays scripts.
* Fixed: The settings screen could store "NotFoundEl" as a value.
* New (privacy): Settings > Privacy: store visitors' IP addresses and browsers, store them anonymized, or not at all (per form too); clear the addresses already stored.
* New (privacy): Delete or anonymize entries automatically N days after their last activity, with their replies and uploaded files; a preview says how many entries the next run removes.
* New (privacy): "Do not store entries, send notifications only" for contact and subscribe forms.
* New (privacy): Tools > Export Personal Data and Erase Personal Data include form entries; a suggested privacy policy text is added to the Privacy Policy Guide.
* Fixed: Deleting an entry or a form left its replies behind, and no delete removed the uploaded files; uploads never claimed by an entry were never cleaned up.
* Security: The visitor's IP address is taken from forwarding headers only when the request comes through a trusted proxy (filter efb_trusted_proxies), so it cannot be chosen by the visitor; debug logs no longer contain full IP addresses; the CSV export rows are no longer kept in the browser's storage.
* New: Payment gateway add-ons can add their own options to the payment field (for example which form fields hold the payer's name, e-mail or billing address), their own button text and look, a logo and amount limits per payment method, and warnings when a form is saved (for example "only accepts EUR"). The builder shows these options and warnings; payment methods can be chosen and ordered in the field.
* New: "Try again" and "Get a new QR code" start a new payment for the same entry instead of sending the form again. The page keeps checking a pending payment as long as the gateway allows (up to 24 hours).
* New: Payments screen: "Mark as refunded outside EFB" (with a reason, recorded in the payment's history), refunds that the gateway only accepted are shown as waiting and count once confirmed, and payment notices and extra buttons per gateway on its settings card; "Test connection" shows the gateway's own message.
* New: A second webhook address (/?efb_pay_webhook=…) for hosts that block the WordPress REST API for visitors.
* Fixed: A payment refunded at the gateway before the site saw it paid stayed "pending" forever; a gateway answer about another payment made the gateway resend its webhook for a day; the payment method of a pending payment was not saved.
* Changed: The payment framework ships no gateway: the Payments menu and the payment field appear once a gateway add-on is active.
* New (entries): The entries of a form load page by page from the server (20, 50 or 100), with tabs and counts (All, Unread, Starred, Payment pending, Closed, Spam, Trash), search (tracking code, answers, replies and notes) and a date range. Free Plus adds up to three conditions on answers and your own columns.
* New (entries): Star an entry, mark it as spam, move it to the trash with Undo, restore it or delete it permanently; select one page or every result. The trash empties itself after 30 days (Settings → Privacy; 0 = never).
* New (entries): Internal notes on an entry (only administrators see them) and a history of every change: who starred, moved, edited, resent or exported, and when.
* New (entries, Free Plus): Edit an entry. The same checks as the form run on the server; calculations are computed again; a paid entry keeps the amount charged; a choice the form no longer has is kept; replace or remove files; a reason goes into the history; a change made meanwhile by someone else is never overwritten.
* New (entries, Free Plus): Resend an entry's notification as it was sent, to the administrator only, to the visitor only, or (administrators) to other addresses; up to five times an hour per entry.
* New (entries): Export to CSV from the server with the columns, dates, status and filters you choose, in batches, with no column limit; Excel (XLSX) on Free Plus. Cells that start with =, +, - or @ are made safe.
* New (entries): Print one entry or up to 50, one per page, with or without the notes.
* New (entries, Free Plus): Statistics per form: views, submissions, spam and conversion for 7, 30 or 90 days; the dashboard widget lists your most viewed forms.
* New (entries): AI assistants (SitePilot AI) can read entries or only statistics when you allow it in Settings → Privacy (off by default); personal answers are hidden from them unless an administrator asks.
* Fixed: Deleting an entry from the list removed an unrelated form from the forms list instead; the entries list showed times shifted by the site's time zone; two fields with the same label shared one CSV column.
* Developers: database version 1.10 (entry_status, starred, trashed_at, edited_at; tables emsfb_msg_notes_, emsfb_msg_log_, emsfb_stats_); hooks efb_entry_updated, efb_entry_status_changed, efb_entries_purged, efb_api_entries_read; filters efb_entries_plan, efb_trash_days, efb_export_sync_max, efb_api_entries_per_minute, efb_api_entry_row; read-only functions efb_api_entries_query, efb_api_entry_get, efb_api_entries_stats and REST GET Emsfb/v1/admin/forms/{id}/entries; see docs/feature-gaps/F14-entries-management.fa.md.
* New: Review answers before submitting: after the last step visitors see their answers by step, edit a step or a single answer ("Back to review" returns them) and confirm; passwords and hidden values are never shown. Payment forms on the new payment framework show the amount the server will charge; not offered on forms that take a Stripe, PayPal or PersiaPay payment inside the form (Free).
* New: Section field: a heading that holds the fields after it in its step and can be collapsed, closed when the form opens, or kept one-open-at-a-time; a required field in a closed section opens it when the visitor sends. Without JavaScript every field stays visible (Free).
* New: Rich text editor for visitors on a text area (Free Plus): bold, italic, underline and lists, plus links, quotes and headings with the full toolbar, from the keyboard too; pasted text from Word keeps only the allowed formatting. The site keeps only those tags (links get rel="nofollow ugc noopener"), length limits count the text, and every place that shows the answer (entries, print, e-mail, CSV, Google Sheets, smart tags) shows it safely or as plain text.
* New: Show a field to everyone, only to signed-in visitors, only to guests or to chosen user roles (Pro). The site leaves the field out of the page and out of the sent answers for anyone else, and it is never required for them; a page with such a form is kept out of page caches. Administrators follow the rule too.
* New: Typed signature: a signature field can be drawn, typed or both; the typed name is drawn as a signature with a handwriting font for Latin or Persian / Arabic names, so visitors without a mouse or a touch screen can sign. Entries, the e-mail and the export say "Typed signature: name".
* Fixed: A signature drawn with a finger on a phone or tablet was not sent with the form.
* Fixed: The redirect address of a form that redirects after sending was still readable in the page.
* Developers: form keys review_before_submit, review_hide_empty, review_title, section_accordion; field type section (collapsible, collapsed); field keys rich_text, rich_toolbar, vis_mode, vis_roles, esign_mode, esign_font; answer keys fmt ("html", written by the server) and sig_mode, sig_text, sig_font; REST POST payments/quote; filters efb_layout_plan and the emsfb_cache_bypass context "vis"; window.EFBLayout, EFBRich, EFBSign; efbBuilderApi.setFieldLayout(); capabilities.layout; forms/{id}/schema per viewer with review and sections; fonts Dancing Script and Aref Ruqaa (SIL OFL) in public/assets/fonts; see docs/autopilot-integration.md (F10).

### Spam protection (F12), first published as the upgrade notice of the development builds

* New: Spam protection without a CAPTCHA (Free): a hidden trap field visitors never see or reach, a minimum time to fill (measured from when the visitor starts the form, so it works on cached pages), and an optional JavaScript check. New sites have the trap field and 3 seconds on; sites updated from an earlier version keep their behaviour until you turn them on in Settings › Captchas.
* New: Spam answers are kept in the Spam tab of the entries screen with the reason ("Hidden field filled", "Sent too fast", "Akismet", …) instead of being lost: no e-mail, SMS, Telegram, webhook or Google Sheets row is sent for them, they do not use up a form limit, a choice capacity or a booking, and "Not spam" brings one back. Or refuse spam outright. Payment, registration and login forms always refuse it. Spam is deleted after 30 days (you choose).
* New: CAPTCHA services: Google reCAPTCHA v3 (with a minimum score: low scores saved as spam or refused), hCaptcha and Cloudflare Turnstile, next to reCAPTCHA v2; one service for the site and another per form if you like. Widgets have a label and announce their errors, use the page's language and fit a phone screen.
* New: Akismet (when installed) and WordPress' own disallowed words (Settings › Discussion) check the answers; Akismet only gets the visitor's IP address as your privacy setting allows.
* New: The tracking-code box uses the site's CAPTCHA service; add-ons can use the same check outside a form (efb_captcha_verify, efb_captcha_widget).
* Fixed: A form with captcha that had ever used conditional logic was shown without the captcha and could not be sent.
* Fixed: Pages with a captcha form asked Google for a response while the page was built (slow, and the captcha did not load when the server could not reach Google).
* Fixed: In the tracking-code box, a message after a search re-created the box: a solved captcha stopped working and the typed code was cleared.
* Developers: form keys captcha_provider, rc3_threshold, spam_off, spam_akismet; filters efb_core_spam_checks, efb_spam_verdict, efb_captcha_verify_result, efb_captcha_check_hostname, efb_akismet_data, efb_spam_retention_days, efb_entries_rows; action efb_captcha_failed; functions efb_captcha_api, efb_captcha_verify, efb_captcha_widget (contract v1, docs/spam/captcha-contract.en.md); window.EFBCaptcha; submit codes efb_spam_rejected, pay_spam, efb_captcha_*; capabilities.spam and forms/{id}/schema "spam"; no database change (spam uses the entries' status from 1.10); see docs/spam/README.en.md.
* Hardening: Settings are saved by an administrator only (`manage_options`), like the other site-wide actions: a staff
  role with the `Emsfb` capability keeps forms, entries, replies and the builder, no longer sees the Settings entry, and
  a link to that page shows a note. The same goes for restoring the saved phrases and for sending from the SMS screen
  (there also with that screen's own capability, `Emsfb_sms_efb`). Tests: `tests/test-site-settings-capability.php`.
* Hardening: the e-mail designer's stored data is kept only in its own format, is drawn as data on the settings screen,
  and the template preview is a sandboxed page; a user without `unfiltered_html` stores the designer's own-HTML blocks
  and icons cleaned (a template stored already stays as it is). An own SVG icon written without `xmlns` now shows.
  Tests: `tests/test-email-designer-data-save.php`, `tests/test-email-designer-data-plain.js`.
* Hardening: the CSV exports (entries, ranking results, payments; the payments lists of the Stripe and PayPal add-ons and
  the rows sent to Google Sheets likewise) keep a formula-looking cell as text also after spaces or new lines, in
  full-width characters, and after a `;`, tab or new line inside the cell; numbers and ordinary lists are written as
  before. Tests: `tests/test-export-csv-parity.php`.
* Hardening: designer data the server cannot read is not stored for a user without `unfiltered_html`, and only one
  comment of designer data is. A style written inside another attribute's text stays text (`sanitize_full_html_efb()`:
  e-mail template, HTML field). The Panel page of a role without `manage_options` carries the activation code masked.
  The CSV exports also look behind a quote after a separator. Telegram: sending by phone number needs the Telegram
  screen's capability and finds the whole number. Tests: `tests/test-email-designer-data-save.php`,
  `tests/test-site-settings-capability.php`, `tests/test-export-csv-parity.php`.
* Fixed: saving any setting removed styles from a stored e-mail template (a quoted font, `&#039;`, was read as the end of
  the style, on the settings screen and by the cleaning on the server). A template that was not edited is now stored back
  byte for byte, and an edited one keeps its fonts. The first-run e-mail
  check opens for an administrator only (its requests need one) and waits for one. The note "Only an administrator can
  change this." stays inside its column. Tests: `tests/test-email-designer-keeps-stored.js`.
* Fixed: an HTML field whose code is stored with the older marks for quotes kept its text but lost its links, pictures,
  embeds, styles and classes when the form was saved again. The code is now cleaned as it is drawn, and a value an earlier
  version saved that way draws again. Tests: `tests/test-html-field-save.php`.
* Hardening: a visitor's reply to an entry in Spam or Trash is stored with the entry and answered as always, and nobody is
  notified (e-mail, SMS, Telegram, Google Sheets, webhooks) while the entry is there. The Spam and Trash lists mark such an
  entry with "New Response", the entry's history has a line for each reply, and "Not spam" or Restore sends the skipped
  notifications once, however many replies waited (`Spam::release_replies()`). At most 20 replies wait with one entry.
  Staff replies and replies to other entries are as before. Tests: `tests/test-reply-waiting-http.php`,
  `tests/test-entries-list-render.js`.
* Fixed: the notifications "Not spam" and Restore send go out in the site's language, not in the one of the owner's
  profile (the visitor gets them too). An entry held for being sent too fast that went from Spam to the trash sends its own
  skipped notifications when it is restored, once, and takes its places, as with "Not spam". A reply with a malformed entry
  number gets a normal answer. Tests: `tests/test-release-language-http.php`.
* The Spam and Trash tabs of the entries show an envelope while one of their entries has a new reply of its visitor.
  Tests: `tests/test-entries-list-render.js`, `tests/test-entries-query.php`.
* Fixed: a form with the older Persia Pay field and a file, drag-and-drop or recording field. The visitor who comes back
  from the bank finds the files still attached, by name, beside the other answers (also those typed over a default value
  and the rows of a repeating group): a paid form is sent by itself, a cancelled payment is tried again without
  attaching anything twice. The files belong to the waiting order of that form (`Upload_Guard::order_bucket()`); an order
  started before the update still completes, and asks for the file as before. Needs the newer Persia Pay add-on. An answer whose field is not on the page any more
  no longer stops the others from coming back. A paid visitor who loads the page again before the form is sent still reads
  that it is paid, with the answers and files, and is not offered the pay button. The payment field of 4.4.0 keeps the entry and its files before the visitor
  leaves and was not affected. Tests: `tests/test-upload-pay-return-http.php`, `tests/test-persiapay-file-return.js`,
  `tests/test-persiapay-cancel-r21.js`.
* Hardening: the older Stripe, PayPal and Persia Pay fields. PayPal order, capture and subscription ids are read only in
  PayPal's own form, and only a payment this site started is captured. A PayPal subscription counts as paid when PayPal
  says so (while PayPal cannot be reached the entry is kept as pending); a Stripe subscription when its first payment
  went through. The amount is made only of the price fields and choices of the stored form. When a payment does not cover
  the priced answers of the final submit, the entry is kept, its payment reads "pending" and the owner gets a mail.
  Payment attempts are limited per visitor (10 a minute, like the new payment fields) and per form (60 a minute; filters
  `efb_payment_create_per_minute`, `efb_payment_form_per_minute`). Tests: `tests/test-addon-paypal-order-ids.php`,
  `tests/test-addon-paypal-subscription-state.php`, `tests/test-addon-stripe-subscription-state.php`,
  `tests/test-addon-legacy-price-own-fields.php`, `tests/test-pay-legacy-covers.php`,
  `tests/test-addon-legacy-payment-attempts.php`.
* Fixed: the older Stripe field says under Pay Now why a payment did not start (before, that text stayed hidden): a refused
  card is named (not charged, another card can be used), and "do not pay again" is said only while a charge is really
  unclear. The older PayPal field waits for a subscription PayPal shows a moment after its approval, and keeps one that
  PayPal still calls waiting as pending with its id. Taking an approved PayPal order and Stripe's check after a charge are
  limited per visitor (30 a minute); over it the page asks again. Newer add-on files. Tests: `tests/test-stripe-runtime.js`,
  `tests/test-addon-stripe-subscription-state.php`, `tests/test-addon-paypal-subscription-state.php`.
* Hardening: the final submit of those fields reads the order's gateway from the saved order of the same form
  (`efb_legacy_open_order()`) and always asks that gateway; the request's `payment` value is not used. An entry of the
  payment framework is completed by the framework only, and a waiting entry is written once. The minute limits of the
  payment routes use the shared atomic counters (`Emsfb\Rate_Limit`). Tests: `tests/test-pay-legacy-order.php`,
  `tests/test-pay-legacy-complete-http.php`, `tests/test-pay-minute-limits.php`.
* Hardening: that submit stores its answers, unique values, verified contacts and files on the entry it read, by its
  number (`efb_legacy_open_order()` returns `msg_id`, `update_message_db()` takes it): stored entries that share a
  code stay apart. Tests: test-pay-legacy-order.php, test-pay-legacy-complete-http.php.
* Hardening: the older Persia Pay field draws an order's code from the secure source, and Stripe's confirmation reads the
  entry that holds the payment it is asked about. Tests: test-persiapay-provider-text-r21.php, test-stripe-reconcile.php.
* Hardening: an uploaded `.heic` / `.heif` file is checked to be that image format (its `ftyp` box), on every host's
  libmagic version, and a `.tar` more closely; photos from phones and cameras upload as before. Tests:
  `tests/test-upload-guard.php`.
* Hardening: a file put in an entry from the panel follows its field's own accepted types, size and storage: a field set
  to "private" keeps this file in the private folder too. Saving the entry checks the same again and keeps the file's own
  address only; files the entry already has in that field stay as they are. Tests: `tests/test-upload-checks-http.php`.
* Hardening: the file upload request of a form checks the same things as opening the form (draft, members only, role,
  schedule with its grace time, lock), and a reply's attachment follows "Enable file upload in the response box". The
  limits stay with Send, and a payment form takes files for an hour after it closes, for a visitor who has paid already.
  A page that was open when its form became a draft still sends its entry, now with its files too.
  Tests: `tests/test-upload-checks-http.php`.
* Fixed (also in 4.3.1): a file on a reply in the code finder is stored when the visitor's address changes between two
  requests (a CDN with several addresses, a phone that moves from Wi-Fi to mobile data). The attachment token is tied to
  the entry and its code for 30 minutes, no longer to the address; the customer portal's token likewise. Tokens given out
  before the update still work. Tests: `tests/test-response-attachment-token.php`.
* Hardening: how many files a visitor may send in an hour is counted on a session the site gave out for that form, else
  on the address (`Upload_Guard::quota_key()`; the context has no `nonce` any more). The visitors of one ticket together
  may send ten sessions' worth (30 by default; the staff are not counted there). Tests: `tests/test-upload-checks-http.php`.
* Hardening: the Add-ons page draws its cards from the plugin's own list (`Addon_Catalog`) at once; it loads no script or
  list from the add-on server and no longer checks that server in the background. Every add-on with files has its card.
  Tests: `tests/test-addon-fallback-catalogue.js`, `tests/test-addons-catalogue-background-r18.js`.
* Hardening: stricter checks of add-on packages. The link has to be an https link of the plugin's own servers (an http one is
  asked over https), also after a redirect; the package has to hold the folder of the add-on that was asked for, and to
  match the answer's `sha256` when there is one; an older package no longer replaces a newer, complete add-on. Tests:
  `tests/test-addon-package-checks.php`.
* Hardening: add-on files follow WordPress' own rules: with `DISALLOW_FILE_MODS` (or the filter `file_mod_allowed`, context
  `emsfb_addons`) add-ons are not downloaded, replaced or deleted from the Add-ons page, and on a network only its
  administrator installs them; an add-on whose files are there can still be switched on and off, and the owner reads
  what to do. On a network, Remove switches an add-on off for that site and leaves the shared files. Missing files of an
  add-on that is on are still put back after an update (context `emsfb_addon_restore` to refuse it). Saving the settings
  leaves the add-ons' switches as they are. Tests: `tests/test-addon-files-rights.php`.
* Hardening: the licence check and the add-on requests name the site by its own address (Settings › General, or the one the
  activation code was made for; `efbFunction::site_host_efb()`), also in scheduled tasks; the renew link of an answer is
  shown only when it is one of the plugin's own pages; the e-mail check never changes the notification address to one
  from an answer. Tests: `tests/test-addon-package-checks.php`, `tests/test-addon-files-rights.php`.
* Hardening: the answers of the licence and add-on servers are read by type. A replacement activation code is taken over
  when it is a code for this site; any other answer is no verdict, so the stored code and the plan stay. A field of an
  add-on answer that is no text, number or true / false counts as missing (`efbFunction::addon_answer_efb()`). A stored
  code that is no text is read as missing and the one from the settings row is used. A page view under a host name that
  is not the site's own no longer changes the plan. Tests: `tests/test-licence-answer-types.php`.
* Hardening: the code of the staff link in the notification e-mails (`sc`) is an HMAC made from the site's own security
  keys and the e-mail link key (`Setting_Secrets::staff_code()`); a new key is made on the server, 20 characters. Links in
  e-mails sent before the update keep opening the entries made before it, for 180 days. "Require admin login to view
  responses" counts for a reply through the link too. A user role with the `Emsfb` capability opens the link and replies as
  staff, like an administrator. Tests: `tests/test-owner-only-settings.php`, `tests/test-owner-only-settings-wp.php`.
* Hardening: a page's copy of a form leaves out what only the server reads (`Form_Package::page_copy()`: webhook,
  notification, confirmation and ending rules, notification texts and contacts); the pages a cache keeps are purged once
  by the update. The Telegram bot and chats and the admins' SMS numbers are kept in the add-ons' own tables only, also
  while the notification is off (`Form_Package::lift_contacts()`, `save_tlg()`): the builder no longer gets the bot, a
  form's own bot stays as it is, and switching a notification off and on again keeps its numbers and texts. A form saved
  by an older version is cleaned at its next save. Tests: the two above.
* Fixed: a change of a form through the API (`form.update`, AutoPilot), such as a new name, keeps the admins' SMS numbers
  and the SMS and Telegram texts: what the change does not name stays as stored (it used to become empty numbers and the
  standard texts). When the site's Telegram bot or chat is replaced on the Telegram page, forms that held a copy of the
  former one send with the new one; a bot of the form's own stays. SMS numbers emptied and SMS switched off in one save
  stay empty. Tests: `tests/test-owner-only-settings.php`, `tests/test-owner-only-settings-wp.php`.
* Hardening: a solved CAPTCHA is good for one request of one visitor. A repeat after a lost answer still passes (three times
  at most) when it is the same request: the same tab session, place and content (`Form_Runtime::retry_id()`); a code request
  takes each token once. Question CAPTCHA: a question takes three answers and is good for one request, and a form with your
  own questions asks for one of them. ALTCHA: the solution has to be of the form's own complexity. Both routes read the form's
  stored choice, so a page from a cache asks the right check too, and count a visitor as the other limits do. Tests:
  `tests/test-captcha-single-use.php`, `tests/test-captcha-own-checks.php`.
* Hardening: Form Security & Spam Protection (Human Shield) reads a protected address the way WordPress does, in every
  spelling. Its limits per address of the code lookups, replies and code requests, and "All protected requests per IP/min",
  count the address over all forms; submits, uploads and payment starts stay per form. The limits per confirmation code
  (also the core's own of the reply box) count the entry, however its code is written. Tests:
  `tests/test-human-shield-limits.php`, `tests/test-reply-captcha-http.php`.
* Hardening: a form session is known by its name exactly as the site gave it out (`efb_code_validate_check()`), so one session
  has one upload budget. Staff who answer entries may attach up to 60 files an hour from one open page (3 before). Tests:
  `tests/test-session-name-exact.php`, `tests/test-upload-checks-http.php`.
* Fixed: Form Security & Spam Protection (Human Shield), balanced and strict: a visitor whose address changes while the form
  is filled or sent (an office with several exits, Wi-Fi to mobile data, IPv4 / IPv6) is accepted; the event log notes it as
  `network_changed`. A check is still good for one request of its form, route, session and browser, and each address keeps
  its limits and lists. Tests: `tests/test-human-shield-network-change.php`.
* Hardening: Form Security & Spam Protection counts a request for the form it is stored in and looks at `payments/create`
  like a form submit (its page script sends the token); `payments/create` takes payment forms only. Fixed: on a site with
  plain permalinks its page script sends the token too, so the blocking modes no longer refuse real visitors there.
  There a returning payer's status and the Address & Postal search are asked at the right address too. Tests:
  `tests/test-human-shield-limits.php`, `tests/test-pay-runtime-hooks.js`, `tests/test-osm-fill-mapping.js`.
* Fixed: the link to an entry in an SMS, a Telegram message and the e-mail about a staff reply opens the entry when the
  page's address has a query of its own (plain permalinks, `?lang=`): it was `?page_id=5?track=CODE`. Such a link in a
  message sent before is sent on to the right address. Telegram's message about a visitor's reply had the code twice.
  For developers: `Notify_Queue::track($url, $code, $admin)`. Tests: `tests/test-track-link-wp.php`.
* Fixed: with plain permalinks every message of a real submission linked to the home page, because the page's script sends
  the address without its query. The server now takes the page from that query, the referer or the page id (older cached
  scripts too), and only the address of a public post. Later messages of an entry stored before with the home page lead to
  a page of its form; the entry is not changed. A page opened with a `#part` gave dead links in the submit e-mails.
  Cleaning the address after a link or a bank keeps the page's own query, and a payment's messages name the page by the
  same rule. For developers: `Notify_Queue::page()`,
  `::referer()`, `::post_url()`. Tests: `tests/test-track-link-browser.js`.
* Hardening: the page a message links to, the page a payment or a saved form comes back to and the page of a Telegram
  message about a reply are pages of this site only: under its own folder and port, no screen or file of WordPress or of
  another program beside it, no name that starts with a dot, and no `?page_id=` of a draft, private or password page the
  visitor may not open (else the home page, or the entry's own page). Pages, archives and language folders keep their
  address as it was, a path to a page not for the visitor is treated like one to no page; the readers of a private page
  keep its link, and an editor comes back from a test payment to the preview. Telegram's message about a visitor's reply opens
  the entry as staff. For developers: `Notify_Queue::back()`. Tests: `tests/test-track-link-page-wp.php`,
  `tests/test-track-link-browser.js`.
* Hardening: the Question CAPTCHA gives a sum in place of the owner's own questions only in a language of the site that
  has none; any other language gets the questions of the site's language.
* Hardening: Conditional Logic's "is paid", "is not paid" and amount rules read the payment of the saved order
  (`efb_paid_state_rows()`), also where the server computes a price (core, and the Stripe, PayPal and Persia Pay add-ons);
  the rows a page sends say nothing about it. Tests: `tests/test-logic-paid-state.php`,
  `tests/test-pay-legacy-complete-http.php` (L).
* Hardening: a form's design keys (colours, sizes, classes, icons, positions), field ids and types are kept to plain
  values when a form is saved, opened in the builder or shown (`emsfb_row_attrs_efb()`), and the owner's texts (choices,
  buttons, placeholders, Yes / No) are escaped where the form prints them; choices keep their own names, and stored
  forms are not rewritten. A slider without limits and a price that is not a number no longer stop the page. Tests:
  `tests/test-form-row-attributes.php`.
* Hardening: the title and the description of a step hold what a post may hold, and the choice limits of a multiselect are
  escaped where the form prints them; ordinary texts are printed as before. Tests: `tests/test-form-row-attributes.php`.
* Fixed: the builder can save a form whose texts hold straight double quotes or a backslash before a quote (an imported
  form, one stored by code): Save answered "the server could not read its fields". `tests/test-builder-save-quotes.js`.
* Hardening: the list of the site's forms and the form's name in Visual Composer are printed only for people who edit
  posts or pages; others see the form itself. Tests: `tests/test-visual-composer-form-list.php`.
* Hardening: when two stored entries carry one confirmation code (codes made before each new one was checked), the page of
  a form reads that form's entry (`Track_Code::pick()`; any other page reads the first one, as before) and a notification's
  history line is written on the entry of its form. The older payment fields answer and mail the code as it is stored.
  Stored codes are not rewritten. Tests: `tests/test-shared-code.php`, `tests/test-pay-legacy-complete-http.php`.
* Hardening: the page a notification links to (e-mail, SMS, Telegram, the webhook's `page_url`) is a page of this site:
  its own host with or without www, or one named by `allowed_redirect_hosts`, Polylang or the new filter `efb_link_hosts`
  (a second domain in front of the site gets the site's own host with the same page). Stored entries are not rewritten.
  A page address that is no web address becomes the home page. An e-mail draws a `[text](link)` in the form's own words
  (choices, yes/no buttons, priced and country lists, the terms) as a link; a typed answer is shown as typed
  (`Notify_Queue::own_links()`). Tests: `tests/test-qa2-email.php`.
* Hardening: webhooks go to public addresses, also after a redirect (`Notify_Queue::http()`, the first try and the
  retries). An address on a private network works as before when it was stored before this version or an administrator
  saves it (network administrator on multisite); saved by anybody else, that webhook is stored switched off and the
  answer says so. By code: filter `efb_webhook_url_allowed`. Addresses of the protocol, benchmark,
  multicast, Teredo and documentation ranges are not public either. A webhook to an IPv6 address written in its URL works,
  and a server without cURL calls the checked address too. Tests: `tests/test-notify-addresses.php`.
* Hardening: the builder, its settings panels and dialogs and the forms list show the texts an owner wrote (labels, help
  texts, choices, form names) exactly as written (`efb_esc_efb()` in `new-efb.js`); a text with a double quote is no longer
  cut there, the message of a required field included. The kind of a field, its group and the choices of the form's own
  settings are plain names. A map field's position and zoom are numbers. A ranking, a section, a hidden field and a PDF show a
  "<" in their text as "<", and a changed choice of a list shows in the form at once. In a multi-select list, un-picking a choice with "&" in its name
  now takes it out of the answer. The Auto-Populate, Conditional Logic and Address & Postal add-ons got the same for their
  screens and the map (newer add-on files). Tests: `tests/test-builder-text-markup.js`,
  `tests/test-multiselect-choice-text.js`, `tests/test-form-row-attributes.php`.
* Changed: the limit of payment attempts of one form (now 60 a minute; filter `efb_payment_form_per_minute`, also for the
  newer gateways) counts an attempt when its payment is about to start, after the form's own checks; the limit per visitor
  (10 a minute) is still asked first. The older Stripe, PayPal and Persia Pay fields do the same (newer add-on files).
* Hardening: of a discount code with a maximum of uses, the unpaid payments started from one address hold at most a
  quarter of the uses (at least 2, never all); a paid, failed or expired one frees its share, and a visitor over it reads
  why (`coupon_open`). A held use is given back when the entry is not stored after all. Tests:
  `tests/test-pay-limit-places.php`, `tests/test-addon-legacy-payment-attempts.php`.
* Changed: in the customer portal an entry that waits for its payment cannot be closed by its owner (the site's staff can);
  a paid one is closed and reopened as before. Tests: `tests/test-portal-core-http.php`.

### Forms in every theme

* Fixed: on a dark page the form's texts could be hard to read. The browser measures the texts; the form gets a white
  sheet, or light text on the owner's own dark ground, only when that leaves fewer weak texts. The owner's colours, dark
  cards and dark pop-ups are kept, and a theme's dark-mode switch is followed.
* Fixed: a form is exactly as wide as its column (the negative side margins are gone). A form with its own background or
  border keeps its inner space.
* Fixed: buttons, drop-down lists, calendars, tick boxes, payment marks, picture cards, pop-ups and the PDF viewer keep
  their look in themes that restyle such parts; the form's own `#body_efb_N` CSS still wins.
* Fixed: the plugin's styles and scripts no longer change the page around the form: the theme's own lists and pop-ups
  work, and the login page keeps its combined files.
* Fixed: the colour chosen for typed text shows in themes that colour every input (Twenty Twenty-One, Astra).
* Fixed: a form printed after the footer scripts gets its styles, scripts and data. Tests:
  `tests/test-form-in-themes-browser.js`, `tests/test-form-look-browser.js`, `tests/test-late-footer-form-wp.php`,
  `tests/test-login-page-files-wp.php`.

### In plain words, for site owners

* Fixed: On phones the signature field could not be signed when a speed plugin delays JavaScript (also in 4.3.1.1): a finger scrolled the page instead of drawing. The pad starts whenever its script loads, holds the finger on the pad only, and no longer changes the page's scrolling style; a Drawing Board waits for its add-on's script.
* Fixed: Easy Form Builder excluded from "Delay JavaScript" while jQuery or inline scripts are still delayed (also in 4.3.1.1): the form no longer turns into "jQuery is not loaded" when the visitor waits more than 10 seconds before the first tap, and a form whose data comes late can be sent.
* Fixed: In the same setup a first stroke on a signature pad on a phone scrolled the page and drew nothing; and with scripts loaded async (Hummingbird Asset Optimization) the form could stay on its loading screen (also in 4.3.1.1).
* Security: The limit on confirmation code lookups could be avoided in some cases (reported by thientc through WPScan). Every per-visitor limit (confirmation code lookups, requests per minute, drafts, uploads, payments, verification codes, password recovery, replies and password-locked forms) now counts by one reading of the visitor's address, and an IPv6 visitor per network (/64). With the IP setting "Do not store", a password-locked form no longer locks every visitor after one visitor's failed tries.
* Changed: A proxy in front of your site has to write the visitor's address itself: set it to append to or overwrite X-Forwarded-For (nginx: $proxy_add_x_forwarded_for). A proxy outside your own network can be declared with the EFB_TRUSTED_PROXIES constant or in Human Shield's "Trusted proxy IPs".
* Hardening: Behind a proxy on the same server or private network, a visitor's address is now read only from a proxy the plugin has confirmed or you have declared. Most sites need nothing: the plugin checks it by itself, and shows a notice with one button when it cannot. See the FAQ about reverse proxies.
* Hardening: New confirmation codes are longer and made with a secure random generator, in the style you chose; codes sent before keep working. The limit on wrong codes now covers replies too, and a visitor's page receives only the text, date and writer of each reply.
* Fixed: Pressing Next or Send while a verification code is being checked now says "Please wait, we are checking your code…" at the field instead of doing nothing.
* Fixed: A value already used (a unique field) on a multi-step form now takes the visitor back to that field with the message under it, keeping everything they typed, instead of an error page.
* Fixed: Saving Settings while the licence server cannot be reached now saves your other settings, keeps your activation code and plan, and tells you the licence could not be checked.
* Fixed: A settings row that says Pro but holds no activation code no longer turns every Pro and Free Plus field into "unavailable" for visitors; the site uses Free Plus until a code is entered.
* Fixed: The later verification-code messages (security check first, verified with your account) now reach translated sites.
* Fixed: After an update, the Stripe, PayPal and ZarinPal secret keys kept in the plugin's settings are encrypted too once their older payment forms have been moved (they stayed in plain text when the move finished after the keys were encrypted).
* Fixed: The Stripe, PayPal and ZarinPal secret keys kept in the plugin's settings are encrypted only after the payment add-on has moved them to its own settings, so an older payment form never ends up with an unusable key.
* Fixed: Copying fields in bulk or adding them from My fields gives each copy of a name or address its own group, and calculations and logic rules point to the copies.
* Fixed: Bulk delete keeps the fixed fields of a login or sign-up form, as the canvas does, and says so.
* Fixed: Bulk "Required" works on Persian and Hijri date fields; bulk width in the Mobile view sets the width on phones.
* Fixed: A floating label no longer covers the error message, help text above the box, or a prefix or suffix; with the label hidden on phones the placeholder shows.
* Fixed: The accessibility check judges button text on its button and the step background as it is drawn, and its one-click fix changes only the colour it reported.
* Fixed: A new step picture starts with a 55% overlay that passes the contrast check; trying "Picture" no longer changes the text colour, and a picture the site would not keep is refused with the reason.
* Changed: With the OceanWP theme, Next, Previous and Send stay link buttons until you change Theme compatibility; a notice explains why.
* My Fields 1.0.1: payment fields of every gateway are left out, names with "<" are kept as typed, and a save the database did not keep is reported.
* Fixed: Admin screens no longer show &#039; or &amp; instead of an apostrophe or an ampersand (Verification settings, versions kept, the upgrade dialog, the dashboard widget, the e-mail template builder, the Sandbox item in the admin bar, the Google Sheets settings page).
* Fixed: The builder's setting panels, Undo / Redo tips, High contrast, Theme compatibility, the Colors & Fonts dialog, the Verification test message and the Google Sheets notices no longer show &#039; or &amp;; in Persian, wp_sms_send() reads left to right.
* Fixed: The confirm dialog, Ranking results, the step background panel, the field rules' error-message boxes and counter, Partial answers, the Localization list and several notices and tooltips no longer show &#039; or &amp;.
* Fixed: The builder preview's inline errors, server messages (Ranking results, stock pools, Reset the counters, Privacy), the entries CSV, the content preview, the Print item, the payment field's See options button, the plan downgrade dialog and the Auto-Populate add-on's sign-in help no longer show &#039;, &amp; or &quot;.
* Fixed: Error messages in the Entries screen (export, notes, resend, edit and upload), the builder's Versions dialog and shortcut setting, and the Auto-Populate add-on's form list no longer show &#039; or &amp;.
* Fixed: The deactivation feedback dialog and the review request dialog no longer show &#039; or &amp; in translated texts and error messages.
* Fixed: Going back to an older version and then updating again no longer turns Pro off; the plugin screens warn before an older version is installed, with a "Prepare to go back" button.
* Fixed: The Telegram bot token, the Google Sheets private key, payment secret keys and settings from older versions are now stored encrypted too.
* Fixed: With WP SMS chosen and no admin phone number set, sending a form no longer fails; the plugin screens say the phone number is missing.
* Fixed: The older Persian and Hijri date pickers work together on one page.
* Fixed: A timed form no longer refuses the answers when its start cookie is missing.
* Fixed: "Same as" another address no longer blocks sending when conditional logic hides the target address.
* Fixed: The e-mail typo hint no longer suggests changing correct addresses such as yahoo.co.in or mail.de.
* Fixed: Deleting a form or an entry gives back exactly the shared stock places its entries took.
* Fixed: A PDF from the site's own media library is shown when the media files are on another host (CDN).
* Fixed: A saved draft brings back fill-in-the-blanks answers; the banner names any answer the visitor has to fill in again.
* Fixed: The entries viewer shows fill-in-the-blanks answers in the right blanks.
* Fixed: A payer coming back to a locked form sees the payment result after unlocking it.
* Fixed: A solved CAPTCHA is kept when a code request fails for another reason; a reused check no longer expires early.
* Fixed: Unique answers with "ignore letter forms" also find older Arabic and Persian answers right after the setting is changed.
* Fixed: An unreadable activation code keeps Pro for 30 days only, with a notice of the days left.
* Fixed: A signature's Clear button always has a label.
* Fixed: A password, age or access-list lock now also applies when the page is opened from a payment return link.
* Fixed: Kiosk mode: when the form starts again for the next person, the age question and the time limit start afresh too.
* Fixed: A timed form keeps its deadline on the server; an answer sent without a recorded start asks the visitor to reload the page.
* Fixed: A redirect delay shorter than 10 seconds no longer shortens the 10 seconds given to visitors who ask for less motion.
* Fixed: "Duplicate" of a password-locked form keeps its password.
* Fixed: Weekly hours no longer announce a next opening after the form's final closing date.
* Fixed: Values locked by an access list cannot be left out of an answer to change them.
* Fixed: Sealed guest drafts are found by WordPress' personal data export and erase tools.
* Fixed: After the site's security keys change, stored keys and the activation code are kept (never wiped) and the Pro plan stays; the Dashboard explains what to re-enter.
* Fixed: A read-only field no longer keeps a value a logic rule stopped writing, so the answer is accepted.
* Fixed: A read-only price inside a section a rule hides is not charged.
* Improved: Settings › Localization can restore the phrases saved before the update moved them.
* Fixed: AutoPilot: adding the first field to a brand-new form through the builder API gives the form its first step, so the field shows on the published form.
* Fixed: Right-to-left screens and forms no longer force every part of the plugin right to left, so parts meant to read left to right (codes, keys, masked numbers) do so without special rules.
* Security: CAPTCHA secret keys, the activation code and the e-mail link key are stored encrypted in the database, and admin pages no longer receive them.
* Fixed: On Persian sites the Pro price reads "۱٫۴ میلیون تومان" when the price from the server is not available.
* New: Smart tags such as {field:id}, {entry:track} and {site:name} work in the global e-mail template (Settings › Email template), filled in for each entry like the form's own e-mail.
* New: E-mail smart tags {access_id} and {access_name}: who opened a form through an Access List (never a password), in the form's e-mails and the global e-mail template.
* Changed: Settings › Localization saves only the phrases you change, so the others follow plugin updates and your site's language. The list marks changed phrases, shows each one's default, and has a search box, "Show changed only", "Reset this phrase" and "Reset all".
* Fixed: Sites that saved the Localization list before keep only the phrases they really changed: reworded and newly translated phrases now show after an update.
* Changed: Conditional Logic: a hidden field offers the conditions that suit its value (number, date or text), is marked "(hidden)" in the field list and is no longer offered as the target of an action. Update the Conditional Logic add-on.
* Fixed: A price field that is read-only (its "disabled" setting) and computed by a Conditional Logic rule is now charged. Update the Conditional Logic add-on.
* New: Discount codes for payment forms (Pro): percent or fixed amounts per currency, a minimum total, use limits and dates, managed under Payments › Discount codes. The visitor applies a code in the payment field and the server checks it again.
* New: Tax and fees on payment forms: a tax rate added to the price or included in it, and a fixed or percent fee, each with its own label, shown in the summary, the entry and the payment details.
* New: Payment receipts: the payer can get an e-mail receipt with the amount, discount, tax and fee once the payment succeeds.
* New: Several payment gateways on one form (Pro): the visitor chooses how to pay; the server accepts only a gateway that can take that form's payment.
* New: Download the Payments list as a CSV file, with the same filters as the screen.
* New: Stripe, PayPal, Mollie, Xendit and Paymob show the visitor each item, the tax and the fee on their payment page where their API allows it. Update these add-ons.
* Fixed: A paySelect answer keeps the price of the chosen option in the entry, the e-mail and the CSV, as a radio-button answer does.
* Fixed: Older Stripe, PayPal and Persia Pay payment forms charge a priced choice even when the browser leaves its price out. Update these add-ons.
* New: Recurring payments (Pro): charge every day, week, month or year, with a number of payments, a free trial and a setup fee. The visitor sees what is paid today and what each renewal costs; renewals, failed renewals and cancellations are listed in Payments, and the owner or the payer can cancel.
* New: Stripe, PayPal and Mollie take recurring payments through their own subscriptions. Update these add-ons.
* New: A payment form locked with an Access List keeps the visitor's access ID in the entry saved before the payment.
* Changed: Older Stripe and PayPal subscription forms move to the new payment fields once the add-on is updated and the site has Pro. Subscriptions they already started keep running and stay on the add-on's Older payments screen.
* Fixed: A percent discount, a tax or a fee is rounded to whole units where the gateway takes no smaller amount (PayPal in HUF and TWD, Xendit in IDR), so the payment is no longer refused. Update these add-ons.
* Fixed: A subscription with a set number of payments now always stops after the last one: Stripe ends it on its own on the right date, and the count no longer stops working after more than 24 payments or after the payer undoes a cancellation. Update the Stripe add-on.
* Changed: A gateway that cannot end a subscription by itself after a set number of payments no longer offers "Number of payments" (the builder says why); such a subscription runs until it is canceled.
* Fixed: Stripe charges Icelandic króna (ISK) and Ugandan shilling (UGX) amounts correctly (they were 100 times too low) and Malagasy ariary (MGA) in whole ariary (it was 100 times too high). Update the Stripe add-on.
* Fixed: PayPal: after a free trial, the first real charge is listed as a payment of the subscription and counted. Update the PayPal add-on.
* Fixed: PayPal: a recurring form whose renewal would have a fraction PayPal cannot take (HUF, TWD) is refused before anything is stored, also with a free trial. Update the PayPal add-on.
* Fixed: Mollie: a recurring form offers the visitor only the payment methods that can start a subscription. Update the Mollie add-on.
* Fixed: When the payment provider cannot be reached right after the first payment, starting the subscription is tried again (after 5 minutes, then up to 2 days); the Payments screen shows it, and only if every try fails are you and the payer told.
* Fixed: A discount code used on a subscription's first payment is counted as used, and a checkout that was not finished gives the code back.
* Fixed: The daily subscription check no longer misses open subscriptions on sites with many ended ones.
* Fixed: Payment forms from before 4.4.0 that kept a repeat setting from an older payment field keep charging once, as before. The Payments screen lists them with a one-click "Make it a subscription"; the original form is kept in a backup.
* Changed: Before going back to a version before 4.4.0, Easy Form Builder now warns about subscription forms, which would charge their payers only once there, and offers to move the moved forms back first.
* Fixed: A discount code that payments already used or still wait for can no longer be renamed, nor deleted while payments wait, and a code limited to one use per e-mail cannot be used twice by two payments sent at once.
* Fixed: The Payments list's CSV link keeps a search with "+", "&" or "#" in it.
* New: Form access: a form password or access code, a minimum age, opening hours, a time limit to fill the form, a landing page and a timed redirect after sending, different end messages by answer, and a kiosk mode that resets the form. Saved drafts are encrypted.
* New: Access List add-on (Pro): let only the people on your list open a form, checked against a list you upload, a Google Sheet, your own web address, or a one-time code by e-mail or SMS (SMS through the WP SMS plugin).
* New: "Only once" values can compare exactly, ignoring case, or also ignoring Arabic and Persian letter forms (ي/ی, ك/ک). A repeated e-mail address now reads "This email address has already been used.", and you can change that text.
* New: E-mail fields suggest a fix for common typos ("Did you mean name@gmail.com?") with a one-click "Use this" button. It never blocks sending and is on for new e-mail fields.
* New: A custom HTML name attribute for text fields (for browser autofill and developers), checked to be safe and unique in the form.
* New: "Do not accept an empty form": a form setting that refuses a submission with nothing but empty answers or untouched default values, with your own message. The server checks it too.
* New: Suggestions while typing for text fields (a list the visitor can pick from or ignore).
* Fixed: A help text shown "while the field has focus" no longer moves the Send button away from a click.
* New: Choice groups: a line "## Group name" in "Add in bulk" (or the Group box of a choice) groups choices under a heading in drop-downs, multi-select lists, radio buttons and checkboxes. Shuffled choices stay in their group.
* New: Shared stock (Pro): one number of places shared by choices in several forms, for example the seats of one hall sold by two forms. The last place goes to exactly one visitor.
* New: Ranking results: the average rank and the points of each choice of a ranking question, as a table on the Responses screen with a CSV download, and in the public results of a survey.
* Changed: The ready-made list of Arab states is now called "Arab League member states" (the same 22 members).
* New: Verification codes: a form with any CAPTCHA (including a visible box, ALTCHA or the question CAPTCHA) asks for it before it sends a code by SMS or e-mail; the visitor solves it once for the code and the submit.
* New: Verification codes: the entry viewer and the CSV/Excel export show whether a mobile number or e-mail was verified, and when; e-mail tag {verified:field id}.
* New: Verification codes: an option per field to skip the code for signed-in users whose account e-mail (or the phone number saved in their profile) matches.
* New: Human Shield add-on: also guards the request for a verification code.
* New: Address & Postal add-on: a "Use my location" button fills an address group from the visitor's position (on a click, on secure pages only).
* New: Address & Postal add-on: "Same as" another address above (for example shipping same as billing), kept in step until unticked.
* New: E-mail smart tag {name:group} with the whole name in its format's order, or one part such as {name:group:first}.
* New: Saudi national address: an optional unit number and a 5-digit postcode format for new address groups.
* Fixed: Arabic names of Abu Dhabi, Dubai, Beni Suef and Matrouh in the province lists; saved answers keep what was typed.
* Changed: Address search and "Use my location" identify the plugin, not your site, to OpenStreetMap, as its usage policy asks.
* New: PDF viewer: show a PDF from your media library inside the form, with an "Open the PDF" button on phones and an optional download link. Free.
* New: Fill in the Blanks add-on (Free Plus): a sentence with small answer boxes, such as "The capital of France is [[capital]]". Each box is named for screen readers; the entry, the e-mail and the CSV show the answers in the sentence's order.
* New: Drawing Board add-on (Pro): turns a signature field into a drawing board with a pen, an eraser, six colours, three line widths and Undo. It works with a mouse, a pen or a finger, and the drawing is kept with the entry like a signature.
* Changed: A drawn signature or drawing can now be up to 1.5 MB; a larger one is refused with a message.
* New: Builder: select several fields at once (Shift-click, Ctrl/Cmd-click, Ctrl/Cmd+A for the step) and change the width, make them required, duplicate, move to another step or delete them in one go. Each action is one undo step; deleting warns when a Conditional Logic rule uses the fields.
* New: Builder: on a phone or tablet, "Select fields" lets you pick fields with a tap.
* New: Builder: a short note (up to 190 characters) can be saved with a version of the form and is shown in Versions.
* New: Builder: compact view shows every field as one line, for long forms.
* New: My fields (Pro add-on): save a group of fields, with their choices and rules, and add it to any form. Payment fields and secret keys are never saved.
* Changed: The Next, Previous and Send buttons of forms are now real buttons (better for keyboards and screen readers). They look and work the same. If a theme shows them differently, turn on Settings > General > Theme compatibility > "Use links for the Next, Previous and Send buttons (older themes)", or use the filter efb_legacy_link_buttons (value, form id).
* New: Builder: an Accessibility check lists problems in plain words (missing labels, low contrast, unclear link text and more), with "Go to field" and one-click fixes. It never blocks saving.
* New: A high contrast mode for the plugin's admin pages, per user (the half-circle button at the top).
* New: Labels "Inside the box" (floating labels) for one-line text boxes.
* New: Step backgrounds can be a picture from the Media Library, with a focus point, cover or fit, a colour overlay and a smaller picture on phones (Free Plus). The builder warns when the text would be hard to read and offers a one-click fix.

### Add-ons updated with this release

Upload these add-on zips before core 4.4.0 (release order, owner decision 3); `docs/release/RELEASE.en.md` lists them with their sha256.

* ALTCHA 1.0.2, Arabic Date Picker 1.0.4, Persian Date Picker 1.0.4, Persia Pay 1.0.9, Stripe 1.0.2, PayPal 1.0.3 and
  Cloudflare Turnstile 1.0.1: the theme fixes, the way back from the bank, and Turnstile's first version number, so the
  Add-ons page offers all of them as an Update. The calendars' style sheets carry the add-on's version, so browsers load
  the new ones.

* Hardening: a draft form takes nothing from visitors on any route and tells them no state (`Form_Status::refuses()`).
  An entry from a page that was opened while the form was published is still saved; a draft register form makes no
  account. The plugin's admins try their drafts as before. The older Stripe, PayPal and Persia Pay fields follow the
  form's rules (draft, members only) before a payment starts, also with an older add-on (`efb_gate_prepare()`).
* Hardening: the links of the register and password-recovery e-mails (new class `Emsfb\Account_Links`). The table keeps a
  keyed hash of a link's code; a link works once, and ends when the account's address or (recovery) its password changes;
  links mailed before the update work for their day. Activating an account keeps a role the owner gave it meanwhile.
  Recovery answers the same way for every address, headers included, also when it is asked again on the same page, and
  asks WordPress' `allow_password_reset` filter.
* Fixed: "Password recovery" on a login form with a CAPTCHA stayed on "Please wait" and sent nothing; an address that is
  pasted or filled in by the browser opens its Send button. Tests: `tests/test-login-recovery-browser.js`.
* Changed: the login form signs in with `wp_signon()` alone: WordPress' own cookies, the secure ones on https, and one
  `wp_login` (the extra cookie and the second `wp_login` are gone).
* Hardening: the login form takes 10 wrong passwords for one account, and 40 in all, from one address in 15 minutes, then
  asks the visitor to wait, however the account's name is written (160 in all behind a proxy that is not confirmed); the
  right password counts nothing
  (`Account_Links::sign_in()`, filter `efb_login_fail_max`, 0 = no limit of the plugin's own). Lockout plugins work as
  before. An application password is for the REST API only, as on `wp-login.php`.
* Changed: an incomplete account link (or another plugin's `?state=` in the address) sends no e-mail and no longer hides
  the page's form; the notice of a failed session, still used by the older Persia Pay checkout, goes out at most once a
  day and lists plugin names and versions only. Tests: `tests/test-account-forms-http.php`.
* Hardening: Auto-Populate's lookup (`autofill/get`) answers for the form of the page's own session and follows that
  form's rules (draft, members only, role, schedule, lock); one address asks at most 60 times a minute and 600 an hour
  (filter `efb_autofill_per_minute`). "Previously submitted entries" are the signed-in visitor's own ones
  (`Form_Gate::autofill_refused()`; needs the Auto-Populate add-on of this release); data sets and external APIs work as
  before, and a typed value is encoded in the API's address and body. With several search fields the form is looked up
  once all of them have a value, and a row of the data set has to match each. Tests: `tests/test-autofill-own-form-http.php`; in
  the add-ons' repository `tests/test-autofill-own-form.php`.
* Hardening: stricter checks of requests, rights and output across the plugin and its add-ons (the lines above). Every
  add-on that changed has a new version and the catalogue knows it, so a site with an older copy is offered Update:
  Persia Pay 1.0.7, PayPal 1.0.2, Google Sheets 1.0.2, Human Shield 0.1.4, Drawing Board, Omise, Payplug, PayTabs and Tap
  Payments 1.0.1, Paymob 1.1.1, Xendit 1.1.2; Stripe, SMS, Telegram, Conditional Logic, Auto-Populate, Address & Postal,
  ALTCHA, Question CAPTCHA and the Persian and Arabic date pickers declare their first one (1.0.1). Settings, keys and
  stored entries are not touched by an Update. Test: `tests/test-addon-version-offer-r21.php`.
* Hardening, second part (the calendar routes, the page a message, a payment or a saved form leads to): Persia Pay 1.0.8
  and Address & Postal, Telegram and the Persian and Arabic date pickers 1.0.2 are offered as Update. Address & Postal
  draws a map in a later step whole; the two date pickers run on WordPress's own jQuery.
* Hardening, third part (the page address of a message, and the add-ons' styles on a form's page): Address & Postal and the
  Persian and Arabic date pickers 1.0.3 are offered as Update. The style sheets of the two date pickers reach their own
  calendar only, and the search hint of a narrow map is not cut.
* Paymob: when the form has no name or mobile field, the visitor types them next to Pay (Paymob never gets "NA" for a missing value, owner decision 15); the settings show the Integration IDs as a table.
* Stripe and PayPal: the amount column of their payments table (`emsfb_pay_`) is `decimal(15,3)`; an existing `decimal(12,2)` column is widened once, so KWD, BHD, OMR and JOD amounts keep their three decimals (BUGS-FOUND row 135).
* Xendit: refunds made in the Xendit dashboard, outside Easy Form Builder, are recorded on the payment.
* Conditional Logic: conditions on the number of files of an upload field (stored as `gte` / `lte`); a jump over a step the visitor cannot see; named Undo entries in the builder; the add-on sends `efb:builder-mutate` (logic contract 1.1).
* Telegram, SMS and Auto-Populate screens: the page data holds no keys (`Setting_Secrets::page_copy()`), stored values are printed as text, and Telegram's page data and test send follow the screen's own capabilities.
* Telegram, Google Sheets, Auto-Populate: their settings, connections and credentials need `manage_options` (QA4-002); Telegram stays quiet on the Pro card (QA3-006).
* Human Shield: its screen shows the Pro card on other plans; the upload route needs a valid token like every protected route, and "Monitor only" (the default) blocks nothing by design (QA-4 note). Address: Address search leaves the menu on the Free plan.
* The add-on screens look like the plugin's own (shared header and save bar): the Security & Spam Protection screen is now named "Human Shield" (menu and heading), and the Stripe and PayPal payment lists are "Older Stripe payments" / "Older PayPal payments", shown only while that table holds payments of the gateway.

## 4.3.1.1

* Security: The limit on confirmation code lookups, and the other per-visitor limits, could be avoided in some cases (reported by thientc through WPScan). A visitor's address is now taken from the connection, or from a proxy you declared. IPv6 visitors are limited per network (/64), except on networks that stand for many people.
* Changed: If your site is behind a reverse proxy, load balancer or CDN (Cloudflare and others) and the web server does not already restore the visitor's address, declare the proxy (see the FAQ), otherwise all visitors share the proxy's address. Human Shield's "Trusted proxy IPs" list is used for this too.
* Fixed: The Shield Security silentCAPTCHA option now asks Shield about the visitor as Shield identifies it, so visitors behind a proxy that only Shield knows about are no longer refused.
* Fixed: On phones a signature drawn with a finger was refused with "This field is required", and with a speed plugin that delays or defers JavaScript (Hummingbird, WP Rocket, LiteSpeed Cache and others) the finger scrolled the page instead of drawing. The signature pad now starts whenever its script loads, a finger on the pad draws and does not move the page, and a signature drawn with a finger is saved with the form. Two signature fields on one form no longer draw on each other. The pad no longer changes the page's scrolling style, so the theme's layout is left as it is.
* Fixed: With Easy Form Builder excluded from a speed plugin's "Delay JavaScript" while jQuery or the page's inline scripts are still delayed, a visitor who read the page for more than 10 seconds before touching it saw "jQuery is not loaded" instead of the form, and a form whose data came late could not be sent. The form now waits for jQuery and its data and starts as soon as they arrive.
* Fixed: In the same setup, a first stroke on a signature pad on a phone scrolled the page and drew nothing. The pad is now ready before the first touch, and it keeps the finger from scrolling the page even before any script runs.
* Fixed: With a speed plugin that loads the scripts asynchronously (such as Hummingbird's Asset Optimization), the form could stay on its loading screen.
* Fixed: In the code finder, a file added to a reply was refused when the visitor's address had changed since the page was opened, for example on a phone that moved from Wi-Fi to mobile data.

## 4.3.1

* Improved: Forms use your theme's font; typed Jalali and Hijri dates are checked; offline answers come back after a reload; fixes for Stripe, PayPal, ZarinPal, SMS, Telegram, Google Sheets, Conditional Logic, Auto-Populate and the date pickers.

* Security: Stripe one-time payments are now verified with Stripe on the server before the form is submitted. A confirmation that fails for a moment after the card was charged is retried and the form is still submitted, and pending payments are re-checked in the background; an attempt that was declined or abandoned is marked Failed after an hour.

* Changed: Form emails are on by default. Updating from an older version turns "This site can send emails" on once if it was off (sites set up before 4.3.1 started with it off, and a failed email check used to switch it off). If you had turned it off on purpose, turn it off again in Panel > Settings > Email; it stays off. An email check no longer turns form emails off.

* Changed: The owner's notification email now includes the submitted answers and has Reply-To set to the visitor's address. The visitor's confirmation email keeps only the confirmation code and link unless the form chooses otherwise.

* Security: Fixed a stored cross-site scripting issue through the Signature field. A submitted signature must now be a complete, valid PNG image; it is stored as a re-encoded copy under the field's saved type, and every value shown in the response viewer is escaped, including responses saved by earlier versions.

* Security: Hardened every path that stores or shows visitor data. Each saved answer keeps the field's own label and type from the form, whatever the browser sent. Replies on the confirmation-code page are rebuilt from an allow-list (attachments must be uploads on this site); register forms no longer store the password or rows for fields the form does not have; notification emails are built from the validated answers and send the visitor copy to one verified address; the page link must be on this site's own domain; the confirmation-code finder escapes the code from the address bar; the response viewer only links http(s) attachments and ignores invalid colors, ratings and currencies; passwords saved by earlier versions are masked.

* Fixed: Saving the settings replaced the Stripe and PayPal secret keys with an internal placeholder, so payments then failed (Stripe answered 401). Secret keys are now saved as typed, and a placeholder is never stored or used as a key.

* Fixed: A double quote typed by a visitor showed as two apostrophes ('') in the response viewer, the entries list, the CSV export and the notification email. It now shows as a double quote, also in entries saved by earlier versions.

* Changed: In the CSV export a Signature field is a link to the signature image instead of the image data, which was thousands of characters long and could exceed a spreadsheet cell's limit. The link opens only for a logged-in user who may read responses; the signature is not made public.

* Fixed: Ticking the reCAPTCHA on the confirmation-code page sent a request the server refused, which logged a false "request failure". "Enable Google reCAPTCHA in the response box" can now be switched off after the site key was removed, and the page shows no reCAPTCHA without a site key (it used to block every lookup).

* Security: The Google reCAPTCHA on the confirmation-code page is now verified on the server for every lookup; before, it was checked only in the browser and could be skipped. Sites that turned it on (Settings > "Enable Google reCAPTCHA in the response box") need the secret key saved as well.

* Security: Uploaded archives must really be the archive type they are named as, and files containing a PHP open tag are refused.

* New: The Free plan has 20 form fields: terms and conditions, country list, star rating and heading joined the 16. Forms that already use them keep working on every plan.

* New: CSV export of form entries is free in every version.

* New: Stripe and PayPal payments are included in Free Plus.

* New: Import from Contact Form 7. The Create and Panel screens offer to copy your Contact Form 7 forms into Easy Form Builder in one click: fields, choices, required fields, notification addresses, the visitor confirmation email and the message after sending. A report for each form says what was carried over and what could not be, and why. Your Contact Form 7 forms are not changed or deleted. Optionally the new form replaces the old one on your pages; each page is saved as a revision first, so the change can be undone. The importer loads only on these screens.

* Improved: Only Persian sites check the Iran CDN; other sites no longer contact it.

* Fixed: Email addresses typed with Persian or Arabic digits, invisible direction marks, a fullwidth "@" or a Persian decimal separator were rejected as not valid (in forms, registration, login and password recovery).

* Fixed: The email check reported "not received" when the test message took more than 45 seconds to arrive (common with Microsoft 365 and hosts that queue mail). It now waits until the message arrives or the test expires.

* Fixed: The email check forced its own sender address over the one an SMTP plugin sets, so it failed on Microsoft 365 while form emails arrived. It now sends exactly like a form email.

* Fixed: A new form was missing from the Easy Form Builder block for up to an hour.

* Fixed: On phones, the field category tabs were cut off and Form Settings and Help were hidden in a sideways-scrolling toolbar.

* Fixed: Saving a form said "updated" even when the database refused the change or the form no longer existed, and the builder then discarded its local draft. A save that is not stored now says so, and the draft is kept.

* Fixed: Where Google Fonts, jsDelivr or gstatic.com hang instead of failing (common on some networks, for example in Iran), Easy Form Builder admin screens stayed blank or on "Please wait". These files no longer hold up the page.

* Fixed: The heading field's font size control was labelled "Height".

* Fixed: The admin email shortcode in email templates (shortcode_admin_email, shown in the default footer) now uses the site's Administration Email Address from Settings > General instead of the first user's address.

* Fixed: In Email Settings, the descriptions under the two weekly report switches were swapped.

* Fixed: A form holding a field the site's plan does not include (for example a signature after moving from Pro to Free) showed the plan notice but pushed the following fields and the Submit button outside the form. The rest of the form now works.

* Fixed: An entry with malformed data could stop the owner's notification email with a server error.

* New: Pages that show a form in their content, and the tracking and payment views, are kept out of page caches (LiteSpeed, WP Rocket, W3 Total Cache, WP Super Cache, WP Fastest Cache, WP-Optimize, Cache Enabler, SiteGround, Cloudflare and others). Pages with a form only in a sidebar, footer or widget stay cached. Developers can adjust this with the `emsfb_cache_bypass` filter.

* New: Form scripts are excluded from script optimizers (delay/defer, combine and minify JavaScript options) and wait for jQuery when it loads late, so forms also work with Cloudflare Rocket Loader.

* New: Each form gets a short-lived session before it is submitted. When a firewall, a REST API restriction or a rate limit blocks that step, the form falls back to the 4.3.0 request, which the server still fully validates.

* New: A dashboard notice reports form requests that fail on the server. It can be dismissed and shows details only on Easy Form Builder screens.

* Fixed: Network activation on WordPress Multisite caused a fatal error on admin pages, and sub-sites never got their database tables. Each sub-site now gets them the first time its dashboard opens.

* Fixed: The confirmation code (tracking) page caused a fatal error on WordPress versions before 6.5 with PHP 8.

* Fixed: Custom dashboard texts saved by version 3.x stopped the settings from saving.

* Fixed: Apostrophes inside email template styles (for example font names) were broken when the template was saved.

* Fixed: Form submissions and replies containing double quotes failed.

* Improved: Reinstalling add-ons after an update is time-limited, so admin pages no longer wait on an add-on server that does not answer.

* Improved: The email test report warns about active page caching plugins, and SiteGround and Swift Performance Lite are detected.

* Improved: Payment requests with malformed values get a clear error message instead of a server error.

* Improved: When a submission is refused (for example by Form Security & Spam Protection in strict mode or a rate limit), visitors see the actual reason instead of a generic error.

* Changed: Requires WordPress 5.7 or later and PHP 7.4 or later.

## 4.3.0

* Security: Improved form builder security and set up the i18n translation and localization infrastructure.

## 4.2.0

* New: Added an onboarding wizard for new installations, with setup progress and direct links to the relevant settings tabs.

* New: Added a weekly email deliverability report with delivery status, score, authentication checks, and recommendations.

* New: Added an Email Error Log and expanded email activity details in the Easy Form Builder dashboard widget.

* Improved: Improved email delivery handling, error reporting, and payment form notification reliability.

* Improved: Improved add-on installation and endpoint handling, including more resilient download and subscription flows.

* Improved: Improved form submission handling on cached pages and strengthened session, nonce, and recovery-token validation.

* Security: Hardened upload, recorder, login, registration, and tracking-code handling with additional validation and abuse protections.

* Changed: Updated the database schema to version 1.2. Existing installations run the schema upgrade automatically when the plugin loads.

## 4.1.3

* New: File upload form fields now have a built-in limit (3 files per field, no add-on needed), your own budget/size settings, server-side file-type enforcement, and fixed audio/video/screen recording uploads with clearer error messages.

* New: Setup guide for new installs, with direct links to each settings tab.

* New: Weekly email delivery report for your forms.

* Fixed: Stray empty paragraphs no longer appear between fields on themes/page builders that run wpautop after shortcodes.

* Fixed: Payment form notification emails could fail to send.

* Fixed: Forms keep working on cached pages instead of showing a security error.

* Improved: Faster page loads - forms no longer wait on a remote check to render.

## 4.1.2

* Fixed: Forms with file upload or recorder fields no longer get wrongly blocked by Form Security & Spam Protection in WordPress Form Builder.

* Fixed: Genuine visitors are no longer blocked when their browser or password manager auto-fills a hidden field.

* New: Audio, video, and screen recording fields released for WordPress Form Builder.

* Improved: Smarter spam scoring in Form Builder for recorder and file-upload forms, so real visitors aren't mistaken for bots.

* Fixed: Password field placeholder now displays correctly.

* Improved: Safe plugin loading - if any plugin file is missing after an update or an incomplete deploy, the plugin now stays inactive for that request and shows an admin notice asking for a reinstall, instead of causing a fatal error on the whole site.

## 4.1.1

* Fixed: Restored plugin files that were missing from the 4.1.0 release package on wordpress.org, which caused a fatal error after updating.

## 4.1.0

* New: Visual Conditional Logic Builder - build smart forms without code. Show or hide fields and steps, set/copy/clear values, jump to a step, dynamically change required/optional, run basic calculations, and combine conditions with numeric/date operators and nested AND/OR groups.

* New: Conditional workflows - route submissions with conditional email notifications, show a different thank-you message or redirect, and fire webhooks only when your conditions are met. Includes an in-builder Test mode and Inspector.

* New: Automated email deliverability monitor - sends a real test email through your server and verifies actual delivery (not just "sent") on activation, after each update, and weekly.

* New: AI-analyzed email deliverability report - the test email is inspected on the WhiteStudio server and analyzed with AI to produce a plain-language diagnosis, including a deliverability score, spam-score analysis (SpamAssassin), SPF/DKIM/DMARC authentication checks, delivery details, likely causes, and actionable recommendations, delivered to your admin email.

* New: One-click email test with live step-by-step progress and an instant deliverability score and grade, plus a weekly form activity digest (forms, page views, submissions, emails sent/failed).

* New: Multiple file uploads with improved upload progress feedback.

* New: Form builder autosave - never lose your work while designing a form.

* Improved: Session management and nonce refresh so forms served from cached pages stay valid and submittable.

* Improved: Smarter add-on management with automatic CDN failover and more resilient add-on downloads (retry, resume, and subscription handling).

* Security: Per-IP throttling for tracking-code lookups, an expanded list of blocked upload file extensions, a capability check for form preview, and hardened Google reCAPTCHA verification.

* Fixed: Guard against fatal errors on hosts that disable certain PHP functions.

* Tested up to WordPress 7.0.2

Looking for even older release notes? See the [full changelog archive](https://plugins.svn.wordpress.org/easy-form-builder/assets/changelog_old.txt).
