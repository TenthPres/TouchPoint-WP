# API surface tests

These tests fail when the plugin's public API changes in a way that could break code that uses it (something removed or
changed), so that those changes are deliberate rather than accidental. Additions (new classes, members, hooks, templates,
interfaces, or optional parameters) never fail; they're reported, and recorded the next time the snapshot is regenerated.

## What counts as public API

Only what is deliberately offered to themes and other code. A class member being `public` or `protected` does not make it
API: many are public only so that other classes in the plugin can use them, and they are free to change.

Something is API when its docblock contains an `@api` tag. `tests/api-surface.json` is a committed snapshot of:

- **Classes, interfaces, and traits** tagged `@api` in `src/TouchPoint-WP`: kind, abstract/final, parent, interfaces, and
  traits. Tagging a class means the class itself is supported (instantiating it, extending it, calling its static entry
  points); it does not cover its members.
- **Constants, properties, and methods** tagged `@api`, each individually: visibility, static/abstract/final, parameter
  names, types, defaults, by-reference/variadic, and return types. A class whose members are tagged but which is not
  itself tagged is tracked for those members only.
  A member counts whether the class declares it or inherits it, since callers don't care which class declares what they
  use, so moving a tagged member into a parent class isn't a change.  An override or implementation of a tagged member
  is also API, without repeating the tag.  A change to a tagged member in a parent class shows up under each subclass.
- **Hooks**: the filters and actions the plugin provides: `apply_filters` / `do_action` calls whose name starts with the
  plugin's prefix (`tp_`) or its token (`TouchPointWP_`), whether written as a literal (`'tp_use_css'`) or built from the
  `HOOK_PREFIX`, `SETTINGS_PREFIX`, or `TOKEN` constants. Hooks are recorded by their resolved name, so switching
  between those forms isn't a change. Names built from a variable are recorded with the variable expression, e.g.
  `tp_include_script_strtolower($name)`.
  These are all tracked, without tagging.
- **Templates**: files under `src/templates`, which themes may override. These are all tracked, without tagging.

Removing an `@api` tag is a change to the API, and the tests treat it as one.

## Marking something as API

Add `@api` to the docblock, after the description and other tags:

```php
/**
 * Get the Involvement that a post represents.
 *
 * @param WP_Post $post The post.
 *
 * @return Involvement
 * @api
 */
public static function fromPost(WP_Post $post): Involvement
```

Tag a member when a theme, a shortcode-style template, or the documentation in `docs/` tells people to use it, and
document it properly. New members are internal until someone tags them.

## Running

```powershell
composer install
composer test
```

On failure, PHPUnit lists each breaking change. Additions the snapshot doesn't have yet are listed too, without failing.
Lists are compared by name, not position, so order never matters.

## When a change is intentional

1. Update the relevant docs (`docs/`) and docblocks.
2. Regenerate the snapshot, then review the diff in `tests/api-surface.json`:

   ```powershell
   composer update-api-snapshot
   ```

3. Commit the snapshot with the change that caused it.

## Notes

- WordPress is not loaded. `tests/bootstrap.php` defines the few constants and stub classes (`WP_User`,
  `WP_User_Query`) needed for the plugin's files to declare their classes.
- Generate the snapshot with the PHP version CI uses (see `.github/workflows/tests.yml`); reflection output can differ
  slightly between PHP versions.

## Seeing what changed

`composer api-diff` compares the API in the working tree against the snapshot at a git ref (default `origin/master`), and sorts the differences into **breaking** (removed or changed signatures, removed hooks or templates, removed tags) and **additive** (new members, hooks, or templates; new optional parameters; a parameter that accepts more types; a class that gains a parent). Like the tests, it sees only tagged classes and members, but it always includes hooks and templates, which are tracked without tagging.

```
composer api-diff -- <ref> [--json] [--fail-on-breaking]
```

The API surface test uses the same comparison (`tests/ApiDiff.php`), failing only on breaking changes. `composer api-diff` is a report: on a long-running branch like `next`, it is the list of API changes to review before merging to `master`.
