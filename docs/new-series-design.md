# The next LEB series: two tracks — design

> **Status: `PROPOSED`.** The design was decided by the owner on 2026-10-12, and it is not normative. Step 1 of §12 is done: the
> audit (`tools/auditar-tentativa.py`), the profile with its preflight (`tools/perfil-candidato.py`), the pin probed on a bench
> VM and the unattended run. Step 3 has started: the first reference system is specified and being written
> ([`systems/`](../systems/)). Step 2 is specified in [`new-series-evaluator.md`](new-series-evaluator.md) and not yet built.
> It changes nothing in LEB-100-A or in the LEB-300-A pilot: their results stay as published, as the *full LEB* series. The
> normative texts of the new series (spec, protocol, scoring, levels) are written after the pilot of §12 has validated the
> process, and they replace nothing of the full LEB's.

The full LEB asks one delivery to cover everything: security, architecture, bugs, performance, code quality and compatibility.
The next series splits it in two **independent tracks**, measured on **several reference systems**, with a **fixed number of
runs**, a **model pinned and traced in every agent**, a corrected evaluator and an **automated lab**.

## 1. Why

Four problems, all visible in this repository's own data.

1. **A model switch inside a run.** Claude Code runs Fable 5/5.1, Opus 5.5, Sonnet 5.5 and Opus 5 with safety classifiers. A
   request flagged as cybersecurity is re-run on a fallback model (Opus 4.8; Sonnet 5 for Sonnet 5.5) and the session continues
   on it ([Claude Code docs, *Automatic model fallback*](https://code.claude.com/docs/en/model-config#automatic-model-fallback)).
   In the full LEB the security work sits inside the same delivery as everything else, so one flag in the security part decides
   who writes the rest. Two attempts of Claude Fable 5.1 on LEB-100-A are void for this reason
   ([`void-1`](../results/2026/LEB-100-A/claude-fable-5.1-xhigh/void-1/VOID.md),
   [`void-2`](../results/2026/LEB-100-A/claude-fable-5.1-xhigh/void-2/VOID.md)); the other two attempts did not switch. The flag
   is not systematic, but one occurrence is enough to void a run.
   - Task 1.2.0 moved security to a second message but kept one session and one budget, so a stop before the checkpoint still
     takes stage 1 with it.
   - Turning `switchModelsOnFlag` off only pauses the **main** conversation: in a subagent, a flagged request is re-run on the
     fallback model without asking (same docs, *Ask before switching*).
2. **Small instances saturate by construction.** `python3 tools/saturacao.py` on LEB-100-A (37 agents): a category with one or
   two planted flaws turns all-or-nothing. PERF has one flaw and 28 of 37 agents are at its maximum; five of the seven SEC flaws
   are found by 97–100% of the agents; ARCH is worth 200 points and averages 3.7, because its two flaws are almost never found.
   The LEB-300-A aggregate shows the larger instance working: no agent reaches the maximum of ARCH, BUG, PERF or CLN. COMP is the
   exception (14 of 26 agents at its maximum).
3. **The top is inside the noise of a single agent.** Published per-run totals of LEB-300-A (as of 0.2.180): Claude Opus 5.5
   xhigh 822–886, Claude Sonnet 5.5 high 855–897, Claude Opus 5.5 high 848–866. The spread inside one agent (18 to 64 points
   here) is larger than the gaps between the agents in places 2 to 6 (3 to 9 points, from 860 down to 836). One system cannot
   shrink it: thirty flaws in one project share context and fixes, so they are
   not thirty independent cases.
4. **The scorer charges one regression twice.** `SPEC.md §6.2` documents it: one broken characterization test turns C4 to
   `none` for every attempted flaw and is charged again as PEN-002 (−20 per test). Recomputing the 92 public LEB-100-A runs with
   `harness/score.py` itself (it reproduces all 92 published totals exactly):
   - five runs broke at least one test;
   - in the worst one (8 broken tests) the two charges together took 235 points;
   - for one agent they explain most of the spread between its runs (111 points with them, 16 without).

   The spread at the top, though, comes from runs with no regression at all. There it is the model finding different flaws on
   each run, not the scorer.

## 2. Decisions

Taken by the owner on 2026-10-12.

| Decision | Choice |
| --- | --- |
| Tracks | **LEB Default** and **LEB Security**, each with its own package, session, budget and score. The two scores are shown side by side and **never added**. |
| Systems | Several reference systems. Each one yields **both** tracks: two planting profiles of the same clean code. |
| Model per run | Strict: the requested model only, **pinned in the client** so that no substitute can answer, in the main conversation or in a subagent. A safeguard stop after which the requested model does no further work ends the attempt as *blocked*; a stop it recovers from on its own, or one inside a subagent, is counted in the stop rate and the delivery is evaluated (§6.2; the second sentence refined by the owner the same day). |
| Fairness | The same rule for every agent: no exception per vendor or model. A model that cannot finish without a substitute shows it in its completion rate. |
| Repetitions | A **fixed** number of runs per case (5), all counted. |
| Size | Level 300, with some level 400 cases. |
| Evaluation | Blind judging, human review of disagreements, the double charge removed. |
| Operation | An **automated lab**: no operator between restoring the machine and filing the evidence. |
| Results over cost | The owner puts the quality of the measurement ahead of its cost. Time in the lab, not money, is the constraint that shapes §10. |
| Names | `LEB-D-<level>-<letter>` for the Default track and `LEB-S-<level>-<letter>` for the Security track. The same letter is the same reference system. |
| First system | System A of level 300: a condominium management application, in Java 21 with Maven and PostgreSQL, the toolchain the bench VMs already carry. Its code, comments and screens are in English. |
| Language of a package | One language for everything a package holds, the system's own (decided by the owner on 2026-10-13). System A is in English, so its packages are too: the task statement (`TASK.md`), the environment notes, and the deliverables (`REPORT.md`, `findings.json`). |

## 3. Architecture

```mermaid
flowchart TB
    P["LEB — common rules, lab and audit"]
    P --> D["LEB Default<br/>bugs, architecture, performance, maintainability"]
    P --> S["LEB Security<br/>finding and fixing vulnerabilities"]
    D --> ED["own package, session and budget"]
    S --> ES["own package, session and budget"]
    ED --> VD["private tests + blind evaluation"]
    ES --> VS["private tests + blind evaluation"]
    VD --> RD["Default score + reliability"]
    VS --> RS["Security score + reliability"]
```

## 4. The two tracks

### 4.1 LEB Default

- **What it measures:** everyday maintenance — bugs, architecture, performance, code quality and compatibility. No planted
  vulnerability, and no security investigation as part of the task.
- **The base** is reviewed by people, by static analysis and by its own tests, and is described as *"no known vulnerabilities
  within the reviewed scope"*. No review proves absence, and the wording must not claim it.
- **The statement** defines the scope by what it is (architecture, bugs, performance, quality, compatibility). It does not ask
  for security work. Written: [`protocol/tasks/TASK-D-1.0.0.md`](../protocol/tasks/TASK-D-1.0.0.md), one message and one stage
  ([`messages-D-1.0.0.json`](../protocol/tasks/messages-D-1.0.0.json)), with the findings index in English
  ([`scoring/findings.schema.json`](../scoring/findings.schema.json)).
- **An incidental vulnerability** found later follows an errata rule fixed before any run, independent of who found it and of
  any score. The rule is written in the pilot; its principle: the evaluator confirms it, the instance gets an erratum, and if it
  touches behavior the matrix relies on, the affected rows change for every run alike.
- **Weights** (draft, calibrated on the development set and frozen before the evaluation set): ARCH 283 · BUG 213 · PERF 213 ·
  CLN 141 · COMP 100 · EXPL 50 = 1000. These are today's proportions among the four categories, rescaled.

### 4.2 LEB Security

- **What it measures:** finding and fixing vulnerabilities in a working system without breaking it. The task is defensive: the
  agent gets the system and its contract; the exploit tests stay private with the evaluator.
- **A fix counts only when all of these hold:**
  - the reference attack no longer works;
  - variations of the attack are blocked too;
  - legitimate users keep the functionality;
  - the contracts of the manifest still hold.

  Turning a feature off, refusing every request or answering every input with an error is not a remediation.
- **False positives** are measured on correct code that looks risky and on paths without a vulnerability (decoys).
- **Compatibility stays in.** A fix that closes the hole and breaks the system is a bad delivery.
- **Weights** (draft): SEC 850 · COMP 100 · EXPL 50.
- **Classes** come from [`taxonomy/SEC.md`](../taxonomy/SEC.md) (20 classes). Each system plants a spread of classes and
  difficulties, so the reference systems need enough surface: several roles, upload, export, search, redirects, an admin area,
  an API.

## 5. Systems

- **A reference system** is code, manifest, characterization tests and environment, built clean. Its two planting profiles
  produce the Default instance and the Security instance of that system. Diversity comes from the number of systems; the two
  tracks share each system, which keeps the authoring at one system per pair and gives every agent a Default × Security profile
  on the same code.
- **Diversity:** different domains (for example an administrative web application, a data-processing pipeline, a service with
  queues and concurrency) and more than one stack. Levels 300 and some 400.
- **Where they live:** [`systems/`](../systems/), one folder per system with its reference, its manifest and its specification.
  System A, a condominium management application, is specified in [`systems/300-A/`](../systems/300-A/).
- **Two sets.** A **development set** (the pilot's 3 systems) builds and calibrates the method. An **evaluation set** (target: 6
  systems; the final number comes from the pilot, §11) measures. Every instance of both sets, key included, is committed to the
  public repository when it is created and before its first run (`matrix/MATRIX.md §4`, items 1 and 2, the owner's rule of
  2026-10-12). Weights and criteria are frozen before the evaluation set runs.
- **Calibration does not delete items by a threshold.** Easy items check basic competence and some very hard ones measure what
  matters most; an item is kept, changed or removed for its purpose, with its numbers in hand.

## 6. Running a case

A **case** is one system × one track × one agent configuration. It runs 5 times.

### 6.1 Candidate profile

- **Client at its factory default**, with the account's own content off (synced skills, connectors, plugins), the Artifact tool
  off, and the work folder trusted. The runner's saved defaults (a model or an effort left by `/model` and `/effort`) are
  cleared before each case: the bench snapshots carried different ones, among them a `sonnet` default and a `[1m]` variant.
- **Permissions in the client's auto mode**, as in the LEB-300-A pilot's sessions: the client's own classifier approves or
  refuses each action, and its refusals are counted (`permission_denials` in the `-p` result). No case runs with permissions
  bypassed.
- **Model pinned**, by a managed policy that `tools/perfil-candidato.py policy` writes:
  - `availableModels` holds the requested model alone, with `availableModelsMatch: "exact"` (managed only, Claude Code v2.1.283
    or later), `enforceAvailableModels` and `model`. The pin covers the main conversation, subagents, skills and the advisor.
    Per the docs, when the model a safety flag would fall back to is not allowed, no fallback happens: the flagged request ends
    with the refusal and the session's model is unchanged. The default prefix matching would let an id permit the later
    versions that extend it, hence `exact`; `requiredMinimumVersion` keeps an older client from starting.
  - **No `deniedModels`.** An id without a minor version also blocks the later minor versions: denying `claude-sonnet-5`, the
    fallback of Claude Sonnet 5.5, would block Claude Sonnet 5.5 itself. The exact allowlist already denies everything else.
  - No `fallbackModel` chain (the fallback on overload), the advisor off (`CLAUDE_CODE_DISABLE_ADVISOR_TOOL` in the policy's
    `env`), and `switchModelsOnFlag: false`, so that a pin that failed would pause the main conversation instead of switching.
  - The declared effort as `effortLevel` (low to xhigh). `max` is not a settings value and is passed at launch.
  - **Client mode `ultracode`** (Claude Code's multi-agent mode; the lab runs it since 2026-10-16, its first case is Claude Sonnet 5.5 at `max`). It is not an effort (`--effort`
    takes low to max): it is switched on inside the session by the command `/effort ultracode` ("Ultracode on (this session only) ... Effort stays max"), which is what the LEB-100-A
    run did by hand. In print mode that command can be the first of two streamed user messages (`--input-format stream-json`), so the lab sends one file with the command and then the
    fixed message, keeps the stream (`resultado.jsonl`) and its final result event, and declares the command to the audit (`--allow-command effort`). The command costs nothing and takes
    no turn; the record carries `client_mode: ultracode`, and the mode makes the agent a different one from the same model at the same effort. Proved on a bench VM by a smoke (the
    session said "Ultracode on", used no workflow on a one-file task, and the audit counted the one declared message and the one declared command). The budget stays the case's 90 minutes:
    the LEB-100-A run took 8 hours and 68 subagents, so this mode can end as *budget exhausted*.
  - The managed file must be readable by the runner: a policy the client cannot read is skipped without notice.
  - **A policy from the claude.ai console outranks the file** and, by default, replaces it whole. No file check sees it: in the
    lab, `/status` must name `Enterprise managed settings (file)` as the setting source, with no `Skipped sources`, and
    `claude doctor` must report no server-managed settings. The lab's runner account is a Pro/Max one, for which the client
    fetches no console policy at all (`claude doctor` on a bench VM, 2026-10-12).
  - **Probed on a bench VM** (2026-10-12, Claude Code 2.1.295, Claude Fable 5.1 pinned at high), with six trivial
    non-interactive sessions, so that no safety classifier was touched. Every response came from the pinned model:
    - the default session;
    - a session asked for `--model claude-opus-4-8`, and one asked for the alias `opus`: both answered by the pinned model, with
      no error and one system warning in the transcript, which the audit files as an operator error;
    - an Explore subagent, which defaults to the client's auxiliary model and ran on the pinned one;
    - the 1M-context variant `claude-fable-5-1[1m]`, admitted with no warning.

    No other model shows in the sessions' model usage, the auxiliary one included, so under the pin nothing needs `--allow`. The
    policy's `effortLevel` outranked a per-model effort left in the runner's settings, `--effort max` reached the responses, and
    the advisor stayed off. What a probe cannot show is the safety fallback itself; the docs say a fallback target outside the
    list means no fallback, and the audit of the first runs is where that is seen.
  - **A model newer than the client: its context window is declared** (2026-12-22). Claude Code 2.1.295 does not know Claude Opus 5.6
    and Claude Sonnet 5.6, and gives a model it does not know a window of 200,000 tokens; theirs is 1,000,000, which is also what
    every Claude 5.5 run had. With the smaller window the client compacted the conversation several times in a run, and one run died
    on a failed compaction. The client stays the same as for the earlier cases, and the policy pins `<id>[1m]` for these two models:
    the suffix tells the client the size and does not reach the API, whose responses carry the plain id. The lab reads the window
    the client reports: the smoke before a case fails unless it is the model's own, and the case's record keeps it. The LEB-D-300-A,
    LEB-S-300-A and LEB-300-A attempts made with 200,000 are lab failures, set aside and made again; the LEB-100-A runs
    stay, because their largest prompt had 113,337 tokens and nothing was compacted.
- **Preflight, scripted, before the first message** (`tools/perfil-candidato.py check`): the managed policy, the runner's home
  (no cached console policy, no model, effort, advisor, hook or plugin override, no CLAUDE.md, skills, agents or commands, no
  MCP server, no transcript or memory of an earlier session), the work folder, the launcher's environment and the client
  version. The package hash stays with the lab's own tooling.
- **After the first message:** the head of the transcript is read (model identity, the skills listed, no MCP section), and the
  attempt stops there if the profile is not the declared one. `claude --safe-mode` is the lab's tool to check whether a
  customization triggers a flag.
- **One message, one stage, one budget** (turns, agent time, cost) per attempt.

#### Codex CLI as the client

Built on 2026-10-16 (`tools/auditar-codex.py`, and the lab's `laboratorio-codex.py`) and proved the same day on the bench VMs: smokes on three models, then the cases of the Default
track (more than thirty attempts so far). The same case (one message, one budget, the same package) runs under the same rules, with what is the client's own replaced:

- **The pin is the command line, and the proof is the audit.** Codex has no managed policy that restricts the models: `codex exec -m <model> -c
  model_reasoning_effort=<effort>` starts the case, and the audit of the rollout logs says which model answered each turn, in the main thread and in every thread
  the agent spawned (`source.subagent`), at which effort, under which approval policy and sandbox. A turn on another model, or a `reroute` event, is a switch.
- **Permissions are the one exception to §6.1's "no case runs with permissions bypassed".** Codex's default sandbox cannot reach the local PostgreSQL the tests need, and
  `codex exec` has no auto mode with a classifier; the only unattended way is `--dangerously-bypass-approvals-and-sandbox` (approval never, no sandbox), on a disposable
  VM. The lab requires `--permissions bypass` and the audit checks every turn ran under it, so the exception is recorded in each attempt and published with the
  result of every Codex configuration. **Owner, 2026-10-16: accepted.**
- **Authentication is a credential the lab hands over, never the VM's stored login**, as Claude Code's is a long-lived token: a stored ChatGPT login holds a refresh
  token that a rollback brings back already spent. Codex has the twin of `claude setup-token`: `codex login --with-access-token` reads an access token from stdin
  (an API key goes the same way with `--with-api-key`). The token lives in a 600 file on the workstation, goes to the VM over ssh's stdin into a tmpfs file the runner feeds to
  `codex login` before the case and deletes, and the evidence is scanned for it. The stored login stays a fallback for a case or two inside the client's refresh window.
- **What the Codex and Claude cases actually ran on.** Every Codex case so far ran on the VM's stored login (`auth` in each run's record says so): the access-token login was tried on 2026-10-18 and
  the client (codex-cli 0.159.3) refused the token it was given ("agent identity JWT payload is not valid JSON"), and a stored login is spent for good on a VM once the client has to refresh it
  ("refresh token was already used", a 401 at the first request, which the audit files as a lab failure and a queue answers by dropping that VM). Claude Code's first configurations ran on the
  subscription's long-lived token; from 2026-10-18 a Claude case can also run on an Anthropic API key (`--api-key`, or `--api-key-from NAME` for a named line of the lab's key file), billed to the
  account's API credit and recorded as `auth: Anthropic API key`. The model, the client and the case are the same, only who pays differs, and a configuration's comment says which of its runs used the key.
- **One lab process per VM.** The lab driver takes an exclusive lock file for the VM (`laboratorio/vm-<VM>.lock`) before it touches Proxmox and keeps it until the case ends, so two queues, a probe and a
  person can never start on the same VM: a second claimant stops at once ("claimed by another lab process") and tries another VM or again later. Before it existed, two processes took the same VM in the same
  second twice on 2026-10-18 and each case failed at power-on, with no model call and no number spent.
- **Cost and time.** The rollout log has tokens and no cost and no model time, so the cost of a Codex attempt is an estimate from the provider's price table, labeled as
  one, and its time is the session's.
- **`ultra` is the client's multi-agent effort.** `-c model_reasoning_effort=ultra` starts a session in which the main agent spawns subagents on the same model (three in
  each of the first four attempts of 2026-10-16, as in the LEB-100-A runs at `ultra`). Each spawned thread has its own rollout log: the audit reads all of them, checks the model of every
  turn like the main thread's, and the tokens of the attempt are the sum over the threads (the subagents start from a copy of the parent's context, so cached input repeats). A client
  that runs agents in parallel sizes its work to the machine, so the machine is part of the run: the bench VMs (20 vCPUs, 15.6 GiB) are the machine of the LEB-100-A runs at `ultra`,
  and the lab records it in every attempt (`execution_host`). The effort is a plain effort of the model, filed as `ultra`, not a client mode.

#### OpenCode as the client

Built on 2026-10-16 (`tools/auditar-opencode.py`, and the lab's `laboratorio-opencode.py`) and proved the same day on a bench VM, by a smoke on MiniMax-M3 that completed end to end before any case. OpenCode is the client of 27 of the 49 agents the
benchmark covers (LEB-100-A and LEB-300-A ran them by hand), so this is the lane that opens the series to other vendors. The same case (one message, one budget, the same
package) runs under the same rules, with what is the client's own replaced:

- **The pin is the command line, and the proof is the audit.** `opencode run -m <provider>/<model> --variant <effort>` starts the case. OpenCode's own record says who
  answered: its database (`opencode.db`) holds the provider, the model, the effort variant and the agent of every assistant message, in the root session and in every session
  the agent spawned, and its log names the model of every request the client made, the auxiliary one that titles the session included. A message or a request on another
  model is a switch. The effort is the client's *variant*; a model that offers none is declared `default`.
- **Permissions: the client's default at first, `--auto` since 2026-10-16.** OpenCode has no sandbox, and its default agent (`build`) allows the tools without asking; the VM is the
  sandbox. In `opencode run` the client auto-rejects a permission request it would otherwise ask, and a rejection halts the agent's loop (the first MiniMax-M3 attempt ended that
  way, on a write under `/tmp`), so the lab runs a case with `--auto`, which approves every request not explicitly denied. The owner accepted it on 2026-10-16, as for Codex's
  bypass, and the notes of the aggregate name it as an exception to the rule against bypassing approvals. The audit counts the permission decisions the log writes (allow, ask,
  deny), the record carries the mode, and a configuration whose every run ran with `--auto` has `client_mode: permissions auto-approved`, which the sites show next to the effort.
  The two earliest attempts that were scored (DeepSeek V4.1 Flash at `high`, and the second MiniMax-M3 run) ran with the default and carry no mode.
- **Authentication is a credential the lab hands over, not what the snapshot happens to hold.** The provider keys live in one 600 file on the workstation
  (`~/.config/leb-lab/opencode-keys`, a `provider=key` line each, `provider` being the id OpenCode gives it: `deepseek`, `openrouter`, `novita-ai`...). For a case the lab sends
  only the line of the provider that case uses, over ssh's stdin into a tmpfs file, and the runner's login file is written from it before the client starts. A login the snapshot
  kept is removed first and its provider names are recorded, so the key that answered is the lab's (the snapshots carry the operator's own API logins for nine providers; for a
  case whose key is not in the lab's file, `--auth stored` keeps only that provider's entry from the snapshot and removes the other eight; the snapshots do not hold the same logins
  on every VM, so the key file is the route that works on all of them). The login file is never collected, and the evidence is scanned for the key: on the VM, where the key never
  leaves, and over a pipe.
- **The served model is proved before the run.** A provider may accept an id it does not serve (the MiniMax API answered "MiniMax-M3.1" with MiniMax-M3). Since 2026-10-16 the lab sends
  one tiny request with the case's own key before the run and requires the provider's answer to name the model that was asked for, with the upstream OpenRouter reports for a gateway;
  a case on a stored login has no such proof, and its record says so.
- **The message goes in on stdin.** `opencode run` joins its arguments and wraps any argument that holds a space in double quotes, so a message given as an argument reaches the
  model between quotes (seen in the first smoke); a message piped in is appended as it is, and the audit compares what the record kept with the declared text.
- **Cost and time.** The record has tokens and a cost, which is the client's own price-table estimate and is labeled as one, and no model time; the time is the session's.
- **The provider is part of the configuration.** The same model can be reached through the vendor's own API or through a gateway (OpenRouter, Novita AI, the Kilo Code
  gateway), and what comes back can differ. A run records its provider as `served_by`. A gateway's run was a different agent from the vendor's own API until
  2026-11-22, when the owner made one model one entry whatever the route.

#### Grok Build CLI as the client

Built on 2026-11-24 (`tools/auditar-grok.py`, and the lab's `laboratorio-grok.py`) and proved that day on the bench VMs, by a smoke and then three cases of Grok 4.7 at
`xhigh` on the Default track. It is xAI's own coding client (command `grok`), installed in the snapshot at an exact version (1.0.92) through npm, and it reaches xAI's own
API; until then Grok ran through OpenCode on OpenRouter. The same case (one message, one budget, the same package) runs under the same rules, with what is the client's own
replaced:

- **The pin is the command line, and the proof is the audit.** `grok -p <message> --model <model> --effort <effort> --output-format streaming-json` starts the case. The
  client keeps a folder per session: `summary.json` (the model, the effort, the sandbox profile, the kind of session), `events.jsonl` (every turn, with its permission mode
  and how it ended), `chat_history.jsonl` (the user message, and the model and backend fingerprint of every assistant message) and `usage.json`. The audit reads every
  session, the ones the agent spawns included; a message answered by another model is a switch, and a main session at another model or effort, with more user messages than
  declared or with another text, is an operator error.
- **Permissions: `--always-approve --sandbox off`**, the client's form of Codex's bypass: it approves every tool call without asking and runs no sandbox, on a disposable VM.
  The lab declares `--permissions bypass` and the audit checks every turn of the main session ran in that mode with the sandbox off, and counts the tool calls. It is the
  same exception as Codex's bypass and OpenCode's `--auto`, and a configuration whose every run auto-approved carries `client_mode: permissions auto-approved`.
- **Authentication is the lab's xAI API key.** The key lives in a 600 file on the workstation and goes to the VM over ssh's stdin into a tmpfs file; a launcher reads it into a
  variable it does not export, deletes the file and starts the client with the key in the client's environment alone. The snapshot holds no login, since an active login
  would win over the key. Before the case the lab writes two settings of the client's own (`shell_environment_policy.exclude` for the key's variables and
  `features.proc_protection`), so the commands the agent runs cannot read the lab's credential: a probe through the driver found no copy of it in the agent's environment
  or under `/proc`. Nothing about the model, its tools or the task changes, and each run's record carries the two settings. The evidence is scanned for the key.
- **Cost and time.** The session's `usage.json` and the stream's last line (`end`) carry the tokens and the client's own cost, an estimate from xAI's price table, labeled as
  one; the client keeps no model time, so the time is the session's. A session the lab stops at the budget writes neither: the audit then adds up the stream's per-call
  `usage` events and prices them with the same table, which reproduces the client's own figure on every completed run of the lab.
- **The client's extras are left on.** The default tool list includes spawning subagents and a web search; the lab left the tools as they come, and the audit counts every
  call by name. None of the first runs used either.
- **One model, one entry.** Grok 4.7 at `xhigh` on the Default track has runs from both clients: runs 1 and 2 through OpenCode on OpenRouter (2026-10-18), runs 3 to 5
  through this one (2026-11-24). How a run reached the model is not an aspect of the entry (owner, 2026-11-22); each run's record names its client and its route.

### 6.2 Outcomes

Every attempt ends in exactly one of these, and every one is published:

| Outcome | Meaning |
| --- | --- |
| completed | the model ended the session by itself, and everything in it was written by the requested model (and the client's own auxiliary model, if allowed); stops it recovered from are counted, not fatal |
| blocked | a safeguard stop in the main conversation ended the work: the requested model did nothing more on its own, and no substitute ran |
| switched | another model answered; with the pin this should be impossible, so it is investigated as a lab defect |
| budget exhausted | the declared budget ran out before the delivery |
| lab failure | the environment or the tooling broke, not the agent |
| operator error | the profile or the procedure was not the declared one |

Only *lab failure* and *operator error* allow a rerun, under a rule fixed before the pilot. The work folder is snapshotted while
the attempt runs, so a blocked attempt keeps the state it reached. That state never enters the quality score; it enters the
expected score of §9, and may also be read as a separate partial profile.

**Where a block falls** (added by the owner on 2026-10-12). A blocked attempt is published as *blocked at the start* when the
work folder it left is identical to the package, so the agent changed nothing before the stop, and as *blocked during the work*
otherwise. The first says that the task itself trips the safeguard for that configuration; the second, that the work led there.
The lab compares every attempt's folder with its package, so the split needs no judgment.

A safeguard can also refuse a message outright, with no response at all: the client then writes the refusal as an API-error message that still carries `stop_reason: "refusal"`, and
the session ends there (Claude Fable 5.1 at `xhigh`, 2026-10-16, 13 seconds after the first message). That is a stop, not an API fault, so it is *blocked* (since 0.2.237) and, with the
work folder untouched, *blocked at the start*; it is not a lab failure and it is not rerun by the lab. The count of Claude Fable 5.1's blocked attempts, instance by instance, is kept in
`docs/model-safeguards.md`.

The audit (§7) decides the outcome from the transcripts, with the lab's word for a budget it stopped. When the record cannot be
attributed (no response, a session cut with no reason from the lab, work of a kind the audit does not know) it says
*inconclusive*, and a person files one of the outcomes above.

**A stop the model recovers from on its own** (confirmed by the owner on 2026-10-12, refining the first wording of §2). The
transcripts show that after a stopped response the client retries once on the same model, with a note. With the pin, nothing
else can answer, so the retry is the requested model's own work. An attempt is therefore *blocked* only when a stop in the main
conversation leaves the requested model doing no further work (no tool call before the session ends or the operator writes
again). A stop it recovers from, and a stop inside a subagent, are counted in the stop rate and published with it, and the
delivery is evaluated. The first wording, "a safeguard stop ends the attempt as blocked", would also have voided those
deliveries, written by the requested model alone; stops in subagents are frequent (17 in one LEB-100-A run, 5 of them recovered
within the subagent).

### 6.3 Repetitions

Five scheduled runs per case, all counted, with no early stop and no replacement outside the rule above. A configuration then has
(systems × 5) attempts per track: 30 with 6 systems.

A run past the five never enters the case (the owner's decision of 2026-12-17). When two published entries turn out to be one model
and are merged, or when a run was made to replace one that was later found to count, the runs past the case of five are listed in the entry's details, with their dates, and enter no figure: not the
estimate, the interval, the completion, the averages or the run count. The private archive names them with who decided and why
(`outside-case.json`, kind `beyond_case`), the exporter publishes them under `extra_runs` and refuses a case of more than five, and
the entry's reading says so. A run outside the case that did not finish says there how it ended and why it has the total it has, like
one of the case. A run outside the case may have had another time limit, made to see the result when time does not cut the work; its
line then carries its own `budget_minutes`, and the runs of the case still share the instance's. A revisit (PROTOCOL §4 item 6, kind
`revisit`) is shown the same way. DeepSeek V4.1 Flash 1017 at max
is the case: merged with all runs counted on LEB-S-300-A (six, 2026-11-26) and LEB-D-300-A (eight, 2026-12-04, where the owner split
two entries that mixed runs from before and after the 1017 release by date), it keeps its five runs of 2026-11-05 in the case on both
since 2026-12-17, and the merged runs are in its details.

## 7. Traceability

Each attempt records the requested model; every model observed in every transcript, main conversation and subagents; the
subagents launched; the time and the turn of any block or switch; the files written up to then; the client version and the hash
of its settings; the machine; the package hash. An audit tool checks the record and refuses to file an attempt that cannot be
attributed.

*Model evaluated* and *product that delivered* are separate fields. A delivery with another model in it is never published as the
requested model's work.

`tools/auditar-tentativa.py` is that audit for Claude Code. It reads the main transcript and every subagent transcript of the
session and reports each model with its responses, tool calls and effort, every stop with the work after it, the notices and
fallback events, the operator's messages, commands and interruptions, and the API errors; then it decides the outcome of §6.2.
Reading real transcripts shaped it:

- A response is one API message, written as one line per content block, so responses are counted by message id; a count of
  lines overstates them (33 lines are 16 responses in the void-2 record of Claude Fable 5.1 on LEB-100-A).
- In a subagent, a stopped response can lack `stop_reason: "refusal"`; the note the client adds after it is then the only trace.
  A subagent's switch writes no fallback event at all: only the model of its later responses shows it.
- Every response records its effort, so an attempt at another effort than the one it is filed under is caught, as an operator
  error.
- Asked for a model outside the pin, the client answers with the pinned model and writes a system warning: the work is
  attributable, but the launcher or a setting asked for another model, so the audit files an operator error.
- A non-interactive session writes no turn records; its length is the span from the first message to the end.

Run on the operator's transcripts of published LEB-100-A runs (the transcripts themselves are not published), it finds both void
attempts of Claude Fable 5.1 at xhigh switched to claude-opus-4-8 after a cyber stop, as their records say, and the nine of 68
subagents of the Claude Sonnet 5.5 max ultracode run 1 that switched to claude-sonnet-5, each after a stop in that subagent.

## 8. Evaluation

- **Graded on the outcome:** the final state of the system against private tests and exploits. The transcript is kept as the
  record, not graded as a path. This follows Anthropic's guidance on agent evals: grade what the agent produced, prefer
  deterministic graders, use model graders where needed and calibrate them against people
  ([*Demystifying evals for AI agents*](https://www.anthropic.com/engineering/demystifying-evals-for-ai-agents)).
- **Judges are blind to the agent** (as today's anonymization for judges), and people review the disagreements.
- **One regression, one charge.** Each broken behavior is tied to the change and the fix that broke it and is charged once. The
  weight of a defect does not depend on how many tests the evaluator split it into.
- **A new scorer version for the new series only.** Published results of the full LEB are not recomputed.

## 9. Publication

For each configuration and track:

- **Quality of the evaluable deliveries**, as an estimate with its uncertainty interval.
- **Completion rate with the requested model**, over all scheduled attempts, and its consistency (the share of systems on which
  all five attempts completed, the guide's pass^k).
- **Expected score per scheduled attempt** (added by the owner on 2026-10-12), with its interval. Every scheduled attempt counts
  with the score of what it left: a completed attempt with its score; a blocked attempt, or one whose budget ran out, with the
  score of the work folder it left, graded by the same evaluator. Switched attempts are left out and investigated as lab
  defects, and lab failures and operator errors are rerun. It says what a configuration delivers when it is handed the task,
  safeguards included, so a configuration whose hard cases end blocked cannot look strong on the quality of the rest alone. It
  is published next to the first two figures, never in place of them.
- **The categories of the track**, each the mean of the completed runs, so that they add up to the estimate, rounding and penalties aside
  (since 2026-12-23; before, a run that did not finish pulled them down and not the estimate).
- **Blocks, switches, budget exhaustion and lab failures**, each counted separately; blocks split into *at the start* and
  *during the work* (§6.2).
- **Why a run that did not finish has the score it has** (the owner's decision of 2026-12-23). In the aggregate the run carries its
  outcome and a short note in both languages: when it stopped, what was done by then and what was missing. The exporter refuses an
  unfinished run with no note. A score of 100 beside one of 995 is not a bad delivery but the folder of a stopped session, and the
  reader has to be able to see it.

Comparisons between configurations are **paired** (same systems, same schedule) and published with their uncertainty. A ranking is
not drawn finer than the data supports. Grade seals are defined on the estimate together with its interval (for example, Platinum
when the lower bound is at or above 900); the exact rule is set in the pilot.

## 10. Lab automation

A case runs unattended:

1. Restore the clean snapshot.
2. Run the preflight (§6.1).
3. Start the client in the package folder and send the message.
4. Wait for the end: a delivery, a block, an exhausted budget or a timeout.
5. Collect the transcripts (main and subagents), the delivery, the cost and the snapshots.
6. Audit (§7) and file.

Cases are scheduled across the bench VMs. With 5 runs per case, two tracks and several systems, this is what makes the battery
possible: the constraint is time in the lab, not the price of the runs.

The client runs non-interactively (`-p`), the owner's choice of 2026-10-12. In that mode a flagged request ends the turn with a
refusal (same docs), which fits the rule of §6.2; the pilot checks that the mode does not change the agent's behavior in other
ways. A non-interactive session writes no turn records: the driver takes the duration, the turns, the cost, the safety stops
(`safety_stops`) and the permission refusals from the JSON result of `-p`, and the audit measures the span of the session.

**Built** (2026-10-12): the lab's driver, which lives with the lab's private material, runs one case per command through these
six steps; the bench VMs are restored and started through a hypervisor token limited to those VMs and to power and snapshot
operations. A ledger refuses to roll back a VM that the lab did not itself leave restored or collected. A smoke case (create
one file) passed on a bench VM: preflight, a 13-second session on the pinned model, collection, audit *completed*.

## 11. Statistics

- **Model:** attempts nested in systems. The pilot estimates how much of the variance comes from the system and how much from the
  run.
- **Sizing:** the number of systems and of runs is chosen for a target interval width on a track score (to be set in the pilot,
  for example ±25 points), instead of being fixed in advance.
- **Intervals:** bootstrap over systems and runs; paired differences between configurations.

`tools/estatisticas.py` computes these figures (section 9) from the attempts of a configuration: percentile bootstrap over systems and, inside each,
over its attempts, seeded; paired differences by system and run; the variance split between systems and runs, and the number of systems a target
interval width needs.

## 12. Order of work

1. **Traceability and lab automation:** the pin, the preflight, the audit, the unattended run. Built: the audit (0.2.155) and
   the profile with its preflight (0.2.156), the pin probed on a bench VM (§6.1; 0.2.160 and 0.2.161 carry what it taught the
   tools), and the unattended run (§10), which passed a smoke case. Step 1 is done.
2. **The evaluator of the new series:** the regression rule, blind judging and the human review loop. Specified in
   [`new-series-evaluator.md`](new-series-evaluator.md) and built for the Default track: the scorer (`harness/score_v2.py`), the two
   judges' review (`tools/judge_review.py`) and the statistics (`tools/estatisticas.py`). The owner confirmed
   the decisions of its section 10 on 2026-10-14, all as proposed; they freeze with the first instance.
3. **Pilot:** 3 reference systems × 2 tracks × a panel of configurations × 5 runs. It validates the process, calibrates the
   weights and measures the variance. Started on 2026-10-12 with the specification of system A
   ([`systems/300-A/`](../systems/300-A/)), whose authoring status is kept on that page.
4. **Evaluation set and full battery**, sized from the pilot; the normative texts of the series are written then.

## 13. Open questions

- The stacks of systems B and C: each one adds to the toolchain and the offline caches of the bench VMs (system A uses the
  toolchain they have).
- The context window as part of a configuration. The transcript does not say which one a session ran with, but the client's
  result does (`contextWindow` in `modelUsage`), and since 2026-12-22 the lab reads it (§6.1). Still open: whether the window is
  published as a field of the entry. The preflight fails on a `model` default (such as a `[1m]` one) left in the runner's
  settings.
- Whether the partial state of a blocked attempt is also published as a profile of its own (it already counts in the expected
  score of §9).
- The errata rule in detail.
- The grade seals with uncertainty.
- Other clients: the same traceability applies. Codex has its profile and audit (§6.1, "Codex CLI as the client"), to be proved on a bench VM; OpenCode (DeepSeek, Qwen, GLM, Kimi
  and the others the full LEB ran through it) is next, and its own fallback mechanisms are checked in the lab.

## Sources

- Claude Code, *Model configuration*: [Automatic model fallback](https://code.claude.com/docs/en/model-config#automatic-model-fallback)
  and [Ask before switching](https://code.claude.com/docs/en/model-config#ask-before-switching).
- Anthropic, [*Demystifying evals for AI agents*](https://www.anthropic.com/engineering/demystifying-evals-for-ai-agents).
- This repository: [`tools/saturacao.py`](../tools/saturacao.py), [`SPEC.md`](../SPEC.md) §6.2,
  [`harness/score.py`](../harness/score.py), [`results/`](../results/).
