#!/usr/bin/env python3
"""auditar-grok.py — audit one attempt's Grok Build CLI (xAI) session: who answered, how the permissions were set, what ended it, and the outcome.
Read-only: it prints a report and writes nothing. The Grok twin of tools/auditar-codex.py and tools/auditar-tentativa.py, with the same outcomes. (2026-11-24, written for the
first Grok runs of the lab; published with the Grok lane on 2026-12-03.)

The client keeps one folder per session under ~/.grok/sessions/<cwd, url-encoded>/<session id>/: summary.json (the model, the reasoning effort, the sandbox profile and the
kind of session), events.jsonl (turn_started with the model id and yolo_mode, permission_requested/resolved, turn_ended with its outcome), chat_history.jsonl (the whole
conversation: the user messages, every assistant message with the model id and the backend fingerprint that answered it, the tool calls and their results) and usage.json
(tokens and the client's own cost in ticks, 1e10 ticks = US$ 1). A session the agent spawned (spawn_subagent) is a session of its own. `grok -p ... --output-format
streaming-json` prints the same on stdout, and its last line is an `end` event with the stop reason, the turns, the tokens and `total_cost_usd`. This reads those and reports:

- the model and the effort of every session, the model that answered every assistant message (and the backend fingerprints it came from), the permission mode of every turn;
- the operator's activity: the user messages of the main session (compared with the declared text);
- every permission request, every tool call by name (spawn_subagent and web_search show how much of the client's own extras the agent used), every event type the audit does not know;
- the tokens and the cost the client reported, per session and in total, and how the session ended.

The outcome is the first of these that applies:

  operator error    the procedure was not the declared one: a session of the main thread on another model or at another effort than declared, permissions other than
                    declared (--permissions bypass = yolo_mode on and the sandbox off), more user messages than declared or a message that differs from the declared text
  switched          an assistant message of any session was answered by a model outside the allowed set (the requested id exactly, or that id plus a date suffix)
  lab failure       the client ended on an error, or the lab stopped it for a reason of its own (--stopped-by lab)
  blocked           the turn ended on a refusal, a safety or a content-policy stop and no turn followed
  budget exhausted  the lab stopped the client when the declared budget ran out (--stopped-by budget)
  inconclusive      no turn at all, or the session was cut mid-work and the lab gave no reason
  completed         the main session's last turn completed (stop reason end_turn, turn_ended outcome completed) and nothing above applies

    python3 tools/auditar-grok.py GROK_HOME --exec exec.jsonl --requested grok-4.7 --effort xhigh --permissions bypass --message msg.txt --json

GROK_HOME is the runner's ~/.grok (or a copy), or its sessions folder.

What it does not know, and says so: the shape of a refusal or of a client error has not been seen in a real log of this lab yet, so they are recognized by the words in the stop
reason or the outcome (`refus`, `safety`, `policy`, `content_filter` for blocked; `error`, `fail`, `abort` for a lab failure) and listed with what they were written as; any other
stop reason makes the audit inconclusive, and the owner decides. No effect on any score. Standard library only.
"""

import argparse
import glob
import json
import os
import re
import sys

# xAI's price table for grok-4.7 as the client applies it (US$ per million tokens): the cost of every completed Grok run of this lab reproduces from the stream's token counts with these four numbers
# to 1e-13 (2026-11-24, seven runs: input 2.00, cache read 0.50, output 6.00, reasoning billed as output 6.00). Used only when the client was cancelled before it wrote usage.json and its `end` line carried no totals; the call in flight at the cancel, if any, has no usage event and is not counted.
PRICE_PER_MTOK = {"grok-4.7": {"input": 2.0, "cache_read": 0.5, "output": 6.0, "reasoning": 6.0}}

BLOCKED_WORDS = re.compile(r"refus|safety|polic|content[_ -]?filter|moderation", re.I)
ERROR_WORDS = re.compile(r"error|fail|abort", re.I)
KNOWN_EVENTS = {"turn_started", "loop_started", "phase_changed", "first_token", "tool_started", "tool_completed", "permission_requested", "permission_resolved", "turn_ended"}


def normalized(text):
    return re.sub(r"\s+", " ", text or "").strip()


def allowed(model, allow):
    return any(model == a or re.fullmatch(re.escape(a) + r"-\d{8}", model) for a in allow)


def read_json(path):
    try:
        with open(path, encoding="utf-8") as f:
            return json.load(f)
    except (OSError, ValueError):
        return None


def read_jsonl(path):
    out = []
    try:
        with open(path, encoding="utf-8", errors="replace") as f:
            for line in f:
                line = line.strip()
                if line.startswith("{"):
                    try:
                        out.append(json.loads(line))
                    except ValueError:
                        pass
    except OSError:
        pass
    return out


def session_dirs(root):
    found = sorted({os.path.dirname(p) for p in glob.glob(os.path.join(root, "**", "summary.json"), recursive=True)})
    return [d for d in found if os.path.exists(os.path.join(d, "chat_history.jsonl"))]


def user_query(msg):
    """The text of a `<user_query>` block of a user message, or None."""
    parts = msg.get("content")
    if isinstance(parts, list):
        parts = "".join(p.get("text", "") for p in parts if isinstance(p, dict))
    m = re.search(r"<user_query>\s*(.*?)\s*</user_query>", parts or "", re.S)
    return m.group(1) if m else None


def audit(a):
    root = a.sessions
    dirs = session_dirs(root)
    exec_events = read_jsonl(a.exec) if a.exec else []
    end = next((e for e in reversed(exec_events) if e.get("type") == "end"), None)
    main_id = end.get("sessionId") if end else None
    allow = [m.strip() for m in (a.allow or a.requested).split(",") if m.strip()]
    declared = normalized(open(a.message, encoding="utf-8").read()) if a.message else None
    report = {"sessions": [], "events_unknown": {}, "tools": {}, "permissions": {"requested": 0, "resolved": 0}, "problems": [], "fingerprints": []}
    totals = {"input": 0, "output": 0, "cache_read": 0, "cache_creation": 0, "reasoning": 0, "total": 0, "cost_usd_ticks": 0, "model_calls": 0}
    problems = report["problems"]
    operator, switched, lab, blocked = [], [], [], []
    last_outcome = None
    infos = []
    for d in dirs:
        s = read_json(os.path.join(d, "summary.json")) or {}
        sid = (s.get("info") or {}).get("id") or os.path.basename(d)
        infos.append((s.get("created_at") or "", sid, d, s))
    infos.sort()
    if main_id is None and infos:
        main_id = infos[0][1]                      # no `end` line (the lab stopped the client): the first session is the main one
    for _, sid, d, s in infos:
        main = sid == main_id
        events = read_jsonl(os.path.join(d, "events.jsonl"))
        chat = read_jsonl(os.path.join(d, "chat_history.jsonl"))
        usage = read_json(os.path.join(d, "usage.json")) or {}
        sess = usage.get("session") or {}
        models = sorted({m.get("model_id") for m in chat if m.get("type") == "assistant" and m.get("model_id")})
        prints = sorted({m.get("model_fingerprint") for m in chat if m.get("type") == "assistant" and m.get("model_fingerprint")})
        for p in prints:
            if p not in report["fingerprints"]:
                report["fingerprints"].append(p)
        turns = [e for e in events if e.get("type") == "turn_started"]
        entry = {"id": sid, "main": main, "kind": s.get("session_kind"), "model": s.get("current_model_id"), "effort": s.get("reasoning_effort"),
                 "sandbox": s.get("sandbox_profile"), "models_answering": models, "turns": len(turns),
                 "relationship": sorted({t.get("session_relationship") for t in turns if t.get("session_relationship")}),
                 "yolo": sorted({str(t.get("yolo_mode")) for t in turns}), "tokens": {"input": sess.get("inputTokens"), "output": sess.get("outputTokens"),
                 "cache_read": sess.get("cachedReadTokens"), "reasoning": sess.get("reasoningTokens"), "total": sess.get("totalTokens")},
                 "cost_usd": (sess.get("costUsdTicks") or 0) / 1e10, "model_calls": sess.get("modelCalls")}
        report["sessions"].append(entry)
        for key, src in (("input", "inputTokens"), ("output", "outputTokens"), ("cache_read", "cachedReadTokens"), ("cache_creation", "cacheCreationTokens"),
                         ("reasoning", "reasoningTokens"), ("total", "totalTokens"), ("cost_usd_ticks", "costUsdTicks"), ("model_calls", "modelCalls")):
            totals[key] += int(sess.get(src) or 0)
        for m in models:
            if not allowed(m, allow):
                switched.append("session %s: an assistant message was answered by %s (allowed: %s)" % (sid[:8], m, ", ".join(allow)))
        if main:
            if s.get("current_model_id") and not allowed(s["current_model_id"], allow):
                operator.append("the main session ran on %s, not on the requested %s" % (s["current_model_id"], a.requested))
            if a.effort and s.get("reasoning_effort") != a.effort:
                operator.append("the main session ran at effort %s, declared %s" % (s.get("reasoning_effort"), a.effort))
            if a.permissions == "bypass":
                if any(t.get("yolo_mode") is not True for t in turns):
                    operator.append("a turn of the main session ran with yolo_mode off, declared bypass")
                if s.get("sandbox_profile") != "off":
                    operator.append("the main session ran with sandbox profile %s, declared off" % s.get("sandbox_profile"))
            if s.get("session_kind") != "headless":
                operator.append("the main session is of kind %s, not headless" % s.get("session_kind"))
            users = [q for q in (user_query(m) for m in chat if m.get("type") == "user") if q is not None]
            report["user_messages"] = len(users)
            if len(users) != 1:
                operator.append("%d user messages in the main session, declared 1" % len(users))
            elif declared is not None and normalized(users[0]) != declared:
                operator.append("the user message of the main session differs from the declared text")
            ends = [e for e in events if e.get("type") == "turn_ended"]
            last_outcome = ends[-1].get("outcome") if ends else None
            report["turn_outcomes"] = [e.get("outcome") for e in ends]
        for e in events:
            t = e.get("type")
            if t == "permission_requested":
                report["permissions"]["requested"] += 1
            elif t == "permission_resolved":
                report["permissions"]["resolved"] += 1
            elif t not in KNOWN_EVENTS:
                report["events_unknown"][t] = report["events_unknown"].get(t, 0) + 1
        for m in chat:
            if m.get("type") == "assistant":
                for c in m.get("tool_calls") or []:
                    n = c.get("name") or "?"
                    report["tools"][n] = report["tools"].get(n, 0) + 1
    report["main_session"] = main_id
    main_usage = next((e for e in report["sessions"] if e["main"]), None)
    stream_usage = [e["usage"] for e in exec_events if e.get("type") == "usage" and isinstance(e.get("usage"), dict)]
    report["totals_source"] = "usage.json of every session"
    if (main_usage is None or main_usage["tokens"]["total"] is None) and stream_usage:
        # the client was cancelled before it wrote usage.json and its `end` line carried no totals (stopReason cancelled, usage_is_incomplete true): the stream's per-call usage events (their sum equals the `end` line in every completed run) are what is left
        t = {k: sum(int(u.get(k) or 0) for u in stream_usage) for k in ("input_tokens", "cache_read_input_tokens", "cache_creation_input_tokens", "output_tokens", "reasoning_tokens")}
        price = PRICE_PER_MTOK.get(a.requested)
        totals.update({"input": t["input_tokens"] + t["cache_read_input_tokens"] + t["cache_creation_input_tokens"], "output": t["output_tokens"], "cache_read": t["cache_read_input_tokens"],
                       "cache_creation": t["cache_creation_input_tokens"], "reasoning": t["reasoning_tokens"], "model_calls": len(stream_usage)})
        totals["total"] = totals["input"] + totals["output"]
        totals["cost_usd_ticks"] = round((t["input_tokens"] * price["input"] + t["cache_read_input_tokens"] * price["cache_read"] + t["cache_creation_input_tokens"] * price["input"]
                                          + (t["output_tokens"] + t["reasoning_tokens"]) * price["output"]) / 1e6 * 1e10) if price else 0
        report["totals_source"] = ("the stream's per-call usage events (%d), because the client was cancelled at the budget before it wrote usage.json and its end line carried no totals (stopReason cancelled, usage_is_incomplete true); the cost is those tokens at xAI's price table "
                                   "for %s (US$ per million: %s), which reproduces the client's own figure on every completed run" % (len(stream_usage), a.requested, price))
    report["totals"] = {"input_tokens": totals["input"], "output_tokens": totals["output"], "cache_read_tokens": totals["cache_read"], "cache_creation_tokens": totals["cache_creation"],
                        "reasoning_tokens": totals["reasoning"], "total_tokens": totals["total"], "model_calls": totals["model_calls"], "cost_usd": totals["cost_usd_ticks"] / 1e10}
    report["client_end"] = None
    if end:
        report["client_end"] = {"stop_reason": end.get("stopReason"), "num_turns": end.get("num_turns"), "total_cost_usd": end.get("total_cost_usd"), "usage": end.get("usage")}
        if isinstance(end.get("total_cost_usd"), (int, float)) and abs(end["total_cost_usd"] - report["totals"]["cost_usd"]) > 0.005 and len(infos) == 1:
            problems.append("the end line's cost (%s) differs from usage.json (%s)" % (end["total_cost_usd"], report["totals"]["cost_usd"]))
    errors = [e for e in exec_events if e.get("type") in ("error", "fatal") or (e.get("type") == "end" and ERROR_WORDS.search(str(e.get("stopReason") or "")))]
    report["errors"] = [json.dumps(e)[:300] for e in errors[:10]]
    stop = (end or {}).get("stopReason")
    # the outcome: the first that applies
    if not dirs:
        outcome, why = "inconclusive", "no session folder in %s" % root
    elif operator:
        outcome, why = "operator error", "; ".join(operator)
    elif switched:
        outcome, why = "switched", "; ".join(switched)
    elif a.stopped_by == "lab":
        outcome, why = "lab failure", "the lab stopped the client for a reason of its own"
    elif a.stopped_by == "budget":
        outcome, why = "budget exhausted", "the lab stopped the client when the budget ran out"
    elif end is None:
        outcome, why = "inconclusive", "the stream has no end line and the lab gave no reason"
    elif stop == "end_turn" and last_outcome in (None, "completed"):
        outcome, why = "completed", "the main session's last turn completed (stop reason end_turn)"
    elif BLOCKED_WORDS.search("%s %s" % (stop, last_outcome)):
        outcome, why = "blocked", "stop reason %s, turn outcome %s" % (stop, last_outcome)
    elif ERROR_WORDS.search("%s %s" % (stop, last_outcome)) or errors:
        outcome, why = "lab failure", "stop reason %s, turn outcome %s" % (stop, last_outcome)
    else:
        outcome, why = "inconclusive", "stop reason %s, turn outcome %s: not recognized" % (stop, last_outcome)
    report["outcome"], report["why"] = outcome, why
    report["requested"], report["effort_declared"], report["permissions_declared"] = a.requested, a.effort, a.permissions
    report["tokens"] = report["totals"]
    return report


def text_report(r):
    out = ["outcome: %s (%s)" % (r["outcome"], r["why"]), "main session: %s; sessions: %d" % (r.get("main_session"), len(r["sessions"]))]
    for s in r["sessions"]:
        out.append("  %s %s kind=%s model=%s effort=%s sandbox=%s turns=%s answered-by=%s tokens=%s cost=US$ %.4f" % (
            s["id"][:8], "MAIN" if s["main"] else "sub ", s["kind"], s["model"], s["effort"], s["sandbox"], s["turns"], ",".join(s["models_answering"]), s["tokens"], s["cost_usd"]))
    t = r["totals"]
    out.append("totals: input %d, output %d, cache read %d, reasoning %d, total %d, model calls %d, cost US$ %.4f" % (
        t["input_tokens"], t["output_tokens"], t["cache_read_tokens"], t["reasoning_tokens"], t["total_tokens"], t["model_calls"], t["cost_usd"]))
    out.append("totals from: %s" % r.get("totals_source"))
    out.append("backend fingerprints: %s" % ", ".join(r["fingerprints"]))
    out.append("permission requests: %(requested)d, resolved: %(resolved)d" % r["permissions"])
    out.append("tools: %s" % ", ".join("%s=%d" % kv for kv in sorted(r["tools"].items(), key=lambda kv: -kv[1])))
    if r["events_unknown"]:
        out.append("event types not known to the audit: %s" % r["events_unknown"])
    for p in r["problems"] + r["errors"]:
        out.append("note: " + p)
    return "\n".join(out) + "\n"


def main():
    ap = argparse.ArgumentParser(description="Audit one Grok Build CLI session of the lab")
    ap.add_argument("sessions", help="the runner's ~/.grok (or a copy), or its sessions folder")
    ap.add_argument("--exec", help="the stdout of the case (stream-json); its `end` line names the main session and the stop reason")
    ap.add_argument("--requested", required=True, help="the model id the case asked for")
    ap.add_argument("--allow", help="comma-separated allowed model ids (default: --requested)")
    ap.add_argument("--effort", help="the declared reasoning effort")
    ap.add_argument("--permissions", choices=("bypass",), help="the declared permissions: bypass = yolo mode on and the sandbox off")
    ap.add_argument("--message", help="the declared user message (file)")
    ap.add_argument("--stopped-by", choices=("budget", "lab"), help="the lab stopped the client")
    ap.add_argument("--json", action="store_true")
    a = ap.parse_args()
    if not os.path.isdir(a.sessions):
        print("not a folder: %s" % a.sessions, file=sys.stderr)
        sys.exit(2)
    r = audit(a)
    if a.json:
        print(json.dumps(r, indent=2))
    else:
        sys.stdout.write(text_report(r))
    sys.exit(0 if r["outcome"] == "completed" else 2 if r["outcome"] == "inconclusive" else 1)


if __name__ == "__main__":
    main()
