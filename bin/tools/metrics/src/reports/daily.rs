use super::{container_memory, finish, list, web_memory_query, Window, ANSWERED, MATCHED};
use crate::client::{by_label, single};
use crate::explore::fetch_markers;
use crate::table::{mb, ms, num, opt, Table};
use crate::time;
use crate::Context;
use std::collections::BTreeMap;

const SLOWEST: usize = 10;

pub fn run(ctx: &Context, since: &str) -> Result<String, String> {
    let window = Window::since(ctx, since)?;
    let matched = format!("{{$S,{}}}", MATCHED);
    let queries: Vec<(&str, String)> = vec![
        ("status", format!("sum by (status) (count_over_time(http_request_duration_ms{}[$W]))", matched)),
        ("special", "sum by (route) (count_over_time(http_request_duration_ms{$S,route=~\"_.*\"}[$W]))".into()),
        ("visitors", format!("sum by (visitor) (count_over_time(http_request_duration_ms{}[$W]))", matched)),
        ("hosts", "topk(12, sum by (host) (count_over_time(http_request_duration_ms{$S}[$W])))".into()),
        ("p50", format!("histogram_quantile(0.5, sum by (vmrange) (histogram_over_time(http_request_duration_ms{}[$W])))", matched)),
        ("p95", format!("histogram_quantile(0.95, sum by (vmrange) (histogram_over_time(http_request_duration_ms{}[$W])))", matched)),
        ("p99", format!("histogram_quantile(0.99, sum by (vmrange) (histogram_over_time(http_request_duration_ms{}[$W])))", matched)),
        ("route_count", format!("sum by (route) (count_over_time(http_request_duration_ms{}[$W]))", matched)),
        ("route_p95", format!("histogram_quantile(0.95, sum by (route, vmrange) (histogram_over_time(http_request_duration_ms{}[$W])))", matched)),
        ("errors", format!("sum by (route) (count_over_time(http_request_duration_ms{{$S,status=\"5xx\",{}}}[$W]))", ANSWERED)),
        ("task_runs", "sum(count_over_time(task_run_duration_ms{$S}[$W]))".into()),
        ("task_failed", "sum by (task, status) (count_over_time(task_run_duration_ms{$S,status!=\"ok\"}[$W]))".into()),
        ("task_slowest", "topk(3, histogram_quantile(0.95, sum by (task, vmrange) (histogram_over_time(task_run_duration_ms{$S}[$W]))))".into()),
        ("pending", "max by (__name__) (max_over_time({__name__=~\".+_queue_pending\",$S}[$W]))".into()),
        ("email_failed", "max(last_over_time(email_queue_failed_24h{$S}[$W]))".into()),
        ("email_oldest", "max(max_over_time(email_queue_oldest_pending_age_s{$S}[$W]))".into()),
        ("memory", "max(max_over_time(container_memory_used_mb{$S}[$W]))".into()),
        ("memory_limit", "max(max_over_time(container_memory_limit_mb{$S}[$W]))".into()),
        ("load1", "max(max_over_time(container_load1{$S}[$W]))".into()),
        ("valkey_memory", "max(max_over_time(valkey_used_memory_mb{$S}[$W]))".into()),
        ("valkey_evicted", "sum(increase(valkey_evicted_keys{$S}[$W]))".into()),
        ("threads", "max(max_over_time(database_threads_running{$S}[$W]))".into()),
        ("slow", "sum(increase(database_slow_queries{$S}[$W]))".into()),
    ];
    let mut queries: Vec<(&str, String)> = queries
        .into_iter()
        .map(|(k, q)| (k, ctx.q(&q, window.span())))
        .collect();
    if let Some(query) = web_memory_query(ctx) {
        queries.push(("web_memory", ctx.q(&query, window.span())));
    }
    let r = ctx.client.instant_many(&queries, window.end)?;
    let v = |k: &str| r.get(k).and_then(|samples| single(samples));
    let markers = fetch_markers(ctx, window.start, window.end, None)?;

    let status = by_label(&r["status"], "status");
    let matched_total: f64 = status.values().sum();
    let special = by_label(&r["special"], "route");
    let mut out = format!(
        "traffic: {} requests - pages {} ({}){}\n",
        num(matched_total + special.values().sum::<f64>()),
        num(matched_total),
        list(&status, 5),
        labelled(&special, special_route)
    );
    let mut visitors = by_label(&r["visitors"], "visitor");
    visitors.remove("");
    if !visitors.is_empty() {
        out.push_str(&format!("visitors: {}\n", list(&visitors, 4)));
    }
    out.push_str(&format!(
        "hosts: {}\n",
        list(&by_label(&r["hosts"], "host"), 12)
    ));
    out.push_str(&format!(
        "speed (pages): p50 {} ms, p95 {} ms, p99 {} ms\n",
        opt(v("p50"), ms),
        opt(v("p95"), ms),
        opt(v("p99"), ms)
    ));

    let counts = by_label(&r["route_count"], "route");
    let mut slowest: Vec<(String, f64)> = by_label(&r["route_p95"], "route")
        .into_iter()
        .filter(|(route, _)| {
            counts.get(route).copied().unwrap_or(0.0) >= ctx.thresholds.slow_route_min_hits
        })
        .collect();
    slowest.sort_by(|a, b| b.1.total_cmp(&a.1));
    if !slowest.is_empty() {
        out.push_str(&format!(
            "\nslowest routes by p95 (min {} hits):\n",
            num(ctx.thresholds.slow_route_min_hits)
        ));
        let mut table = Table::new(&["route", "hits", "p95 ms"]);
        for (route, p95) in slowest.iter().take(SLOWEST) {
            table.row(vec![route.clone(), num(counts[route]), ms(*p95)]);
        }
        out.push_str(&table.render(2));
    }

    let errors = by_label(&r["errors"], "route");
    out.push_str(&format!(
        "\nserver errors: {}\n",
        if errors.is_empty() {
            "none".into()
        } else {
            list(&errors, 10)
        }
    ));

    let deploys: Vec<String> = markers
        .iter()
        .filter(|m| m.kind == "deploy")
        .map(|m| format!("{} at {}", m.text, time::format_short(m.at)))
        .collect();
    let mut blocks: BTreeMap<String, f64> = BTreeMap::new();
    for marker in markers.iter().filter(|m| m.kind == "block") {
        *blocks.entry(marker.text.clone()).or_default() += marker.count;
    }
    out.push_str(&format!(
        "deploys: {}\n",
        if deploys.is_empty() {
            "none".into()
        } else {
            deploys.join(", ")
        }
    ));
    out.push_str(&format!(
        "blocks: {}\n",
        if blocks.is_empty() {
            "none".into()
        } else {
            format!("{} ({})", num(blocks.values().sum()), list(&blocks, 10))
        }
    ));

    let failed: Vec<String> = r["task_failed"]
        .iter()
        .map(|s| {
            format!(
                "{} {} x{}",
                s.labels.get("task").map(String::as_str).unwrap_or("?"),
                s.labels.get("status").map(String::as_str).unwrap_or("?"),
                num(s.value)
            )
        })
        .collect();
    out.push_str(&format!(
        "\ntasks: {} runs; not ok: {}; slowest tasks p95 (ms): {}\n",
        opt(v("task_runs"), num),
        if failed.is_empty() {
            "none".into()
        } else {
            failed.join(", ")
        },
        list(&by_label(&r["task_slowest"], "task"), 3)
    ));
    out.push_str(&format!(
        "queues: email failed (24h) {}, oldest pending max {}; pending max {}\n",
        opt(v("email_failed"), num),
        opt(v("email_oldest"), |s| time::format_age(s as i64)),
        labelled(&by_label(&r["pending"], "__name__"), queue).trim_start_matches(", ")
    ));
    out.push_str(&format!(
        "peaks: {}, load1 {}, valkey {} MB with {} evictions, db threads running {}, slow queries +{}\n",
        container_memory(v("memory"), v("memory_limit"), v("web_memory")),
        opt(v("load1"), num),
        opt(v("valkey_memory"), mb),
        opt(v("valkey_evicted"), num),
        opt(v("threads"), num),
        opt(v("slow"), num)
    ));
    Ok(finish(ctx, "daily", &window, out))
}

fn labelled(values: &BTreeMap<String, f64>, name: fn(&str) -> String) -> String {
    values
        .iter()
        .map(|(label, value)| format!(", {} {}", name(label), num(*value)))
        .collect()
}

fn special_route(route: &str) -> String {
    match route {
        "_none" => "unmatched".into(),
        other => other.trim_start_matches('_').replace('_', " "),
    }
}

fn queue(metric: &str) -> String {
    metric.trim_end_matches("_queue_pending").replace('_', " ")
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn every_special_route_is_listed_even_one_nobody_here_knows() {
        let special = [
            ("_blocked".to_string(), 2.0),
            ("_made_up".to_string(), 3.0),
            ("_none".to_string(), 4.0),
        ]
        .into();
        assert_eq!(
            labelled(&special, special_route),
            ", blocked 2, made up 3, unmatched 4"
        );
    }

    #[test]
    fn every_queue_is_listed_under_its_own_name() {
        let pending = [
            ("email_queue_pending".to_string(), 0.0),
            ("report_queue_pending".to_string(), 7.0),
        ]
        .into();
        assert_eq!(labelled(&pending, queue), ", email 0, report 7");
    }
}
