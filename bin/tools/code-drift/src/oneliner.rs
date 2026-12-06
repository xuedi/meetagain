use crate::source::{Finding, PhpFile};

/// How much logic one expression may carry before it reads as a functional one-liner, and which
/// array functions the array rules apply to. Every value comes from `config/tools/code-drift.dist`.
pub struct Rules {
    pub positions: Vec<String>,
    pub threshold: usize,
    pub weights: Weights,
    pub array_functions: Vec<String>,
    pub search_functions: Vec<String>,
    pub wrappers: Vec<String>,
}

pub struct Weights {
    pub call: usize,
    pub chain: usize,
    pub nesting: usize,
    pub logic: usize,
    pub branch: usize,
    pub nullsafe: usize,
    pub callback: usize,
}

#[derive(Clone, Copy, PartialEq, Eq, Debug)]
enum Kind {
    Var,
    Ident,
    Num,
    Str,
    Op,
}

struct Token<'a> {
    kind: Kind,
    text: &'a str,
    line: usize,
}

const OPERATORS: [&str; 36] = [
    "?->", "??=", "<=>", "===", "!==", "**=", "...", "<<=", ">>=", "->", "::", "=>", "??", "&&",
    "||", "==", "!=", "<>", "<=", ">=", "++", "--", "+=", "-=", "*=", "/=", ".=", "%=", "&=", "|=",
    "^=", "<<", ">>", "**", "?:", "\\",
];

const NOT_CALLS: [&str; 34] = [
    "if",
    "elseif",
    "else",
    "while",
    "for",
    "foreach",
    "switch",
    "catch",
    "function",
    "fn",
    "use",
    "array",
    "list",
    "match",
    "return",
    "yield",
    "echo",
    "print",
    "and",
    "or",
    "xor",
    "instanceof",
    "case",
    "clone",
    "throw",
    "include",
    "require",
    "include_once",
    "require_once",
    "declare",
    "as",
    "do",
    "from",
    "new",
];

const LITERAL_AFTER: [&str; 16] = [
    "return", "yield", "print", "echo", "else", "case", "throw", "and", "or", "xor", "as", "clone",
    "in", "from", "default", "use",
];

fn is_ident_byte(b: u8) -> bool {
    b.is_ascii_alphanumeric() || b == b'_' || b >= 0x80
}

fn is_ident_start(b: u8) -> bool {
    b.is_ascii_alphabetic() || b == b'_' || b >= 0x80
}

/// Tokens of text already passed through `phplex::code_only`: string bodies are blank there, so
/// a string is its two quotes, and attributes are dropped whole.
fn tokenize(code: &str) -> Vec<Token<'_>> {
    let bytes = code.as_bytes();
    let n = bytes.len();
    let mut tokens = Vec::new();
    let mut line = 1usize;
    let mut i = 0usize;

    while i < n {
        let c = bytes[i];
        if c == b'\n' {
            line += 1;
            i += 1;
            continue;
        }
        if c.is_ascii_whitespace() {
            i += 1;
            continue;
        }
        let start = i;
        let start_line = line;

        let kind = if c == b'$' && i + 1 < n && is_ident_start(bytes[i + 1]) {
            i += 1;
            while i < n && is_ident_byte(bytes[i]) {
                i += 1;
            }
            Kind::Var
        } else if is_ident_start(c) || (c == b'\\' && i + 1 < n && is_ident_start(bytes[i + 1])) {
            while i < n && (is_ident_byte(bytes[i]) || bytes[i] == b'\\') {
                i += 1;
            }
            Kind::Ident
        } else if c.is_ascii_digit() {
            while i < n
                && (is_ident_byte(bytes[i])
                    || (bytes[i] == b'.' && i + 1 < n && bytes[i + 1].is_ascii_digit()))
            {
                i += 1;
            }
            Kind::Num
        } else if c == b'\'' || c == b'"' || c == b'`' {
            i += 1;
            while i < n && bytes[i] != c {
                if bytes[i] == b'\n' {
                    line += 1;
                }
                i += 1;
            }
            i = (i + 1).min(n);
            Kind::Str
        } else if c == b'<' && code[i..].starts_with("<<<") {
            i += 3;
            while i < n && (bytes[i] == b'\'' || bytes[i] == b'"' || is_ident_byte(bytes[i])) {
                i += 1;
            }
            Kind::Str
        } else if c == b'#' && i + 1 < n && bytes[i + 1] == b'[' {
            i += 1;
            let mut depth = 0i32;
            while i < n {
                match bytes[i] {
                    b'[' => depth += 1,
                    b']' => depth -= 1,
                    b'\n' => line += 1,
                    _ => {}
                }
                i += 1;
                if depth == 0 {
                    break;
                }
            }
            continue;
        } else {
            let rest = &code[i..];
            let width = OPERATORS
                .iter()
                .find(|op| rest.starts_with(*op))
                .map_or_else(
                    || rest.chars().next().map_or(1, char::len_utf8),
                    |op| op.len(),
                );
            i += width;
            Kind::Op
        };

        tokens.push(Token {
            kind,
            text: &code[start..i],
            line: start_line,
        });
    }
    tokens
}

#[derive(Default)]
struct Score {
    calls: usize,
    chained: usize,
    depth: usize,
    logic: usize,
    branches: usize,
    nullsafe: usize,
    callbacks: usize,
}

impl Score {
    fn add(&mut self, other: &Score) {
        self.calls += other.calls;
        self.chained += other.chained;
        self.depth = self.depth.max(other.depth);
        self.logic += other.logic;
        self.branches += other.branches;
        self.nullsafe += other.nullsafe;
        self.callbacks += other.callbacks;
    }

    fn total(&self, weights: &Weights) -> usize {
        weights.call * self.calls.saturating_sub(1)
            + weights.chain * self.chained
            + weights.nesting * self.depth.saturating_sub(1)
            + weights.logic * self.logic
            + weights.branch * self.branches
            + weights.nullsafe * self.nullsafe.saturating_sub(1)
            + weights.callback * self.callbacks
    }
}

struct Scan<'a> {
    tokens: Vec<Token<'a>>,
    matching: Vec<Option<usize>>,
}

struct Handover {
    position: &'static str,
    line: usize,
    start: usize,
    end: usize,
}

impl<'a> Scan<'a> {
    fn new(code: &'a str) -> Self {
        let tokens = tokenize(code);
        let mut matching = vec![None; tokens.len()];
        let mut stack: Vec<usize> = Vec::new();
        for (index, token) in tokens.iter().enumerate() {
            let opener = match token.text {
                ")" => "(",
                "]" => "[",
                "}" => "{",
                "(" | "[" | "{" => {
                    stack.push(index);
                    continue;
                }
                _ => continue,
            };
            if stack.last().is_some_and(|&top| tokens[top].text == opener) {
                let top = stack.pop().unwrap_or(index);
                matching[top] = Some(index);
                matching[index] = Some(top);
            }
        }
        Self { tokens, matching }
    }

    fn text(&self, index: usize) -> &str {
        self.tokens.get(index).map_or("", |token| token.text)
    }

    fn lower(&self, index: usize) -> String {
        self.text(index)
            .trim_start_matches('\\')
            .to_ascii_lowercase()
    }

    fn is_ident(&self, index: usize, word: &str) -> bool {
        self.tokens
            .get(index)
            .is_some_and(|token| token.kind == Kind::Ident && token.text.eq_ignore_ascii_case(word))
    }

    fn after_access(&self, index: usize) -> bool {
        index > 0 && matches!(self.text(index - 1), "->" | "?->" | "::")
    }

    fn close_of(&self, open: usize) -> usize {
        self.matching[open].unwrap_or(self.tokens.len().saturating_sub(1))
    }

    fn is_call(&self, open: usize) -> bool {
        if open == 0 || self.text(open) != "(" {
            return false;
        }
        let previous = &self.tokens[open - 1];
        match previous.kind {
            Kind::Var => true,
            Kind::Ident => {
                if open >= 2 && self.is_ident(open - 2, "function") {
                    return false;
                }
                let keyword = NOT_CALLS.contains(&self.lower(open - 1).as_str());
                !keyword || self.after_access(open - 1)
            }
            Kind::Op if previous.text == ")" => !self.closes_cast(open - 1),
            Kind::Op => previous.text == "]",
            _ => false,
        }
    }

    fn closes_cast(&self, close: usize) -> bool {
        let casts = [
            "int", "integer", "string", "bool", "boolean", "float", "double", "array", "object",
        ];
        let open = self.matching[close];
        open.is_some_and(|open| open + 2 == close && casts.contains(&self.lower(open + 1).as_str()))
    }

    fn is_chained(&self, open: usize) -> bool {
        open >= 3 && matches!(self.text(open - 2), "->" | "?->") && self.text(open - 3) == ")"
    }

    fn opens_array(&self, index: usize) -> bool {
        if self.text(index) != "[" {
            return false;
        }
        let Some(previous) = index.checked_sub(1).map(|p| &self.tokens[p]) else {
            return true;
        };
        match previous.kind {
            Kind::Var | Kind::Str | Kind::Num => false,
            Kind::Ident => LITERAL_AFTER.contains(&self.lower(index - 1).as_str()),
            Kind::Op => !matches!(previous.text, ")" | "]"),
        }
    }

    fn opens_array_call(&self, index: usize) -> bool {
        self.is_ident(index, "array")
            && self.text(index + 1) == "("
            && !self.after_access(index)
            && !(index > 0 && self.is_ident(index - 1, "function"))
    }

    fn is_arrow(&self, index: usize) -> bool {
        let params = if self.text(index + 1) == "&" {
            index + 2
        } else {
            index + 1
        };
        self.is_ident(index, "fn") && self.text(params) == "(" && !self.after_access(index)
    }

    fn is_closure(&self, index: usize) -> bool {
        let params = if self.text(index + 1) == "&" {
            index + 2
        } else {
            index + 1
        };
        self.is_ident(index, "function") && self.text(params) == "("
    }

    /// The first token after `start` that ends an expression: one of `stops` or a closer that
    /// belongs to an enclosing group.
    fn expression_end(&self, start: usize, stops: &[&str]) -> usize {
        let mut q = start;
        while q < self.tokens.len() {
            let text = self.text(q);
            if matches!(text, "(" | "[" | "{") {
                match self.matching[q] {
                    Some(close) => q = close + 1,
                    None => return self.tokens.len(),
                }
                continue;
            }
            if matches!(text, ")" | "]" | "}") || stops.contains(&text) {
                return q;
            }
            q += 1;
        }
        self.tokens.len()
    }

    /// `(body start, body end)` of the arrow function whose `fn` keyword is at `index`.
    fn arrow_body(&self, index: usize) -> (usize, usize) {
        let params = if self.text(index + 1) == "&" {
            index + 2
        } else {
            index + 1
        };
        let mut q = self.close_of(params) + 1;
        while q < self.tokens.len() && self.text(q) != "=>" {
            if matches!(self.text(q), "(" | "[") {
                q = self.close_of(q);
            }
            q += 1;
        }
        let start = q + 1;
        (start, self.expression_end(start, &[",", ";"]))
    }

    /// The token after the closing brace of the body that follows `from`: a closure's or an
    /// anonymous class's.
    fn body_end(&self, from: usize) -> usize {
        let mut q = from;
        while q < self.tokens.len() && self.text(q) != "{" {
            if self.text(q) == "(" {
                q = self.close_of(q);
            }
            if self.text(q) == ";" {
                return q;
            }
            q += 1;
        }
        if q >= self.tokens.len() {
            return q;
        }
        self.close_of(q) + 1
    }

    fn split(&self, start: usize, end: usize) -> Vec<(usize, usize)> {
        let mut parts = Vec::new();
        let mut from = start;
        let mut q = start;
        while q < end {
            if matches!(self.text(q), "(" | "[" | "{") {
                q = self.close_of(q).max(q) + 1;
                continue;
            }
            if self.text(q) == "," {
                parts.push((from, q));
                from = q + 1;
            }
            q += 1;
        }
        if from < end {
            parts.push((from, end));
        }
        parts
    }

    /// What follows a key's `=>` - an arrow function's own `=>` is never a key.
    fn value_start(&self, start: usize, end: usize) -> usize {
        let mut q = start;
        while q < end {
            if matches!(self.text(q), "(" | "[" | "{") {
                q = self.close_of(q).max(q) + 1;
                continue;
            }
            if self.is_ident(q, "fn") || self.is_ident(q, "function") {
                return start;
            }
            if self.text(q) == "=>" {
                return q + 1;
            }
            q += 1;
        }
        start
    }

    fn walk(&self, start: usize, end: usize, depth: usize, weights: &Weights, score: &mut Score) {
        let mut k = start;
        while k < end.min(self.tokens.len()) {
            let token = &self.tokens[k];
            if token.text == "(" {
                let close = self.close_of(k);
                if !self.is_call(k) {
                    self.walk(k + 1, close, depth, weights, score);
                    k = close + 1;
                    continue;
                }
                if self.is_chained(k) {
                    score.chained += 1;
                } else {
                    score.calls += 1;
                }
                score.depth = score.depth.max(depth + 1);
                let mut heaviest: Option<Score> = None;
                for (from, to) in self.split(k + 1, close) {
                    let mut argument = Score::default();
                    self.walk(from, to, depth + 1, weights, &mut argument);
                    let heavier = heaviest
                        .as_ref()
                        .is_none_or(|h| argument.total(weights) > h.total(weights));
                    if heavier {
                        heaviest = Some(argument);
                    }
                }
                if let Some(argument) = heaviest {
                    score.add(&argument);
                }
                k = close + 1;
                continue;
            }
            if self.opens_array(k) {
                k = self.close_of(k) + 1;
                continue;
            }
            if matches!(token.text, "[" | "{") {
                let close = self.close_of(k);
                self.walk(k + 1, close, depth, weights, score);
                k = close + 1;
                continue;
            }
            if token.kind == Kind::Ident && !self.after_access(k) {
                if self.opens_array_call(k) {
                    k = self.close_of(k + 1) + 1;
                    continue;
                }
                if self.is_arrow(k) {
                    score.callbacks += 1;
                    k = self.arrow_body(k).1;
                    continue;
                }
                if self.is_closure(k) {
                    score.callbacks += 1;
                    k = self.body_end(k + 1);
                    continue;
                }
                if self.is_ident(k, "new") {
                    let mut class = k + 1;
                    while self.is_ident(class, "readonly") || self.is_ident(class, "final") {
                        class += 1;
                    }
                    if self.is_ident(class, "class") {
                        score.calls += 1;
                        k = self.body_end(class + 1);
                        continue;
                    }
                }
                if self.is_ident(k, "match") && self.text(k + 1) == "(" {
                    score.branches += 1;
                    let close = self.close_of(k + 1);
                    self.walk(k + 2, close, depth, weights, score);
                    k = if self.text(close + 1) == "{" {
                        self.close_of(close + 1) + 1
                    } else {
                        close + 1
                    };
                    continue;
                }
                if matches!(self.lower(k).as_str(), "and" | "or" | "xor") {
                    score.logic += 1;
                }
            }
            match token.text {
                "&&" | "||" | "??" => score.logic += 1,
                "?" | "?:" => score.branches += 1,
                "?->" => score.nullsafe += 1,
                _ => {}
            }
            k += 1;
        }
    }

    fn handovers(&self, positions: &[String]) -> Vec<Handover> {
        let wants = |position: &str| positions.iter().any(|p| p == position);
        let mut found = Vec::new();
        let mut add = |position: &'static str, start: usize, end: usize| {
            if start < end && wants(position) {
                found.push(Handover {
                    position,
                    line: self.tokens[start].line,
                    start,
                    end,
                });
            }
        };

        for k in 0..self.tokens.len() {
            let token = &self.tokens[k];
            let declared = k > 0 && self.is_ident(k - 1, "function");
            if token.kind == Kind::Ident && !self.after_access(k) && !declared {
                match self.lower(k).as_str() {
                    keyword @ ("return" | "yield") => {
                        let mut start = k + 1;
                        if keyword == "yield" && self.is_ident(start, "from") {
                            start += 1;
                        }
                        let position = if keyword == "return" {
                            "return"
                        } else {
                            "yield"
                        };
                        add(position, start, self.expression_end(start, &[";"]));
                    }
                    "fn" if self.is_arrow(k) => {
                        let (start, end) = self.arrow_body(k);
                        add("arrow", start, end);
                    }
                    "array" if self.opens_array_call(k) => {
                        for (from, to) in self.split(k + 2, self.close_of(k + 1)) {
                            add("array-value", self.value_start(from, to), to);
                        }
                    }
                    "match" if self.text(k + 1) == "(" => {
                        let close = self.close_of(k + 1);
                        if self.text(close + 1) == "{" {
                            for (from, to) in self.split(close + 2, self.close_of(close + 1)) {
                                add("match-arm", self.value_start(from, to), to);
                            }
                        }
                    }
                    _ => {}
                }
            }
            if self.opens_array(k) {
                for (from, to) in self.split(k + 1, self.close_of(k)) {
                    add("array-value", self.value_start(from, to), to);
                }
            }
            if self.is_call(k) {
                for (from, to) in self.split(k + 1, self.close_of(k)) {
                    let named = self.tokens[from].kind == Kind::Ident && self.text(from + 1) == ":";
                    add("argument", if named { from + 2 } else { from }, to);
                }
            }
        }
        found
    }

    fn array_call(&self, index: usize) -> Option<String> {
        let token = self.tokens.get(index)?;
        let declared =
            index > 0 && (self.is_ident(index - 1, "function") || self.is_ident(index - 1, "new"));
        if token.kind != Kind::Ident
            || self.text(index + 1) != "("
            || self.after_access(index)
            || declared
        {
            return None;
        }
        Some(self.lower(index))
    }

    /// The arguments are exactly one call to an array function, nothing around it.
    fn wraps_one_call(&self, start: usize, end: usize, functions: &[String]) -> bool {
        let is_array_call = self
            .array_call(start)
            .is_some_and(|name| functions.contains(&name));
        is_array_call && self.close_of(start + 1) + 1 == end
    }

    fn holds_array_call(&self, start: usize, end: usize, functions: &[String]) -> bool {
        let mut q = start;
        while q < end {
            if self.is_closure(q) {
                q = self.body_end(q + 1);
                continue;
            }
            if self
                .array_call(q)
                .is_some_and(|name| functions.contains(&name))
            {
                return true;
            }
            q += 1;
        }
        false
    }

    fn logic_in(&self, start: usize, end: usize) -> usize {
        (start..end.min(self.tokens.len()))
            .filter(|&q| {
                matches!(self.text(q), "&&" | "||")
                    || (self.tokens[q].kind == Kind::Ident
                        && matches!(self.lower(q).as_str(), "and" | "or"))
            })
            .count()
    }

    fn callback_conditions(&self, start: usize) -> usize {
        let mut head = start;
        if self.is_ident(head, "static") {
            head += 1;
        }
        if self.is_arrow(head) {
            let (from, to) = self.arrow_body(head);
            return self.logic_in(from, to);
        }
        if !self.is_closure(head) {
            return 0;
        }
        let end = self.body_end(head + 1);
        let mut conditions = 0;
        for q in head..end {
            if self.is_ident(q, "return") {
                conditions += self.logic_in(q + 1, self.expression_end(q + 1, &[";"]));
            }
        }
        conditions
    }
}

fn snippet(file: &PhpFile, line: usize) -> String {
    let text = file
        .raw
        .lines()
        .nth(line.saturating_sub(1))
        .unwrap_or("")
        .trim();
    if text.chars().count() > 100 {
        let cut: String = text.chars().take(97).collect();
        return format!("{}...", cut);
    }
    text.to_string()
}

fn finding(file: &PhpFile, line: usize, score: Option<usize>, kind: &str) -> Finding {
    let score = score.map_or_else(|| "-".to_string(), |s| s.to_string());
    Finding {
        detector: "one-liner",
        path: file.path.clone(),
        symbol: file.enclosing_symbol(line).map(str::to_string),
        row: format!(
            "{:>4}  {:<20} {}:{}  {}",
            score,
            kind,
            file.path,
            line,
            snippet(file, line)
        ),
    }
}

/// `(rank, finding)`: a handover expression whose logic score is above the threshold, and the
/// array-function rules that hold in any position. Only the outermost of two flagged handover
/// expressions is reported - rewriting it surfaces what was inside.
pub fn one_liner(file: &PhpFile, rules: &Rules) -> Vec<(usize, Finding)> {
    let scan = Scan::new(&file.code);
    let mut rows = Vec::new();

    let mut flagged: Vec<(Handover, usize)> = Vec::new();
    for handover in scan.handovers(&rules.positions) {
        let mut score = Score::default();
        scan.walk(handover.start, handover.end, 0, &rules.weights, &mut score);
        let total = score.total(&rules.weights);
        if total > rules.threshold {
            flagged.push((handover, total));
        }
    }
    flagged.sort_by(|a, b| {
        a.0.start
            .cmp(&b.0.start)
            .then_with(|| b.0.end.cmp(&a.0.end))
    });
    let mut covered_until = 0usize;
    for (handover, total) in flagged {
        if handover.end <= covered_until {
            continue;
        }
        covered_until = handover.end;
        let kind = format!("handover/{}", handover.position);
        rows.push((total, finding(file, handover.line, Some(total), &kind)));
    }

    let mut nested_until = 0usize;
    for k in 0..scan.tokens.len() {
        let Some(name) = scan.array_call(k) else {
            continue;
        };
        let line = scan.tokens[k].line;
        if rules.search_functions.contains(&name) {
            rows.push((0, finding(file, line, None, "array-search")));
        }
        if !rules.array_functions.contains(&name) {
            continue;
        }
        let close = scan.close_of(k + 1);
        let wraps_one = rules.wrappers.contains(&name)
            && scan.wraps_one_call(k + 2, close, &rules.array_functions);
        if k >= nested_until
            && !wraps_one
            && scan.holds_array_call(k + 2, close, &rules.array_functions)
        {
            nested_until = close;
            rows.push((0, finding(file, line, None, "array-nested")));
        }
        let crowded = scan
            .split(k + 2, close)
            .into_iter()
            .any(|(from, _)| scan.callback_conditions(from) > 0);
        if crowded {
            rows.push((0, finding(file, line, None, "array-callback")));
        }
    }
    rows
}

#[cfg(test)]
mod tests {
    use super::*;

    fn rules() -> Rules {
        Rules {
            positions: ["return", "yield", "arrow", "array-value", "match-arm"]
                .iter()
                .map(|p| p.to_string())
                .collect(),
            threshold: 3,
            weights: Weights {
                call: 1,
                chain: 1,
                nesting: 1,
                logic: 1,
                branch: 1,
                nullsafe: 1,
                callback: 1,
            },
            array_functions: [
                "array_map",
                "array_filter",
                "array_values",
                "array_keys",
                "array_find",
            ]
            .iter()
            .map(|f| f.to_string())
            .collect(),
            search_functions: vec!["array_find".to_string()],
            wrappers: vec!["array_values".to_string()],
        }
    }

    fn method(body: &str) -> PhpFile {
        PhpFile::new(
            "src/Service/Rows.php",
            format!(
                "<?php\n\nfinal class Rows\n{{\n    public function go(array $rows): mixed\n    {{\n{}\n    }}\n}}\n",
                body
            ),
        )
    }

    fn kinds(body: &str) -> Vec<String> {
        one_liner(&method(body), &rules())
            .into_iter()
            .map(|(_, f)| f.row.split_whitespace().nth(1).unwrap_or("").to_string())
            .collect()
    }

    fn score(body: &str) -> usize {
        let file = method(body);
        let scan = Scan::new(&file.code);
        let handover = scan
            .handovers(&rules().positions)
            .into_iter()
            .find(|h| h.position == "return")
            .unwrap();
        let mut score = Score::default();
        scan.walk(
            handover.start,
            handover.end,
            0,
            &rules().weights,
            &mut score,
        );
        score.total(&rules().weights)
    }

    #[test]
    fn a_functional_return_is_a_handover_finding() {
        let body = "        return array_values(array_filter(array_map(fn($r) => $r->id(), $rows), fn($r) => $r->a() && $r->b()));";
        assert_eq!(score(body), 5);
        let found = kinds(body);
        assert!(found.contains(&"handover/return".to_string()));
        assert!(found.contains(&"array-nested".to_string()));
        assert!(found.contains(&"array-callback".to_string()));
    }

    #[test]
    fn a_nullsafe_chain_with_a_membership_test_is_flagged() {
        let body = "        return in_array($this->user?->getGroup()?->getId() ?? false, $ids, true) && $this->on();";
        assert!(score(body) > 3);
    }

    #[test]
    fn an_inline_ternary_stays_clean() {
        let body = "        return $user === null ? null : $user->getId();";
        assert_eq!(score(body), 1);
        assert!(kinds(body).is_empty());
    }

    #[test]
    fn a_nested_ternary_into_a_variable_stays_clean() {
        let body = "        $label = $a ? ($b ? $this->x($c->d()) : $this->y()) : ($c ? $this->z() : $this->w());\n        return $label;";
        assert!(kinds(body).is_empty());
    }

    #[test]
    fn one_call_stays_clean() {
        let body =
            "        return $this->repository->findBy(['active' => true], ['name' => 'ASC']);";
        assert_eq!(score(body), 0);
        assert!(kinds(body).is_empty());
    }

    #[test]
    fn a_single_comparison_in_one_array_map_stays_clean() {
        let body = "        return array_map(fn($r) => $r->getId() === $id, $rows);";
        assert!(kinds(body).is_empty());
    }

    #[test]
    fn a_searching_array_function_is_flagged_anywhere() {
        let body =
            "        $first = array_find($rows, fn($r) => $r->isActive());\n        return $first;";
        assert_eq!(kinds(body), vec!["array-search".to_string()]);
    }

    #[test]
    fn nested_array_functions_are_flagged_once() {
        let body =
            "        $ids = array_values(array_keys(array_filter($rows)));\n        return $ids;";
        assert_eq!(kinds(body), vec!["array-nested".to_string()]);
    }

    #[test]
    fn array_values_around_one_array_function_is_a_wrapper() {
        let body = "        $ids = array_values(array_filter($rows));\n        return $ids;";
        assert!(kinds(body).is_empty());
        let deeper = "        $ids = array_values(array_filter(array_map($f, $rows)));\n        return $ids;";
        assert_eq!(kinds(deeper), vec!["array-nested".to_string()]);
    }

    #[test]
    fn a_closure_with_two_conditions_is_an_array_callback() {
        let body = "        $kept = array_filter($rows, function ($r) {\n            return $r->a() || $r->b();\n        });\n        return $kept;";
        assert_eq!(kinds(body), vec!["array-callback".to_string()]);
    }

    #[test]
    fn an_array_value_is_scored_on_its_own() {
        let body = "        return [\n            'a' => $this->a(),\n            'b' => $this->b(),\n            'c' => $this->c(),\n            'd' => $this->d(),\n            'e' => $this->e(),\n        ];";
        assert_eq!(score(body), 0);
        let heavy = "        return [\n            'a' => $this->x($this->y($this->z($q->r()))) ?? $this->w(),\n        ];";
        assert_eq!(kinds(heavy), vec!["handover/array-value".to_string()]);
    }

    #[test]
    fn a_heavy_arrow_body_is_flagged_inside_a_light_return() {
        let body = "        return usort($rows, fn($a, $b) => $a->x()?->y() <=> $b->x()?->y() ?: $a->z() <=> $b->z() ?: $a->w() <=> $b->w());";
        assert_eq!(kinds(body), vec!["handover/arrow".to_string()]);
    }

    #[test]
    fn only_the_outermost_flagged_expression_is_reported() {
        let mut wide = rules();
        wide.positions.push("argument".to_string());
        let file = method("        return $this->a($this->b($this->c($this->d($this->e()))));");
        let found = one_liner(&file, &wide);
        assert_eq!(found.len(), 1);
        assert!(found[0].1.row.contains("handover/return"));
    }

    #[test]
    fn a_constructor_with_many_simple_arguments_stays_clean() {
        let body = "        return new Detail(\n            id: $e->getId(),\n            name: $e->getName(),\n            start: $e->getStart()->format('c'),\n            host: $e->getHost()?->getName(),\n            url: $this->url($e),\n        );";
        assert_eq!(score(body), 3);
        assert!(kinds(body).is_empty());
    }

    #[test]
    fn a_method_named_return_is_not_a_return_statement() {
        let file = PhpFile::new(
            "src/Controller/Checkout.php",
            "<?php\nfinal class Checkout\n{\n    public function return(): Response\n    {\n        $a = $this->a($this->b($this->c($this->d($this->e()))));\n\n        return $a;\n    }\n}\n".to_string(),
        );
        assert!(one_liner(&file, &rules()).is_empty());
    }

    #[test]
    fn an_anonymous_class_is_one_call() {
        let body = "        return new readonly class($x) implements Limiter {\n            public function consume(): Result\n            {\n                return new Result($this->a($this->b($this->c())), $this->d() ?? $this->e() ?? $this->f());\n            }\n        };";
        assert_eq!(score(body), 0);
    }

    #[test]
    fn the_finding_names_its_method() {
        let file = method("        return $this->a($this->b($this->c($this->d($this->e()))));");
        let found = one_liner(&file, &rules());
        assert_eq!(found[0].1.symbol.as_deref(), Some("go"));
    }

    #[test]
    fn strings_comments_and_attributes_carry_no_logic() {
        let body = "        #[Attr(\n            fn() => [a(b(c(d($x ?? $y && $z))))],\n        )]\n        return 'a && b ? c(d(e()))'; // x && y ?? z";
        assert_eq!(score(body), 0);
        assert!(kinds(body).is_empty());
    }
}
