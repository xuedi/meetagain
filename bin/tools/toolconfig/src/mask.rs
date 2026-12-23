//! Hides personal data in the text a tool is about to print.
//!
//! [`identifiers`] masks what is recognisable by its shape alone: addresses, IPs, query strings
//! and long tokens. [`message`] masks quoted values on top, for exception messages, which quote
//! the value that broke. Quoted PHP class names survive, because they make a message useful.

use std::net::Ipv6Addr;
use std::sync::LazyLock;

use regex::{Captures, Regex};

pub const MASKED: &str = "(masked)";

const TOKEN_MIN_LENGTH: usize = 16;

static EMAIL: LazyLock<Regex> = LazyLock::new(|| pattern(r#"[^\s<>"'`(),:;=/?&|\[\]{}]+(?:@|%40)[^\s<>"'`(),:;=/?&|\[\]{}]+"#));
static QUERY: LazyLock<Regex> = LazyLock::new(|| pattern(r#"(?:([\w/.%)-])\?[\w%\[]|\?[^\s"'<>=]*=)[^\s"'<>]*"#));
static IPV4: LazyLock<Regex> = LazyLock::new(|| pattern(r"\b\d{1,3}(?:\.\d{1,3}){3}\b"));
static IPV6: LazyLock<Regex> = LazyLock::new(|| pattern(r"[\w:.]*:[\w:.]*:[\w:.]*"));
static TOKEN: LazyLock<Regex> = LazyLock::new(|| pattern(r"[A-Za-z0-9_-]+"));
static CLASS_NAME: LazyLock<Regex> =
    LazyLock::new(|| pattern(r"^\\?[A-Z]\w*(?:\\[A-Z]\w*)+(?:@anonymous)?(?:::\$?\w+(?:\(\))?)?$"));
static MIGRATION: LazyLock<Regex> = LazyLock::new(|| pattern(r"^Version\d{14}$"));

fn pattern(source: &str) -> Regex {
    Regex::new(source).expect("a fixed pattern compiles")
}

pub fn identifiers(text: &str) -> String {
    let text = QUERY.replace_all(text, |found: &Captures| {
        let before = found.get(1).map_or("", |m| m.as_str());
        format!("{before}?{MASKED}")
    });
    let text = EMAIL.replace_all(&text, |found: &Captures| {
        if found[0].ends_with("@anonymous") { found[0].to_string() } else { MASKED.to_string() }
    });
    let text = IPV4.replace_all(&text, MASKED);
    let text = IPV6.replace_all(&text, |found: &Captures| mask_ipv6(&found[0]));

    mask_tokens(&text)
}

pub fn message(text: &str) -> String {
    identifiers(&mask_quoted(text))
}

pub fn is_class_name(text: &str) -> bool {
    CLASS_NAME.is_match(text)
}

fn mask_ipv6(candidate: &str) -> String {
    let address = candidate.trim_end_matches(['.', ':']);
    let is_address = |text: &str| text.contains(|c: char| c.is_ascii_hexdigit()) && text.parse::<Ipv6Addr>().is_ok();
    if is_address(candidate) || is_address(address) {
        return MASKED.to_string();
    }
    candidate.to_string()
}

fn mask_tokens(text: &str) -> String {
    TOKEN
        .replace_all(text, |found: &Captures| {
            let token = &found[0];
            let start = found.get(0).map_or(0, |m| m.start());
            let has_digit = token.bytes().any(|b| b.is_ascii_digit());
            let is_name = MIGRATION.is_match(token) || is_namespaced(&text[..start], token);
            if token.len() < TOKEN_MIN_LENGTH || !has_digit || is_name {
                return token.to_string();
            }
            MASKED.to_string()
        })
        .into_owned()
}

fn is_namespaced(before: &str, token: &str) -> bool {
    let Some(namespace) = before.strip_suffix('\\') else { return false };
    namespace.ends_with(|c: char| c.is_ascii_alphanumeric()) && token.starts_with(|c: char| c.is_ascii_uppercase())
}

/// A quote that never closes hides the rest of the text: titles arrive cut off in the middle.
fn mask_quoted(text: &str) -> String {
    let mut out = String::with_capacity(text.len());
    let mut rest = text;
    while let Some((start, open)) = rest.char_indices().find(|(at, c)| opens_quote(rest, *at, *c, &out)) {
        let body_start = start + open.len_utf8();
        let body = &rest[body_start..];
        out.push_str(&rest[..body_start]);
        let Some(end) = closing_quote(body, open) else {
            out.push_str(MASKED);
            return out;
        };
        let quoted = &body[..end];
        out.push_str(if quoted.is_empty() || is_class_name(quoted) { quoted } else { MASKED });
        let close = body[end..].chars().next().map_or(0, char::len_utf8);
        out.push_str(&body[end..end + close]);
        rest = &body[end + close..];
    }
    out.push_str(rest);
    out
}

/// An apostrophe inside a word opens nothing, so "can't" does not pair up with a later quote.
fn opens_quote(rest: &str, at: usize, c: char, printed: &str) -> bool {
    let before = rest[..at].chars().next_back().or_else(|| printed.chars().next_back());
    match c {
        '"' | '\u{201c}' | '\u{201e}' | '\u{00ab}' | '\u{2018}' | '\u{201a}' => true,
        '\'' => !before.is_some_and(char::is_alphanumeric),
        _ => false,
    }
}

fn closing_quote(body: &str, open: char) -> Option<usize> {
    let closes = |c: char| match open {
        '\u{201c}' => c == '\u{201d}',
        '\u{201e}' => matches!(c, '\u{201c}' | '\u{201d}'),
        '\u{00ab}' => c == '\u{00bb}',
        '\u{2018}' => c == '\u{2019}',
        '\u{201a}' => matches!(c, '\u{2018}' | '\u{2019}'),
        same => c == same,
    };
    body.char_indices().find_map(|(at, c)| {
        let after = body[at + c.len_utf8()..].chars().next();
        let inside_word = matches!(open, '\'' | '\u{2018}' | '\u{201a}') && after.is_some_and(char::is_alphanumeric);
        let escaped = body[..at].ends_with('\\');
        (closes(c) && !inside_word && !escaped).then_some(at)
    })
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn addresses_ips_queries_and_tokens_are_masked() {
        for (text, expected) in [
            ("mail to erika@example.org failed", "mail to (masked) failed"),
            ("erika%40example.org", "(masked)"),
            ("from 203.0.113.9:443", "from (masked):443"),
            ("from 2001:db8::1 and ::1.", "from (masked) and (masked)"),
            ("GET /en/search?q=erika&x=1 HTTP", "GET /en/search?(masked) HTTP"),
            ("GET /en/search?erika", "GET /en/search?(masked)"),
            ("/support/thread/9f86d081884c7d659a2feaa0c55ad015", "/support/thread/(masked)"),
        ] {
            assert_eq!(identifiers(text), expected, "{text}");
        }
    }

    #[test]
    fn code_and_times_stay_readable() {
        for text in [
            "App\\Security\\OAuth2AuthenticationException::fromToken()",
            "DoctrineMigrations\\Version20261205120000 failed",
            "Version20261205120000 failed",
            "at 2026-12-23 10:15:00, took 12 ms",
            "must be of type ?string, null given",
            "VALUES (?, ?, ?)",
            "class@anonymous",
            "EventRepository::findUpcomingEventsForMember",
        ] {
            assert_eq!(identifiers(text), text);
        }
    }

    #[test]
    fn quoted_values_are_masked_and_class_names_kept() {
        for (text, expected) in [
            ("Duplicate entry 'Erika' for key 'name'", "Duplicate entry '(masked)' for key '(masked)'"),
            ("Duplicate entry 'O'Brien' for key", "Duplicate entry '(masked)' for key"),
            ("can't find 'Erika' here", "can't find '(masked)' here"),
            ("Undefined method \"App\\Entity\\User::getFoo()\"", "Undefined method \"App\\Entity\\User::getFoo()\""),
            ("\"App\\Entity\\User\" object \"Erika\"", "\"App\\Entity\\User\" object \"(masked)\""),
            ("{\"name\":\"Erika \\\"E\\\" M\"}", "{\"(masked)\":\"(masked)\"}"),
            ("Name \u{201e}Erika\u{201c} taken", "Name \u{201e}(masked)\u{201c} taken"),
        ] {
            assert_eq!(message(text), expected, "{text}");
        }
    }

    #[test]
    fn a_quote_cut_off_by_truncation_hides_the_rest() {
        assert_eq!(message("Failed for \"Erika Muster"), "Failed for \"(masked)");
        assert_eq!(message("Failed for 'Erika\nMuster"), "Failed for '(masked)");
    }
}
