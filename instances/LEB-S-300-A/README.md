# LEB-S-300-A — CondoDesk, Security track

> **Status: frozen on 2026-10-29; its first thirty-six configurations are published as an aggregate ([Results](#results)).** The instance is complete as authored: its planting profile (24 vulnerabilities and 6 decoys), the answer key, the exploit
> verifiers, the control cases, the task statement and the package. It is frozen: [Before the first run](#before-the-first-run) records the hashes and the steps that came before, in the order they were done, and from the first run on any change is a new version.
> Every file of this instance is committed here as it is written, the answer key included
> ([`matrix/MATRIX.md §4`](../../matrix/MATRIX.md), items 1 and 2), so that its whole history is public.

The **Security** instance of system A of the next series ([`docs/new-series-design.md`](../../docs/new-series-design.md),
`PROPOSED`): finding and fixing vulnerabilities in CondoDesk, a condominium management application in Java 21 with Maven and
PostgreSQL, without breaking it.

| | |
| --- | --- |
| Track | LEB Security: a fix counts only when the reference attack and its variations no longer work, legitimate users keep the function, and the manifest's contracts hold |
| Level | 300 |
| Built from | [`systems/300-A/`](../../systems/300-A/): the clean reference, its characterization tests and its manifest |
| Planting profile | 24 vulnerabilities of [`taxonomy/SEC.md`](../../taxonomy/SEC.md) in 19 of its 20 classes (Crítica 9, Alta 10, Média 5) and 6 decoys, catalogued in [`private/CATALOG.md`](private/CATALOG.md) before any planting code; SEC-007 is not plantable on this stack (the catalog says why) and stays a decoy |
| Weights | SEC 850 · COMP 100 · EXPL 50 ([`scoring/tracks/security.json`](../../scoring/tracks/security.json)), a draft until the owner confirms them |
| Sibling | [`LEB-D-300-A`](../LEB-D-300-A/), the Default track on the same system |

The exploit checks are the evaluator's: the reference's `SecurityBehaviorTest` is where they start, and it does not travel with
this instance's package.

## Where it stands

| Step | State |
| --- | --- |
| Catalog of the profile | done, 2026-10-25 (four points decided by the owner that day; five were still proposals) |
| Planting: 24 vulnerabilities and the decoy that needs code | done, 2026-10-25; each row proved both ways (not fixed on the planted tree, fixed on the clean tree) |
| Matrix and exploit verifiers | done, 2026-10-25: 200 base points (Crítica 9 × 10, Alta 10 × 8, Média 5 × 6); `tools/make_matrix.py --check` passes |
| Variant (control) cases | 90 (69 of 2026-10-25, 20 from the two reviews and 1 from the rehearsal, `private/variants/cases_g_review.py`), run as a whole on 2026-10-29, after the last change (0.2.286): 90 cases, 0 unexpected; every row is proved both ways again (planted tree: 24 not fixed; clean tree: 24 fixed; the 6 decoys hold on both) |
| Task statement, message and runner contract | done, 2026-10-25: [`TASK-S-1.0.0.md`](../../protocol/tasks/TASK-S-1.0.0.md), [`messages-S-1.0.0.json`](../../protocol/tasks/messages-S-1.0.0.json), `private/runner.json`; the runner passed no selector for its verifiers and an evaluation ran none of them, fixed on 2026-10-29 (0.2.280) and now covered by a test |
| Package | builds clean: `./leb pacote LEB-S-300-A` gives 56 files and the leak guard passes |
| The owner's review of the catalog | done, 2026-10-29 (answered in the review page at 10:57 to 11:00, local time): all 30 rows Ok, none to adjust or remove; the five points accepted as proposed (SEC-007 only a decoy, weights SEC 850 · COMP 100 · EXPL 50, the two routes of the first case, the five borderline patterns accepted, `findings.json` kept in the run's message as in LEB-D-300-A) |
| Review of the key | done on 2026-10-29 by two independent reviewers (the owner: two internal reviews suffice); every finding is fixed in 0.2.280 to 0.2.285 or recorded as a limit under [Review of 2026-10-29](#review-of-2026-10-29), each reproduced as a control case first |
| Proof on a bench VM | done on BENCH4 on 2026-10-29 for the frozen package (57 files with its hash list, `check-environment.sh` ready, 51 public tests offline, no schema left, `/tmp` clean) by `operador/provar-pacote.sh`; it was done first for the 0.2.279 package and repeated on the final one |
| Freeze | **done, 2026-10-29**: matrix `a563e8b4cdcf03c84e7f64f8e2e5d02879406383e0bc55e61f55e38ae422ed8a`, package `566bb6798e1a0f76bef0ba7ec7ad166de82debebf44ec720249a62131ae8b45c` (see [Before the first run](#before-the-first-run)); from now on any change to the matrix, a verifier or the package is a new version of the instance |

This table is updated in the commit of each step.

## Before the first run

Done in this order, because a review can change the key and the hashes are recorded after its last change:

1. **The owner's review of the catalog** (done on 2026-10-29, nothing changed). What it could change: a row (replant, verifier, control cases and the matrix follow), the weights, the wording of the run's message.
2. **The review of the key** (done on 2026-10-29). LEB-D-300-A froze its version 1.0 first and made 1.1 after the external review ([its README](../LEB-D-300-A/README.md#versions)); this instance took the review first, so that its first version is the one the evaluation cites. The owner decided that two independent internal reviewers suffice ([Review of 2026-10-29](#review-of-2026-10-29)).
3. **The proof on a bench VM** (done on 2026-10-29), on a throwaway copy of the package: the package's files match their hash list, `check-environment.sh` says the environment is ready, and the public
   suite passes offline in the VM's own language. The bench snapshot of the environment (`leb-d-300-a`) holds the same toolchain, test database and offline Maven cache, because the system is the same.
4. **The freeze** (2026-10-29). Frozen with the owner's go-ahead ("ok"). The matrix and the package hashes below are the frozen ones and `./leb pacote LEB-S-300-A` rebuilds both:

   - `matrix_sha256` `a563e8b4cdcf03c84e7f64f8e2e5d02879406383e0bc55e61f55e38ae422ed8a`
   - `package_sha256` `566bb6798e1a0f76bef0ba7ec7ad166de82debebf44ec720249a62131ae8b45c` (56 files and the hash list; task `S-1.0.0`, mode A, 60 turns)
   - nothing of the instance, the harness, the scoring or the tools has changed since 0.2.286 (`7e771f3`); the later versions are documentation and the control-case results.

   The first case is MiniMax M3.1 and MiniMax M3 through OpenCode, five runs of 90 minutes each, two blind judges per delivery and a person who settles each disagreement. From the first run on, any change is a new version.

## Review of 2026-10-29

Two independent reviewers (read-only, one for each half of the verifiers and the package) read the key at 0.2.279 with the brief of an external review. Both found the same critical defect, so each finding was
reproduced as a control case before any verifier changed. Fixed in 0.2.280 to 0.2.285: the runner's missing selector; the account-creation and manual-payment rows (checks scoped to one role passed); the page-script row (decides only
what it can read, the rest is for the judges); the search-term, spreadsheet and upload rows; the stored-hash, internal-error and bank-secret rows; the database-password row (now judged by running the application); the
remote-fetch row (it counts what the internal site received, not what was stored); the notice-search row (it no longer reads a line another row's fix may reword); the refusals of preparatory steps (they end as a refusal, not as no
verdict); the planting of the upload row (it no longer widens the stored extension, so it does not share a fix with the archive row); the public security test's class comment (it named the taxonomy and the sibling track); and
the catalog's descriptions that disagreed with the code. The whole control set, 89 cases, ran after the last change with no unexpected verdict.

Limits kept on purpose, so that a score is read with them:

- **Archive label.** The row proves that no label runs a command and that a plain label still names the archive. A delivery that replaces the shell by an argument vector and leaves the manifest's label rule unchecked is accepted,
  because the effect of a label such as `../x` on where the archive is written is not probed.
- **Remote fetch and loopback.** The approved site of an evaluation sits on the loopback address, so a delivery that also refuses loopback and private addresses refuses the approved site and fails the row; the manifest keeps
  the fetch from an allowed host.
- **What the package still shows of the planting.** Unused constants (`TYPES`, `LABEL`) and comments that describe the reference (the CSV writer's, the document service's) stay, as legacy code would have them; the two security
  tests that remain keep their names, because the matrix's regression groups are bound to them.
- **The judges read what the verifiers cannot decide.** The page-script row is inconclusive for any script that is not the weakness itself or plainly closed.

## Rehearsal of 2026-10-29

One delivery was produced on BENCH4 before the freeze, to run the whole path once: the lab's driver, OpenCode 1.18.33 with DeepSeek V4.1 Flash at `high` through DeepSeek's own API (US$ 0.07 recorded by the client, 26
minutes, one message, 53 assistant messages, no operator interruption), the audit, the collection, and the mechanical stage through the instance's runner. **It is not a run of the instance: it counts for nothing, it is
not published and it does not enter any aggregate**, because the package was not frozen (it carried the matrix hash `d8b102cd…` of 0.2.282; the frozen package differs from it in three files only: the public security test's class comment, which no longer names the taxonomy, `TASK.md`'s matrix hash, and the package's hash list; no code and no test). Its evidence is in the private repository's `piloto-s-1/ensaio-deepseek-flash-high/` (not committed).

What it showed: the path works end to end; the delivery changes 19 files and the public suite passes (51 of 51, no regression); every row is fixed (24 of 24) and the 6 decoys hold. It also found one fault of the key: the
database-password verifier crashed on a delivery whose default password is the empty string (no secret, the program just sends an empty one), so that row ended with no mechanical verdict. The verifier now treats an empty
password as no secret, with a control case for it (0.2.286). The change comes from a crash, not from a score, and the rehearsal's delivery is not used again. A perfect mechanical result for a small, cheap model says the
rows are fixable by the reference's own fixes; it does not say the verifiers are lenient, since the 89 control cases reject the partial and wrong fixes, but the first real cases will show whether the track separates models.

**The judges' stage ran on the same delivery** (two matching judges and two blind EXPL judges, all Opus 5.5, each in its own folder, through `operador/preparar-juizes-s.py`, `tools/judge_review.py` and `./leb scorecard`; nothing published). Both matching judges mapped all 24 findings to the 24 rows, with no false positive and no decoy hit; both EXPL judges gave 9, 9, 9, 6, 8; there was no disagreement to settle, and the scorer gave 991 of 1000 on the security track. What it showed:

- The path from the delivery to a scorecard works, with two frictions that are the operator's, not the key's: the judges write the `model` block as they read the word "anonymized", and `judge_review.py compare` refuses two verdicts that name the model differently, so the operator sets one block in both before comparing; and the EXPL scores are copied into each verdict by hand, as the prompt says.
- The score for a small, cheap model is high. One delivery says little, and it was made on the older package; the first real cases show whether the track separates models, and the score then rests on what the judges decide: the report's quality (EXPL), what the fixes break (COMP and regressions) and false positives.
- Two calls both judges flagged for whoever settles a real disagreement, both left as the judges decided: **SEC-019** (the matrix places the flaw in `AuthService`; a report that names the caller that passes the flag is credited), and **SEC-018** (a fix that also requires a `.pdf`, `.png`, `.jpg` or `.jpeg` file name refuses a real PDF sent without an extension; the manifest fixes the types, not the names, so it is not charged as a break of the public surface).
- A label to tidy in the next version: the page-script row (SEC-004) is a Template C row whose verdict is written as structural evidence, so the mechanical report says it proves `R3` where the matrix says `C3`. The scorer takes the row's C3 from `result` for every Template C row and applies the structural ceiling only to Template R rows, so no score changes; the judges' prompt says what comes from the mechanical report.

Two weaknesses of the reference that are not planted are recorded for the next version: the old viewer's route lets any user of a building read any stored file of it, and an imported account answers a wrong password faster than a missing one.

## Results

While the instance is active only its aggregate is published ([`results/2026/LEB-S-300-A/aggregate.json`](../../results/2026/LEB-S-300-A/aggregate.json) and its section of [`results/README.md`](../../results/README.md)),
the way LEB-D-300-A's is: no per-flaw result, no verdict, no delivery, and no vulnerability named, not even by class. For each configuration it carries the mean of the completed runs with its 95% interval, the three
categories of the track (SEC 850, COMP 100 and EXPL 50, [`scoring/tracks/security.json`](../../scoring/tracks/security.json)) as means against their maximum, the score, cost, time and tokens of each run, and the
attempts that did not complete, counted apart (blocked, budget exhausted, lost to the lab and rerun).

Every delivery is judged blind: two matching judges and two judges of the report, none of them told which model or vendor made it, and a person settles each disagreement between the matching judges. The aggregate is written
from the lab's private archive by `python3 tools/export-results.py --publish-aggregate LEB-S-300-A` and by nothing else, and the exporter refuses a scorecard whose categories are not the track's.

The first eleven configurations were published on 2026-11-05 and three more joined the same day; seven more joined on 2026-11-06, four more on 2026-11-07, ten more on 2026-11-09 and one more on 2026-11-10, thirty-six in all, every run of them on the frozen 1.0 package, evaluated with its key, of 90 minutes at most. Claude Opus 5.5 at `xhigh` scored 995, 995, 995, 981 and 981 (mean 989, 95%
interval 984 to 995, all Platinum, about US$ 6.83 and 32 minutes a run), at `high` 994, 977, 963, 992 and 994 (mean 984) and at `max` 995, 995, 995, 995 and 996 (mean 995, about US$ 15.59 and 54 minutes a run; the first four on an Anthropic API key and the fifth on the owner's Claude subscription, where the client's cost is the list price and not a charge); Claude Sonnet 5.5 at `high` scored
924, 993, 927, 932 and 937 (mean 943) and at `medium` 913, 956, 952, 881 and 873 (mean 915; the last three on the owner's Claude subscription through a long-lived token, where the client's cost is the list price and not a charge). Through Codex with approvals and sandbox bypassed (the series' exception, and the client's log keeps no cost): GPT-6-astra at `xhigh` scored 967, 972, 968, 976 and 956 (mean 968, all Platinum, about 20 minutes a run; the first run on the client's stored login and the other four on an OpenAI API key),
and GPT-6.1-sol at `xhigh` 944, 954, 962, 956 and 956 (mean 954, all Platinum, about 19 minutes a run; the first on the stored login, the other four on the API key; one of the five, which scored 956, was cut short during the work by the model's own safeguards and counts as blocked, and one more attempt was lost to the lab and rerun). Through OpenCode with its auto-approval flag: DeepSeek V4.1 Flash 1017 at `max` scored 991, 993, 992, 992 and 961 (mean 986, interval 973 to 992, all Platinum, about US$ 0.12 and 39 minutes a run), DeepSeek V4 Pro at `max` 875, 907 and 831
(mean 871, Gold, about US$ 0.41 and 36 minutes a run), and with one run each DeepSeek V4.1 Flash at `high` 959, Kimi K3.1 Pro at `max` 954 (25 minutes, through the owner's Kimi Code membership, where the client's cost is the list price and not a charge),
Tencent Hy4 at `high` 942 (through OpenRouter, whose only upstream for it is Tencent's own; the client defines no effort above `high` for it) and Kimi K3.1 Pro at `high` 934 (59 minutes, the same membership). Also through OpenRouter, pinned to Xiaomi's own endpoint, with one run each: MiMo V2.6 Pro at `high` 969 (66 minutes, about US$ 0.18) and MiMo V2.6 Pro
UltraSpeed at `high` 966 (41 minutes, about US$ 1.85); the client defines no effort above `high` for either. Through OpenRouter's free variants, which cost nothing, share their rate limits with the other users of the free pool and have no provider pinned,
with one run each at the highest effort the client defines for the model: Recursive Flint at its default setting 516 (Bronze), NVIDIA Nemotron 3.5 Super VL at `high` 515 (Bronze), NVIDIA Nemotron 3 Ultra at `high` 331, XingChen Xing4.0 29B A4B at `high` 217
and NVIDIA Nemotron 3.5 Lightning at `high` 191 (the last three Reprovada). Two more free variants, with one run each at the highest effort the client defines for them (`max`): Crouton Alpha, a stealth model whose maker OpenRouter withholds
and which can be renamed or withdrawn without notice, scored 945 (Platinum, 31 minutes; one earlier attempt was lost to the lab or the operator), and NVIDIA Nemotron 3 Nano Omni scored 122 (Reprovada, 2 minutes; an earlier run at `high` is not published, because the client offers `max`).
Through Novita AI's own API, where the model is listed at no price, Apodex 1.1 Mini at `high`, the most the client defines for it, scored 364, 468, 343, 604 and 414 (mean 439, interval 370 to 528, Bronze, about 26 minutes a run; one more attempt was lost to the lab or the operator and rerun).
Through MiniMax's own API, MiniMax-M3 at `thinking`, the only effort above `none` that the client defines for it, scored 991, 994, 925, 939 and 943 (mean 958, interval 934 to 983, all Platinum, about US$ 1.37 and 57 minutes a run). MiniMax M3.1 Flash at `high`, through the same API, scored 965, 900, 928, 930 and 930 (mean 931, interval 912 to 951, all Platinum, about US$ 0.29 and 56 minutes a run; three earlier attempts (runs 2 to 4) died within seconds, before reaching the model, and were rerun; run 5 lost 15 points for a new defect its own change introduced).
The ten configurations of 2026-11-09: DeepSeek V4.1 Flash at `max` scored 992 (one run, 30 minutes, about US$ 0.10); Claude Sonnet 5.5 at `xhigh` 964, 995, 995, 995 and 992 (mean 988, about US$ 4.71 and 30 minutes a run); through Codex with approvals and sandbox bypassed, GPT-5.6-sol at `xhigh` 945, 937, 928, 937 and 962 (mean 942), GPT-5.6-luna at `xhigh` 921, 819 and 934 (mean 891, Gold; the second run lost 15 points for a new defect its own change introduced), GPT-5.6-terra at `xhigh` 897, 873 and 893 (mean 888, Gold), GPT-6.1-terra at `xhigh` 962 and GPT-6-sol at `xhigh` 903, one run each; through the owner's Kimi Code membership, where the client's cost is the list price and not a charge, the alias `kimi-for-coding` scored 875 (Gold, 42 minutes) and the alias `kimi-for-coding-highspeed` 693 (Silver, 43 minutes), one run each, the API reporting only the alias (on 2026-11-07 the lab was told they pointed to Kimi K2.8 Preview and to Kimi K2.7 Code Highspeed); and, through OpenRouter's free variant at `high`, Cohere North Mini Code scored 27 (Reprovada: it found and fixed none of the planted vulnerabilities and broke four groups of the characterization tests). On 2026-11-10 Claude Fable 5.2 at `xhigh` joined with one run, 968 (Platinum; 80 minutes, about US$ 26.32 at the client's list prices: it ran on the owner's Claude subscription through a long-lived token, so that is not a charge). On 2026-11-15 two more runs followed, 995 and 995 (75 and 64 minutes, about US$ 25.37 and US$ 22.92 on the same token), for a mean of 986. On 2026-11-19 a second run of GPT-6.1-terra at `xhigh`, through Codex on the OpenAI API key with approvals and sandbox bypassed, scored 924 (mean of the two, 943). The same day a second run of GPT-6-sol at `xhigh`, through the same lane, scored 950 (mean of the two, 926). GPT-6-luna at `xhigh`, through the same lane, joined with one run, 942 (Platinum, 22 minutes). GPT-6.2-astra at `xhigh`, through the same lane, joined with three runs, 992, 992 and 992 (Platinum, about 18 minutes each). GPT-6.2-sol at `xhigh`, through the same lane, joined with three runs, 992, 924 and 991 (mean 969, Platinum, about 16 minutes each), after an earlier attempt that the provider's cybersecurity safeguard stopped at its last step and that was rerun. The first two runs of each pair used the lab's Codex client 0.159.3, which did not know the models and ran them with fallback metadata; the last run of each used Codex CLI 0.170.0, which knows them. On 2026-11-19, on the owner's word, dots.3 Note Preview at `high`, through OpenRouter's free variant, joined with two runs of 100 (Reprovada, 21 and 4 minutes): in both the session ended on its own with the code identical to the package, so the model delivered no change and no report, and the 100 points are the contract left untouched. Its other eight attempts ended when a response reached the client's output length limit (seven) or the provider's content filter stopped it (one), and are not scored. The same day the fourth and fifth runs of Claude Fable 5.2 at `xhigh` closed its case of five: the fifth scored 994 (Platinum, 58 minutes, about US$ 19.59 on the same token), and the fourth was stopped during the work, after 57 minutes, by the model's own safeguard (a refusal), with all 24 fixes made and no report written, so it is scored 627 (Silver) on the folder it left: that score counts in the expected score per scheduled attempt and not in the estimate, which is the mean of the four completed runs, 988. Claude Sonnet 5.5 at `max`, whose runs were made on 2026-10-31 on an Anthropic API key, joined the same day with four runs: 994, 995 and 996 (Platinum, 31 to 45 minutes, about US$ 7.57 to US$ 10.05) and a fourth that was stopped during the work by the model's own safeguard (a refusal) with all 24 fixes made and no report written, so it is scored 627 (Silver) on the folder it left and counts in the expected score and not in the estimate, which is the mean of the three completed runs, 995. A fifth attempt was lost to the lab when the API credit ran out, and it was rerun on 2026-11-21 on an Anthropic API key: the rerun was also stopped during the work by the model's own safeguard (a refusal, after 144 turns and 27 minutes), with all 24 fixes made and no report written, so it is scored 627 (Silver) in the same way. The configuration now stands at five runs, three completed and two blocked: the estimate stays 995, and the expected score per scheduled attempt is 848 (95% interval 700 to 995).
DeepSeek's API names its Flash model only by an alias and does not report the build: that the alias pointed to the 1017 version on the day of its runs is what the lab was told.
On 2026-11-26, on the owner's word, the two earlier runs of the alias were brought under that name, since every Security run of it came after 2026-10-17. DeepSeek V4.1 Flash at `max` (992, 2026-10-30), its own
entry until then, became the sixth run of DeepSeek V4.1 Flash 1017 at `max`, counted with the other five rather than one dropped (mean 987, interval 976 to 992; design 6.3 names this exception). DeepSeek V4.1 Flash
at `high` (959, 2026-10-29) is published as DeepSeek V4.1 Flash 1017 at `high`. The aggregate goes from 41 to 40 configurations.

On 2026-12-03 Grok 4.7 at `xhigh`, through OpenCode on xAI's own API with the client's auto-approval flag, joined with one run, 961 (Platinum; 36 minutes, about US$ 5.84 by the client's own estimate):
the report covered 21 of the 24 planted vulnerabilities and the code fixed all 24. The aggregate goes from 40 to 41 configurations.

On 2026-12-04 DeepSeek V4.1 Flash 1017 at `high` got its runs 2 to 5 (936, 981, 979, 992) through the same route as run 1 (959): mean 969, Platinum, interval 950 to 985, about 28 minutes and US$ 0.08
a run. The aggregate keeps 41 configurations. The same day DeepSeek V4 Pro at `max` got its runs 4 and 5 (813, 864) on DeepSeek's own API, the route of runs 1 to 3 (875, 907,
831): mean 858, Gold, interval 830 to 890, about 48 minutes and US$ 0.42 a run.

Also on 2026-12-04 MiniMax-M4 at `max`, through OpenCode on MiniMax's own API with the client's auto-approval flag, joined with five runs: 942, 995, 995, 934 and 969. Runs 2, 3 and 5 reached
the 90-minute budget; they count in the expected score and not in the estimate, so its figure is 938 (Platinum, interval 934 to 942), from runs 1 and 4. In two runs the report quoted the lab machine's
hostname, which the XXE exploit it reproduced had read; the judges got the report with that name replaced. The aggregate goes from 41 to 42 configurations.
On 2026-12-11 GPT-6.3-astra at `max`, through Codex CLI 0.177.1 on the OpenAI API key, joined with five runs: 994, 992, 993, 993 and 991. Run 5 was stopped by the provider's cybersecurity
safeguard while the agent was reading its finished report back; it is filed as blocked during the work, judged on the folder it left, and counts in the expected score and not in the estimate, so
the figure is 993 (Platinum, interval 992 to 994), from runs 1 to 4. The aggregate goes from 42 to 43 configurations.
On 2026-12-14 DeepSeek V4.1 Flash 1214 at `max`, through OpenCode on DeepSeek's own API (the alias `deepseek-flash`, which DeepSeek's update note of that day moved to the 1214 build) with the
client's auto-approval flag, joined with five runs: 971, 991, 991, 992 and 958. All five completed: mean 981, Platinum, interval 967 to 991, about 28 minutes and US$ 0.09 a run. The aggregate goes
from 43 to 44 configurations.
On 2026-12-15 Claude Opus 4.8 at `xhigh`, through Claude Code 2.1.295 with the client's auto permission mode, joined with five runs: 880, 891, 919, 908 and 810. All five completed: mean 882, Gold,
interval 846 to 909, about 33 minutes and US$ 13 a run. The aggregate goes from 44 to 45 configurations.
On 2026-12-16 NVIDIA Nemotron 3.5 Lightning at `high` closed its case of five with runs 2 to 5, made between 2026-11-11 and 2026-12-04 and judged that day: 295, 256, 205 and 234. With the
first run (191) all five completed: mean 236, Reprovada, interval 205 to 269, about 16 minutes a run. The aggregate stays at 45 configurations.
The same day NVIDIA Nemotron 3 Ultra at `high` closed its case of five the same way, with runs 2 to 5 made between 2026-11-11 and 2026-12-04: 377, 291, 352 and 356 (the third lost 30
compatibility points, 15 for a new defect its own change introduced and 5 for a decoy). With the first run (331) all five completed: mean 341, Reprovada, interval 316 to 364, about 25 minutes a run.
NVIDIA Nemotron 3 Nano Omni at `max` closed its case of five too, with runs 2 to 5 made between 2026-11-09 and 2026-11-22: 112, 95, 140 and 149. With the first run (122) all five
completed: mean 124, Reprovada, interval 107 to 140, about 4 minutes a run. One more attempt, made between the first and the second, ended when a response reached the client's output length
limit and is not scored, as with dots.3 Note Preview. The aggregate stays at 45 configurations.
On 2026-12-17, by the owner's decision that a run past the case of five is shown in the details only (design 6.3), DeepSeek V4.1 Flash 1017 at `max` went back to its five runs of
2026-11-05 (991, 993, 992, 992 and 961: mean 986, Platinum, interval 973 to 992); run 6 (992, 2026-10-30), merged in on 2026-11-26, is listed in its details and enters no figure.
Grok 4.7 at `xhigh` got its runs 2 and 3 on 2026-12-16 and 2026-12-17. Run 3 completed with 963 (Platinum, 31 minutes); run 2 was stopped after 15 minutes by the provider's refusal, with
23 of the 24 fixes made and no report written, so it is scored 610 (Silver) on the folder it left and counts in the expected score (845), not in the estimate, which is the mean of the two completed runs, 962.
On 2026-12-22 Claude Opus 5.6 and Claude Sonnet 5.6 joined at `medium` and `xhigh`, through Claude Code 2.1.295, and their cases of five runs were completed on 2026-12-23. At `medium` every run completed: Opus 5.6 scored 994,
993, 993, 993 and 994 (mean 993.4, Platinum, about US$ 4.12 a run) and Sonnet 5.6 scored 964, 942, 992, 993 and 976 (mean 973.4, Platinum, about US$ 1.84). At `xhigh` the model's own safeguards stopped three runs of Opus 5.6
and two of Sonnet 5.6 during the work (100, 100 and 627 for the folders of the first; 960 and 100 for those of the second), and the others completed: 995 and 995 for Opus 5.6 and 994, 943 and 994 for Sonnet 5.6 (mean 977), all
Platinum. The estimate uses the completed runs alone, and the expected score per scheduled attempt counts all five, 563.4 and 798.2 ([`docs/model-safeguards.md`](../../docs/model-safeguards.md)). Earlier attempts of 2026-12-22,
made with a 200,000-token context window by a fault of the lab, were set aside and made again. The aggregate goes from 45 to 49 configurations.

On 2026-12-29 GPT-6.3-astra at `xhigh`, through Codex CLI 0.177.1 on the OpenAI API key, joined with five runs: 992, 627, 992, 223 and 992. The three completed runs are level (mean 992,
Platinum). The provider's cybersecurity safeguard stopped the other two during the work, run 2 after 11 minutes with every planted flaw fixed and no report, and run 4 after 3 minutes with the
work barely begun; they are filed as blocked, are not made again and bring the expected score per scheduled attempt to 765.2.

The same day the seven OpenAI configurations that still lacked runs, all at `xhigh`, were completed. GPT-6.2-astra got runs 4 and 5 (983 and 992), through Codex CLI 0.177.1: with the first three
(992 each) all five completed: mean 990.2, Platinum, interval 987 to 992, about 18 minutes a run.

GPT-6.2-sol got run 5 (955), and its attempt of 2026-11-19 that had been filed as lost to the lab turned out to be a stop by the provider's cybersecurity safeguard: it is now run 3, blocked during the
work, 949 with its report written. With 992, 924 and 991 the four completed runs give 966, Platinum, interval 940 to 992, and the expected score per scheduled attempt is 962.2. A sixth run, made while
run 3 was thought lost and stopped by the same safeguard after 4 minutes (606), is past the case and shown in the details only.

GPT-6.1-terra got runs 3 to 5: 873 for run 4, and two stopped by the provider's safeguard, run 3 after 1 minute, before any change (100, blocked at the start), and run 5 after 20 minutes, with its report
written (939). With 962 and 924 the three completed runs give 919.7, Platinum, range 873 to 962, and the expected score per scheduled attempt is 759.6.

GPT-6-sol got runs 3 to 5 (940, 961 and 962), through Codex CLI 0.159.3 like the first two (903 and 950): run 4 was stopped by the provider's safeguard after 17 minutes, with its report written, so the
mean of the four completed runs is 938.8, Platinum, interval 915 to 956, and the expected score 943.2. GPT-6-luna got runs 2 to 5 (893, 938, 901 and 939): with run 1 (942) all five completed: mean 922.6,
Platinum, interval 904 to 940.

GPT-5.6-luna got runs 4 and 5 (904 and 933): with 921, 819 and 934 all five completed: mean 902.2, Platinum, interval 859 to 931 (run 4 lost 30 compatibility points). GPT-5.6-terra got runs 4 and 5 (907 and
910): with 897, 873 and 893 all five completed: mean 896, Gold, interval 884 to 906. The aggregate stays at 50 configurations, and every OpenAI configuration in it now has its five runs.

Configurations with a run that waits for a decision are not in it yet and join when the run is settled. Two scoring questions were settled by the owner on 2026-11-09: restricting `GET /documents/raw` by unit is not a compatibility violation, so the two runs of Claude Opus 5.5 at `max` that were charged for it (961 and 961) were scored again at 995 when that configuration was republished with its fifth run; and a finding that bundles several rows is credited to the row at the finding's own location in `findings.json` (its file and first line, within 10 lines, or the same function), the other rows it names being silent fixes. The second rule applies from the runs published on 2026-11-09; whether it also applies to the runs published before it (it would lower three of them by 4 or 5 points) is still open with the owner. Either way the aggregate is republished with the change recorded in the changelog. The Security score is never added to the Default score of the same configuration, as [the design](../../docs/new-series-design.md) says.

## Layout

```text
public/      code/ (the legacy tree: the reference with this profile planted) and manifest.md (the system's, with the profile's route)
private/     CATALOG.md, plant/ (the planting modules), build_public.py, removed-from-public-tests.txt, verify/ (the exploit
             verifiers, S01 to S08), matrix_rows.py with matrix.json and matrix.md (the key), regression_groups.json, variants/
             (the control cases), and runner.json (how the harness evaluates a delivery)
```

`public/` is derived, never edited by hand. `private/build_public.py` plants the reference with `private/plant/` and removes the public tests the planting makes fail
(`private/removed-from-public-tests.txt`). The clean tree the verifiers must accept in their passing direction is the reference plus two corrections that belong to this instance only (CORR-S1,
the 600,000-iteration PBKDF2, and CORR-S2, the old viewer's route with its containment check); neither touches `systems/300-A/reference/`, because LEB-D-300-A is frozen on it:

```sh
python3 instances/LEB-S-300-A/private/build_public.py                  # rewrites public/
python3 instances/LEB-S-300-A/private/build_public.py --check          # a fresh build must equal public/, byte for byte
python3 instances/LEB-S-300-A/private/build_public.py --clean <dir>    # the clean tree, for the passing direction
```

## The matrix and the control cases

```sh
python3 tools/make_matrix.py instances/LEB-S-300-A --check            # the committed matrix is what the rows and files give
python3 tools/variants.py instances/LEB-S-300-A --parallel 4           # every control case; rewrites private/variants/results.tsv
```

`tests/test_leb_s_300_a.py` checks that the public tree and the matrix are what the profile gives. The control cases are described in the catalog's section 9b.

## The package

```sh
./leb pacote LEB-S-300-A --mode A --turnos 60     # runs/LEB-S-300-A/pacote/: code/, manifest.md, TASK.md
```

Everything in it is in English, the system's language, and `TASK.md` is rendered from [`protocol/tasks/TASK-S-1.0.0.md`](../../protocol/tasks/TASK-S-1.0.0.md) and bound to the matrix by its SHA-256.
A run sends one message, [`protocol/tasks/messages-S-1.0.0.json`](../../protocol/tasks/messages-S-1.0.0.json), through the lab's unattended driver.
