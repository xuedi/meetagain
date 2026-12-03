mod rules;

use std::collections::HashSet;
use std::fs;
use std::io::{self, IsTerminal, Read, Write};
use std::path::{Path, PathBuf};
use std::process::{Command, ExitCode};
use std::time::{Duration, Instant};

use ignore::WalkBuilder;

use rules::Rules;

const BINARY_PROBE_BYTES: u64 = 8192;

#[derive(Clone)]
struct Scope {
    exclude_paths: Vec<PathBuf>,
    exclude_dirs: HashSet<String>,
}

impl Scope {
    fn from_config(config: &toolconfig::Config) -> Self {
        Self {
            exclude_paths: config
                .list("EXCLUDE_PATHS")
                .into_iter()
                .map(PathBuf::from)
                .collect(),
            exclude_dirs: config.list("EXCLUDE_DIRS").into_iter().collect(),
        }
    }
}

/// Match an entry against EXCLUDE_DIRS (basename match for directories only) OR
/// EXCLUDE_PATHS (path-prefix match, applies to both files and directories so a single file
/// path can be excluded).
///
/// Path matching strips a leading `./` so paths produced by walking from `.` line up with the
/// path strings the user wrote in the config.
fn is_excluded(path: &Path, is_dir: bool, scope: &Scope) -> bool {
    if is_dir {
        let name_excluded = path
            .file_name()
            .and_then(|name| name.to_str())
            .map(|name| scope.exclude_dirs.contains(name))
            .unwrap_or(false);
        if name_excluded {
            return true;
        }
    }

    let normalized = path.strip_prefix("./").unwrap_or(path);
    scope
        .exclude_paths
        .iter()
        .any(|p| normalized == p.as_path() || normalized.starts_with(p))
}

/// Same path-prefix check used for filtering staged file lists (which never have a `./` prefix
/// since they come from `git diff --cached`).
fn path_excluded(path: &Path, scope: &Scope) -> bool {
    if scope.exclude_paths.iter().any(|p| path.starts_with(p)) {
        return true;
    }
    path.components().any(|c| match c.as_os_str().to_str() {
        Some(name) => scope.exclude_dirs.contains(name),
        None => false,
    })
}

/// `.git/info/exclude` must stay off: it hides the nested repositories, which are scanned too.
fn tree_files(root: &Path, scope: &Scope) -> Vec<PathBuf> {
    let scope = scope.clone();
    WalkBuilder::new(root)
        .standard_filters(false)
        .git_ignore(true)
        .require_git(false)
        .filter_entry(move |entry| {
            let is_dir = entry.file_type().is_some_and(|kind| kind.is_dir());
            !is_excluded(entry.path(), is_dir, &scope)
        })
        .build()
        .filter_map(|entry| entry.ok())
        .filter(|entry| entry.file_type().is_some_and(|kind| kind.is_file()))
        .map(|entry| entry.into_path())
        .collect()
}

/// Files staged for commit, with EXCLUDE_PATHS / EXCLUDE_DIRS applied. Used by --staged mode.
/// Filters out deletions (status `D`) so we don't try to read removed files.
fn staged_files(scope: &Scope) -> Vec<PathBuf> {
    let output = Command::new("git")
        .args(["diff", "--cached", "--name-only", "--diff-filter=ACMR"])
        .output();

    let output = match output {
        Ok(o) if o.status.success() => o,
        Ok(o) => {
            eprintln!(
                "git diff --cached failed: {}",
                String::from_utf8_lossy(&o.stderr)
            );
            return Vec::new();
        }
        Err(e) => {
            eprintln!("cannot run git: {}", e);
            return Vec::new();
        }
    };

    let stdout = String::from_utf8_lossy(&output.stdout);
    stdout
        .lines()
        .filter(|line| !line.is_empty())
        .map(PathBuf::from)
        .filter(|path| !path_excluded(path, scope))
        .collect()
}

fn scan_file(path: &Path, rules: &Rules) -> io::Result<Vec<String>> {
    let mut file = fs::File::open(path)?;
    let mut bytes = Vec::new();
    Read::by_ref(&mut file)
        .take(BINARY_PROBE_BYTES)
        .read_to_end(&mut bytes)?;
    if bytes.contains(&0) {
        return Ok(Vec::new());
    }
    file.read_to_end(&mut bytes)?;

    let normalized = path.strip_prefix("./").unwrap_or(path);
    let display = normalized.display().to_string();
    Ok(rules.scan_text(&display, &String::from_utf8_lossy(&bytes)))
}

fn scan_one_file(path: &Path, rules: &Rules) -> Vec<String> {
    if !path.is_file() {
        return Vec::new();
    }
    match scan_file(path, rules) {
        Ok(findings) => findings,
        Err(e) => {
            eprintln!("warning: cannot read {}: {}", path.display(), e);
            Vec::new()
        }
    }
}

/// `--stdin`: the same rules over the text on stdin, silent and exit 0 when clean.
fn scan_stdin(rules: &Rules) -> ExitCode {
    let mut text = String::new();
    if let Err(e) = io::stdin().read_to_string(&mut text) {
        eprintln!("cannot read stdin: {}", e);
        return ExitCode::from(2);
    }
    let findings = rules.scan_text("<stdin>", &text);
    for finding in &findings {
        println!("{}", finding);
    }
    if findings.is_empty() { ExitCode::SUCCESS } else { ExitCode::FAILURE }
}

fn main() -> ExitCode {
    let staged_only = std::env::args().any(|a| a == "--staged");
    let from_stdin = std::env::args().any(|a| a == "--stdin");
    let require_words = std::env::args().any(|a| a == "--require-words");
    let config = toolconfig::Config::load_or_exit("leak-guard");
    let scope = Scope::from_config(&config);
    let rules = match Rules::from_config(&config) {
        Ok(rules) => rules,
        Err(message) => {
            eprintln!(
                "config error in {}: {}",
                config.dist_path().display(),
                message
            );
            return ExitCode::from(2);
        }
    };

    if require_words && rules.words.is_empty() {
        eprintln!("--require-words: no WORDS are configured; config/tools/leak-guard.local is missing or sets none");
        return ExitCode::from(2);
    }

    if from_stdin {
        return scan_stdin(&rules);
    }

    // Collect targets up front so we know the total for progress display.
    let files: Vec<PathBuf> = if staged_only {
        staged_files(&scope)
            .into_iter()
            .filter(|p| p.is_file())
            .collect()
    } else {
        tree_files(Path::new("."), &scope)
    };

    if files.is_empty() {
        // Nothing to scan - stay silent (typical pre-commit run with nothing in scope).
        return ExitCode::SUCCESS;
    }

    let target = if staged_only { "staged files" } else { "project tree" };
    let scope_line = format!("{} ({})", target, rules.summary());

    let start = Instant::now();
    print_header(env!("CARGO_PKG_VERSION"), &scope_line);

    let total = files.len();
    let mut all_matches: Vec<String> = Vec::new();
    let mut bad_files = 0usize;

    for (i, path) in files.iter().enumerate() {
        let matches = scan_one_file(path, &rules);
        let mark = if matches.is_empty() { '.' } else { 'F' };
        if !matches.is_empty() {
            bad_files += 1;
            all_matches.extend(matches);
        }
        emit_progress(mark, i + 1, total);
    }

    if !all_matches.is_empty() {
        println!();
        println!();
        println!(
            "There {} {} finding{}:",
            if all_matches.len() == 1 { "was" } else { "were" },
            all_matches.len(),
            if all_matches.len() == 1 { "" } else { "s" }
        );
        println!();
        for (idx, m) in all_matches.iter().enumerate() {
            println!("{}) {}", idx + 1, m);
        }
    }

    println!();
    println!();
    println!("Time: {}", format_duration(start.elapsed()));
    println!();

    let exit = if all_matches.is_empty() {
        print_summary(
            true,
            &format!("OK ({} file{}, 0 matches)", total, plural_s(total)),
        );
        ExitCode::SUCCESS
    } else {
        print_summary(
            false,
            &format!(
                "FAILURES! ({} match{} in {} of {} file{})",
                all_matches.len(),
                if all_matches.len() == 1 { "" } else { "es" },
                bad_files,
                total,
                plural_s(total)
            ),
        );
        ExitCode::FAILURE
    };

    // Two trailing blank lines so the next command in the hook chain or `just test`
    // doesn't visually glue onto our summary line.
    println!();
    println!();

    exit
}

// -- phpunit-style reporter -------------------------------------------------

const DOT_WIDTH: usize = 63;

fn print_header(version: &str, scope: &str) {
    println!("leak-guard {} - credential and vocabulary scanner", version);
    println!();
    println!("Runtime:       Rust release");
    println!("Configuration: {}", scope);
    println!();
}

fn emit_progress(mark: char, done: usize, total: usize) {
    print!("{}", mark);
    let _ = io::stdout().flush();

    let at_row_end = done % DOT_WIDTH == 0;
    let at_total = done == total;
    if !(at_row_end || at_total) {
        return;
    }

    let chars_in_row = if at_row_end { DOT_WIDTH } else { done % DOT_WIDTH };
    let pad = DOT_WIDTH.saturating_sub(chars_in_row);
    let total_w = total.to_string().len();
    let pct = (done * 100) / total.max(1);
    println!(
        "{} {:>width$} / {} ({:>3}%)",
        " ".repeat(pad),
        done,
        total,
        pct,
        width = total_w
    );
}

fn format_duration(d: Duration) -> String {
    let secs = d.as_secs();
    let millis = d.subsec_millis();
    let mins = secs / 60;
    let s = secs % 60;
    format!("{:02}:{:02}.{:03}", mins, s, millis)
}

fn print_summary(ok: bool, msg: &str) {
    let use_color = io::stdout().is_terminal();
    if use_color {
        let code = if ok { "30;42" } else { "37;41" };
        println!("\x1b[{}m{}\x1b[0m", code, msg);
    } else {
        println!("{}", msg);
    }
}

fn plural_s(n: usize) -> &'static str {
    if n == 1 { "" } else { "s" }
}

#[cfg(test)]
mod tests {
    use super::*;

    const LEAKING: &[u8] = b"a Forbidden mention\nkey SECRET_ABCDEF here\n";

    fn tree(name: &str, files: &[(&str, &[u8])]) -> PathBuf {
        let root = std::env::temp_dir().join(format!("leak-guard-{}-{}", std::process::id(), name));
        let _ = fs::remove_dir_all(&root);
        for (path, content) in files {
            let path = root.join(path);
            fs::create_dir_all(path.parent().unwrap()).unwrap();
            fs::write(path, content).unwrap();
        }
        root
    }

    fn findings_in(root: &Path) -> Vec<String> {
        let scope = Scope {
            exclude_paths: Vec::new(),
            exclude_dirs: HashSet::from([".git".to_string()]),
        };
        let rules = Rules::for_test(&["forbidden"], &[("secret", "SECRET_[A-Z]{6}")]);
        let mut files = tree_files(root, &scope);
        files.sort();

        let findings = files.iter().flat_map(|path| scan_one_file(path, &rules)).collect();

        fs::remove_dir_all(root).unwrap();
        findings
    }

    fn assert_both_families(findings: &[String]) {
        assert_eq!(2, findings.len(), "{:?}", findings);
        assert!(findings[0].contains("[forbidden]"), "{:?}", findings);
        assert!(findings[1].contains("[secret]"), "{:?}", findings);
    }

    #[test]
    fn a_file_without_an_extension_is_scanned() {
        assert_both_families(&findings_in(&tree("bare", &[("justfile", LEAKING)])));
    }

    #[test]
    fn a_just_file_is_scanned() {
        assert_both_families(&findings_in(&tree("just", &[(".just/development.just", LEAKING)])));
    }

    #[test]
    fn an_invalid_first_line_does_not_end_the_scan() {
        let content = [b"\xff\xfe not utf-8\n".as_slice(), LEAKING].concat();

        assert_both_families(&findings_in(&tree("utf8", &[("broken.md", &content)])));
    }

    #[test]
    fn a_binary_file_is_skipped() {
        let content = [b"RIFF\x00\x00WEBP\n".as_slice(), LEAKING].concat();

        assert!(findings_in(&tree("binary", &[("image.webp", &content)])).is_empty());
    }

    #[test]
    fn a_gitignored_file_is_skipped() {
        let root = tree("ignored", &[(".gitignore", b"*.local\n"), ("config/api.local", LEAKING)]);

        assert!(findings_in(&root).is_empty());
    }

    #[test]
    fn a_repository_hidden_by_info_exclude_is_scanned() {
        let root = tree(
            "nested",
            &[
                (".git/info/exclude", b"/private/\n"),
                ("private/.git/HEAD", b"ref: refs/heads/main\n"),
                ("private/notes.txt", LEAKING),
            ],
        );

        assert_both_families(&findings_in(&root));
    }
}
