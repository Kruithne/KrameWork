## KrameWork\Mailing\MailTemplate

***Table of Contents***
* **Overview** - Information about the class.
* **Examples** - Usage examples.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
`MailTemplate` holds the HTML source and the plain-text source of a mail body. `apply()` fills the placeholders and sets the `htmlContent` and `plainContent` of a [Mail](Mail.md). Use [MailTemplateLoader](MailTemplateLoader.md) to load a template from files.

Placeholders use the `{key}` syntax:

placeholder | HTML part | plain-text part
--- | --- | ---
`{key}` | Value with HTML escaping. | Value as it is.
`{!key}` | Value as it is. Use only for trusted HTML. | Value as it is.

A placeholder with no value stays in the output. A value that contains a placeholder is not replaced again.

If one source is null, the mail has only the other part. If both sources are set, the mail is sent as `multipart/alternative`, and the mail client shows the plain text when it cannot show HTML.

> **Note**: `apply()` sets the plain-text encoding to quoted-printable, so non-ASCII text is safe.

___
### Examples
```php
$template = new MailTemplate('<p>Hello {name}</p>{!footer}', 'Hello {name}');

$mail = new Mail();
$mail->setSender('no-reply@bar.net');
$mail->to->add('foo@bar.net');
$mail->setSubject('Hello');
$template->apply($mail, ['name' => 'Foo <3', 'footer' => '<p>Bar.net</p>']);
$mail->send();

// HTML part: <p>Hello Foo &lt;3</p><p>Bar.net</p>
// Plain-text part: Hello Foo <3
```
___
### Functions
##### > __construct() : `void`
MailTemplate constructor.

parameter | type | description
--- | --- | ---
`$html` | `string\|null` | HTML source. Null to send plain text only.
`$text` | `string\|null` | Plain-text source. Null to send HTML only.
##### > apply() : `void`
Fill the placeholders and set the content of a mail. In the HTML part, `{key}` is escaped and `{!key}` is not.

parameter | type | description
--- | --- | ---
`$mail` | `Mail` | Mail to set the content of.
`$values` | `array` | Values for the placeholders, as an array of key to value.
