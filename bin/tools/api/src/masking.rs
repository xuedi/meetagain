//! Decides which parts of an API answer may be printed while masking is on.
//!
//! The path picks a rule, and a path nobody listed gets the strictest one: only the fields named
//! here are printed. A new endpoint or field therefore stays hidden until somebody adds it.

use serde_json::{Map, Value};
use toolconfig::mask::{self, MASKED};

const NEVER_OPEN: &[&str] = &["hosts"];

const TASK_FIELDS: &[&str] = &["identifier", "startedAt", "status", "host", "error"];

const SAFE_FIELDS: &[&str] = &[
    // status and kind
    "status", "authorStatus", "paymentStatus", "state", "kind", "type", "subjectType", "targetType", "eventType",
    "entryType", "purpose", "role", "visibility", "transport", "level", "error",
    // dates
    "createdAt", "since", "lastActivityAt", "resolvedAt", "seenAt", "editedAt", "uploadedAt", "joinedAt", "expiresAt",
    "linkExpiresAt", "cleanupAt", "blockedUntil", "authorBlockedUntil", "lastLogin", "lastActionedAt", "startedAt",
    "endedAt", "paidAt", "effectiveAt", "issuedAt", "nextAttemptAt", "declaredAt", "refundDueBy",
    "refundRequestedAt", "providerDispatchedAt", "lastMessageAt", "lastSuccessAt", "memberSince", "start", "stop",
    "period",
    // where it belongs
    "locale", "lang", "languages", "channel", "audience", "group", "slug", "groupSlug", "country", "countryCode",
    "countryIso2",
    // money
    "amount", "signedAmount", "gross", "currency", "molliePaymentId",
    // what happened
    "severity", "triggeredBy", "providerKey", "recommendation", "template", "actions",
];
const SUPPORT_FIELDS: &[&str] = &["id", "author", "reason"];
const PATH_FIELDS: &[&str] = &["recentPaths"];

#[derive(Clone, Copy, Debug, PartialEq)]
enum Rule {
    Open,
    TaskLog,
    Listed { extra: &'static [&'static str] },
}

pub fn mask_body(path: &str, body: &str) -> String {
    let rule = rule_for(path);
    match serde_json::from_str::<Value>(body) {
        Ok(value) => {
            let masked = mask_value(&value, None, rule);
            serde_json::to_string_pretty(&masked).unwrap_or_else(|_| MASKED.to_string())
        }
        Err(_) if body.trim().is_empty() => String::new(),
        Err(_) if rule == Rule::Open => body.to_string(),
        Err(_) => MASKED.to_string(),
    }
}

/// An empty or dotted segment could reach another route than the one it spells, so it never opens.
fn rule_for(path: &str) -> Rule {
    let listed = Rule::Listed { extra: &[] };
    let route = path.split(['?', '#']).next().unwrap_or_default();
    let Some(route) = route.strip_prefix("/api/") else { return listed };
    let segments: Vec<&str> = route.split('/').collect();
    if segments.iter().any(|part| part.is_empty() || part.contains(['%', '\\']) || part.starts_with('.')) {
        return listed;
    }
    match segments.as_slice() {
        ["status"] | ["v1", "info"] => Rule::Open,
        ["v1", "system" | "seo" | "images" | "cms", ..] => Rule::Open,
        ["v1", "groups"] | ["v1", "groups", _] | ["v1", "groups", _, "cms", ..] => Rule::Open,
        ["v1", "groups", _, "admin", "settings" | "seo"] => Rule::Open,
        ["v1", "events"] | ["v1", "events", _] | ["v1", "events", _, "translations", ..] => Rule::Open,
        ["v1", "logs", "tasks"] | ["v1", "logs", "tasks", _] => Rule::TaskLog,
        ["v1", "support", ..] => Rule::Listed { extra: SUPPORT_FIELDS },
        _ => listed,
    }
}

fn mask_value(value: &Value, field: Option<&str>, rule: Rule) -> Value {
    match value {
        Value::Object(fields) => Value::Object(mask_fields(fields, rule)),
        Value::Array(items) => Value::Array(items.iter().map(|item| mask_value(item, field, rule)).collect()),
        Value::String(text) => Value::String(mask_text(text, field.unwrap_or_default(), rule)),
        other => other.clone(),
    }
}

fn mask_fields(fields: &Map<String, Value>, rule: Rule) -> Map<String, Value> {
    fields
        .iter()
        .map(|(name, value)| {
            let shown_name = if rule == Rule::Open { name.clone() } else { mask::identifiers(name) };
            (shown_name, mask_value(value, Some(name), rule))
        })
        .collect()
}

fn mask_text(text: &str, field: &str, rule: Rule) -> String {
    match rule {
        Rule::Open if NEVER_OPEN.contains(&field) => MASKED.to_string(),
        Rule::Open => text.to_string(),
        Rule::TaskLog if TASK_FIELDS.contains(&field) => text.to_string(),
        Rule::TaskLog => mask::identifiers(text),
        Rule::Listed { .. } if PATH_FIELDS.contains(&field) => mask::identifiers(text),
        Rule::Listed { extra } if SAFE_FIELDS.contains(&field) || extra.contains(&field) => mask_code(text),
        Rule::Listed { .. } => MASKED.to_string(),
    }
}

/// A listed field holds a code, a slug or a date. Anything with a space in it is prose.
fn mask_code(text: &str) -> String {
    if text.contains(char::is_whitespace) {
        return MASKED.to_string();
    }
    if text.contains('@') || text.parse::<std::net::IpAddr>().is_ok() {
        return MASKED.to_string();
    }
    text.to_string()
}

#[cfg(test)]
mod tests {
    use super::*;
    use serde_json::json;

    fn masked(path: &str, body: Value) -> Value {
        serde_json::from_str(&mask_body(path, &body.to_string())).unwrap()
    }

    #[test]
    fn a_support_request_keeps_the_case_and_loses_the_person() {
        let body = json!({"request": {
            "id": 42, "status": "new", "channel": "thread", "audience": "admin", "locale": "de", "requesterId": 7,
            "requesterName": "Erika", "guestEmail": "erika@example.org", "emailVerified": false, "group": "berlin-hikers",
            "lastSeenGroup": {"slug": "berlin-hikers", "name": "Berlin Hikers", "seenAt": "2026-12-01T10:00:00+00:00"},
            "message": "Erika asks", "createdAt": "2026-12-01T10:00:05+00:00", "respondedBy": "Max"},
            "messages": [{"id": 1, "author": "requester", "authorName": "Erika", "content": "Hello"}]});

        let shown = masked("/api/v1/support/requests/42", body);

        assert_eq!(shown, json!({"request": {
            "id": 42, "status": "new", "channel": "thread", "audience": "admin", "locale": "de", "requesterId": 7,
            "requesterName": MASKED, "guestEmail": MASKED, "emailVerified": false, "group": "berlin-hikers",
            "lastSeenGroup": {"slug": "berlin-hikers", "name": MASKED, "seenAt": "2026-12-01T10:00:00+00:00"},
            "message": MASKED, "createdAt": "2026-12-01T10:00:05+00:00", "respondedBy": MASKED},
            "messages": [{"id": 1, "author": "requester", "authorName": MASKED, "content": MASKED}]}));
    }

    #[test]
    fn a_moderation_report_keeps_the_possible_decisions() {
        let body = json!({"report": {"id": 17, "subjectType": "comment", "subjectLabel": "Erika", "excerpt": "rude",
            "reason": "spam", "remarks": "she is rude", "authorName": "Erika", "authorStatus": "active",
            "resolvedBy": "Max", "resolutionNote": "Dear Erika"},
            "authorHistory": {"open": 1, "dismissed": 0}, "subjectAdminPath": "/admin/member/7",
            "actions": ["dismiss", "warn"]});

        let shown = masked("/api/v1/support/moderation/17", body);

        assert_eq!(shown, json!({"report": {"id": 17, "subjectType": "comment", "subjectLabel": MASKED, "excerpt": MASKED,
            "reason": "spam", "remarks": MASKED, "authorName": MASKED, "authorStatus": "active",
            "resolvedBy": MASKED, "resolutionNote": MASKED},
            "authorHistory": {"open": 1, "dismissed": 0}, "subjectAdminPath": MASKED,
            "actions": ["dismiss", "warn"]}));
    }

    #[test]
    fn a_restriction_keeps_its_id_and_loses_the_reason() {
        let body = json!({"items": [{"id": "account", "label": "Restricted by Max", "note": "Erika",
            "since": "2026-12-01T10:00:00+00:00", "audience": "admin", "mayDecide": true,
            "messages": [{"id": 1, "author": "requester", "authorName": "Erika", "content": "Sorry"}]}]});

        let shown = masked("/api/v1/support/members/7/restrictions", body);

        assert_eq!(shown, json!({"items": [{"id": "account", "label": MASKED, "note": MASKED,
            "since": "2026-12-01T10:00:00+00:00", "audience": "admin", "mayDecide": true,
            "messages": [{"id": 1, "author": "requester", "authorName": MASKED, "content": MASKED}]}]}));
    }

    #[test]
    fn the_mail_log_keeps_template_and_status() {
        let body = json!({"items": [{"id": 3, "createdAt": "2026-12-01T10:00:00+00:00", "recipient": "erika@example.org",
            "subject": "Hello Erika", "status": "sent", "template": "welcome", "sender": "x@example.org", "lang": "de",
            "errorMessage": "550 erika@example.org unknown"}], "total": 1, "limit": 100});

        let shown = masked("/api/v1/logs/sendlog?limit=100", body);

        assert_eq!(shown, json!({"items": [{"id": 3, "createdAt": "2026-12-01T10:00:00+00:00", "recipient": MASKED,
            "subject": MASKED, "status": "sent", "template": "welcome", "sender": MASKED, "lang": "de",
            "errorMessage": MASKED}], "total": 1, "limit": 100}));
    }

    #[test]
    fn an_incident_keeps_the_requested_paths_without_their_secrets() {
        let body = json!({"id": 9, "ip": "203.0.113.9", "severity": "high", "triggeredBy": "not_found",
            "blockedUntil": "2026-12-02T10:00:00+00:00", "countryCode": "DE", "sessionId": "abc", "userAgent": "Mozilla",
            "providerReports": [{"providerKey": "not_found", "threatLevel": 80, "summary": "5 hits",
                "recommendation": "block", "details": {"recentPaths": ["/wp-admin", "/en/find?q=erika",
                "/t/9f86d081884c7d659a2feaa0c55ad015"], "byAddress": {"203.0.113.9": 3}}}]});

        let shown = masked("/api/v1/security/incidents/9", body);

        assert_eq!(shown, json!({"id": 9, "ip": MASKED, "severity": "high", "triggeredBy": "not_found",
            "blockedUntil": "2026-12-02T10:00:00+00:00", "countryCode": "DE", "sessionId": MASKED, "userAgent": MASKED,
            "providerReports": [{"providerKey": "not_found", "threatLevel": 80, "summary": MASKED,
                "recommendation": "block", "details": {"recentPaths": ["/wp-admin", "/en/find?(masked)", "/t/(masked)"],
                "byAddress": {"(masked)": 3}}}]}));
    }

    #[test]
    fn people_are_masked_on_every_member_surface() {
        let person = json!({"id": 7, "name": "Erika", "email": "erika@example.org", "bio": "Erika", "title": "Erika",
            "content": "Erika", "feedback": "Erika", "partner": {"name": "Erika"}, "author": {"name": "Erika"}});
        for path in [
            "/api/v1/me", "/api/v1/me/rsvps", "/api/v1/groups/hikers/admin/members", "/api/v1/events/42/attendees",
            "/api/v1/events/42/comments", "/api/v1/community/conversations/7", "/api/v1/billing/reconciliation",
            "/api/v1/community/groups/hikers/town-hall/topics", "/api/v1/support/members/7", "/api/v1/not/listed/yet",
        ] {
            let shown = masked(path, person.clone()).to_string();

            assert!(!shown.contains("Erika") && !shown.contains('@') && shown.contains("\"id\":7"), "{path}: {shown}");
        }
    }

    #[test]
    fn billing_keeps_the_figures() {
        let body = json!({"amount": "9.00", "currency": "EUR", "status": "paid", "country": "DE", "payerUserId": 7,
            "molliePaymentId": "tr_abc", "reason": "Erika paid twice", "lastError": "no address for Erika"});

        assert_eq!(masked("/api/v1/billing/payments/1", body), json!({"amount": "9.00", "currency": "EUR",
            "status": "paid", "country": "DE", "payerUserId": 7, "molliePaymentId": "tr_abc", "reason": MASKED,
            "lastError": MASKED}));
    }

    #[test]
    fn an_unknown_field_or_prose_in_a_listed_one_is_masked() {
        let body = json!({"nickname": "Erika", "flag": true, "count": 3, "none": null, "status": "Erika is away",
            "group": "erika@example.org", "tags": ["Erika"]});

        assert_eq!(masked("/api/v1/support/requests", body), json!({"nickname": MASKED, "flag": true, "count": 3,
            "none": null, "status": MASKED, "group": MASKED, "tags": [MASKED]}));
    }

    #[test]
    fn open_paths_print_unchanged() {
        let body = json!({"title": "Hike with \"us\"", "contact": "info@example.org"});
        for path in [
            "/api/status", "/api/v1/info", "/api/v1/system", "/api/v1/system/settings", "/api/v1/seo/issues?filter=open",
            "/api/v1/images/missing-alt", "/api/v1/cms/pages/3/blocks", "/api/v1/groups", "/api/v1/groups/hikers",
            "/api/v1/groups/hikers/cms/about", "/api/v1/groups/hikers/admin/settings", "/api/v1/events?limit=5",
            "/api/v1/events/42", "/api/v1/events/42/translations/en",
        ] {
            assert_eq!(masked(path, body.clone()), body, "{path}");
        }
    }

    #[test]
    fn an_event_hides_the_names_of_its_hosts() {
        let body = json!({"title": "Hike", "hosts": ["Erika"]});

        assert_eq!(masked("/api/v1/events/42", body), json!({"title": "Hike", "hosts": [MASKED]}));
    }

    #[test]
    fn a_disguised_path_never_counts_as_open() {
        for path in [
            "/api/v1/system/../support/requests", "/api/v1/groups/%2e%2e/me", "/api/v1/events//comments", "api/v1/system",
            "//api/v1/system", "/API/v1/system", "/api/v1/events/42/", "/api/v1/groups/hikers/admin",
        ] {
            assert_eq!(rule_for(path), Rule::Listed { extra: &[] }, "{path}");
        }
    }

    #[test]
    fn a_task_run_masks_identifiers_in_its_message_only() {
        let body = json!({"identifier": "email-queue", "host": "worker-7d9f8b6c5d-x2x4z", "status": "ok",
            "message": "sent 3, failed erika@example.org from 203.0.113.9"});

        assert_eq!(masked("/api/v1/logs/tasks/5", body), json!({"identifier": "email-queue",
            "host": "worker-7d9f8b6c5d-x2x4z", "status": "ok", "message": "sent 3, failed (masked) from (masked)"}));
    }

    #[test]
    fn an_answer_that_is_no_json_is_hidden_except_on_an_open_path() {
        assert_eq!(mask_body("/api/v1/support/requests", "<p>Erika</p>"), MASKED);
        assert_eq!(mask_body("/api/v1/support/requests", ""), "");
        assert_eq!(mask_body("/api/status", "ok"), "ok");
    }

    #[test]
    fn an_error_keeps_its_code() {
        let shown = masked("/api/v1/support/requests/1/replies", json!({"error": "invalid_body", "detail": "Erika"}));

        assert_eq!(shown, json!({"error": "invalid_body", "detail": MASKED}));
    }
}
