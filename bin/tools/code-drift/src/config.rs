use std::fs;
use std::path::{Path, PathBuf};

use crate::lines::ForbiddenImport;
use crate::oneliner::{Rules, Weights};

pub struct Config {
    pub scan_paths: Vec<PathBuf>,
    pub source_subdir: String,
    pub exclude_dirs: Vec<String>,
    pub reference_paths: Vec<String>,
    pub reference_extensions: Vec<String>,
    pub test_paths: Vec<String>,
    pub layer_words: Vec<String>,
    pub name_families: Vec<String>,
    pub name_family_paths: Vec<String>,
    pub forbidden_imports: Vec<ForbiddenImport>,
    pub tiny_max_lines: usize,
    pub one_liner: Rules,
    pub one_liner_enforced: bool,
    pub policy_doc: String,
}

pub fn load() -> Result<Config, String> {
    let config = toolconfig::Config::load("code-drift")?;

    let scan_paths: Vec<PathBuf> = config
        .list("SCAN_PATHS")
        .into_iter()
        .map(PathBuf::from)
        .collect();
    if scan_paths.is_empty() {
        return Err("SCAN_PATHS is empty".to_string());
    }
    let source_subdir = config
        .scalar("SOURCE_SUBDIR")
        .filter(|value| !value.is_empty())
        .ok_or("SOURCE_SUBDIR is unset")?;

    Ok(Config {
        scan_paths,
        source_subdir,
        exclude_dirs: config.list("EXCLUDE_DIRS"),
        reference_paths: config.list("REFERENCE_PATHS"),
        reference_extensions: config.list("REFERENCE_EXTENSIONS"),
        test_paths: config.list("TEST_PATHS"),
        layer_words: config.list("LAYER_WORDS"),
        name_families: config.list("NAME_FAMILIES"),
        name_family_paths: config
            .list("NAME_FAMILY_PATHS")
            .into_iter()
            .map(|path| path.trim_end_matches('/').to_string())
            .collect(),
        forbidden_imports: config
            .list("FORBIDDEN_IMPORTS")
            .iter()
            .map(|entry| forbidden_import(entry))
            .collect(),
        tiny_max_lines: config.number("TINY_MAX_LINES", 60)?,
        one_liner: Rules {
            positions: config.list("ONE_LINER_POSITIONS"),
            threshold: config.number("ONE_LINER_THRESHOLD", 3)?,
            weights: Weights {
                call: config.number("ONE_LINER_WEIGHT_CALL", 1)?,
                chain: config.number("ONE_LINER_WEIGHT_CHAIN", 1)?,
                nesting: config.number("ONE_LINER_WEIGHT_NESTING", 1)?,
                logic: config.number("ONE_LINER_WEIGHT_LOGIC", 1)?,
                branch: config.number("ONE_LINER_WEIGHT_BRANCH", 1)?,
                nullsafe: config.number("ONE_LINER_WEIGHT_NULLSAFE", 1)?,
                callback: config.number("ONE_LINER_WEIGHT_CALLBACK", 1)?,
            },
            array_functions: lowercase(config.list("ONE_LINER_ARRAY_FUNCTIONS")),
            search_functions: lowercase(config.list("ONE_LINER_SEARCH_FUNCTIONS")),
            wrappers: lowercase(config.list("ONE_LINER_WRAPPERS")),
        },
        one_liner_enforced: config.scalar("ONE_LINER_CHECK").as_deref() == Some("yes"),
        policy_doc: config
            .scalar("POLICY_DOC")
            .unwrap_or_else(|| "the project's coding standards".to_string()),
    })
}

/// `Name` or `Name:Replacement`, written with or without the leading backslash.
fn forbidden_import(entry: &str) -> ForbiddenImport {
    let (name, replacement) = match entry.split_once(':') {
        Some((name, replacement)) => (name, Some(replacement.trim().to_string())),
        None => (entry, None),
    };
    ForbiddenImport {
        name: name.trim().trim_start_matches('\\').to_string(),
        replacement: replacement.filter(|r| !r.is_empty()),
    }
}

fn lowercase(names: Vec<String>) -> Vec<String> {
    names
        .into_iter()
        .map(|name| name.to_ascii_lowercase())
        .collect()
}

/// Resolves a configured path whose segments may be `*`, meaning every directory at that level.
pub fn expand(pattern: &str) -> Vec<PathBuf> {
    let mut found = vec![PathBuf::new()];
    for segment in pattern.split('/').filter(|s| !s.is_empty()) {
        let mut next = Vec::new();
        for base in &found {
            if segment == "*" {
                next.extend(subdirectories(base));
            } else {
                next.push(base.join(segment));
            }
        }
        found = next;
    }
    found.into_iter().filter(|path| path.exists()).collect()
}

fn subdirectories(base: &Path) -> Vec<PathBuf> {
    let dir = if base.as_os_str().is_empty() {
        Path::new(".")
    } else {
        base
    };
    let mut dirs: Vec<PathBuf> = fs::read_dir(dir)
        .map(|entries| {
            entries
                .filter_map(|entry| entry.ok())
                .filter(|entry| entry.path().is_dir())
                .map(|entry| base.join(entry.file_name()))
                .collect()
        })
        .unwrap_or_default();
    dirs.sort();
    dirs
}
