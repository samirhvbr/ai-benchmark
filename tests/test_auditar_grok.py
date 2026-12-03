"""tools/auditar-grok.py: who answered in one attempt's Grok Build CLI session, its permissions, what ended it, and the outcome.

Synthetic session folders only, built with the shapes Grok Build CLI 1.0.92 wrote in the lab's real runs of 2026-11-24: a folder per session with `summary.json`
(model, effort, sandbox profile, kind), `events.jsonl` (`turn_started` with yolo mode, `turn_ended` with its outcome), `chat_history.jsonl` (the user message in a
`<user_query>` block, assistant messages with the model and backend fingerprint) and `usage.json` (tokens and the cost in ticks, 1e10 ticks = US$ 1), plus the case's
stream (`usage` events per model call and a final `end` line). A refusal has not been seen in a real log yet; the test pins the words the tool recognizes it by.
"""

import json
import os
import tempfile
import unittest

from helpers import ROOT, run_py

TOOL = os.path.join(ROOT, "tools", "auditar-grok.py")
REQ = "grok-4.7"
MAIN = "01a20edf-0000-7000-8000-00000000000a"
MESSAGE = "Read TASK.md and carry it out."
CALLS = [{"input_tokens": 1000, "cache_read_input_tokens": 600, "cache_creation_input_tokens": 0, "output_tokens": 50, "reasoning_tokens": 20},
         {"input_tokens": 2000, "cache_read_input_tokens": 1500, "cache_creation_input_tokens": 0, "output_tokens": 80, "reasoning_tokens": 30}]


class Case(unittest.TestCase):
    def setUp(self):
        self._tmp = tempfile.TemporaryDirectory()
        self.dir = self._tmp.name
        self.msg = os.path.join(self.dir, "msg.txt")
        with open(self.msg, "w", encoding="utf-8") as f:
            f.write(MESSAGE)

    def tearDown(self):
        self._tmp.cleanup()

    def jsonl(self, path, rows):
        with open(path, "w", encoding="utf-8") as f:
            for r in rows:
                f.write(json.dumps(r) + "\n")

    def session(self, sid=MAIN, model=REQ, effort="xhigh", sandbox="off", yolo=True, answered_by=REQ, outcome="completed", usage=True, message=MESSAGE):
        d = os.path.join(self.dir, ".grok", "sessions", "%2Fsrv%2Fcase", sid)
        os.makedirs(d)
        with open(os.path.join(d, "summary.json"), "w", encoding="utf-8") as f:
            json.dump({"info": {"id": sid}, "created_at": "2026-11-24T18:43:00Z", "session_kind": "headless", "current_model_id": model,
                       "reasoning_effort": effort, "sandbox_profile": sandbox}, f)
        events = [{"type": "turn_started", "yolo_mode": yolo, "session_relationship": "primary"}, {"type": "tool_started"}, {"type": "tool_completed"}]
        if outcome:
            events.append({"type": "turn_ended", "outcome": outcome})
        self.jsonl(os.path.join(d, "events.jsonl"), events)
        self.jsonl(os.path.join(d, "chat_history.jsonl"), [
            {"type": "user", "content": [{"type": "text", "text": "<user_query>\n%s\n</user_query>" % message}]},
            {"type": "assistant", "model_id": answered_by, "model_fingerprint": "fp_a", "tool_calls": [{"name": "read_file"}, {"name": "search_replace"}]},
            {"type": "assistant", "model_id": REQ, "model_fingerprint": "fp_a", "tool_calls": []}])
        if usage:
            with open(os.path.join(d, "usage.json"), "w", encoding="utf-8") as f:
                json.dump({"session": {"inputTokens": 3000, "outputTokens": 130, "cachedReadTokens": 2100, "cacheCreationTokens": 0, "reasoningTokens": 50,
                                       "totalTokens": 3130, "costUsdTicks": 31000000, "modelCalls": 2}}, f)

    def stream(self, stop="end_turn", end=True):
        rows = [{"type": "usage", "usage": u} for u in CALLS]
        if end:
            rows.append({"type": "end", "sessionId": MAIN, "stopReason": stop, "num_turns": 1, "total_cost_usd": 0.0031})
        self.jsonl(os.path.join(self.dir, "exec.jsonl"), rows)

    def audit(self, *args):
        r = run_py(TOOL, os.path.join(self.dir, ".grok"), "--exec", os.path.join(self.dir, "exec.jsonl"), "--requested", REQ, "--effort", "xhigh",
                   "--permissions", "bypass", "--message", self.msg, "--json", *args)
        return r, (json.loads(r.stdout) if r.stdout.strip() else None)


class Outcomes(Case):
    def test_a_session_that_ended_by_itself_on_the_requested_model_is_completed_with_the_clients_own_totals(self):
        self.session()
        self.stream()
        r, rep = self.audit()
        self.assertEqual((r.returncode, rep["outcome"]), (0, "completed"), r.stderr)
        self.assertEqual((rep["user_messages"], rep["tools"]), (1, {"read_file": 1, "search_replace": 1}))
        self.assertEqual((rep["tokens"]["total_tokens"], rep["tokens"]["cost_usd"]), (3130, 0.0031))
        self.assertEqual(rep["totals_source"], "usage.json of every session")

    def test_a_message_answered_by_another_model_is_a_switch(self):
        self.session(answered_by="grok-4.6")
        self.stream()
        r, rep = self.audit()
        self.assertEqual((r.returncode, rep["outcome"]), (1, "switched"))

    def test_the_declared_effort_and_the_bypass_are_checked_on_the_main_session(self):
        self.session(effort="high", yolo=False)
        self.stream()
        r, rep = self.audit()
        self.assertEqual(rep["outcome"], "operator error")
        self.assertIn("effort high", rep["why"])
        self.assertIn("yolo_mode off", rep["why"])

    def test_a_message_other_than_the_declared_one_is_an_operator_error(self):
        self.session(message="Read TASK.md, and also the hints file.")
        self.stream()
        r, rep = self.audit()
        self.assertEqual(rep["outcome"], "operator error")

    def test_a_session_stopped_at_the_budget_takes_its_totals_from_the_stream_at_xais_price_table(self):
        self.session(outcome=None, usage=False)
        self.stream(end=False)
        r, rep = self.audit("--stopped-by", "budget")
        self.assertEqual((r.returncode, rep["outcome"]), (1, "budget exhausted"))
        t = rep["tokens"]
        self.assertEqual((t["input_tokens"], t["output_tokens"], t["reasoning_tokens"], t["total_tokens"], t["model_calls"]), (5100, 130, 50, 5230, 2))
        # 3000 input at 2.00, 2100 cache read at 0.50, 130 output + 50 reasoning at 6.00, per million tokens
        self.assertAlmostEqual(t["cost_usd"], (3000 * 2.0 + 2100 * 0.5 + 180 * 6.0) / 1e6, places=9)
        self.assertTrue(rep["totals_source"].startswith("the stream's per-call usage events (2)"))

    def test_a_refusal_stop_is_blocked(self):
        self.session(outcome="refused")
        self.stream(stop="refusal")
        r, rep = self.audit()
        self.assertEqual(rep["outcome"], "blocked")

    def test_a_stream_with_no_end_line_and_no_reason_is_inconclusive(self):
        self.session()
        self.stream(end=False)
        r, rep = self.audit()
        self.assertEqual((r.returncode, rep["outcome"]), (2, "inconclusive"))


if __name__ == "__main__":
    unittest.main()
