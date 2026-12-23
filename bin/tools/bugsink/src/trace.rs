//! Masks the stack trace BugSink renders as markdown.
//!
//! The format is BugSink's `events/markdown_stacktrace.py`, which it does not promise to keep.
//! A line whose shape is not recognised is therefore masked, never passed on.

use std::sync::LazyLock;

use regex::Regex;
use toolconfig::mask::{self, MASKED};

const SECTION_LINES: &[&str] = &[CHAINED, THREADS, "_No stacktrace found._", "_No stacktrace available._"];
const CHAINED: &str = "**During handling of the above exception, another exception occurred:**";
const THREADS: &str = "# Threads";
const NO_SOURCE: &str = "_no source context available_";
const LOCALS: &str = "#### Locals";

static FRAME: LazyLock<Regex> = LazyLock::new(|| {
    pattern(r"^### \S+(?::\d+)?(?: in `[^`]+`)? \[(?:in-app|external)\](?: \(no sourcemap for debug_id [\w-]+\))?$")
});
static SOURCE: LazyLock<Regex> = LazyLock::new(|| pattern(r"^(?:▶| ) +\d+ \|"));
static LOCAL: LazyLock<Regex> = LazyLock::new(|| pattern(r"^\* `(\$?\w+)` = `"));
static TYPE: LazyLock<Regex> = LazyLock::new(|| pattern(r"^[\w\\]+(?:@anonymous)?$"));

fn pattern(source: &str) -> Regex {
    Regex::new(source).expect("a fixed pattern compiles")
}

#[derive(Clone, Copy, PartialEq)]
enum State {
    Message,
    Frame,
    Locals,
    OpenValue,
}

pub fn mask_trace(trace: &str) -> String {
    let mut out: Vec<String> = Vec::new();
    let mut message: Vec<&str> = Vec::new();
    let mut state = State::Message;
    let mut after_blank = false;

    for line in trace.lines() {
        let starts_section = after_blank && (FRAME.is_match(line) || SECTION_LINES.contains(&line));
        after_blank = line.is_empty();

        if state == State::OpenValue {
            if line.ends_with('`') {
                state = State::Locals;
            }
            continue;
        }
        if starts_section {
            flush_message(&mut message, &mut out);
            out.push(line.to_string());
            state = if FRAME.is_match(line) || line == THREADS { State::Frame } else { State::Message };
            continue;
        }
        state = match state {
            State::Message => {
                message.push(line);
                State::Message
            }
            State::Locals => mask_local(line, &mut out),
            _ => mask_frame_line(line, &mut out),
        };
    }
    flush_message(&mut message, &mut out);
    out.join("\n")
}

/// The message is masked as one text, because a quoted value can run over several lines.
fn flush_message(message: &mut Vec<&str>, out: &mut Vec<String>) {
    if message.is_empty() {
        return;
    }
    let first = message.iter().position(|line| !line.is_empty()).unwrap_or(0);
    let exception_type = message[first].strip_prefix("# ").filter(|name| TYPE.is_match(name));
    let text_from = if exception_type.is_some() { first + 1 } else { 0 };
    out.extend(message[..text_from].iter().map(|line| line.to_string()));
    if text_from < message.len() {
        out.push(mask::message(&message[text_from..].join("\n")));
    }
    message.clear();
}

fn mask_frame_line(line: &str, out: &mut Vec<String>) -> State {
    if line == LOCALS {
        out.push(line.to_string());
        return State::Locals;
    }
    if let Some(title) = line.strip_prefix("## ") {
        out.push(format!("## {}", mask::message(title)));
        return State::Frame;
    }
    push_known(line, line.is_empty() || line == NO_SOURCE || SOURCE.is_match(line), out);
    State::Frame
}

fn mask_local(line: &str, out: &mut Vec<String>) -> State {
    if let Some(found) = LOCAL.captures(line) {
        out.push(format!("* `{}` = {MASKED}", &found[1]));
        let is_closed = line.len() > found[0].len() && line.ends_with('`');
        return if is_closed { State::Locals } else { State::OpenValue };
    }
    if let Some(title) = line.strip_prefix("## ") {
        out.push(format!("## {}", mask::message(title)));
        return State::Frame;
    }
    push_known(line, line.is_empty(), out);
    State::Locals
}

fn push_known(line: &str, is_known: bool, out: &mut Vec<String>) {
    if is_known {
        out.push(line.to_string());
    } else if out.last().map(String::as_str) != Some(MASKED) {
        out.push(MASKED.to_string());
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    const TRACE: &str = r#"# Doctrine\DBAL\Exception\UniqueConstraintViolationException
Duplicate entry 'erika@example.org' for key "email"
second line about "Erika
Muster" here

### /app/src/Service/Member.php:42 in `App\Service\Member::register` [in-app]
  41 | $name = $input->name;
▶ 42 | $this->store($name);
  43 | }

#### Locals

* `email` = `erika@example.org`
* `bio` = `Hello, I am Erika

  12 | not a source line
### and not a frame
last line of Erika`
* `odd name Erika` = `x`
* `count` = `3`

### vendor/doctrine/dbal/src/Connection.php:9 [external]
_no source context available_
Erika in an unknown line
another unknown line

**During handling of the above exception, another exception occurred:**

# RuntimeException
Could not save member 'Erika'

### src/Kernel.php:1 in `{closure}` [in-app]
_no source context available_

# Threads

## Thread "Erika" (crashed)
_waiting for Erika_

### src/Worker.php:7 in `run` [in-app]
_no source context available_

#### Locals

* `payload` = `Erika`

## Thread 2

_No stacktrace found._"#;

    #[test]
    fn a_full_trace_keeps_the_code_and_loses_every_value() {
        let masked = mask_trace(TRACE);

        let expected = r#"# Doctrine\DBAL\Exception\UniqueConstraintViolationException
Duplicate entry '(masked)' for key "(masked)"
second line about "(masked)" here

### /app/src/Service/Member.php:42 in `App\Service\Member::register` [in-app]
  41 | $name = $input->name;
▶ 42 | $this->store($name);
  43 | }

#### Locals

* `email` = (masked)
* `bio` = (masked)
(masked)
* `count` = (masked)

### vendor/doctrine/dbal/src/Connection.php:9 [external]
_no source context available_
(masked)

**During handling of the above exception, another exception occurred:**

# RuntimeException
Could not save member '(masked)'

### src/Kernel.php:1 in `{closure}` [in-app]
_no source context available_

# Threads

## Thread "(masked)" (crashed)
(masked)

### src/Worker.php:7 in `run` [in-app]
_no source context available_

#### Locals

* `payload` = (masked)

## Thread 2

_No stacktrace found._"#;
        assert_eq!(masked, expected);
    }

    #[test]
    fn a_changed_format_is_masked_rather_than_passed_on() {
        let trace = "# E\nmsg\n\n### a.php:1 [in-app]\n  1 | x\nlocal email: Erika\n\n#### Locals\n\nemail => Erika";

        let masked = mask_trace(trace);

        assert!(!masked.contains("Erika"), "{masked}");
        assert!(masked.contains("  1 | x"));
    }

    #[test]
    fn a_log_event_title_counts_as_a_message() {
        assert_eq!(mask_trace("# Log Message: mail to \"Erika\" failed"), "# Log Message: mail to \"(masked)\" failed");
    }

    #[test]
    fn a_value_that_starts_with_a_line_break_stays_open() {
        let trace = "# E\n\n### a.php:1 [in-app]\n\n#### Locals\n\n* `text` = `\nErika\n`\n* `n` = `1`";

        assert_eq!(mask_trace(trace), "# E\n\n### a.php:1 [in-app]\n\n#### Locals\n\n* `text` = (masked)\n* `n` = (masked)");
    }
}
