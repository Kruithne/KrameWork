## KrameWork\Mailing\MailTemplateLoader

***Table of Contents***
* **Overview** - Information about the class.
* **Examples** - Usage examples.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
`MailTemplateLoader` loads a [MailTemplate](MailTemplate.md) from a directory. Each template has an `.html` file, a `.txt` file, or both. A template must have one or the other.

The loader puts each part into the layout file with the same extension, for example `base.html` and `base.txt`. The layout contains `{!content}` where the template goes. If a layout file does not exist, the part is used without a layout. The layout can also use the placeholders of the template, for example `{host}`.

Use one loader for all mails of a site, so that the user system, a newsletter and other modules use the same layout.

The loader can keep the loaded templates in an `IDataCache`. Then it does not read the files for each mail. The cache key starts with `_kwMailTemplate`.

> **Note**: With a cache, a changed template file is not read again until the cache entry expires. Flush the cache after a deploy, or set `$cacheTTL`.

> **Note**: Use only template names from your code. Do not use a name from user input.

___
### Examples
Template files:
```
mail/
	base.html             <div class="card">{!content}</div><p>{!footer}</p>
	base.txt              {!content} -- Bar.net
	account_verify.html   <p>Your code is <b>{code}</b></p>
	account_verify.txt    Your code is {code}
	password_changed.txt  Your password changed.
```

A shared mailer for the site:
```php
class SiteMailer
{
	public function __construct(private IMailTransport $transport, private MailTemplateLoader $templates) {}

	public function send(string $to, string $subject, string $template, array $values = [], string $footer = ''): void {
		$mail = new Mail();
		$mail->setSender('no-reply@bar.net', 'Bar.net');
		$mail->to->add($to);
		$mail->setSubject($subject);
		$this->templates->load($template)->apply($mail, $values + ['footer' => $footer]);
		$mail->send($this->transport);
	}
}

$templates = new MailTemplateLoader(__DIR__ . '/mail', 'base', new APCu('myapp:'));
$mailer = new SiteMailer(new SMTPTransport('smtp.bar.net'), $templates);
```

The user system and a newsletter use the same mailer:
```php
class UserMailer implements IUserMailer
{
	public function __construct(private SiteMailer $mailer) {}

	public function sendVerificationCode(int $userID, string $email, string $token, string $code): void {
		$this->mailer->send($email, 'Verify your account', 'account_verify', ['code' => $code]);
	}

	public function sendPasswordReset(int $userID, string $email, string $token): void {
		$this->mailer->send($email, 'Reset your password', 'account_recovery', ['token' => \urlencode($token)]);
	}

	public function sendPasswordChanged(int $userID, string $email): void {
		$this->mailer->send($email, 'Your password changed', 'password_changed');
	}
}

$users = new UserManager($db, new UserMailer($mailer));

$footer = '<a href="https://bar.net/unsubscribe">Unsubscribe</a>';
$mailer->send('foo@bar.net', 'News', 'newsletter', ['article' => $articleHtml], $footer);
```
___
### Functions
##### > __construct() : `void`
MailTemplateLoader constructor.

parameter | type | description
--- | --- | ---
`$directory` | `string` | Directory that contains the template files.
`$layout` | `string\|null` | Name of the layout file, without the extension. Null for no layout. Default is `base`.
`$cache` | `IDataCache\|null` | Cache for the loaded templates. Null to read the files each time.
`$cacheTTL` | `int` | Time in seconds to keep a template in the cache. Zero for no limit.
##### > load() : `MailTemplate`
Load a template and put it into the layout.

parameter | type | description
--- | --- | ---
`$name` | `string` | Name of the template, without the extension.

exception | reason
--- | ---
`FileNotFoundException` | The template has no `.html` or `.txt` file, or a file cannot be read.
`CacheOperationException` | The cache could not store the template.
