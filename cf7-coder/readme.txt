=== HTML Editor for Contact Form 7 ===
Contributors: Wpcalc, lobov
Donate link: https://wow-estore.com/
Tags: cf7, contact form 7, html editor, code editor, redirect
Requires at least: 5.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

HTML editor for Contact Form 7 with form-tag highlighting, form preview, version history, spam protection and extra form options.

== Description ==
Contact Form 7 plugin allows editing forms with a standard textarea. This addon adds an HTML editor with code highlighter to each contact form and provides many useful options to enhance your forms.

= What's new in 2.0 =
* **Preview** the form in your theme before you save it
* **History**: compare the last 10 versions of a form and restore any of them
* **Mail check**: a mistyped tag such as [your-nmae] is marked before it gets into a letter
* **Status** of every form in the list: open, closed or in Test Mode
* **Spam protection for all forms** with one setting, and a counter of blocked submissions
* **More reliable submission limit**: no extra submissions when several people send the form at once

= Editor Features =
* **HTML Editor** with syntax highlighting powered by CodeMirror
* **Contact Form 7 form-tags highlighting** – types, names, options and values of tags like [text* your-name]
* **Autocomplete** – type [ to insert a form-tag; HTML tags and attributes with Ctrl+Space
* **Mail editor** – highlighting and mail-tag autocomplete in Mail and Mail (2) message bodies
* **Mail check** – mail-tags that the form doesn't have (a typo, a renamed field) are underlined in the message and listed above the mail fields; the Mail tab gets a mark
* **Preview** – see the unsaved form with the styles of your theme and its custom CSS, in desktop or phone width; nothing is sent from the preview
* **History** – each save keeps the previous version of the form with its mail, messages and options; compare it with the current one or restore it
* **Fullscreen mode** (F11) and **Dark Theme** (Material), remembered for each user
* **Editor height** – drag the corner of the editor; the height is remembered in your browser
* **Accessible** – editors have names for screen readers, Esc then Tab leaves the editor
* **Auto-close** brackets and tags, line numbers, search (Ctrl+F)
* Changes in the editor run the Contact Form 7 configuration validator

= Form Options (the "Extras" tab of the form editor) =
* **Status in the list of forms** - See which forms are in Test Mode, closed or open, and how many submissions of the limit are used (Contact Form 7 6.2+)
* **Test Mode** - The form is visible only to users who can edit it; submissions from visitors are rejected
* **Submission Limit** - Close the form after N sent submissions (with counter and reset); submissions in Test Mode are not counted
* **Schedule** - Open and close the form at a set date and time; the "closed" text is editable in the Messages tab
* **Redirect After Submit** - Redirect users to a URL after successful submission
  * Form fields in the URL, e.g. https://example.com/thanks?name=[your-name]
  * Support for ACF fields to get dynamic redirect URL from current page
  * Option to open redirect URL in new tab; if the browser blocks the tab, the visitor gets a link to the page
  * Option to force file download
* **Hide Form After Submit** - Hide the form and show only success message
* **Auto-hide Success Message** - Automatically hide success message after specified seconds
* **GA4 / GTM Event** - Send an event to GTM dataLayer or GA4 gtag.js on successful submission
* **Remove Auto Tags** - Disable automatic p and br tags (tags written in the editor are kept)
* **Disable Submit Button** - Prevent double submissions by disabling button during form submission
* **Scroll to Message** - Automatically scroll to the response message after form submission
* **Remove Refill** - Clear form fields after validation error (error messages stay visible)
* **Pre-fill Fields from URL** - Auto-fill form fields from URL parameters (e.g., ?your-email=test@example.com)
* **Custom CSS** - CSS for a single form with the {form} selector placeholder, loaded only with the form

= Spam Protection (no CAPTCHA) =
* **Honeypot** - Hidden trap field filled in only by bots
* **Time Check** - Reject forms submitted faster than N seconds
* **Counter** - See how many submissions each check has blocked in the form and when it was the last time

= Settings for All Forms (Contact → HTML Editor) =
* **Honeypot, Time Check and Disable Submit Button** - Switch them on for all forms at once; the own options of each form are kept
* **Conditional Script Loading** - Load CF7 scripts and styles (including reCAPTCHA and Turnstile) only on pages with contact form shortcode

= More Tools =
* [WP Coder](https://wordpress.org/plugins/wp-coder/) – a plugin for CSS, JavaScript, PHP and tracking codes (GTM, GA4) outside the form
* Soft SEO – a browser extension that checks the SEO of the page you have open, for example your contact page: [Chrome](https://chromewebstore.google.com/detail/soft-seo/dfilfogoaanmpjjlifgkbjlolclpbgcf), [Firefox](https://addons.mozilla.org/firefox/addon/soft-seo/)

To improve the plugin's functions and add new functions, write to us on the support [forum](https://wordpress.org/support/plugin/cf7-coder/).

= Support =
Search for answers and ask your questions at [forum](https://wordpress.org/support/plugin/cf7-coder/) or send requests on the [github](https://github.com/wow-company/cf7-coder/issues).


== Installation ==
* Installation option 1: Find and install this plugin in the `Plugins` -> `Add new` section of your `wp-admin`
* Installation option 2: Download the zip file, then upload the plugin via the wp-admin in the `Plugins` -> `Add new` section. Or unzip the archive and upload the folder to the plugins directory `/wp-content/plugins/` via ftp
* Press `Activate` when you have installed the plugin via dashboard.
* Go to `Contact` -> `Contact Forms` and open a form: the editor is in the `Form` and `Mail` tabs, the options are in the `Extras` tab
* Options for all forms are in `Contact` -> `HTML Editor`

== Frequently Asked Questions ==
= Does the plugin work without Contact Form 7? =
No. It adds the editor and the options to the forms of Contact Form 7, so that plugin must be installed and active.

= Does the preview save or send anything? =
No. The preview shows the code that is in the editor now. The form is not saved, and the submit button in the preview doesn't send a letter.

= How many versions of a form are stored? =
The last 10. A version appears when you save a form with changes. A developer can change the number with the `cf7_coder_versions_to_keep` filter. Versions are stored as WordPress revisions: they are deleted together with the form, and plugins that clean up revisions delete them too.

= Do I lose the current form when I restore an old version? =
No. The version that is being replaced goes to the history, so you can return to it. Only unsaved changes in the editor are lost.

= I switched on the time check and real messages are marked as spam. Why? =
Pages from a page cache may still have the old form without the time field. Clear the cache after you change this option. Submissions from browsers without JavaScript are also marked as spam.

= Why is there no Status column in the list of forms? =
It needs Contact Form 7 6.2 or newer. The other functions work with older versions too.

== Screenshots ==
1. HTML editor with highlighted Contact Form 7 form-tags
2. Preview of the form before saving
3. Mail check: a tag that is not in the form is marked
4. History: the last 10 versions of the form
5. Comparison of a version with the current form
6. Extras: Test Mode, limit, schedule, redirect and more
7. Status of each form in the list
8. Options for all forms
9. Fullscreen mode with the dark theme and autocomplete


== Changelog ==
= 2.0 =
* Added: preview of the form before saving, for a desktop and a phone
* Added: "History" tab – the last 10 versions of each form with comparison and restoring
* Added: "Status" column in the list of forms: Test Mode, closed, open, number of sent submissions (Contact Form 7 6.2+)
* Added: honeypot, time check and disabling of the submit button can be switched on for all forms at once (Contact → HTML Editor)
* Added: number of submissions blocked by the honeypot and the time check
* Added: mail-tags that are not in the form are marked in the mail editor and listed above the mail fields
* Added: a schedule that ends before it starts is reported when saving
* Fixed: the submission limit let extra submissions through when several were sent at the same time
* Fixed: submissions in Test Mode were counted in the submission limit
* Fixed: the plugin switched itself off when Contact Form 7 was inactive, and hidden forms became visible later
* Fixed: when the browser blocks the new tab of the redirect, the visitor gets a link to the page
* Fixed: the height of the editor was reset after saving; the editor can also be made smaller
* Fixed: the autocomplete list was hidden behind the editor in fullscreen mode
* Fixed: 'Load scripts only on pages with a form' removed the Contact Form 7 scripts in block themes
* Fixed: the submit button stayed disabled after a connection or server error; the form can be sent again
* Fixed: the link that installs Contact Form 7 when it is missing
* Improved: with 'Hide the form' the success message is not auto-hidden
* Improved: accessibility – the editors have names for screen readers; leave the editor with Esc, Tab; better contrast; hints are plain text instead of tooltips
* Improved: clearer layout of the Extras tab and the settings page

= 1.1.0 =
* Added: highlighting of Contact Form 7 form-tags and mail-tags in the editor
* Added: autocomplete of form-tag types (type [) and mail-tags
* Added: code editor for Mail and Mail (2) message bodies
* Added: fullscreen mode; the dark theme is now saved per user
* Added: "Extras" tab with all form options (moved from the Status box)
* Added: settings page (Contact → HTML Editor) for the global option "Load scripts only on pages with a form"
* Added: spam protection – honeypot and time check
* Added: submission limit and schedule; "form closed" message in the Messages tab
* Added: form fields in the redirect URL (?name=[your-name])
* Added: custom CSS for each form
* Added: GA4 gtag.js support for the analytics event
* Improved: 'Remove Auto tags' disables CF7 automatic paragraphs instead of removing all p/br tags
* Improved: front-end options use one script file instead of inline scripts
* Improved: Test Mode rejects submissions from visitors; visible to users who can edit the form
* Improved: the editor uses the WordPress code editor settings and respects the "Disable syntax highlighting" profile option
* Improved: conditional script loading also covers Cloudflare Turnstile
* Fixed: auto-hidden success message did not appear again on the next submission
* Improved: hidden (Test Mode) and closed forms are not rendered at all, their scripts are not loaded
* Improved: the analytics event is sent before a same-window redirect (waits for GTM / gtag up to 1 second)
* Improved: relative redirect URLs (/thank-you/) are accepted
* Improved: an invalid value in the Extras tab is shown when saving instead of silently blocking the save
* Added: Test Mode, limits, schedule and custom CSS also work with the legacy [contact-form ID "Title"] shortcode

= 1.0.2 =
* Fixed: HTML editor (syntax highlighting) did not load on the edit form screen with Contact Form 7 6.2+ (new admin menu structure)
* Fixed: plugin settings were reset by the Contact Form 7 live configuration check (REST dry-run) and by REST API saves
* Fixed: plugin settings were not saved when creating a new form; settings are now also copied on Duplicate
* Fixed: form options did not work for shortcodes with a numeric ID or a title
* Fixed: submit button stayed disabled after spam/aborted/unaccepted responses
* Fixed: 'Remove refill' also removed the validation error messages
* Fixed: URL pre-filled values were lost when Contact Form 7 reset the form (page caching)
* Fixed: Test Mode still printed form scripts for non-administrators
* Improved: changes in the HTML editor now trigger Contact Form 7 configuration validation
* Improved: editor is refreshed when the Form tab becomes visible

= 1.0.1 =
* Fixed: if enable 'Load scripts only on pages with shortcode' recaptcha show only page with shortcode
* Fixed: option 'Remove Auto tags p and br '

= 1.0 =
* Added: Redirect after submit with URL input
* Added: ACF field support for dynamic redirect URL
* Added: Open redirect in new tab option
* Added: Force download option for redirect URL
* Added: Hide form after submit (show only success message)
* Added: Disable submit button while sending to prevent double submissions
* Added: Pre-fill form fields from URL parameters
* Added: GA/GTM Event tracking on successful form submission
* Added: Scroll to message after form submission
* Added: Auto-hide success message with configurable timeout
* Added: Remove refill option (clear fields after validation error)
* Added: Conditional loading of CF7 scripts only on pages with shortcode
* Improved: Tag generator integration with CodeMirror editor

= 0.2 =
* Added: Dark theme support.
* Added: Vertical resize option for the editor.

= 0.1 =
* Initial release

== Upgrade Notice ==
= 2.0 =
Form preview, version history, mail-tag check, form statuses and spam protection for all forms. Fixes the submission limit with simultaneous submissions. Your forms and their options are kept.
