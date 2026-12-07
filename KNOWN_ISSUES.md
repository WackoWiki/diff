# Known Issues

This document tracks known issues in the modernized PHP 8.4+ port of the
classic diff library. These are quirks inherited from the original
Perl → PHP port lineage and are documented here to ensure they are not
lost during future maintenance.

---

## Resolved Issues

### Issue #1: Multi-digit numbers only parse first digit (FIXED)

**Severity:** Medium (affected line-count calculations)

**Affected versions:** All versions before the PHP 8.4 modernization

**Description:**

When a directive state encountered a multi-digit number (e.g., `10`, `12`),
only the FIRST digit was parsed into `$value`. Subsequent digits were
silently skipped.

**Examples:**

| Input          | Expected argument  | Actual argument (before) |
|----------------|-------------------|--------------------------|
| `"5a10\n"`     | `[5, 0, 10, 0]`   | `[5, 0, 1, 0]`           |
| `"3,5c8,10\n"` | `[3, 5, 8, 10]`   | `[3, 5, 8, 1]`           |

**Root cause:**

Not the digit loop itself — the loop was intact. The real culprit was the
character accessor in `Side`, which used the short ternary operator as a
fallback for "end of string":

```php
$this->character = mb_substr($this->content, $this->cursor, 1) ?: '';
```

The string `"0"` is falsy in PHP, so every `0` character was replaced by the
empty string. The parser therefore stopped the digit loop at the first `0`
and never saw the rest of the number.

**Resolution:**

`mb_substr()` already returns an empty string when the cursor points behind
the end of the content, so the fallback is not needed at all. The accessor
was extracted into `Side::character_at()` and the falsy fallback removed:

```php
private function character_at(int $cursor): string
{
	return mb_substr($this->content, $cursor, 1);
}
```

The digit value itself is now computed by `Side::digit_value()` instead of
the invalid string arithmetic `$this->character - '0'`.

---

### Issue #2: `'a'` and `'c'` directives return false from `decode_directive_line()` (FIXED)

**Severity:** Medium (affected diff display logic)

**Affected versions:** All versions before the PHP 8.4 modernization

**Description:**

`decode_directive_line()` returned `false` (indicating a parse error) for
well-formed `'a'` and `'c'` directives, but returned `true` for `'d'`
directives. The argument array and the directive letter were populated
correctly before the false return.

**Examples:**

```
Input                | Expected  | Actual (before)
---------------------|-----------|---------------
"5a10\n"             | true      | false
"3,5c8,10\n"         | true      | false
"5,7d3\n"            | true      | true ✓
```

**Root cause:**

The same falsy `"0"` bug as in Issue #1. In `"5a10\n"` the number `10` was
truncated to `1`, which left the parser sitting on the wrong character when
it reached the final state. That state requires a newline, but the parser
saw the empty string instead, and reported an error.

Fixing Issue #1 fixed Issue #2 as well.

**Resolution:**

With the character accessor fixed, all three directive letters parse
correctly:

| Input            | Result | Directive | Argument          |
|------------------|--------|-----------|-------------------|
| `"5a10\n"`       | `true` | `a`       | `[5, 0, 10, 0]`   |
| `"5,7d3\n"`      | `true` | `d`       | `[5, 7, 3, 0]`    |
| `"3,5c8,10\n"`   | `true` | `c`       | `[3, 5, 8, 10]`   |
| `"5,7a10,12\n"`  | `true` | `a`       | `[5, 7, 10, 12]`  |

---

### Issue #0: `$value` carry-over between states (FIXED)

Previously, when a directive slot had no digit content, `$value`
retained the previous state's digit parse value. This caused slots
like `argument[1]` and `argument[3]` to mirror the previous slot
rather than being `0`.

**Example:** `"5a10\n"` previously produced `[5, 5, 1, 1]`.

**Resolution:** Fixed by ensuring `$value` is reset at the start of
each outer-loop iteration. Now correctly produces `[5, 0, 10, 0]`.

---

### Issue #3: The character `0` was dropped when splitting text into words (FIXED)

**Severity:** Medium (silently changed the compared content)

**Description:**

`Side::split_file_into_words()` lost every `0` character, because the same
falsy `"0"` bug turned it into an empty string and ended the word early.

**Example:**

| Input       | Output before | Output after |
|-------------|---------------|--------------|
| `"a0 b"`    | `"a\nb\n"`    | `"a0\nb\n"`  |
| `"version 1.0"` | `"version 1.\n"` | `"version 1.0\n"` |

**Resolution:** Same as Issue #1 — the falsy fallback was removed from the
character accessor.

---

## Open Issues

### Issue #4: Digits from non-ASCII scripts are read as 0

**Severity:** Low (diff directives are always ASCII in practice)

**Description:**

`Side::isdigit()` recognises every Unicode decimal digit, but
`Side::digit_value()` only converts ASCII digits (`0`–`9`). A directive
line that uses, for example, Arabic-Indic digits is parsed without an
error, but the line numbers are read as `0`.

**Workaround for callers:**

Diff directive lines are produced by `Diff\DiffFormatter` and always use
ASCII digits. No action is required for normal usage.

---

## Tracking

These issues are tracked for resolution in a future release. To
contribute a fix:

1. Fork the repository
2. Reference this file (`KNOWN_ISSUES.md`) in your commit
3. Add a regression test that demonstrates the fix
4. Submit a pull request

**Status:** Open
**Target:** v1.1.0
