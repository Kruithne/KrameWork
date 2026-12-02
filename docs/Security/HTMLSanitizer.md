## KrameWork\Security\HTMLSanitizer

***Table of Contents***
* **Overview** - Information about the class.
* **Example** - Example usage of the class.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
`HTMLSanitizer` removes unsafe markup from an HTML fragment, such as content from a rich text editor. It uses an allowlist. Markup that is not on the allowlist is removed. It needs the PHP `dom` extension.

The sanitizer parses the fragment with `DOMDocument`, then writes new HTML from the parsed tree:
- An allowed element is kept with its allowed attributes only.
- An element that is not allowed is removed, but its content is kept. For example, `<font>text</font>` becomes `text`.
- These elements are removed with their content: `script`, `style`, `iframe`, `object`, `embed`, `svg`, `math`, `template`, `noscript`, form controls and the other elements in `HTMLSanitizer::DROP_ELEMENTS`. If you allow one of these elements, the allowlist applies instead.
- Comments and processing instructions are removed.
- Unclosed elements are closed. The output is always well-formed.
- Text is escaped (`&`, `<` and `>`). Quotes in text are not escaped.
- Invalid UTF-8 is replaced.

Attribute checks:
- URL attributes (`href`, `src`, `cite` and others in `HTMLSanitizer::URL_ATTRIBUTES`) must use an allowed scheme, or be relative. The default schemes are `http`, `https`, `mailto` and `tel`. The check ignores whitespace and control characters, so `java&#9;script:` is removed.
- Event handler attributes (names that start with `on`), attributes with a namespace (names that contain `:`) and `srcset` are always removed, also if you allow them with `allowElement()`.
- `class` keeps only names with `A-Z`, `a-z`, `0-9`, `_` and `-`.
- `style` keeps only allowed CSS properties. The value can contain only letters, digits, spaces, `#`, `.`, `,`, `%` and `-`. This removes `url()`, `expression()` and escapes. The default allows `text-align` only.
- `dir`, `loading`, `scope`, `target` and the `type` of `ol` must have a known value.
- Number attributes (`colspan`, `rowspan`, `span`, `start`) must be integers. `width` and `height` must be an integer or a percentage.
- A link with `target="_blank"` gets `rel="noopener noreferrer"`.
- An `img` without a safe `src` is removed.

The default allowlist (`HTMLSanitizer::DEFAULT_ELEMENTS`) contains text, heading, list, table, link, image, quote and code elements. The global attributes `class`, `title`, `dir` and `lang` are allowed on all of them.
___
### Example
```php
$sanitizer = new HTMLSanitizer();
print($sanitizer->sanitize('<p onclick="steal()">Hi <script>alert(1)</script><a href="javascript:alert(1)">link</a></p>'));
// > <p>Hi <a>link</a></p>

// Change the allowlist.
$sanitizer->allowElement('video', ['src', 'controls', 'poster'])
	->removeElement('img')
	->setSchemes(['https'])
	->setStyles(['text-align', 'float']);

// Start from an empty allowlist.
$basic = new HTMLSanitizer(['p' => [], 'a' => ['href'], 'strong' => [], 'em' => []]);
$basic->setGlobalAttributes([]);
$basic->setStyles([]);
```
Sanitize HTML when you save it, then output it without escaping. Do not change the HTML after you sanitize it.
___
### Functions
##### > __construct() : `void`
HTMLSanitizer constructor.

parameter | type | description
--- | --- | ---
`$elements` | `array|null` | Map of element name to a list of allowed attribute names. `null` uses the default allowlist.

##### > allowElement() : `HTMLSanitizer`
Allow an element and a set of attributes on it. If the element is already allowed, the new attribute list replaces the old list. Returns the sanitizer.

parameter | type | description
--- | --- | ---
`$name` | `string` | Element name, for example `figure`.
`$attributes` | `string[]` | Attribute names allowed on this element.

##### > removeElement() : `HTMLSanitizer`
Remove an element from the allowlist. The element is removed from the output, but its content is kept. Returns the sanitizer.

parameter | type | description
--- | --- | ---
`$name` | `string` | Element name.

##### > setGlobalAttributes() : `HTMLSanitizer`
Set the attributes that are allowed on all allowed elements. Returns the sanitizer.

parameter | type | description
--- | --- | ---
`$attributes` | `string[]` | Attribute names.

##### > setSchemes() : `HTMLSanitizer`
Set the URL schemes that are allowed in URL attributes. Relative URLs are always allowed. Returns the sanitizer.

parameter | type | description
--- | --- | ---
`$schemes` | `string[]` | Scheme names, for example `https`.

##### > setStyles() : `HTMLSanitizer`
Set the CSS properties that are allowed in the `style` attribute. An empty list removes all `style` attributes. Returns the sanitizer.

parameter | type | description
--- | --- | ---
`$properties` | `string[]` | CSS property names, for example `text-align`.

##### > getElements() : `array`
Get the allowed elements. The result is a map of element name to a list of allowed attribute names.

##### > getGlobalAttributes() : `string[]`
Get the attributes that are allowed on all allowed elements.

##### > getSchemes() : `string[]`
Get the URL schemes that are allowed in URL attributes.

##### > getStyles() : `string[]`
Get the CSS properties that are allowed in the `style` attribute.

##### > sanitize() : `string`
Remove all markup that is not on the allowlist and return clean HTML.

parameter | type | description
--- | --- | ---
`$html` | `string` | HTML fragment to clean.
