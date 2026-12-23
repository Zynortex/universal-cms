# Bundled modules

Pages and Blog are enabled by the installer. The others are switched on in **System → Modules**. All of them can also be installed from a zip: `scripts/build-modules.sh` packs each one into `build/modules/`.

## Forms

Contact and request forms without code: **Content → Forms**.

- Fields: text, email, phone, long text, list, checkbox, consent to data processing with a link to the policy. Any field can be required; the order is changed with arrows or by dragging.
- To show a form, insert the shortcode `[form contact]` into a page or a post, where `contact` is the code of the form, or turn on **Show on the home page**. A shortcode inside a code block stays text.
- Submissions are in **Content → Submissions**; unread ones are counted in the menu. **Export to CSV** makes a file for Excel. Cells that Excel would run as a formula are escaped.
- Notifications go by email (set up **System → Mail** first) and to Telegram: create a bot with @BotFather, enter its token and the chat ID. The token is stored encrypted and never returned to the browser.
- A submission is saved before any notification is sent, and the visitor does not wait for them. If the mail server or Telegram fails, the error is shown in the submission, where the notifications can be sent again.
- Spam protection: a hidden field, a minimum time to fill in the form (3 seconds) and a limit of 5 submissions in 10 minutes from one IP address, which can be changed in the settings. The address itself is not stored with the submission.

Permissions: `forms.manage` for the forms, `forms.submissions` for the submissions and the export.

The template is `forms::form`; a theme can replace it with `views/modules/forms/form.blade.php` or style the `cms-form*` classes.
