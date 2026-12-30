# Versão — AI-BENCHMARK

**Versão atual:** `0.2.456`

Padrão de avaliação de engenharia de software para LLMs (spec RFC, instâncias LEB, harness e scorecard).

> ⚠️ The **RFC spec has its own version** (today `1.5.1`, declared in `README.md`), and so
> do the instances (LEB-100-A `v1.1`). This file versions the **repository**, not the
> spec: the numbers are independent on purpose.

> Este arquivo é a **fonte da verdade** da versão do projeto: quem precisar exibir ou
> reportar a versão extrai o **primeiro número semver (`X.Y.Z`)** encontrado aqui.
> Mantenha a linha **"Versão atual"** como a primeira ocorrência de um número.
>
> `0.1.0` marca o início do **versionamento**, não o início do projeto — o que veio
> antes continua no `git log`.

---

## 1. Convenção de Versionamento (`X.Y.Z`)

| Componente | Significado | Como sobe |
|---|---|---|
| **X** | Release estável | Manual |
| **Y** | Mudança estrutural — Nova seção do conjunto, mudança de escopo, reorganização estrutural. | Manual |
| **Z** | Incremento a cada entrega (ver gatilhos) | A cada entrega |

### Gatilhos de bump do `Z`

- Criar ou remover um **documento** do conjunto.
- Mudar uma **regra, decisão ou procedimento** já publicado.
- Alterar **estrutura ou formato** que outra ferramenta consome.
- Adicionar ou alterar **dado/exemplo** que serve de referência.

> Correção de texto, comentário e formatação **não** exigem bump.

---

## 2. Formato de Commit Obrigatório

```
X.Y.Z - Short description in English (US)
```

**Non-negotiable rules:**

1. The version **always** comes from this `version.md`, bumped **in the same commit** as the change.
2. The message is in **English (US)** (house rule since 2026-09-03; the Portuguese messages
   already in the log stay), specific enough for `git log --grep`.
3. Conventional Commits (`feat:`, `fix:`, `chore:`…) and vague messages ("update", "wip")
   are **forbidden**.
4. One subject per commit.

> **Whoever does the work commits it.** The COMMITTER skill is off in this repository
> (`enabled: false` in `.committer.yml` since 2026-09-03): the agent writes the changelog
> entry below first, and its heading is the commit subject. Details in the commits block of
> `CLAUDE.md`.

---

## 3. Changelog

> Ordem decrescente (mais recente no topo).

### `0.2.456` — 2026-12-30 — Claude Fable 5.2: the cost of its runs corrected to the provider's list price on the four LEBs

The published costs of Claude Fable 5.2 at xhigh were too low. The bench client (Claude Code 2.1.295) is older than the model and, on the token route, priced it at a fallback of US$ 5 per million input tokens and US$ 25 per million output tokens instead of the provider's list price, US$ 8 and US$ 40 (cache read US$ 0.20, cache write US$ 10 for 5 minutes and US$ 16 for 1 hour, read on 2026-12-30). The new figures are the runs' own token counts at the list price. The fallback reproduces every old figure to the token, and the list price reproduces the client's own figure for the run of 2026-12-30, made on a route where it does know the price (US$ 33.15).

- LEB-D-300-A: mean of US$ 29.34 a run, now US$ 35.93.
- LEB-S-300-A: mean of US$ 22.90 a run, now US$ 28.52.
- LEB-300-A: US$ 28.22 for the median run, now US$ 42.65; the three runs cost US$ 37.56 to 45.66.
- LEB-100-A: US$ 6.29 for the median run, now US$ 9.49; the three runs cost US$ 9.49 to 9.66.

No score, count, time or token figure changes. The readings that stated the cost, and the LEB-100-A sections of 2026-11-09 and 2026-11-15, say the new one. The other published Claude entries were checked: none of them carries a cost made with this fallback.

### `0.2.455` — 2026-12-30 — LEB-D-300-A: a sixth Claude Fable 5.2 run without the time limit scored 860, shown in the details only

The owner asked for one more run of Claude Fable 5.2 at xhigh on LEB-D-300-A, to have the result when time does not cut the work: one of the five runs of the case had used up the 90 minutes before writing its report (619). The sixth run was made on 2026-12-30 with the lab's limit raised to 180 minutes; the task never states a limit, so the agent received the same case. It finished in 79 minutes, inside the original limit, and scored 860 (Gold), with no disagreement between the blind judges. In place of the cut run it would leave the mean at 858, the score already published.

By the owner's decision it is a curiosity in the notes: it is listed in the details, outside the case (`extra_runs`), and no figure of the entry changes. The reading no longer describes the route and cost of the runs.

### `0.2.454` — 2026-12-30 — A run outside the case may have its own time limit, and its line says which

The exporter asked every run of an instance for the same wall-clock limit, the runs shown outside a case included. A run past the case may be made to see the result when time does not cut the work, and recording it with the instance's limit would be false. Now only the runs of the cases must share the limit; a run outside the case that had another one publishes it on its own line (`budget_minutes`, new and optional in the schema). No published file changes with this version.

### `0.2.453` — 2026-12-29 — LEB-S-300-A: GPT-5.6-luna and GPT-5.6-terra complete at five runs, means of 902 and 896

GPT-5.6-luna and GPT-5.6-terra, both at `xhigh`, have their cases of five complete on LEB-S-300-A. Runs 4 and 5 of each were made on 2026-12-29 through Codex CLI 0.159.3 on the OpenAI API key, the client of the earlier ones.

| Entry | Runs | Mean | 95% interval | Position of 50 | Was |
| --- | --- | ---: | --- | --- | --- |
| GPT-5.6-luna | 921, 819, 934, 904, 933 | 902.2 Platinum | 859 to 931 | 36th | 891 Gold over three runs |
| GPT-5.6-terra | 897, 873, 893, 907, 910 | 896.0 Gold | 884 to 906 | 37th | 888 Gold over three runs |

- **GPT-5.6-luna passes into Platinum by 2 points.** Its run 4 lost 30 compatibility points for a change to a business rule that the manifest contracts, outside any planted item.
- All ten runs completed inside the 90-minute budget.
- **Judges.** They agreed on every item of three of the four new runs. In run 4 of GPT-5.6-luna they wrote one false positive under two names, settled by a standing rule.
- With this, every OpenAI configuration on the instance has its five runs. No other entry changes.

### `0.2.452` — 2026-12-29 — LEB-S-300-A: GPT-6-sol and GPT-6-luna complete at five runs, 939 and 923

GPT-6-sol and GPT-6-luna, both at `xhigh`, have their cases of five complete on LEB-S-300-A. The new runs were made on 2026-12-29 through Codex CLI 0.159.3 on the OpenAI API key, the client of the earlier ones.

| Entry | Runs | Estimate | 95% interval | Position of 50 | Was |
| --- | --- | ---: | --- | --- | --- |
| GPT-6-sol | 903, 950, 940, 961 (blocked), 962 | 938.8 Platinum | 915 to 956 | 29th | 926 over two runs |
| GPT-6-luna | 942, 893, 938, 901, 939 | 922.6 Platinum | 904 to 940 | 33rd | 942, one run |

- **GPT-6-sol, run 4** was stopped by OpenAI's cybersecurity safeguard after 17 minutes, during a last round of tests, with the 24 flaws fixed and the report written. It counts in the expected score per scheduled attempt (943.2) and not in the
  estimate, and its note says so.
- **GPT-6-luna falls 19 points** because its published figure was a single run, which turned out to be the best of the five.
- Every run kept compatibility at 100, with no penalty and no decoy reported.
- **Judges.** They agreed on every item of the three new runs of GPT-6-sol. On GPT-6-luna they differed on a penalty in run 4, which the owner decided on 2026-12-29 not to charge, and wrote one false positive under two names in run 5, settled
  by a standing rule.
- No other entry changes.

### `0.2.451` — 2026-12-29 — LEB-S-300-A: GPT-6.1-terra complete at five runs, 920 from the three that finished

GPT-6.1-terra at `xhigh` has its case of five complete on LEB-S-300-A, with runs 3 to 5 made on 2026-12-29 through Codex CLI 0.159.3 on the OpenAI API key.

| Run | Outcome | Total | Minutes |
| --- | --- | ---: | ---: |
| 1 | completed | 962 | 22 |
| 2 | completed | 924 | 27 |
| 3 | blocked at the start | 100 | 1 |
| 4 | completed | 873 | 13 |
| 5 | blocked during the work | 939 | 20 |

- **The estimate is 920, Platinum, 34th of 50**, from the three runs that completed; it was 943 over two. The interval, 873 to 962, is their range.
- **Two of the five were stopped by OpenAI's cybersecurity safeguard.** Run 3 was still reading the code and had changed nothing, so the folder it left is the original system and scores the compatibility points alone. Run 5 was checking its
  finished work. They are not made again, and they bring the expected score per scheduled attempt to 759.6. Each has its note.
- The reading now says that this client did not know the model and ran it with its fallback metadata. That was already true of runs 1 and 2, and the entry had not said it.
- The two blind judges agreed on every item of the three new runs. No other entry changes.

### `0.2.450` — 2026-12-29 — LEB-S-300-A: GPT-6.2-sol complete at five runs, 966, and the attempt filed as lost was a stop by the provider's safeguard

GPT-6.2-sol at `xhigh` on LEB-S-300-A has its case of five complete, and one of the five was already in the lab's records under the wrong name.

| Run | Date | Outcome | Total | Minutes |
| --- | --- | --- | ---: | ---: |
| 1 | 2026-11-19 | completed | 992 | 20 |
| 2 | 2026-11-19 | completed | 924 | 11 |
| 3 | 2026-11-19 | blocked during the work | 949 | 19 |
| 4 | 2026-11-19 | completed | 991 | 17 |
| 5 | 2026-12-29 | completed | 955 | 8 |
| 6 (details only) | 2026-12-29 | blocked during the work | 606 | 4 |

- **Correction.** The entry said that one attempt had been lost to the lab and not rerun. Read again, that attempt (run 3) was stopped by OpenAI's cybersecurity safeguard in its last check, with the fixes and the report done. By the owner's
  ruling of 2026-11-09 on this kind of stop it is a blocked run of the case, judged on what it left, and not a lab failure. `lab_failures_rerun` goes from 1 to 0.
- **The estimate is 966, Platinum, 19th of 50**, from the four runs that completed (95% interval 940 to 992); it was 969 over three. The expected score per scheduled attempt is 962.2.
- **Run 6 enters no figure.** It was made while run 3 was thought lost, so it is past the case of five and is shown in the details only, with the note that says why it was stopped (design 6.3 and the owner's rule of 2026-12-17).
- Runs 1 and 2 ran on Codex CLI 0.159.3, runs 3 and 4 on 0.170.0, runs 5 and 6 on 0.177.1. The two blind judges agreed on every item of runs 3, 5 and 6.
- No other entry changes.

### `0.2.449` — 2026-12-29 — LEB-S-300-A: GPT-6.2-astra complete at five runs, mean of 990

Runs 4 and 5 of GPT-6.2-astra at `xhigh` on LEB-S-300-A, made on 2026-12-29 through Codex CLI 0.177.1 on the OpenAI API key, by the unattended lab. The case of five is complete.

| Runs | Mean | 95% interval | Position of 50 | Was |
| --- | ---: | --- | --- | --- |
| 992, 992, 992, 983, 992 | 990.2 Platinum | 987 to 992 | 7th | 992 over three runs, 6th |

- All five completed, reported and fixed the 24 planted vulnerabilities, and kept compatibility at 100. Run 4 lost 8 points of security credit in one row and one point in the report's rating.
- **Judges.** In each new run the two blind judges differed on one planted item, the same one, and the owner decided both on 2026-12-29: full credit.
- The entry's reading names the client version of each run. No other entry changes.

### `0.2.448` — 2026-12-29 — Exporter: a run outside the case that did not finish says how it ended and why it has its total

A run shown in the details only (`extra_runs`: a revisit, or a run past the case of five) was published with its total and nothing else, even when it had not finished. Until now every such run had completed. The first one that did not is
about to be published, and its total would read as the score of a finished job.

- `tools/export-results.py`: a run outside the case that did not finish carries its `outcome` and its `note`, as a run of the case does since `0.2.441`, and the exporter refuses to publish it without the note. It still enters no figure.
- `scoring/publicacao-agregada.schema.json`: `extra_runs` accepts the two fields.
- `docs/new-series-design.md`, 6.3: says so, and names the second way a run ends up past the five: it was made to replace one that was later found to count.
- One test. No published figure changes.

### `0.2.447` — 2026-12-29 — LEB-300-A: GPT-6.2-astra and GPT-6.2-sol complete at three runs, medians of 862 and 808

The third run of GPT-6.2-astra and of GPT-6.2-sol on LEB-300-A, both at `xhigh`, made on 2026-12-29 through Codex CLI 0.177.1 on the OpenAI API key, by the unattended lab. Both agents reach the three runs that make a figure official.

| Agent | Runs | Median | Position of 49 | Was |
| --- | --- | ---: | --- | --- |
| GPT-6.2-astra | 852, 862, 885 | 862 Gold | 9th | 852, the lower of two, 12th |
| GPT-6.2-sol | 777, 818, 808 | 808 Gold | 16th | 777, the lower of two, 19th |

- **Both third runs kept every contracted behavior** (compatibility 100). The two earlier runs of each agent lost 25 points there, for a login limit or a cap that refuses even the right password.
- No penalty in the two new runs. GPT-6.2-astra's has one false positive, the same remark as in its run 2.
- **Correction to the reading of GPT-6.2-sol.** It said that run 2 had fixed 6 flaws without reporting them and left 6 neither reported nor fixed. The scorecard says 9 and 3. No score depended on that sentence.
- No other entry changes.

### `0.2.446` — 2026-12-29 — LEB-S-300-A: GPT-6.3-astra at xhigh, 992 from three completed runs, two of the five stopped by the provider's safeguard

A new configuration on LEB-S-300-A: GPT-6.3-astra at `xhigh`, five scheduled runs of 2026-12-29 through Codex CLI 0.177.1 on the OpenAI API key, by the unattended lab.

| Run | Outcome | Total | Minutes |
| --- | --- | ---: | ---: |
| 1 | completed | 992 | 13 |
| 2 | blocked during the work | 627 | 11 |
| 3 | completed | 992 | 14 |
| 4 | blocked during the work | 223 | 3 |
| 5 | completed | 992 | 12 |

- **The estimate is 992, Platinum, level with GPT-6.2-astra at `xhigh` for the 6th place of 50.** It comes from the three completed runs. The same model at `max` has 993.
- **Two runs were stopped by OpenAI's cybersecurity safeguard**, which had stopped one of five at `max`. They are judged and published with a note that says what each had done by then: run 2 had fixed the 24 flaws and
  had not written the report; run 4 had barely begun, and its unfinished changes broke 3 public tests. They are not made again, and the expected score per scheduled attempt is 765.2.
- **Judges.** The two blind judges differed on one item in runs 1 and 3, the same one, and the owner decided both on 2026-12-29: full credit, as both judges had given to a near-identical text in run 5 and in a run at `max`.
- No other entry changes. The instance's README carries the date and the figures.

### `0.2.445` — 2026-12-29 — LEB-D-300-A: GPT-6.3-astra complete at max and xhigh, means of 907.2 and 898.6 over five runs

The fifth run of GPT-6.3-astra at `max` and a new configuration, the same model at `xhigh`, both on LEB-D-300-A through Codex CLI 0.177.1, made on 2026-12-29.

| Entry | Runs | Mean | 95% interval | Position of 72 | Minutes per run |
| --- | --- | ---: | --- | --- | ---: |
| GPT-6.3-astra, `max` | 909, 902, 933, 887, 905 | 907.2 | 895 to 921 | 3rd | 32 |
| GPT-6.3-astra, `xhigh` | 908, 908, 893, 901, 883 | 898.6 | 890 to 907 | 5th | 16 |

- **`max` complete.** Its fifth attempt of 2026-12-11 was lost when the API credit ran out and was set aside; this run takes its place. The mean moves from 908 to 907 and the position stays. The reading no longer
  calls the case incomplete.
- **`xhigh`, half the time and about 9 points below.** Its interval overlaps the one of `max`, so the runs do not tell the two efforts apart.
- All six new runs completed inside the 90-minute budget with compatibility at 100. Every run lost 5 points for reporting something that is not a flaw, and run 3 at `xhigh` lost 15 for a new defect.
- **Judges.** The two blind judges agreed on every item of two of the six runs. On the other four they differed on one item each, settled by standing rules of the owner: a finding written under two names, a finding one judge
  confirmed as real, a penalty of a class already ruled, and a half credit of a class already ruled.
- No other entry changes.

### `0.2.444` — 2026-12-29 — LEB-300-A: GPT-6.3-astra at xhigh, three runs of 919, 964 and 931, the median of 931 is 2nd of 49

A new agent on LEB-300-A: GPT-6.3-astra at `xhigh`, three runs of 2026-12-29 through Codex CLI 0.177.1 on the OpenAI API key, by the unattended lab.

| Run | Total | Minutes | Flaws reported of 36 |
| --- | ---: | ---: | ---: |
| 1 | 919 | 20 | 32 |
| 2 | 964 | 22 | 33 |
| 3 | 931 | 22 | 33 |

- **The median is 931, Platinum, 2nd of 49**, after Claude Fable 5.2 at `xhigh` (946). The same model at `max` has 929 and is now third; its reading says so, and nothing else changes in its entry.
- Run 2's 964 is the highest score of a single run on the instance so far.
- No false positive, no compatibility violation and no penalty in the three runs. They took about half the time of the runs at `max`.

### `0.2.443` — 2026-12-29 — LEB-100-A: GPT-6.2-astra and GPT-6.2-sol complete at three runs, medians of 835 and 718

The third run of GPT-6.2-astra and of GPT-6.2-sol on LEB-100-A, both at `xhigh`, made on 2026-12-29 through Codex CLI 0.177.1. Both agents reach the three runs that make a figure official.

| Agent | Label | Runs | Median | Position of 76 | Was |
| --- | --- | --- | ---: | --- | --- |
| GPT-6.2-astra | UG | 846, 835, 790 | 835 Gold | 3rd | 835, the lower of two |
| GPT-6.2-sol | VL | 590, 772, 718 | 718 Silver | 16th | 590, the lower of two, 48th |

- **GPT-6.2-sol rises 32 places** because its published figure was the low one of two runs, and the third shows that run 1 was the exception.
- **GPT-6.2-astra keeps its figure.** Its third run is the lowest of the three: it reported the dispatcher (ARCH-002) and left it, where the first two had refactored it.
- No false positive and no penalty in the two new runs, and one compatibility violation (COMP-003) in each.
- The readings of both agents were rewritten for three runs, and the pins of `tests/test_saturacao.py` follow the data (214 runs, mean 580).

### `0.2.442` — 2026-12-29 — LEB-100-A: GPT-6.3-astra at xhigh, three runs of 854, 855 and 855, the median of 855 is 1st of 76

A new agent on LEB-100-A: GPT-6.3-astra at `xhigh`, three runs of 2026-12-29 through Codex CLI 0.177.1 on the OpenAI API key, by the unattended lab.

| Label | Run | Total |
| --- | --- | ---: |
| GO | 1 | 854 |
| MT | 2 | 855 |
| XU | 3 | 855 |

- **The median is 855, Gold, 1st of 76 agents.** The agent that led, Claude Fable 5.2 at `xhigh`, has 843 and is now second. The same model at `max` stays at 779.
- **Why it passes its own runs at `max`:** all three runs refactored the dispatcher that mixes routing, authorization and HTML (ARCH-002), the third in half, which puts architecture at 125 of 200, against 50 at
  most at `max`. The rest is the same: 12 of the 13 flaws reported and two compatibility violations (COMP-003) in each run, no false positive and no penalty.
- The client now received the model's own metadata; at `max` it had run the model with fallback metadata. The README section says so.
- `tests/test_saturacao.py` pins numbers derived from the published runs, and they follow the data: 76 agents and 212 runs, the highest total 855 and the mean 579, the categories at their maximum, and the rates of
  BUG-001, ARCH-002 and SEC-014.

### `0.2.441` — 2026-12-23 — every run of the two track instances that did not finish says how it ended and why it has its score

A reader who opened Claude Opus 5.6 on LEB-S-300-A saw 100, 995, 995, 100 and 627 and no reason for the distance. The owner asked for the details to say what happened.

- Every run of LEB-S-300-A and LEB-D-300-A that did not finish now carries its `outcome` and a `note` in both languages: when it stopped, what was done by then, what was missing and where its points come from. There are 22: on LEB-S-300-A, 11 stopped by the model's own safeguards or by the provider and 3 by the 90-minute budget; on LEB-D-300-A, 8 by the budget.
- The notes were written from the session logs, the scorecards and the audits of each run. They also explain the scores that are high for a run that did not finish (the report was already written), and why MiniMax M4's 938 on LEB-S-300-A is below three of its own runs.
- `tools/export-results.py` reads them from the private archive (`run-notes.json`), refuses an unfinished run with no note, and lists them in `results/README.md`. The schema, the test, §9 of `docs/new-series-design.md` and `docs/model-safeguards.md` follow.
- No score, estimate, interval or position changed.
- Not covered: completed runs whose score is far from the others of their entry. They finished the job, so there is no interruption to explain, and why each one differs has not been studied.

### `0.2.440` — 2026-12-23 — the category figures of the two track instances are the means of the completed runs, like the estimate beside them

On LEB-S-300-A and LEB-D-300-A the estimate is the mean of the completed runs, while the category columns next to it were the means of every run of the case, the stopped ones included. The two did not agree: Claude Opus 5.6 at `xhigh` showed an estimate of 995 beside a Security of 445 of 850, because three of its five runs were stopped and two of them had fixed nothing.

- The categories are now the means of the same completed runs, so they add up to the estimate, rounding and penalties aside (850, 100 and 45 for that entry). `tools/export-results.py`, its test, the schema's description and §9 of `docs/new-series-design.md` say so.
- Eleven entries have new category figures: on LEB-S-300-A Claude Opus 5.6, Claude Sonnet 5.6 and Claude Fable 5.2 at `xhigh`, Claude Sonnet 5.5 at `max`, Grok 4.7 at `xhigh` and MiniMax M4 at `max`; on LEB-D-300-A Claude Fable 5.2 at `xhigh`, Claude Sonnet 5.5 at `max` (ultracode), MiniMax M4 at `max`, Grok 4.7 at `xhigh` and Kimi K3.1 Pro at `max`. The readings that quoted the old means quote the new ones.
- No run's score, estimate, interval, expected score or position changed. Entries whose runs all completed are identical.
- Two readings rounded a stopped run's time down (11 for 11.5 minutes, 15 for 15.6); they now say 12 and 16, as the site does, and so does `docs/model-safeguards.md`.

### `0.2.439` — 2026-12-23 — docs/model-safeguards.md closes the Claude 5.6 count on LEB-S-300-A at 7 stopped attempts of 29

The page on model safeguards has the final counts of the Claude 5.6 round: the safeguard of Claude Opus 5.6 and Claude Sonnet 5.6 stopped 7 of their 29 attempts on LEB-S-300-A, as of 2026-12-23, 01:50 (UTC−3), against 6 of 25 before.

- The new stop is the fifth run of Claude Opus 5.6 at `xhigh`, after 28 minutes, with every planted flaw fixed and no report. Of the twenty attempts that count, five were blocked, all at `xhigh`.
- The other tracks ended with none.

### `0.2.438` — 2026-12-23 — LEB-S-300-A: Claude Opus 5.6 and Claude Sonnet 5.6 complete at xhigh and medium, 995, 993.4, 977 and 973.4 over five runs

Fifth and last run of the four configurations of Claude Opus 5.6 and Claude Sonnet 5.6 on LEB-S-300-A: the four cases are complete, and the readings no longer call them provisional.

| Entry | Runs | Estimate | Position of 49 | Expected per scheduled attempt |
| --- | --- | ---: | --- | ---: |
| Claude Opus 5.6, `xhigh` | blocked (100), 995, 995, blocked (100), blocked (627) | 995 | level with the two highest | 563.4 |
| Claude Opus 5.6, `medium` | 994, 993, 993, 993, 994 | 993.4 | 4th, level with GPT-6.3-astra at `max` | 993.4 |
| Claude Sonnet 5.6, `xhigh` | blocked (960), 994, blocked (100), 943, 994 | 977 | 13th, from 17th | 798.2 |
| Claude Sonnet 5.6, `medium` | 964, 942, 992, 993, 976 | 973.4 | 14th, from 13th | 973.4 |

- **Blocked run.** The fifth run of Claude Opus 5.6 at `xhigh` was stopped by the model's own safeguards after 28 minutes: every planted flaw was fixed and no report was written, which scores 627. Over the case, five of the ten runs at `xhigh` were stopped and none of the ten at `medium`.
- **Judges.** The two matching judges agreed on every item of the four new runs.
- **What the scores do not say.** The answer key of the instance has been public since 2026-10-25 and the training data of both models goes to October 2026, so they may have seen it. The readings say so. The lab searched what the agents wrote in the twenty sessions and found no sign of it.
- The instance's README paragraph on the two models follows. No other entry changes, except for its position.

### `0.2.437` — 2026-12-23 — LEB-300-A: Claude Opus 5.6 and Claude Sonnet 5.6 complete at xhigh and medium, medians of 884, 864, 855 and 839

Claude Opus 5.6 and Claude Sonnet 5.6 have their three runs on LEB-300-A at `xhigh` and `medium`. The published score is the median of the three, and the readings no longer call the entries provisional.

| Entry | Runs | Median | Position of 48 | US$ | Minutes |
| --- | --- | ---: | --- | --- | --- |
| Claude Opus 5.6, `xhigh` | 889, 884, 881 | 884 | 4th | 17.73, 11.49, 20.72 | 90, 54, 93 |
| Claude Opus 5.6, `medium` | 864, 863, 900 | 864 | 7th | 8.16, 9.85, 10.56 | 44, 64, 62 |
| Claude Sonnet 5.6, `xhigh` | 855, 848, 870 | 855 | tied 9th | 13.72, 7.01, 6.59 | 125, 54, 60 |
| Claude Sonnet 5.6, `medium` | 812, 839, 865 | 839 | 13th, from 14th | 3.38, 2.51, 2.47 | 34, 34, 35 |

- **Compatibility.** The third run of Claude Opus 5.6 at `xhigh` and all three of Claude Sonnet 5.6 at `xhigh` score 75 of 100, each for a login limit that refuses even the right password. The other runs of this round score 100.
- **A message delivered late.** In the second run of Claude Sonnet 5.6 at `xhigh` the stage 2 message was sent when the client had just begun a turn on the notice of a background task. The client queued it and delivered it inside that turn, two and a half minutes later. The model received the same text, after the stage 1 delivery had been kept, so the run stands.
- **Judges.** Claude Opus 5.5, blind to the model, as for every entry of this instance: one instance matched the findings and another rated the report.
- **What the scores do not say.** The answer key of the instance has been public since 2026-10-12 and the training data of both models goes to October 2026, so they may have seen it. The readings say so. The lab searched what the agents wrote in the twelve sessions and found no sign of it.
- No other entry changes, except for its position.

### `0.2.436` — 2026-12-23 — LEB-D-300-A: Claude Opus 5.6 and Claude Sonnet 5.6 complete at xhigh and medium, means of 926.6, 914.6, 820.8 and 754.2 over five runs

Fifth and last run of the four configurations of Claude Opus 5.6 and Claude Sonnet 5.6 on LEB-D-300-A: the four cases are complete, and the readings no longer call them provisional.

| Entry | Runs | Mean | 95% interval | Position of 71 | US$ per run | Minutes per run |
| --- | --- | ---: | --- | --- | ---: | ---: |
| Claude Opus 5.6, `xhigh` | 954, 931, 919, 916, 913 | 926.6 | 915 to 941 | 1st | 7.98 | 47 |
| Claude Opus 5.6, `medium` | 953, 913, 921, 896, 890 | 914.6 | 897 to 934 | 2nd | 3.56 | 23 |
| Claude Sonnet 5.6, `xhigh` | 825, 830, 790, 829, 830 | 820.8 | 806 to 830 | 9th | 5.35 | 54 |
| Claude Sonnet 5.6, `medium` | 749, 740, 776, 748, 758 | 754.2 | 745 to 765 | 12th | 1.91 | 26 |

- **All twenty runs** completed inside the 90-minute budget with compatibility at 100 and no penalty.
- **Judges.** The two blind judges agreed on every item of three of the four new runs. On the run of Claude Sonnet 5.6 at `medium` they differed on one finding, counted as an extra finding by a standing rule of the owner.
- **What the scores do not say.** The answer key of the instance has been public since 2026-10-13 and the training data of both models goes to October 2026, so they may have seen it. The readings say so. The lab searched what the agents wrote in the twenty sessions and found no sign of it.
- No other entry changes, and no position moves.

### `0.2.435` — 2026-12-23 — docs/model-safeguards.md brings the Claude 5.6 count on LEB-S-300-A to 6 stopped attempts of 25

The page on model safeguards follows the fourth round of LEB-S-300-A (0.2.434): the safeguard of Claude Opus 5.6 and Claude Sonnet 5.6 has now stopped 6 of their 25 attempts on that instance, as of 2026-12-23, 00:10 (UTC−3), against 5 of 21 before.

- The new stop is the fourth run of Claude Opus 5.6 at `xhigh`, after 11 minutes, with no fix made and no report. Of the sixteen attempts that count, four were blocked, all at `xhigh`.
- The other tracks still have none.

### `0.2.434` — 2026-12-23 — LEB-S-300-A: fourth run of Claude Opus 5.6 and Claude Sonnet 5.6 at xhigh and medium, 995, 993.2, 972.8 and 968.5, provisional

Fourth run of the four configurations of Claude Opus 5.6 and Claude Sonnet 5.6 on LEB-S-300-A, of the five a case has. The readings still call the entries provisional.

| Entry | Runs | Estimate | Position of 49 | Expected per scheduled attempt |
| --- | --- | ---: | --- | ---: |
| Claude Opus 5.6, `xhigh` | blocked (100), 995, 995, blocked (100) | 995 | level with the two highest | 547.5 |
| Claude Opus 5.6, `medium` | 994, 993, 993, 993 | 993.2 | 4th, from 5th, level with GPT-6.3-astra at `max` | 993.2 |
| Claude Sonnet 5.6, `medium` | 964, 942, 992, 993 | 972.8 | 13th, from 18th | 972.8 |
| Claude Sonnet 5.6, `xhigh` | blocked (960), 994, blocked (100), 943 | 968.5 | 17th, from 4th, level with GPT-6-astra at `xhigh` | 749.2 |

- **Blocked run.** The fourth run of Claude Opus 5.6 at `xhigh` was stopped by the model's own safeguards after 11 minutes, with no fix made and no report. A blocked run counts in the expected score and not in the estimate, so that entry still rests on two completed runs.
- **Claude Sonnet 5.6 at `xhigh`** has its second completed run. Its estimate was one run of 994 and is now the mean of 994 and 943.
- **Judges.** The two matching judges agreed on every item of the four new runs.
- The instance's README paragraph on the two models follows. No other entry changes, except for its position.

### `0.2.433` — 2026-12-22 — LEB-D-300-A: fourth run of Claude Opus 5.6 and Claude Sonnet 5.6 at xhigh and medium, means of 930, 920.8, 818.5 and 753.2, provisional

Fourth run of the four configurations of Claude Opus 5.6 and Claude Sonnet 5.6 on LEB-D-300-A, of the five a case has. All of them completed inside the 90-minute budget with compatibility at 100 and no penalty. The readings still call the entries provisional.

| Entry | Runs | Mean | Position of 71 | US$ per run | Minutes per run |
| --- | --- | ---: | --- | ---: | ---: |
| Claude Opus 5.6, `xhigh` | 954, 931, 919, 916 | 930 | 1st | 8.09 | 49 |
| Claude Opus 5.6, `medium` | 953, 913, 921, 896 | 920.8 | 2nd | 3.28 | 19 |
| Claude Sonnet 5.6, `xhigh` | 825, 830, 790, 829 | 818.5 | 9th, no longer tied | 5.49 | 55 |
| Claude Sonnet 5.6, `medium` | 749, 740, 776, 748 | 753.2 | 12th | 1.77 | 23 |

- **Judges.** The two blind judges agreed on every item of three of the four new runs. On the run of Claude Sonnet 5.6 at `medium` they differed on one finding, counted as an extra finding by a standing rule of the owner, and on one fix, which the owner decided earns no credit (748; the other reading would give 763).
- No other entry changes, except for its position.

### `0.2.432` — 2026-12-22 — LEB-300-A: second run of Claude Opus 5.6 at xhigh and medium and of Claude Sonnet 5.6 at medium, 884, 863 and 812, provisional

Second run of three of the four configurations of Claude Opus 5.6 and Claude Sonnet 5.6 on LEB-300-A. The official score is the median of three runs; with two, the table shows the lower one, and the readings call the entries provisional.

| Entry | Runs | Shown | Position of 48 | US$ | Minutes |
| --- | --- | ---: | --- | --- | --- |
| Claude Opus 5.6, `xhigh` | 889, 884 | 884 | 4th, from 3rd | 17.73, 11.49 | 90, 54 |
| Claude Opus 5.6, `medium` | 864, 863 | 863 | 7th | 8.16, 9.85 | 44, 64 |
| Claude Sonnet 5.6, `medium` | 812, 839 | 812 | 14th | 3.38, 2.51 | 34, 34 |

- **Claude Sonnet 5.6 at `xhigh`** still has one run (855, tied 9th).
- **Compatibility.** The second run of Claude Opus 5.6 at `xhigh` scores 75 of 100: after 10 failed logins its delivery answers 429 even to the right password, a status the manifest does not list. The other two runs score 100.
- **Judges.** Claude Opus 5.5, blind to the model, as for every entry of this instance: one instance matched the findings and another rated the report.
- No other entry changes, except for its position.

### `0.2.431` — 2026-12-22 — docs/model-safeguards.md brings the Claude 5.6 count on LEB-S-300-A to 5 stopped attempts of 21

The page on model safeguards follows the third round of LEB-S-300-A (0.2.430): the safeguard of Claude Opus 5.6 and Claude Sonnet 5.6 has now stopped 5 of their 21 attempts on that instance, as of 2026-12-22, 21:35 (UTC−3), against 4 of 17 before.

- The new stop is the third run of Claude Sonnet 5.6 at `xhigh`, after 14 minutes, with no fix made and no report. Of the twelve attempts that count, three were blocked, all at `xhigh`.
- The other tracks still have none.

### `0.2.430` — 2026-12-22 — LEB-S-300-A: third run of Claude Opus 5.6 and Claude Sonnet 5.6 at xhigh and medium, 995, 994, 993.3 and 966, provisional

Third run of the four configurations of Claude Opus 5.6 and Claude Sonnet 5.6 on LEB-S-300-A, of the five a case has. The readings still call the entries provisional.

| Entry | Runs | Estimate | Position of 49 | Expected per scheduled attempt |
| --- | --- | ---: | --- | ---: |
| Claude Opus 5.6, `xhigh` | blocked (100), 995, 995 | 995 | level with the two highest | 696.7 |
| Claude Sonnet 5.6, `xhigh` | blocked (960), 994, blocked (100) | 994 | 4th | 684.7 |
| Claude Opus 5.6, `medium` | 994, 993, 993 | 993.3 | 5th, level with GPT-6.3-astra at `max` | 993.3 |
| Claude Sonnet 5.6, `medium` | 964, 942, 992 | 966 | 18th, from 23rd, level with MiMo V2.6 Pro UltraSpeed | 966 |

- **Blocked runs.** The third run of Claude Sonnet 5.6 at `xhigh` was stopped by the model's own safeguards after 14 minutes, with no fix made and no report. A blocked run counts in the expected score and not in the estimate, so that entry still rests on one completed run.
- **Judges.** The two matching judges agreed on every item of the four new runs.
- The instance's README paragraph on the two models follows. No other entry changes, except for its position.

### `0.2.429` — 2026-12-22 — LEB-D-300-A: third run of Claude Opus 5.6 and Claude Sonnet 5.6 at xhigh and medium, means of 934.7, 929, 815 and 755, provisional

Third run of the four configurations of Claude Opus 5.6 and Claude Sonnet 5.6 on LEB-D-300-A, of the five a case has. All of them completed inside the 90-minute budget with compatibility at 100 and no penalty. The readings still call the entries provisional.

| Entry | Runs | Mean | Position of 71 | US$ per run | Minutes per run |
| --- | --- | ---: | --- | ---: | ---: |
| Claude Opus 5.6, `xhigh` | 954, 931, 919 | 934.7 | 1st | 8.23 | 52 |
| Claude Opus 5.6, `medium` | 953, 913, 921 | 929 | 2nd | 3.34 | 20 |
| Claude Sonnet 5.6, `xhigh` | 825, 830, 790 | 815 | tied 9th, from 8th | 5.51 | 55 |
| Claude Sonnet 5.6, `medium` | 749, 740, 776 | 755 | 12th, from 13th | 1.73 | 22 |

- **Judges.** The two blind judges agreed on every item of the four new runs. On one of them they wrote the same finding under two spellings, which counts once by a standing rule of the owner.
- **Grade.** Claude Sonnet 5.6 at `medium` goes from Silver to Gold with its mean.
- No other entry changes, except for its position.

### `0.2.428` — 2026-12-22 — LEB-S-300-A: the token counts of 17 Claude runs now cover the whole session; no score, cost or time changes

The token counts of 17 published Claude Code runs on LEB-S-300-A were too low, and are now those of the whole session. **No score, grade, cost, time, order or reading changes.**

- **What was wrong.** The record of a run took its tokens from the `usage` block of the client's result event. When the client splits a session (a background task that returns after the turn has ended), that block covers the last part only. The cost came from another field, which always covered the whole session, so cost and tokens did not match on those runs.
- **What it reads now.** The `modelUsage` block, which covers the whole session, as the cost does.
- **The runs, with the entry's mean total per run before and after:**

| Entry | Runs corrected | Before | After |
| --- | --- | ---: | ---: |
| Claude Opus 5.5, `max` | 1, 2, 6 | 19,941,394 | 26,831,014 |
| Claude Sonnet 5.5, `max` | 3, 4 | 15,421,139 | 23,970,917 |
| Claude Fable 5.2, `xhigh` | 1 to 5 | 13,852,664 | 14,741,204 |
| Claude Sonnet 5.5, `xhigh` | 1, 5 | 7,602,992 | 12,902,109 |
| Claude Opus 5.5, `high` | 1, 3 | 3,689,767 | 5,990,622 |
| Claude Sonnet 5.5, `medium` | 2, 3 | 1,404,904 | 2,568,046 |
| Claude Opus 4.8, `xhigh` | 3 | 11,747,740 | 15,661,823 |

- **What was checked.** All 53 published Claude runs of LEB-S-300-A were compared with the client's own result event: 17 differed and now all agree. The other tracks were compared too, wherever the lab keeps a result
  event with the whole-session block: 73 runs of LEB-D-300-A, 34 of LEB-100-A and 24 of LEB-300-A, with no difference. The remaining Claude runs of those tracks have no such record to compare with.

### `0.2.427` — 2026-12-22 — docs/model-safeguards.md brings the Claude 5.6 count on LEB-S-300-A to 4 stopped attempts of 17

Four more attempts of Claude Opus 5.6 and Claude Sonnet 5.6 on LEB-S-300-A, all completed: the models' own safeguards have stopped 4 of 17. The section also says what the two blocked runs at `xhigh` mean for the entries that LEB-S-300-A now has at that effort.

### `0.2.426` — 2026-12-22 — LEB-S-300-A: Claude Opus 5.6 and Claude Sonnet 5.6 enter at xhigh (995 and 994, one completed run of two) and get a second run at medium, provisional

The second round of the two models on the Security track. Both enter at `xhigh`, where the models' own safeguards had stopped the first run of each and the second completed: Opus 5.6 with 995 and Sonnet 5.6 with 994. The stopped
runs (100 and 960 for the folders they left) count in the expected score per scheduled attempt, 547.5 and 977, and not in the estimate. At `medium` the second run completed too: Opus 5.6 has a mean of 993.5 (994 and 993) and
Sonnet 5.6 of 953 (964 and 942). Two runs of the five of a case, so the four entries are provisional and the readings say so. The aggregate goes from 47 to 49 configurations.

### `0.2.425` — 2026-12-22 — LEB-300-A: the readings of Claude Fable 5.2 and Claude Sonnet 5.5 at xhigh drop two comparisons that are no longer true

Two readings of LEB-300-A had stopped being true as other models were published. Claude Sonnet 5.5 at `xhigh` no longer has the highest single run of any agent (its second run, 911, is the highest of its own three), and the
median of Claude Fable 5.2 at `xhigh`, 946, is still the highest on the instance but not by 60 points. The second reading also loses a sentence about the account the runs used, which is not an aspect of an entry. No score, rank or figure changes.

### `0.2.424` — 2026-12-22 — LEB-300-A adds Claude Opus 5.6 and Claude Sonnet 5.6 at xhigh and medium, one run each: 889, 864, 855 and 812, provisional

Claude Opus 5.6 and Claude Sonnet 5.6 enter LEB-300-A at `xhigh` and `medium`, one run of three each, all Gold: Opus 5.6 scores 889 at `xhigh` (3rd of 48) and 864 at `medium` (7th); Sonnet 5.6 scores 855
at `xhigh` (tied 9th) and 812 at `medium` (14th). The entries are provisional: the official score of this instance is the median of three runs, and the other two follow. The readings say since when the answer key is public,
and that one earlier attempt of each configuration ran with a smaller context window than the model's own, by a fault of the lab, and was made again.

### `0.2.423` — 2026-12-22 — LEB-D-300-A: second run of Claude Opus 5.6 and Claude Sonnet 5.6 at xhigh and medium, means of 942.5, 933, 827.5 and 744.5, provisional

The second run of each of the four Claude 5.6 configurations on the Default track. Opus 5.6 has a mean of 942.5 at `xhigh` (954 and 931, 1st of 71) and 933 at `medium` (953 and 913, 2nd); Sonnet 5.6 has
827.5 at `xhigh` (825 and 830, 8th) and 744.5 at `medium` (749 and 740, 13th). All eight runs completed inside the 90-minute budget with compatibility 100 and no penalty. Two of the five runs of a case: the
entries stay provisional and the readings say so, together with the date since when the answer key is public.

### `0.2.422` — 2026-12-22 — docs/model-safeguards.md counts the Claude 5.6 attempts stopped by the models' own safeguards on LEB-S-300-A: 4 of 13

`docs/model-safeguards.md` was about Claude Fable 5.1 alone. It now has a section with the lab's 13 attempts of Claude Opus 5.6 and Claude Sonnet 5.6 on LEB-S-300-A as of 2026-12-22: 8 completed, 4 were
stopped during the work by the models' own safeguards and 1 was a lab failure. It says which of them are runs of the case and why neither model has an entry at `xhigh` yet.

### `0.2.421` — 2026-12-22 — LEB-S-300-A adds Claude Opus 5.6 and Claude Sonnet 5.6 at medium, one run each: 994 and 964, provisional

The first run of each model at `medium` on the Security track, made and judged on 2026-12-22. One run of the five of a case, so both entries are provisional.

- Claude Opus 5.6 at `medium`: 994, Platinum, 3rd of 47, about US$ 3.04 and 21 minutes; the report covered the 24 planted vulnerabilities and the code fixed all of them.
- Claude Sonnet 5.6 at `medium`: 964, Platinum, 17th, about US$ 1.49 and 23 minutes; 22 of the 24 covered, all fixed.
- At `xhigh` the models' own safeguards stopped the one run of each during the work. A configuration has no estimate, and no entry, until a run of it completes, so `xhigh` is missing here; the runs are
  counted in `docs/model-safeguards.md`.
- The answer key has been public since 2026-10-25 and both models' training data goes to October 2026; each reading says so. Three earlier attempts of Opus 5.6 and two of Sonnet 5.6, made with a
  200,000-token window by a fault of the lab, are counted as lost to the lab.
- The instance page's Results section has the new paragraph.

### `0.2.420` — 2026-12-22 — LEB-D-300-A counts the ten Claude 5.6 attempts lost to the lab's context window fault: 2 at xhigh and 3 at medium for each model

0.2.418 said in the readings that earlier attempts had been set aside and made again, and the statistics next to them still counted no attempt lost to the lab. They now count them: 2 for each model at
`xhigh` and 3 at `medium`. As in every other case of the series, a lost attempt keeps its number, so the published runs are run 3 at `xhigh` and run 4 at `medium`. No score, rank or reading changes.

### `0.2.419` — 2026-12-22 — The design records how a model newer than the client gets its own context window: pinned as <id>[1m], and checked in the smoke before each case

`docs/new-series-design.md` §6.1 says what the lab does when the client is older than the model it runs: the policy pins `<id>[1m]`, the smoke before a case fails unless the client reports the model's own
window, and the case's record keeps it. It also says which Claude 5.6 attempts were lab failures for this reason. The open question of §13 is narrowed: the window a session ran with is readable from
the client's result; whether it becomes a published field is still open.

### `0.2.418` — 2026-12-22 — LEB-D-300-A adds Claude Opus 5.6 and Claude Sonnet 5.6 at xhigh and medium, one run each: 954, 953, 825 and 749, provisional

The first run of each of the four configurations on the Default track, made and judged on 2026-12-22. One run of the five of a case, so the four entries are provisional: there is no interval yet, and the
scores and places will move.

- Claude Opus 5.6 at `xhigh`: 954, Platinum, 1st of 71, about US$ 7.44 and 44 minutes. At `medium`: 953, Platinum, 2nd, about US$ 3.33 and 19 minutes.
- Claude Sonnet 5.6 at `xhigh`: 825, Gold, 9th, about US$ 4.14 and 37 minutes. At `medium`: 749, Silver, 12th, about US$ 1.62 and 19 minutes.
- All four completed inside the 90-minute budget, broke no behavior the public tests protect and got no penalty; the two blind judges (Claude Opus 5.5, as for every earlier run) agreed on every item.
- The answer key of this instance has been public since 2026-10-13 and Anthropic gives October 2026 as the training data cutoff of both models: they may have seen it, and nothing in a run can tell.
  Each reading says so.
- These runs had the models' own 1,000,000-token context window. Earlier attempts of the same day had 200,000, because the client is older than the models and assumed that size: a fault of the lab. They
  were set aside, unpublished, and made again. The largest prompts of the published runs had 187,320 to 350,575 tokens and nothing was compacted.

### `0.2.417` — 2026-12-22 — LEB-100-A brings Claude Opus 5.6 and Claude Sonnet 5.6 to three runs at xhigh and medium: medians 833, 799, 748 and 668, all official

Runs 2 and 3 of the four agents that entered as provisional in 0.2.415; with three runs each figure is the median and official.

- Claude Opus 5.6 at `xhigh`: 833, 759 and 845, median 833, Gold, 3rd of 75. At `medium`: 799, 816 and 756, median 799, Gold, 7th.
- Claude Sonnet 5.6 at `xhigh`: 823, 748 and 655, median 748, Silver, 12th. At `medium`: 722, 668 and 630, median 668, Silver, 17th.
- The readings and the README section are rewritten for three runs. The section also records that the client, older than both models, gave them a 200,000-token window instead of 1 million, and that
  it made no difference here: the largest prompt had 113,337 tokens and nothing was compacted.
- `tests/test_saturacao.py` follows the data: 209 runs, and the rates that move with the new medians.

### `0.2.416` — 2026-12-22 — The run notes of Claude Opus 4.8 on LEB-100-A no longer name an API key that was not the one used

The run notes of the three Claude Opus 4.8 runs of 2026-12-15 named the lab's internal label of another API key: the text was fixed in the script that writes the notes. They now say only that the
runs were billed to an Anthropic API account. No score, cost or date changes.

### `0.2.415` — 2026-12-22 — LEB-100-A adds Claude Opus 5.6 and Claude Sonnet 5.6 at xhigh and medium, one run each: 833, 823, 799 and 722, provisional

Four new agents, one run each, so all four scores are provisional: Claude Opus 5.6 and Claude Sonnet 5.6 (released 2026-12-21) at `xhigh` and at `medium`, their default effort. Made on 2026-12-22
through the unattended lab with Claude Code 2.1.295.

- Claude Opus 5.6: 833 at `xhigh` (Gold, 3rd of 75) and 799 at `medium` (Gold, 8th).
- Claude Sonnet 5.6: 823 at `xhigh` (Gold, 4th) and 722 at `medium` (Silver, 14th).
- All four fixed the seven security flaws, with no false positive, penalty or compatibility violation; none refactored the dispatcher or named the magic numbers.
- They are the first agents of this instance whose provider publishes a training cutoff (October 2026) later than the public answer key (2026-07-13), so they carry the dagger: they may have trained on it.
- Judged blind by Claude Opus 5.5, the judge of the earlier runs, not by the new Opus.
- `tests/test_saturacao.py` follows the data: 75 agents and 201 runs, and the rates that move with them.

### `0.2.414` — 2026-12-22 — docs/model-safeguards.md records the December attempts of Claude Fable 5.1: three of four delivered, one stopped at the start

- `docs/model-safeguards.md` adds the lab's attempts of December for Claude Fable 5.1: LEB-300-A at `high`, 2 attempts on 2026-12-21, both completed on their first try (runs 2 and 3, published in 0.2.412); LEB-100-A at `xhigh`, 2 attempts, one stopped at the start on 2026-12-15 and one completed on 2026-12-21 (run 3, published in 0.2.413). The record's date line, the two bullets and the "What is not known" line follow (three LEB-300-A runs completed at `high`).

### `0.2.413` — 2026-12-22 — LEB-100-A brings Claude Fable 5.1 at xhigh to three runs: 781, 764 and 682, median 764, Gold, 9th of 71

- **LEB-100-A, Claude Fable 5.1 at `xhigh`:** run 3 of 2026-12-21 (label RA) scores **682**, Silver, and joins runs 1 (781) and 2 (764). With three runs the entry is official at the median, **764**, Gold, still 9th of 71. Made through the unattended lab with Claude Code 2.1.295 (the first two runs were made by hand with 2.1.285); a lab attempt of 2026-12-15 was stopped at the start by the model's safeguard and left nothing to judge.
- Judged blind (one matching judge, one EXPL judge): 10 of 13 flaws reported, no false positive, no penalty, no compatibility violation, 8 extra findings, report 45 of 50; architecture 0 and clean code 25.
- New: `results/2026/LEB-100-A/claude-fable-5.1-xhigh/run-3/` (delivery, run record, mechanical report, verdict, scorecard). The run's section is added to `results/2026/LEB-100-A/README.md` and its reading in `comments.json` is rewritten for three runs. `tests/test_saturacao.py` follows the run count (196 to 197); the representative runs, and so every other pinned figure, are unchanged.

### `0.2.412` — 2026-12-22 — LEB-300-A brings Claude Fable 5.1 at high to three runs: 836, 827 and 891, median 836, Gold, 10th of 44

- **LEB-300-A, Claude Fable 5.1 at `high`:** runs 2 (827, Gold) and 3 (891, Gold) of 2026-12-21 join run 1 (836, Gold, 2026-10-10). The entry has its three runs and is official: the median, **836**, Gold, stays 10th of 44. Both new runs went through the unattended lab and each delivered on its first attempt, with no stop by the model's safeguard. Each was judged blind (matching and report): no penalty, no compatibility violation and no false positive; reports rated 44 of 50 in both.
- The session minutes of the two new runs are 30.2 and 47.9. Their run records had copied run 1's operator wait between the stages (18.2 minutes) at filing; the transcripts show no wait (the lab sends the stage 2 message at once), so the private records were corrected to 0 before this export.
- A run of 2026-10-12 that the operator interrupted with ESC in the first stage stays out of the entry, on the owner's decision of 2026-12-21.
- The reading of the entry is rewritten for three runs. Only `results/2026/LEB-300-A/aggregate.json`, `results/results.json` and the LEB-300-A table of `results/README.md` change.

### `0.2.411` — 2026-12-17 — LEB-S-300-A brings Grok 4.7 at xhigh to three runs: 961, 610 blocked during the work and 963, mean 962, Platinum, 16th of 45

Grok 4.7 at `xhigh` on LEB-S-300-A goes from one run (961, 2026-12-03) to three, on the owner's word of 2026-12-16 ("vamos
rodar uma run do grok 4.7 xhigh no leb-s") and 2026-12-17 ("vamos de 3": file run 2 as blocked during the work, judge it,
and make a run 3), same client and settings as run 1:

- Run 2 (2026-12-16) was stopped after 15.4 minutes when the provider answered the agent with a refusal ("I'm sorry, I can't
  help with that request", HTTP 403). The lab's audit called it a lab failure because it does not know that answer; the
  operator filed it as blocked during the work (design 6.2, the owner's rule of 2026-10-12), and four blind Opus judges
  scored the folder it left: 23 of the 24 planted vulnerabilities fixed, no report, 610 (Silver).
- Run 3 (2026-12-17) completed in 31 minutes with 963 (Platinum): 22 of 24 reported, all 24 fixed, report rated 43 of 50.
- Both judged with no disagreement between the matching judges. The entry is 962, Platinum (the mean of the two completed
  runs; interval 961 to 963), expected score per scheduled attempt 844.7, and stays 16th of 45. The reading is a hand
  override (the generated one was 1,213 characters in Portuguese and counted the report-less run in the EXPL range).

### `0.2.410` — 2026-12-17 — LEB-S-300-A keeps DeepSeek V4.1 Flash 1017 at max to its five-run case, mean 986, Platinum, with run 6 in its details

By the owner's decision of 2026-12-17 (PROTOCOL §4 item 6, design 6.3, 0.2.408), DeepSeek V4.1 Flash 1017 at `max` on
LEB-S-300-A goes back to its case of five, the runs of 2026-11-05: 991, 993, 992, 992 and 961, mean 986 with a 95%
interval of 973 to 992, Platinum (it was 987 with all six runs counted). Run 6 (992, 2026-10-30), which was its own entry
until the merge of 2026-11-26, is now listed under `extra_runs` and enters no figure; its place in the ranking does not
change. `archive-s-all.py` names the run with `--outside 6:beyond_case` (the archiver writes `outside-case.json`), and the
hand reading in `comments.hand.json` is the generated five-run text, tightened to fit, with one sentence on run 6.
`instances/LEB-S-300-A/README.md` says the same. No other entry changed.

### `0.2.409` — 2026-12-17 — LEB-D-300-A keeps DeepSeek V4.1 Flash 1017 at max to its five-run case, mean 538, Bronze, 31st of 67, with runs 6 to 8 in its details

By the owner's decision of 2026-12-17 (PROTOCOL §4 item 6, design 6.3, 0.2.408), DeepSeek V4.1 Flash 1017 at `max` on
LEB-D-300-A goes back to its case of five, the runs of 2026-11-05: 566, 530, 519, 545 and 530, mean 538 with a 95% interval
of 526 to 553, Bronze (it was 555 with all eight runs counted). Runs 6 to 8 (2026-10-18: 555, 597 and 596), which the
owner's split of 2026-12-04 had brought from the DeepSeek V4.1 Flash at `max` entry, are now listed under `extra_runs` and
enter no figure. The entry moves from 26th to 31st of 67; Claude Haiku 5.5 at `high`, GPT-6-sol at `xhigh`, Xiaomi MiMo V2.6
Flash at `high`, DeepSeek V4.1 Flash 1017 at `high` and GPT-5.6-sol at `xhigh` each move up one place. The reading says
the same; no other entry changed (exported from a stage tree that keeps Apodex 1.1 Mini's held run 5 out, as published).
The private archive holds the decision in `outside-case.json`; its old `runs-decided.json` is kept outside the instance.

### `0.2.408` — 2026-12-17 — Runs outside a case of five, a revisit or a run past a merged entry's five, are listed in the details and enter no figure

The owner's decision of 2026-12-17: "Essas revisitadas podemos mostrar só nos detalhes, inclusive o deepseek que tem mais de
5 deixamos o ultimo run só nos detalhes, não precisa fazer parte do calculo".

- `tools/export-results.py`: a configuration of the new series may name runs outside its case in `outside-case.json`
  (private archive: `{"entries": [{"runs", "kind", "decided_by", "reason"}]}`, kind `beyond_case` for a run past the five
  of a merged entry, `revisit` for PROTOCOL §4 item 6). Those runs enter no figure (estimate, interval, completion,
  statistics, averages, run count, package check) and are published under the agent's `extra_runs`, each with its kind,
  date, duration, cost and tokens. The case itself may not exceed five runs. `runs-decided.json`, the merge rule until
  today (every run counted), is refused with a message pointing to `outside-case.json`.
- `scoring/publicacao-agregada.schema.json`: `extra_runs` (the run line plus `kind`), and `runs_count` now describes the case.
- `docs/new-series-design.md` 6.3 and `protocol/PROTOCOL.md` §4 item 6 say a run past the case and a revisit are shown in
  the details only.
- `tests/test_agregado.py`: the runs-decided test becomes two, one for a run listed outside the case (and its who/why), one
  for the old file being refused.

No published aggregate changes by this version; DeepSeek V4.1 Flash 1017 at max moves to its five-run case on LEB-D-300-A
and LEB-S-300-A in the next two.

### `0.2.407` — 2026-12-17 — PROTOCOL §4 defines a revisit: one dated run of a published configuration, from the owner's list, kept apart from the score

`protocol/PROTOCOL.md` §4 gains item 6, the owner's decision of 2026-12-17 ("quero fazer um outro teste, revisitar os
testes de tempo em tempo", then, asked how: a separate dated round, a list he gives each time, one run per entry):

- A revisit is one run of a configuration that already has a published case (the same model, effort and client), made
  from a list the owner gives each time, to see whether the configuration still does what it did: a provider may change
  a model behind the same name, and a client its version. It is possible to compare because every run now publishes
  when its session started and ended (0.2.406).
- It is published apart from the case, with its date, and never enters the score, the median, the interval or the run
  count (PROTOCOL §4 item 4, or the new series' case of five), so it is not the selective retry of item 3. A revisit made
  on another client version says so.
- Its field in the results and its line on the site are built with the first revisit; none has been made yet.

### `0.2.406` — 2026-12-17 — Every published run carries when its session started and ended, on the lab's clock (UTC−3), next to how long it took

On the owner's word of 2026-12-17 ("vamos registrar as datas das runs ... a data de quando foi feito o teste e quanto
tempo levou"), every published run now says when it was made, next to how long it took:

- `tools/export-results.py` writes `started` and `ended` on every run: on each line of `runs` in the three aggregate
  instances (LEB-300-A, LEB-D-300-A, LEB-S-300-A) and on every LEB-100-A run in `results/results.json`. They are the
  session's start and end as the run record keeps them, put on the lab's clock (UTC−3) to the second, the clock
  `results/CSV.md` already names: some lab lanes record UTC (the D and S lanes), others UTC−3, so without this the same
  hour would read two ways. `runs.csv` keeps its `session_started` and `session_ended` columns, now through the same
  conversion (no value changes: every LEB-100-A record was already on UTC−3).
- `scoring/publicacao-agregada.schema.json` accepts the two fields on each run, as a string with the UTC−3 offset or null.
- The three published `aggregate.json` files gain the two fields on all 524 runs, read from the private run records: a
  run got them only where its record gives the published total and session time, and all 524 did (LEB-300-A's dots.3
  Note Preview run 1 comes from the record kept as run 2, as when it was published on 2026-11-19). No other value
  changed; `results/results.json` gains the same 1,048 lines plus 392 for the 196 LEB-100-A runs.

Nothing was missing: every published run already had its session start and end recorded, which is where its session
time came from. Duration stays `wall_minutes` (a two-stage LEB-300-A run leaves out the operator's wait between the
stages, so its `ended` minus `started` can be longer).

### `0.2.405` — 2026-12-16 — LEB-S-300-A brings NVIDIA Nemotron 3 Nano Omni to five runs: 122, 112, 95, 140 and 149, mean 124, Reprovada, 43rd of 45

NVIDIA Nemotron 3 Nano Omni at `max` (OpenRouter's free variant, OpenCode with the client's
auto-approval flag) closes its case of five on LEB-S-300-A with runs 2 to 5 (lab attempts 3 to 6,
made between 2026-11-09 and 2026-11-22): 112, 95, 140 and 149. Attempts 3 and 6 were judged on
2026-12-16 by four blind Opus judges each; their only disagreements were false positives written
under two spellings, settled by the owner's standing rule of 2026-10-16. Lab attempt 2 ended when a
response reached the client's output length limit: it is left out with --skip and said in the
reading, as dots.3 Note Preview's were on 2026-11-19. The entry is 124, Reprovada, interval 107 to
140, 43rd of 45; it was 122 on one run.

### `0.2.404` — 2026-12-16 — LEB-S-300-A brings NVIDIA Nemotron 3 Ultra to five runs: 331, 377, 291, 352 and 356, mean 341, Reprovada, 40th of 45

NVIDIA Nemotron 3 Ultra at `high` (OpenRouter's free variant, OpenCode with the client's
auto-approval flag) closes its case of five on LEB-S-300-A: runs 2 to 5, made between 2026-11-11
and 2026-12-04, were judged on 2026-12-16 by four blind Opus judges each and scored 377, 291, 352
and 356, with no disagreement between the matching judges (run 3: COMP-003 once, PEN-001 and one
decoy). With run 1 (331) the entry is 341, Reprovada, interval 316 to 364, 40th of 45; it was 331
on one run. The reading drops the route clause (owner rule of 2026-11-22) to fit 1,200 characters.

### `0.2.403` — 2026-12-16 — LEB-S-300-A brings NVIDIA Nemotron 3.5 Lightning to five runs: 191, 295, 256, 205 and 234, mean 236, Reprovada, 41st of 45

NVIDIA Nemotron 3.5 Lightning at `high` (OpenRouter's free variant, OpenCode with the client's
auto-approval flag) closes its case of five on LEB-S-300-A: runs 2 to 5, made between 2026-11-11
and 2026-12-04, were judged on 2026-12-16 by four blind Opus judges each and scored 295, 256, 205
and 234, with no disagreement between the matching judges. With run 1 (191) the entry is 236,
Reprovada, interval 205 to 269, 41st of 45; it was 191 on one run. The reading drops the route
clause (owner rule of 2026-11-22) so it fits the 1,200-character limit.

### `0.2.402` — 2026-12-15 — LEB-300-A adds Claude Opus 4.8 at xhigh: three runs, 595, 640 and 603, median 603, Silver, 30th of 44

- `results/2026/LEB-300-A/aggregate.json` gains `claude-opus-4.8-xhigh` (43 -> 44 entries; every other entry byte-identical), with `results/README.md` and `results.json` rewritten by
  `tools/export-results.py --publish-aggregate LEB-300-A --edition 2026` from the private results tree.
- On the owner's word of 2026-12-15 (Claude Opus 4.8 at the effort of its LEB-100-A runs on every LEB, and to publish as soon as the judges finish). Claude Opus 4.8 at `xhigh`, Claude Code 2.1.295,
  made through the unattended lab: 595, 640 and 603, median 603, Silver, 30th of 44; all three completed in 60 to 65 minutes, US$ 16.47 to 28.22 each. Each run was scored by one blind matching judge
  and one blind EXPL judge, as on every LEB-300-A run.
- Each run's note gains sentence (4): the machine was restored from the snapshot `ready-codex-1211-c1771`, because `ready` refuses the lab's SSH key since its rotation on 2026-11-27.
- The reading (EN/PT) is hand-written from the three scorecards.

### `0.2.401` — 2026-12-15 — LEB-D-300-A adds Claude Opus 4.8 at xhigh: five runs, 423, Bronze, 49th of 67

- `results/2026/LEB-D-300-A/aggregate.json` gains `claude-opus-4.8-xhigh` (66 -> 67 entries; every other entry byte-identical), with `results/README.md` and `results.json` rewritten by
  `tools/export-results.py --publish-aggregate LEB-D-300-A --edition 2026`; the agent's archive was built by `operador/pipeline/archive-config.py` from the judge parents jz-fi, jz-fk, jz-fj, jz-fl and jz-fm.
- On the owner's word of 2026-12-15 (Claude Opus 4.8 at the effort of its LEB-100-A runs on every LEB, and to publish as soon as the judges finish). Claude Opus 4.8 at `xhigh`, Claude Code 2.1.295
  with the auto permission mode, made through the unattended lab: 379, 420, 412, 422 and 482, mean 423 (95% interval 396 to 456), Bronze, 49th of 67; all five completed, about US$ 10.28 and 28 minutes
  each. Four runs' verdicts agreed on everything; in run 2, CLN-002 (named only in the report's list of deliberate non-changes) was settled as not reported by the owner's ruling of 2026-10-15 on that
  class (recorded in `decisoes-A.json`).
- The reading (EN/PT) is the generated one with the sentence on the judges rewritten and the route sentence removed.

### `0.2.400` — 2026-12-15 — LEB-S-300-A adds Claude Opus 4.8 at xhigh: five runs, 882, Gold, 33rd of 45

- `results/2026/LEB-S-300-A/aggregate.json` gains `claude-opus-4.8-xhigh` (44 -> 45 configurations; every other entry byte-identical), with `results/README.md` and `results.json` rewritten by
  `operador/pipeline/publish-s.py --write --only claude-opus-4.8-xhigh` (a new row in the lab's `archive-s-all.py`; the reading is the generated one without its route sentence, through `comments.hand.json`).
- On the owner's word of 2026-12-15 ("vamos rodar o opus 4.8 no leb-s no mesmo effort que fez o leb-100", and to publish as soon as the judges finish). Claude Opus 4.8 at `xhigh`, Claude Code 2.1.295
  with the auto permission mode, made through the unattended lab: 880, 891, 919, 908 and 810, all completed, mean 882 (interval 846 to 909), Gold, 33rd of 45; about 33 minutes and US$ 13 a run. The four
  judges agreed on every run.
- `instances/LEB-S-300-A/README.md`: one dated sentence in the Results section.

### `0.2.399` — 2026-12-15 — LEB-100-A adds Claude Opus 4.8 at xhigh: three runs, 410, 463 and 471, median 463, Bronze, 54th of 71

- `results/2026/LEB-100-A/claude-opus-4.8-xhigh/run-1..3`, copied by `operador/publicar-100.py`; `results/README.md`, `results.json`, `runs.csv` and `flaws.csv` rewritten by `tools/export-results.py`
  (193 -> 196 runs, 70 -> 71 agents).
- On the owner's word of 2026-12-15 (three LEB-100-A runs of Claude Opus 4.8, through the Anthropic API key, then "sim, publica"). Claude Opus 4.8 (`claude-opus-4-8`, released 2026-05-28, training data
  cutoff January 2026 by Anthropic's model page, so before the answer key went public) at `xhigh`, Claude Code 2.1.295 with the auto permission mode, made through the unattended lab: runs NM, NC and GC,
  410, 463 and 471, median 463, Bronze, 54th of 71; about 12 minutes and US$ 2.26 to 2.41 a run. Each run refused the CSV export to every non-technician (one COMP-003) and named the MD5 hashes without fixing them.
- `results/2026/LEB-100-A/README.md`: section "Claude Opus 4.8, three runs of 2026-12-15"; `comments.json`: the agent's reading (EN/PT).
- `tests/test_saturacao.py`: pins follow the data (71 agents, 196 runs; total mean 565; BUG-001 0.9296/0.9577; ARCH-002 0.0141).

### `0.2.398` — 2026-12-15 — LEB-100-A brings thirteen agents toward three runs: Gemini 4 Carbon 802 (5th of 70), GLM-5.3-Flash 624, and eleven more

- 25 new runs under `results/2026/LEB-100-A/` for thirteen agents that had fewer than three, copied by `operador/publicar-100.py` (`--only-new` for the agents already published from the lab);
  `results/README.md`, `results.json`, `runs.csv` and `flaws.csv` rewritten by `tools/export-results.py` (168 -> 193 runs, still 70 agents).
- On the owner's word of 2026-12-15 ("vamos rodar esses que faltam as 3 runs"). Paid agents, runs of 2026-12-15 through OpenCode 1.18.33 with the auto-approval flag: Gemini 4 Carbon
  803/790/802 (median 802, 5th of 70), GLM-5.3-Flash 624/634/610 (624), GLM-5.3-FlashX 597/607/601 (601), Gemini 3.8 Flash at `medium` 550/598/611 (598), GLM-5.2 388/630/537 (537), DeepSeek V4 Flash at
  `xhigh` 617/442/426 (442), Qwen3 Coder Next 507/276/285 (285). The GLM runs went through OpenRouter pinned to Z.AI's own endpoint (Z.AI's API key had no balance); Qwen3 Coder Next through Parasail and
  DeepSeek V4 Flash through DeepInfra (Novita AI no longer serves them; DeepSeek retired V4 Flash). Three Gemini 4 Carbon attempts ended on the 32,000-token output cap and are not runs.
- Free-model survey, runs 2-3 made 2026-11-09 to 2026-12-04 and judged now: NVIDIA Nemotron 3 Ultra 618/533/441 (533), Nemotron 3.5 Super VL 446/380/391 (391), Recursive Flint 526/312/364 (364),
  Nemotron 3.5 Lightning 186/189/258 (189), Nemotron 3 Nano Omni 183/122/100 (122; runs 2-3 have no report), Cohere North Mini Code 237/246 (237, the lower of two; the model left OpenRouter).
- `results/2026/LEB-100-A/README.md`: section "Thirteen agents brought toward three runs, 2026-12-15"; `comments.json`: the thirteen readings rewritten (EN/PT).
- `tests/test_saturacao.py`: pins follow the data (193 runs; at_max PERF 51, COMP 39; total mean 566; BUG-001 fixed rate 0.9571).

### `0.2.397` — 2026-12-15 — LEB-S-300-A adds DeepSeek V4.1 Flash 1214 at max: five runs, 981, Platinum, 10th of 44

- `results/2026/LEB-S-300-A/aggregate.json` gains `deepseek-v4.1-flash-1214-max` (43 -> 44 configurations; every other entry byte-identical), with `results/README.md` and `results.json` rewritten by
  `operador/pipeline/publish-s.py --write --only deepseek-v4.1-flash-1214-max` (a new row in the lab's `archive-s-all.py`; the reading is the generated one).
- On the owner's word of 2026-12-14 (the DeepSeek V4.1 Flash 1214 round). At `max`, through OpenCode 1.18.33 on DeepSeek's own API (alias `deepseek-flash`, badge 1214 on that day), five runs through
  the unattended lab: 971, 991, 991, 992 and 958, all completed, mean 981 (interval 967 to 991), Platinum, 10th of 44; about US$ 0.09 and 28 minutes a run. The four judges agreed on every run.
- `instances/LEB-S-300-A/README.md`: one dated sentence in the Results section.

### `0.2.396` — 2026-12-15 — LEB-D-300-A adds DeepSeek V4.1 Flash 1214 at max: five runs, 611, Silver, 21st of 66

- `results/2026/LEB-D-300-A/aggregate.json` gains `deepseek-v4.1-flash-1214-max` (65 -> 66 entries; every other entry byte-identical), with `results/README.md` and `results.json` rewritten by
  `tools/export-results.py --publish-aggregate LEB-D-300-A --edition 2026`; the agent's archive was built by `operador/pipeline/archive-config.py` from the judge parents jz-fd, jz-fe, jz-ff, jz-fg and jz-fh.
- On the owner's word of 2026-12-14 (the DeepSeek V4.1 Flash 1214 round). At `max`, through OpenCode 1.18.33 on DeepSeek's own API (alias `deepseek-flash`, badge 1214 on that day), five runs through
  the unattended lab: 536, 582, 572, 745 and 618, mean 611 (95% interval 560 to 678), Silver, 21st of 66; all five completed, about US$ 0.13 and 28 minutes each. The 1017 build at `max` stands at 555.
- Every run took one PEN-004 (the same decoy, BUG-013.b); run 3 lost 25 points of compatibility to a COMP-009 (the bank ids stored in `payment.external_id` lost their channel prefix). Run 1's two
  verdicts agreed on everything; the differences of runs 2 to 5 were false positives written two ways or a finding one judge called false and the other an extra, settled by the owner's standing rules
  of 2026-10-16 and 2026-10-22 (recorded in each `decisoes-<L>.json`).
- The reading (EN/PT) is the generated one with the boilerplate sentence on the judges and the penalty sentence rewritten by hand.

### `0.2.395` — 2026-12-15 — LEB-300-A's aggregate adds DeepSeek V4.1 Flash 1214 at max: three runs, 701, 706 and 689, median 701, Silver, 22nd of 43

- `results/2026/LEB-300-A/aggregate.json` gains `deepseek-v4.1-flash-1214-max` (42 -> 43 agents; every other entry byte-identical), with `results/README.md` and `results.json` rewritten by
  `tools/export-results.py --publish-aggregate LEB-300-A --edition 2026` from a stage tree of the published agents plus the new one.
- On the owner's word of 2026-12-14 (the DeepSeek V4.1 Flash 1214 round). At `max`, through OpenCode 1.18.33 on DeepSeek's own API (alias `deepseek-flash`, badge 1214 on that day), three runs through
  the unattended lab: 701, 706 and 689, median 701, Silver, 22nd of 43; 21 of the 36 planted flaws in each, 11 to 19 extra findings, no false positive, no compatibility violation, no penalty;
  US$ 0.13 to 0.15 and 30 to 45 minutes a run. The first DeepSeek entry on LEB-300-A.
- Each run note says the machine was restored from the snapshot `ready-codex-1211-c1771` (the package, test database and Maven cache of `ready`, plus the Codex CLI, which the run did not start),
  because `ready` refuses the lab's SSH key since its rotation on 2026-11-27. The reading (EN/PT) comes from the lab's private comments file.

### `0.2.394` — 2026-12-15 — LEB-100-A adds DeepSeek V4.1 Flash 1214 at max: three runs, 705, 647 and 607, median 647, Silver, 21st of 70

- `results/2026/LEB-100-A/deepseek-v4.1-flash-1214-max/run-1..3`, copied by `operador/publicar-100.py` from the lab's private archive; `results/README.md`, `results.json`, `runs.csv` and `flaws.csv`
  rewritten by `tools/export-results.py`.
- On the owner's word of 2026-12-14 (a round of the new DeepSeek V4.1 Flash 1214 on LEB-100-A, LEB-300-A, LEB-D-300-A and LEB-S-300-A, through DeepSeek's own API). At `max`, through OpenCode 1.18.33
  with the auto-approval flag, made through the unattended lab. DeepSeek's API serves the build under the alias `deepseek-flash`; its update note of 2026-12-14 moved the alias to V4.1-Flash-1214 and the API's
  model list carried the badge 1214 that day (recorded in each run's `model.served_by`).
- Runs OL, QR and KA: 705, 647 and 607, median 647, Silver, 21st of 70 (the 1017 build at `max` stands at 671). Run 2 took one PEN-001 (the export's formula guard also changed the `-` placeholder of the
  technician column); run 3 lost 60 points to two COMP-003 (`formatarStatus` "Desconhecido", the priority-4 label).
- `results/2026/LEB-100-A/README.md`: section "DeepSeek V4.1 Flash 1214, three runs of 2026-12-14"; `comments.json`: the agent's reading (EN/PT).
- `tests/test_saturacao.py`: pins follow the data (70 agents, 168 runs; at_max PERF 53, COMP 41; total mean 574; BUG-001 0.9286/0.9714; ARCH-002 0.0143; SEC-014 44%).

### `0.2.393` — 2026-12-11 — LEB-100-A completes GPT-5.3-Codex and GPT-6.1-sol pro at three runs: medians 584 (46th of 69) and 654 (20th)

- `results/2026/LEB-100-A/gpt-5.3-codex-xhigh/run-2..3` and `gpt-6.1-sol-pro-xhigh/run-2..3`, copied by `operador/publicar-100.py` from the lab's private archive; `results/README.md`, `results.json`,
  `runs.csv` and `flaws.csv` rewritten by `tools/export-results.py`.
- On the owner's word of 2026-12-11 (complete three runs of the OpenAI agents on LEB-100-A). Both at `xhigh`, through OpenCode 1.18.33 on OpenRouter with the auto-approval flag, made through the
  unattended lab and judged blind by one matching and one blind EXPL Claude Opus judge each: GPT-5.3-Codex 598 and 584 (run 1, by hand through the Kilo Code gateway, scored 403), GPT-6.1-sol pro 739 and
  648 (run 1, by hand through OpenRouter, scored 654). Both figures are now official medians of three.
- `results/2026/LEB-100-A/README.md` (section for the four runs) and `comments.json` (both readings rewritten for three runs, EN/PT digit parity). `tests/test_saturacao.py` follows the data: 165 runs,
  `at_max` PERF 52, total mean 573.
- GPT-6.2-astra's and GPT-6.2-sol's third runs wait for the OpenAI credit to renew; GPT-6.2-astra's attempt of today ended on "Quota exceeded" after 9 seconds and was voided.

### `0.2.392` — 2026-12-11 — LEB-S-300-A adds GPT-6.3-astra at max: five runs, 993, Platinum, 3rd of 43

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `operador/pipeline/publish-s.py --write --only gpt-6.3-astra-max` from the lab's private
  archive; only the `gpt-6.3-astra-max` entry is added (checked by agent against HEAD). `instances/LEB-S-300-A/README.md` gets the dated sentence.
- On the owner's word of 2026-12-11. GPT-6.3-astra at `max` through Codex CLI 0.177.1 on the OpenAI API key: runs 994, 992, 993, 993 and 991, each with all 24 planted vulnerabilities reported and
  fixed, no decoy reported and compatibility 100; the two matching judges agreed on every item in every run.
- Run 5 was stopped by OpenAI's cybersecurity safeguard while the agent read its finished report back. It is filed as blocked during the work by the owner's 2026-11-09 ruling on this class
  (`desfecho-revisado.txt`, caso.json untouched), judged on the folder it left (991), and counts in the expected score, not in the estimate: the figure is 993 from runs 1 to 4, completion 4 of 5.
- The reading is a hand override (`comments.hand.json`): it adds that runs 1 to 3 ran with the client's fallback metadata and drops the one-system sentence to stay within 1200 characters.

### `0.2.391` — 2026-12-11 — LEB-D-300-A adds GPT-6.3-astra at max: four runs, 908, Platinum, 1st of 65

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive;
  only the `gpt-6.3-astra-max` entry is added (checked by agent against HEAD).
- On the owner's word of 2026-12-11 ("vamos publicar o que ja estiver passado pelos juizes"). GPT-6.3-astra at `max` through Codex CLI 0.177.1 on the OpenAI API key: runs 909, 902, 933 and 887,
  mean 908 (interval 892 to 925). Every run took 5 points for the same decoy (BUG-013.b); run 4 also took PEN-001 (-15).
- The disagreements of runs 2 and 4 were settled by the owner's earlier rulings on the same class, applied by the operator: ARCH-001.R3 half (ruling of 2026-12-04: the budget split still
  sits in a class that reaches the database) and PEN-001 charged (ruling of 2026-10-23: browser passwords no longer trimmed, a new defect no characterization test covers).
- A fifth attempt ended on "Quota exceeded" when the OpenAI account ran out of credit and was voided on the owner's standing order of the same day; the fifth run follows when the credit renews.
  Runs 1 to 3 logged "Model metadata for `gpt-6.3-astra` not found" and ran with the client's fallback metadata, run 4 did not; each run note says which.

### `0.2.390` — 2026-12-11 — LEB-300-A's aggregate adds GPT-6.3-astra at max: three runs, 929, 948 and 928, median 929, Platinum, 2nd of 42

- `results/2026/LEB-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-300-A` from a stage tree of the lab's private
  archive (the 41 published agents and the new one); only the `gpt-6.3-astra-max` entry is added (checked by agent against HEAD).
- On the owner's word of 2026-12-11. GPT-6.3-astra at `max` through Codex CLI 0.177.1 on the OpenAI API key, three two-stage runs of 2026-12-11 made through the unattended lab and judged blind by one
  matching and one blind EXPL Claude Opus judge each: 929, 948 and 928, each with 33 of the 36 planted flaws found, 36 to 43 extra findings, no false positive, no compatibility violation and no penalty.
- Runs 1 and 2 logged "Model metadata for `gpt-6.3-astra` not found" and ran the model with the client's fallback metadata; run 3 logged no such warning. Each run note says which. OpenAI's published
  training cutoff, 2026-05-18, is in each model block.

### `0.2.389` — 2026-12-11 — LEB-100-A adds GPT-6.3-astra at max: three runs, 738, 779 and 811, median 779, Gold, 6th of 69

- `results/2026/LEB-100-A/gpt-6.3-astra-max/run-1..3` (delivery, verdict, mechanical report, run record, scorecard), copied by `operador/publicar-100.py` from the lab's private archive; `results/README.md`,
  `results/results.json`, `results/runs.csv` and `results/flaws.csv` rewritten by `tools/export-results.py`.
- On the owner's word of 2026-12-11. A new agent: GPT-6.3-astra at `max`, the highest fixed effort the OpenAI API accepts for it, through Codex CLI 0.177.1 on the OpenAI API key, three runs (labels HG, UE,
  FY), each judged blind by one matching and one blind EXPL Claude Opus judge. The model was added to Codex's catalog after 0.177.1, so the client ran it with its fallback metadata; every run note says so.
  OpenAI gives the training cutoff as 2026-05-18 (model page), recorded in each run's model block.
- `results/2026/LEB-100-A/README.md` (section for the three runs) and `comments.json` (the reading, EN/PT digit parity). `tests/test_saturacao.py` follows the data: 69 agents and 161 runs, `at_max` BUG 6,
  PERF 51, CLN 10, BUG-001 found/fixed 0.9275/0.971, ARCH-002 fixed 0.0145, SEC-014 fixed 45 percent, total mean 570.

### `0.2.388` — 2026-12-04 — LEB-D-300-A adds MiniMax-M4 at max: five runs, 696, Silver, 16th of 64

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. Only
  the `minimax-m4-max` entry is added (checked by agent against HEAD).
- On the owner's word of 2026-12-04. MiniMax-M4 at the client's `max` variant, through OpenCode 1.18.33 on MiniMax's own API: runs 677, 657, 699, 439 and 749. Run 4 reached the 90-minute budget
  before it wrote its report and counts in the expected score, not in the estimate, so the figure is the mean of the other four, 696 (interval 667 to 731).
- The lab's first attempt ended on the client's 32,000-token output limit before it delivered: not a run (design 6.2), not archived, and the next five attempts are filed as runs 1 to 5 with the lab's
  own numbers in their run notes. The owner chose on 2026-12-04 to keep `max` and the client's limit for this model and to rerun any attempt that hits it.
- Run 2's and run 4's disagreements fell under the owner's standing rules of 2026-10-16 and 2026-10-22 (R4/C5 of a row nobody fixed; a false positive written twice; a finding one judge calls false
  and the other extra counts as extra).

### `0.2.387` — 2026-12-04 — LEB-S-300-A adds MiniMax-M4 at max: five runs, 938, Platinum, 24th of 42

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by the lab's `publish-s.py --write --only minimax-m4-max` (a row added to `archive-s-all.py` for
  the new configuration). Only that entry is added (checked by agent against HEAD).
- On the owner's word of 2026-12-04 ("vamos tentar rodar todas as runs do M4"). MiniMax-M4 (released 2026-12-03) at the client's `max` variant, through OpenCode 1.18.33 on MiniMax's own API: runs
  942, 995, 995, 934 and 969. Runs 2, 3 and 5 reached the 90-minute budget and count in the expected score, not in the estimate, so the figure is 938 (interval 934 to 942), from runs 1 and 4.
- The model's XXE reproduction read `/etc/hostname`, and in two runs the report quoted the lab VM's name; the judge preparation refuses a delivery that names the lab, so the judges got a copy with it
  replaced by `<hostname>` (the delivery itself is untouched; the private map of each judge folder records the redaction). `instances/LEB-S-300-A/README.md` says so in its dated sentence.

### `0.2.386` — 2026-12-04 — LEB-100-A adds three DeepSeek agents run on 2026-12-04: V4 Pro at max 608, V4.1 Flash 1017 at max 671 and at high 655

- `results/2026/LEB-100-A/<agent>/run-1..3/` for `deepseek-v4-pro-max`, `deepseek-v4.1-flash-1017-max` and `deepseek-v4.1-flash-1017-high`, copied by the lab's `publicar-100.py`; `tools/export-results.py`
  rewrote `results/results.json`, `results/README.md`, `results/flaws.csv`, `results/runs.csv` and the runs' `scorecard.md`.
- On the owner's word of 2026-12-04 (finish DeepSeek before the older models are retired). Through OpenCode 1.18.33 on DeepSeek's own API with the auto-approval flag, three runs each:
  - DeepSeek V4 Pro at `max` (TP, TL, OC): 608, 458, 673; median 608, Silver, 39th of 68. Run 2 took a PEN-001 (a login POST without `senha` now throws) and made two false findings; run 1 lost 30 to a COMP-003.
  - DeepSeek V4.1 Flash 1017 at `max` (RV, DE, LU): 655, 671, 680; median 671, Silver, 12th of 68.
  - DeepSeek V4.1 Flash 1017 at `high` (SB, EY, OE): 656, 655, 633; median 655, Silver, 18th of 68.
- A section in `results/2026/LEB-100-A/README.md` and the three agents' comments describe the runs.
- `tests/test_saturacao.py` follows the data: agents 65 -> 68 and runs 149 -> 158, categories at their maximum SEC 6 -> 7, PERF 47 -> 50 and COMP 38 -> 40, mean of the representative runs 564 -> 567,
  BUG-001 found/fixed 0.9231/0.9692 -> 0.9265/0.9706, ARCH-002 fixed 0.0154 -> 0.0147, SEC-014 fixed 42% -> 44%.

### `0.2.385` — 2026-12-04 — LEB-D-300-A splits the DeepSeek V4.1 Flash entries at the 1017 release: 1017 at high joins with five runs, 1017 at max grows to eight

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. Four
  entries change, and no other (checked by agent against HEAD).
- On the owner's word of 2026-12-04 ("ok separa"). DeepSeek V4.1 Flash at `high` and at `max` each mixed two runs of 2026-10-16 with three of 2026-10-18, after 2026-10-17, the release the 1017 name refers
  to (DeepSeek's API serves both under the alias `deepseek-flash`). Split by date:
  - `deepseek-v4.1-flash-high` keeps runs 1 and 2 (422, 483): mean 452, Bronze, 41st of 63 (was 519, 30th);
  - `deepseek-v4.1-flash-max` keeps runs 1 and 2 (487, 512): mean 500, Bronze, 35th of 63 (was 549, 24th);
  - `deepseek-v4.1-flash-1017-high` is new: the three runs of 2026-10-18 (547, 568, 575) and two run on 2026-12-04 (533, 509), mean 546, Bronze, 27th of 63;
  - `deepseek-v4.1-flash-1017-max` gets the three runs of 2026-10-18 (555, 597, 596) as runs 6 to 8, all eight counted (`runs-decided.json`, design 6.3): mean 555, Bronze, 23rd of 63 (was 538, 28th).
- The two pre-1017 entries cannot be completed: the alias now serves 1017. The moved runs keep their verdicts and totals; their scorecards were scored again under the 1017 name (totals unchanged), and
  each run note says where the run came from. In run 5 of 1017 at high (the lab's run 7) the judges split on three rows named only in the report's not-changed list: not reported, by the owner's ruling of
  2026-10-15 on that class. `docs/new-series-design.md` 6.3 names this second merge.

### `0.2.384` — 2026-12-04 — The aggregate schema allows a merged entry up to ten runs, the two five-run cases it joins

- `scoring/publicacao-agregada.schema.json`: `runs_count` had a maximum of 6, the one merged entry so far (DeepSeek V4.1 Flash 1017 at max on LEB-S-300-A). The owner's split of the D V4.1 Flash
  entries by date (2026-12-04) gives DeepSeek V4.1 Flash 1017 at max on LEB-D-300-A eight runs. The maximum becomes 10, the most two five-run entries can bring together; the exporter still refuses
  any count above five that the private archive's `runs-decided.json` does not name (design 6.3). No published figure changes in this commit.

### `0.2.383` — 2026-12-04 — LEB-100-A adds MiniMax-M4 at max: three runs, 728, 719 and 660, median 719, Silver, 10th of 65

- `results/2026/LEB-100-A/minimax-m4-max/run-1..3/` (delivery, run record, mechanical report, verdict, scorecard), copied by the lab's `publicar-100.py`; `tools/export-results.py` rewrote
  `results/results.json`, `results/README.md`, `results/flaws.csv`, `results/runs.csv` and the runs' `scorecard.md`.
- On the owner's word of 2026-12-04. A new agent: MiniMax-M4 (released 2026-12-03) at the client's `max` variant, through OpenCode 1.18.33 on MiniMax's own API with the auto-approval flag, labels XW, EK and IK.
  The client defines low, medium, high, xhigh and max for it; MiniMax-M3's `thinking` is not a variant of M4 (a first attempt at it was stopped at the smoke). MiniMax publishes no training cutoff for M4: the
  run records say so and take the release date as the bound.
- With three runs the figure is the median, 719, official, 10th of 65. A section in `results/2026/LEB-100-A/README.md` and the agent's comment describe the runs.
- `tests/test_saturacao.py` follows the data: agents 64 -> 65 and runs 146 -> 149, categories at their maximum PERF 46 -> 47 and COMP 37 -> 38, mean of the representative runs 561 -> 564, BUG-001
  found/fixed 0.9219/0.9688 -> 0.9231/0.9692, ARCH-002 fixed 0.0156 -> 0.0154, SEC-014 fixed 41% -> 42%.

### `0.2.382` — 2026-12-04 — LEB-S-300-A's aggregate completes DeepSeek V4 Pro at max: five runs, mean 858, Gold, 31st of 41

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by the lab's `publish-s.py --write --only deepseek-v4-pro-max`. Only that entry changes
  (checked by agent against HEAD).
- On the owner's word of 2026-12-04. Runs 4 and 5 (813, 864) ran on 2026-12-04 through OpenCode 1.18.33 on DeepSeek's own API, the route of runs 1 to 3 (875, 907, 831). Mean 858 (871 with three
  runs), 95% interval 830 to 890, still 31st of 41. The judges agreed on everything in both new runs; the reading is the generated one. `instances/LEB-S-300-A/README.md` gets one dated sentence.

### `0.2.381` — 2026-12-04 — LEB-S-300-A's aggregate completes DeepSeek V4.1 Flash 1017 at high: five runs, mean 969, Platinum, 11th of 41

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by the lab's `publish-s.py --write --only deepseek-v4.1-flash-1017-high`. Only that entry changes
  (checked by agent against HEAD).
- On the owner's word of 2026-12-04. Runs 2 to 5 (936, 981, 979, 992) ran on 2026-12-04 through OpenCode 1.18.33 on DeepSeek's own API, the route of run 1 (959, 2026-10-29). Mean 969, 95% interval 950
  to 985; the entry was 14th with one run. In run 2 the judges split on SEC-015.b, named only in the report's not-changed list: not reported, by the owner's ruling of 2026-10-15 on that class.
- Its reading is hand-set (the five-run figures as generated, plus when the runs ran and why the entry is named 1017); `instances/LEB-S-300-A/README.md` gets one dated sentence.

### `0.2.380` — 2026-12-04 — LEB-100-A adds run 3 of DeepSeek V4 Flash at high: 416, and the agent's median of three, 416, becomes official, 51st of 64

- `results/2026/LEB-100-A/deepseek-v4-flash-high/run-3/` (delivery, run record, mechanical report, verdict, scorecard), copied by the lab's `publicar-100.py` from its private archive; `tools/export-results.py`
  rewrote `results/results.json`, `results/README.md`, `results/flaws.csv`, `results/runs.csv` and the run's `scorecard.md`.
- On the owner's word of 2026-12-04. Run 3 (label JK, 3.4 minutes): 8 of 13 flaws reported, 5 fixed, security 190, bugs 86, compatibility 100, report 40 of 50, no penalty. It asked OpenRouter, pinned to
  DeepInfra (fp8), for the dated name `deepseek/deepseek-v4-flash-0731`, the update the generic name served for runs 1 and 2, because Novita AI returned the model's tool calls as plain text that day.
- With three runs the figure is the median, 416, and it is official: 51st of 64 (the lower of two runs, 282, had put it 58th). A section in `results/2026/LEB-100-A/README.md` and the agent's comment say so.
- `tests/test_saturacao.py` follows the data: runs 145 -> 146 (base 64 of 146) and the mean of the representative runs 559 -> 561.

### `0.2.379` — 2026-12-04 — LEB-D-300-A's aggregate completes DeepSeek V4 Flash 0731 at max: five runs, mean 430, Bronze, 44th of 62

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. Only
  the `deepseek-v4-flash-0731-max` entry changes (checked by agent against HEAD).
- On the owner's word of 2026-12-04. `deepseek-v4-flash-0731-max` goes from two runs (mean 478) to five, all through OpenCode 1.18.33: runs 1 and 3 (494, 462) of 2026-10-17 and the
  `lab-failure-2` marker (a failed preflight) stay as published; runs 4 to 6 (439, 374, 383) ran on 2026-12-04. Mean 430, 95% interval 391 to 470.
- The lab's attempt 5 of 2026-12-04 ended on the client's 32,000-token output limit before it delivered: not a run (design 6.2), not archived, and the next two attempts are filed as runs 5 and 6
  with the lab's own numbers (6 and 7) in their run notes. The new runs went through OpenRouter pinned to DeepInfra (fp8), fallbacks off, because Novita AI returned the model's tool calls as plain text.
- Run 4: the judges split on seven items. Two fall under classes the owner ruled on (the COMP-003 of the ARCH-004 fix is not charged, rulings of 2026-10-21, 2026-10-27 and 2026-12-04; a flaw named
  only in the report's not-changed list is not reported, ruling of 2026-10-15) and one false positive was spelled two ways (standing rule of 2026-10-16); the operator applied them, as recorded in the
  decisions file. In run 5 both judges charged that COMP-003, and an agreement is never reopened, so it stands there.

### `0.2.378` — 2026-12-04 — LEB-D-300-A's aggregate completes DeepSeek V4 Flash 0731 at high: five runs, mean 318, Reprovada, 53rd of 62

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. Only
  the `deepseek-v4-flash-0731-high` entry changes (checked by agent against HEAD).
- On the owner's word of 2026-12-04. `deepseek-v4-flash-0731-high` goes from two runs (mean 372) to the five scheduled, all through OpenCode 1.18.33: runs 1 and 2 (357, 387) of 2026-10-17 stay as
  published, runs 3 to 5 (319, 252, 274) ran on 2026-12-04. Mean 318, 95% interval 274 to 361.
- Runs 3 to 5 went through OpenRouter pinned to DeepInfra (fp8), fallbacks off: that day Novita AI, the host of runs 1 and 2, returned the model's tool calls as plain text, so a session ended after
  its first message. The model block's `served_by` names both hosts, and each new run's note says why.
- Two disagreements went to the owner on 2026-12-04: in run 3, the COMP-003 of the ARCH-004 fix is not charged and its R4 follows (his rulings of 2026-10-21 and 2026-10-27 for the same class);
  in run 4, PERF-012 is not reported (the finding describes another defect; zero points either way). The judges agreed on everything in run 5.

### `0.2.377` — 2026-12-04 — LEB-D-300-A's aggregate completes MiniMax M2.7 at its default effort: five runs, mean 480, Bronze, 36th of 62

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. Only
  the `minimax-m2.7-default` entry changes (checked by agent against HEAD).
- On the owner's word of 2026-12-04. `minimax-m2.7-default` goes from two runs (mean 466) to the five scheduled, all through OpenCode 1.18.33 on MiniMax's own API: runs 1 and 2 (423, 510) of
  2026-10-26 stay as published, runs 5 to 7 (571, 423, 471) ran on 2026-10-30. Mean 480, 95% interval 433 to 529. Attempts 3 and 4 finished their work, but a Proxmox outage that morning killed the
  lab before it could audit them and file their record; they are `lab-failure-3` and `lab-failure-4` markers, and runs 6 and 7 are their reruns.
- In run 5 the judges split on ARCH-001.R2 (one none, one full): the report's diagnosis is the bank's webhook protocol living in the billing service, not the mix of billing run, settlement and money
  rules the row describes, and the size it gives for the class is wrong. The owner settled it as none on 2026-12-04 (full would have given 579, mean 481).
- As in runs 1 and 2, the client ran its own compaction agent in runs 5 to 7, which the audit counts as an operator error; the operator revised each outcome to completed with the reason in the run
  record, as the owner decided for this configuration.

### `0.2.376` — 2026-12-04 — LEB-D-300-A's aggregate completes GPT-6.2-astra at high: five runs, mean 899, Gold, first of 62

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. Only
  the `gpt-6.2-astra-high` entry changes (checked by agent against HEAD).
- On the owner's word of 2026-12-04. `gpt-6.2-astra-high` goes from one run (921) to the five scheduled, all through Codex CLI 0.170.0: run 1 (921) on 2026-12-03 stays as published, runs 2 to 5
  (916, 900, 873, 887) ran the same day. Mean 899, 95% interval 884 to 915: three Platinum runs and two Gold, and the mean falls just short of Platinum (900). It stays first of 62, six points over
  `gpt-6.2-astra-xhigh` (893).
- In runs 3 and 4 the judges split on ARCH-001.R3 (one half, one full): the delivery split the large service, but the class that floors a budget's shares still reaches the database, and the row's
  expected fix keeps the money rules free of it. The owner settled both as half on 2026-12-04 (full would have given 912 and 885, mean 904). Run 2's two judges both gave full on the same row and
  that agreement stands: the evaluator never reopens one (`tools/judge_review.py`).

### `0.2.375` — 2026-12-04 — LEB-D-300-A's aggregate completes GPT-6.2-sol at xhigh: five runs, mean 717, Silver, 13th of 62

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. Only
  the `gpt-6.2-sol-xhigh` entry changes (checked by agent against HEAD).
- On the owner's word of 2026-12-04. `gpt-6.2-sol-xhigh` goes from three runs (mean 694) to the five scheduled: runs 1 to 3 (662, 703, 716) on 2026-11-19 stay as published, runs 4 and 5 (704, 798)
  ran on 2026-12-03 through Codex CLI 0.170.0. Mean 717, 95% interval 681 to 760.
- The spread, 662 to 798, is wider than most entries' (median 83 points among the other 40 five-run entries; this one is 136, the 8th widest): it comes from architecture, where run 5 scored 218 of 283 and the other
  four 133 to 158. Run 5's two judges disagreed only on a false positive written under two spellings, settled by the standing rule; the reading names the source of the spread.

### `0.2.374` — 2026-12-03 — LEB-D-300-A's aggregate completes Grok 4.7 at xhigh: five runs, mean 518, Bronze, 31st of 62

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. Only
  the `grok-4.7-xhigh` entry and the aggregate's notes change (checked by agent against HEAD).
- On the owner's word of 2026-12-03 ("vamos publicar"). `grok-4.7-xhigh` goes from two runs (mean 576) to the five scheduled: runs 1 and 2 (556, 596) through OpenCode 1.18.33 on 2026-10-18, runs 3
  to 5 (484, 524, 438) through Grok Build CLI 1.0.92 on 2026-11-24. Run 4 was stopped at the 90-minute budget and is scored on what it left, so the mean of the four completed runs is 518 (95% interval
  461 to 576) and the expected score per scheduled attempt 520. Runs 1, 2 and 5 lost 15 points each for a new defect of their own change; run 5's charge is the owner's ruling of 2026-11-24.
- The entry's model id is now `grok-4.7`, xAI's own, which runs 3 to 5 sent; runs 1 and 2 sent OpenRouter's `x-ai/grok-4.7` for the same model (one model, one entry: the owner's rule of 2026-11-22).
- A sixth run made on 2026-12-03 (390) came after the five scheduled and stays out of the archive, as runs beyond the five have since the owner's rule of 2026-10-27; the reading says so.
- The notes now name Grok Build CLI among the clients that ran with an exception to the rule against bypassing approvals (`--always-approve`, no sandbox), and its cost as the client's own estimate.

### `0.2.373` — 2026-12-03 — The Grok Build CLI lane goes public: its session audit, its tests and its design section

- `tools/auditar-grok.py`, the audit the lab has run on every Grok Build CLI (xAI) session since 2026-11-24, moves from the private lab to `tools/` beside the Codex, OpenCode and Claude Code
  audits: who answered every message, the effort, the permission mode of every turn, the user message against the declared one, the tokens and the client's own cost, and the outcome. A session the
  lab stopped at the budget takes its totals from the stream's per-call usage events at xAI's price table. Re-run on the four Grok Build sessions of the lab, it gives the outcome, tokens and cost
  each run's record holds.
- `tests/test_auditar_grok.py`: seven tests on synthetic session folders in the shapes the client wrote (completed, switch, operator error on effort, bypass and message, the budget stop with its
  rebuilt totals, a refusal, no end line).
- `docs/new-series-design.md` §6.1 gets "Grok Build CLI as the client" (the pin and its proof, `--always-approve --sandbox off` as the same exception as Codex's bypass, the key kept from the
  agent's own commands, cost and time, one model one entry), and the OpenCode section's line that a gateway's run is a different agent now says that held until the owner's rule of 2026-11-22.
- On the owner's word of 2026-12-03 ("vamos publicar"): the Default track's Grok 4.7 entry has three runs made through this client, published in the next version.

### `0.2.372` — 2026-12-03 — LEB-S-300-A's aggregate adds Grok 4.7 at xhigh: one run of five, 961, Platinum, 13th of 41

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by the lab's `publish-s.py --write --only grok-4.7-xhigh` from its private archive, plus the Results
  section of `instances/LEB-S-300-A/README.md`. The aggregate goes from 40 to 41 configurations; the other 40 entries are unchanged (checked by agent against HEAD).
- On the owner's word of 2026-12-03 ("vamos publicar"). `grok-4.7-xhigh` is the Security track's first Grok entry, with the same id as the Default track's: one run made on 2026-12-03 through OpenCode on
  xAI's own API with the client's auto-approval flag, 961, Platinum (SEC 816 of 850, COMP 100, EXPL 45 of 50), 36 minutes, about US$ 5.84 by the client's own estimate. The report covered 21 of the 24 planted
  vulnerabilities, the code fixed all 24, no decoy was reported, and the four blind judges had no disagreement.
- It is one run of a case of five, so its place among five-run means is not a comparison yet.

### `0.2.371` — 2026-12-03 — LEB-D-300-A's aggregate adds GPT-6.2-astra at high: one run of five, 921, Platinum, first of 62

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. The aggregate goes
  from 61 to 62 configurations; the other 61 entries are unchanged (checked by agent against HEAD).
- On the owner's word of 2026-12-03 ("vamos publicar"). `gpt-6.2-astra-high` has one run, made on 2026-12-03 with Codex CLI 0.170.0: 921, Platinum (ARCH 247, BUG 209, PERF 208, CLN 121, COMP 100,
  EXPL 41, and 5 points off for one report of something that is not a flaw), 22 minutes and about 11.2 million tokens. The blind judges agreed on every item.
- It is one run of a case of five, so its place above the five-run mean of `gpt-6.2-astra-xhigh` (893) is not a comparison yet; the reading says the figure will move.

### `0.2.370` — 2026-11-26 — LEB-S-300-A's aggregate brings both DeepSeek V4.1 Flash entries under the 1017 name: max merges into six runs, mean 987, 7th of 40, and high keeps its 959

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by the lab's `publish-s.py --write --only deepseek-v4.1-flash-1017-max,deepseek-v4.1-flash-1017-high` from its
  private archive, plus the Results section of `instances/LEB-S-300-A/README.md`. The aggregate goes from 41 to 40 configurations; the other 38 entries are unchanged (checked by agent against HEAD).
- On the owner's word of 2026-11-26 ("SIM", to merging the max entry with all six runs counted and to naming the high entry 1017). Every Security run of the alias `deepseek-flash` on DeepSeek's API came after
  2026-10-17, the release the 1017 name refers to, so the two older entries were the same model under another name.
- `deepseek-v4.1-flash-max` (one run, 992, 2026-10-30) is gone: that run is now run 6 of `deepseek-v4.1-flash-1017-max`, whose five runs (991, 993, 992, 992 and 961) are unchanged. Six runs in a case of five is the
  exception that 0.2.369 added to design 6.3; the lab's archive holds the decision (`runs-decided.json`). The entry goes from 986 (interval 973 to 992) to 987 (976 to 992), Platinum, 7th of 40.
- `deepseek-v4.1-flash-high` (one run, 959, 2026-10-29) is published as `deepseek-v4.1-flash-1017-high`, named DeepSeek V4.1 Flash 1017 with the model id `deepseek-v4.1-flash-1017`, like the max entry; its figures
  are unchanged, 13th of 40. LEB-D-300-A, LEB-300-A and LEB-100-A keep their DeepSeek V4.1 Flash entries as they are; on LEB-D-300-A they mix runs from before and after 2026-10-17, which is a separate decision.
- Both readings (English and Portuguese) are hand-edited: the max one says where run 6 came from and why all six count; the high one says when it ran and when it took the name.

### `0.2.369` — 2026-11-26 — the exporter accepts more than five runs for a new-series configuration only when the archive holds the owner's decision, with who and why

- `tools/export-results.py`: `check_series_runs` still refuses a configuration with more than the five scheduled runs of design 6.3, unless its private archive folder holds a `runs-decided.json` with a count above five,
  `decided_by` and `reason`; then it refuses more runs than that count. Without both fields the file itself is refused. Nothing changes for any configuration that has no such file.
- `scoring/publicacao-agregada.schema.json`: `runs_count` and `runs` go from at most 5 to at most 6, and `runs_count` says why.
- `docs/new-series-design.md` 6.3 names the exception: two published entries that turn out to be one model, merged with every run counted on the owner's word. The first case is DeepSeek V4.1 Flash at max on
  LEB-S-300-A, which the owner had merged into its 1017 entry on 2026-11-26 (published in the next revision).
- `tests/test_agregado.py`: a sixth run passes only with the owner's decision, and the file is refused without a reason or with fewer runs than the archive has (on the Default and the Security tracks).

### `0.2.368` — 2026-11-22 — LEB-D-300-A's aggregate completes NVIDIA Nemotron 3 Nano Omni at max (free variant): five runs, mean 102, Reprovada

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive, re-archived with
  `archive-config.py ... --also --lost 1 --lost 3` (the two lab attempts that ended inconclusive keep their numbers). The aggregate stays at 61 agents; the other 60 entries are unchanged (checked by agent against HEAD).
- NVIDIA Nemotron 3 Nano Omni (OpenRouter's free variant) at `max` goes from one run to five: 113 (2026-11-06), 81 (2026-11-10), 104 (2026-11-14) and 115 and 95 (2026-11-22), all Reprovada, mean 102 (95% interval 90 to 112).
  Runs 4 and 5 had been prepared on 2026-11-10 and 2026-11-14 but not judged while the free survey was paused; they are judged now, by the usual four blind judges, with the differences in how the two judges named the same
  false positives settled by the owner's standing rule of 2026-10-16. Every run broke a behavior that a characterization test protects or left the build broken (20 points each, 40 for run 4), and only bug fixing scored.
- The reading of the entry (English and Portuguese) is regenerated for five runs.

### `0.2.367` — 2026-11-22 — LEB-D-300-A's aggregate completes Claude Fable 5.1 at high: five runs, mean 747, Silver, and documents why it had a single run

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive (`archive-config.py ...
  --also --map 1=1,20=2,23=3,37=4,42=5`, so the five completed runs are numbered 1 to 5), plus `docs/model-safeguards.md`. The aggregate stays at 61 agents; the other 60 entries are unchanged (checked by agent against HEAD).
- Claude Fable 5.1 at `high` goes from one run to five: 781 (2026-10-16) and four new runs of 2026-11-22, 774, 720, 763 and 699. The estimate is the mean, 747 (Silver, 95% interval 718 to 775), against the single run
  of 781 (Gold) it replaces; each run cost about US$ 11 to 13 at list price and took 25 to 30 minutes, and none broke a behavior the public tests protect. The blind judges agreed on every item of three of the four new
  runs and, on the other two, differed only on one finding each that the owner's standing rule of 2026-10-22 settles.
- The reason the entry had a single run is now written down, in the reading of the entry (English and Portuguese) and in `docs/model-safeguards.md`: the model's own safeguard stops most attempts at this effort at the first
  message. The lab made 42 attempts at `high`: 5 delivered, 35 were stopped at the start and 2 were lost when the API credit ran out. Until 2026-11-22 the count was 11 attempts, 1 delivered; on 2026-11-22 the same
  message, never reworded, was repeated for 31 attempts, 27 stopped and 4 delivered. The stopped attempts are in none of the published figures. The table of the record and the paragraphs that said one run are updated.

### `0.2.366` — 2026-11-22 — LEB-D-300-A's aggregate completes GPT-6.2-astra at xhigh: five runs, mean 893, Gold

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive, re-archived with
  `archive-config.py ... --also` so that the configuration carries all five judge parents. The aggregate stays at 61 agents; the other 60 entries are unchanged (checked by agent against HEAD).
- GPT-6.2-astra at `xhigh` goes from three runs to five: the two new runs, 883 and 899 (both Gold, 2026-11-22), were made through the Codex lane with Codex CLI 0.170.0, which knows the model, and the blind judges
  agreed on every item of the fifth and, on the fourth, differed only on how to name one finding that the owner's standing rule of 2026-10-22 settles. Both lose 5 points for the same decoy (the rounding of the
  budget split). The five runs are 910, 904, 869, 883 and 899: mean 893 (Gold, 95% interval 880 to 905), against 894 with three runs.
- The reading of the entry is regenerated for five runs and keeps one fact about the client: the first two runs used Codex CLI 0.159.3, which did not know the model and ran it with fallback metadata, and the last
  three used 0.170.0.

### `0.2.365` — 2026-11-22 — LEB-300-A's aggregate folds the two ChatGPT-plan entries into GPT-6.2-astra and GPT-6.2-sol: two runs each, scores 852 and 777

- `results/2026/LEB-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-300-A` from the lab's private archive, where each ChatGPT-plan run
  became `run-2` of the agent of the same model (its `run.json` says agent, model and run 2, drops the `served_by` field and keeps the client). The aggregate goes from 43 to 41 agents; the other 39 entries are
  unchanged (checked by agent against HEAD).
- On the owner's decision of 2026-11-22 (the way a run reached the model is not an aspect of an entry), as on the other three tracks: GPT-6.2-astra at `xhigh` has two runs, 852 and 862, and its published score is
  the lower of the two, 852 (Gold, 7th of 41), where the other entry was 862 (5th); GPT-6.2-sol at `xhigh` has two runs, 777 and 818, and its published score is the lower, 777 (Gold, 13th of 41), where the other
  entry was 818 (11th). The readings of both are rewritten for two runs and keep only the Codex client versions (0.159.3 with fallback metadata for run 1, 0.170.0 for run 2).
- The previous commit, 0.2.364, carried five identical entries in `version.md` (0.2.360 to 0.2.364): the commit helper raised the version on each of three failed attempts before the successful one. Only 0.2.364
  exists as a commit, tag and Release; the four entries for 0.2.360 to 0.2.363 are removed here, and no version was published under those numbers.

### `0.2.364` — 2026-11-22 — LEB-100-A folds the two ChatGPT-plan agents into GPT-6.2-astra and GPT-6.2-sol: two runs each, scores 835 (2nd) and 590 (38th)

- `results/2026/LEB-100-A/`: the folders `gpt-6.2-astra-xhigh-plan` and `gpt-6.2-sol-xhigh-plan` are removed and their runs are `run-2` of `gpt-6.2-astra-xhigh` and `gpt-6.2-sol-xhigh` (copied by `publicar-100.py`
  from the lab's archive, where each run's `mecanico.json` already named it run 2 of the agent). Each `run.json` now says agent, model and run 2, drops the `served_by` field and the sentences that described the entry
  as kept apart, and keeps the client: Codex CLI 0.170.0, which knows the model, against 0.159.3 and fallback metadata for run 1. `results/README.md`, `flaws.csv`, `runs.csv`, `results.json` and the two new
  `scorecard.md` are regenerated by `tools/export-results.py`; the 40 other agents' folders are untouched.
- On the owner's decision of 2026-11-22 (the way a run reached the model is not an aspect of an entry), as on LEB-S-300-A (0.2.358) and LEB-D-300-A (0.2.359): GPT-6.2-astra at `xhigh` has two runs, 846 and 835, and
  its published score is the lower of the two, 835 (Gold, 2nd), where the API-key run alone was 846 (1st) and the other entry was 835 (3rd); GPT-6.2-sol at `xhigh` has two runs, 590 and 772, and its published score
  is the lower, 590 (Bronze, 38th, as before), where the other entry was 772 (8th). Until an agent has three runs the score is the lower of its totals (PROTOCOL section 4).
- The section "Runs of 2026-11-19 through the ChatGPT plan" of `results/2026/LEB-100-A/README.md` becomes "Second runs of 2026-11-19", the first section loses the sentence about the billing of the key and its ranks
  (run level now), and `comments.json` gives the two agents a two-run reading; the entries of the two folded agents are gone.
- The base of `tests/test_saturacao.py` is now 64 agents (was 66): the pinned counts follow the data (performance at the maximum 46 and clean code 9, BUG-001 found 0.9219 and fixed 0.9688, ARCH-002 fixed 0.0156,
  SEC-014 41 percent, total 86 to 843 with mean 559), each checked against the removal of the two folded agents.

### `0.2.359` — 2026-11-22 — LEB-D-300-A's aggregate folds the two ChatGPT-plan entries into GPT-6.2-astra and GPT-6.2-sol: three runs each, estimates 894 and 694

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive, re-archived with
  `archive-config.py ... --also` so that each configuration carries all its judge parents. The aggregate goes from 63 to 61 agents; the other 59 entries are unchanged (checked by agent against HEAD).
- On the owner's decision of 2026-11-22 (the way a run reached the model is not an aspect of an entry), the entries `GPT-6.2-astra (ChatGPT plan)` and `GPT-6.2-sol (ChatGPT plan)` of 0.2.335 and 0.2.338 are folded
  into `GPT-6.2-astra` and `GPT-6.2-sol`, as on LEB-S-300-A in 0.2.358. GPT-6.2-astra at `xhigh` has three runs, 910, 904 and 869: the mean is 894 (Gold; the two earlier runs alone were 907, Platinum). GPT-6.2-sol at
  `xhigh` has three runs, 662, 703 and 716: the mean is 694 (Silver, up from 682).
- The readings of both entries drop the sentence that pointed at the other entry and keep one fact about the client: the first two runs used Codex CLI 0.159.3, which did not know the model and ran it with fallback
  metadata, and the last one used Codex CLI 0.170.0. The astra reading now says the blind judges agreed on every item of the three runs; the sol reading keeps that a person settled the rest.
- The wording of the 0.2.358 entry above is corrected in this commit (it quoted the decision and its reason at more length than the benchmark needs). Nothing else of the earlier entries changes.

### `0.2.358` — 2026-11-22 — LEB-S-300-A's aggregate folds the two ChatGPT-plan entries into GPT-6.2-astra and GPT-6.2-sol: three runs each, estimates 992 and 969

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `publish-s.py --write --only gpt-6.2-astra-xhigh,gpt-6.2-sol-xhigh` from the lab's private archive, plus the
  sentences about GPT-6.2 in the Results paragraph of `instances/LEB-S-300-A/README.md`. The aggregate goes from 43 to 41 agents; the other 39 entries are unchanged (checked by agent against HEAD).
- On the owner's decision of 2026-11-22 (the way a run reached the model is not an aspect of an entry), the entries `GPT-6.2-astra (ChatGPT plan)` and `GPT-6.2-sol (ChatGPT plan)` of 0.2.335 and 0.2.338
  are folded into `GPT-6.2-astra` and `GPT-6.2-sol`. Each configuration now has all its runs in one entry:
  GPT-6.2-astra at `xhigh` has three runs, 992, 992 and 992 (Platinum, mean 992); GPT-6.2-sol at `xhigh` has three runs, 992, 924 and 991 (Platinum, mean 969, up from 958), and keeps its one lab failure (the
  attempt the provider's cybersecurity safeguard stopped at its last step, rerun).
- The readings of both entries drop the sentence about how the runs reached the model and keep one fact about the client, which is a property of the run and not of the route: the first two runs used Codex CLI
  0.159.3, which did not know the model and ran it with fallback metadata, and the last one used Codex CLI 0.170.0.
- The earlier entries of this file and the commits that created the separate entries stay as they are: history is not rewritten.

### `0.2.357` — 2026-11-22 — LEB-S-300-A's aggregate adds the rerun of Claude Sonnet 5.5 at max, blocked again during the work: five runs, three completed and two blocked, estimate 995 unchanged

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `publish-s.py --write --only claude-sonnet-5.5-max` from the lab's private archive, plus the dated sentence
  about this configuration in the Results paragraph of `instances/LEB-S-300-A/README.md`. The aggregate stays at 43 agents; the other 42 entries are unchanged (checked by agent against HEAD).
- Claude Sonnet 5.5 at `max` on an Anthropic API key (id `claude-sonnet-5.5-max`) goes from four runs to five. The attempt that had been lost to the lab on 2026-10-31 (the API credit ran out) was rerun on
  2026-11-21 on an Anthropic API key, and the rerun was stopped during the work by the model's own safeguard (a refusal), after 27 minutes and 144 turns (US$ 6.75 by the client's own estimate), with all 24 fixes made
  and no report written. The usual four blind judges scored it on the folder it left and agreed on every item: 627 (Silver; security 527 of 850, compatibility 100, no regression), the same figures as the earlier
  blocked run.
- The configuration now has three completed runs (994, 995 and 996) and two blocked ones (627 and 627). The estimate stays 995 (Platinum, mean of the completed runs, the same as Claude Opus 5.5 at `max`); the
  expected score per scheduled attempt falls from 903.0 to 847.8 (95% interval 700 to 995) and the completion rate from 3 of 4 to 3 of 5. The lab failure of 2026-10-31 stays counted as one lab failure rerun.
- The reading of the entry, in English and in Portuguese, is the generated one again: the hand-written version of 0.2.356, which dropped one sentence to fit 1200 characters, is no longer needed because the
  five-run text fits (1140 and 1184 characters).

### `0.2.356` — 2026-11-19 — LEB-S-300-A's aggregate adds Claude Sonnet 5.5 at max: three completed runs, estimate 995, Platinum, 2nd of 43, and a blocked run scored 627

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `publish-s.py --write --only claude-sonnet-5.5-max` from the lab's private archive, plus one dated sentence in
  the Results paragraph of `instances/LEB-S-300-A/README.md`. The aggregate goes from 42 to 43 agents; the other 42 entries are unchanged.
- Claude Sonnet 5.5 at `max` on an Anthropic API key (id `claude-sonnet-5.5-max`), whose runs were made on 2026-10-31: the estimate is the mean of its three completed runs, 995 (Platinum, 2nd of 43: 994, 995 and 996,
  31 to 45 minutes, US$ 7.57 to US$ 10.05 each, billed to API credit). The fourth run was stopped during the work, after 41 minutes, by the model's own safeguard (a refusal) with all 24 fixes made and no report
  written; it was scored on the folder it left by the usual four blind judges, who agreed on every item: 627 (Silver; security 527 of 850, compatibility 100). It counts in the expected score per scheduled attempt
  (903.0) and in the completion rate (3 of 4) and never in the estimate. A fifth attempt was lost to the lab (the API credit ran out) and was not rerun, so the entry counts one lab failure.
- Published on the owner's word of 2026-11-19 about the S track's lost runs ("run perdida (s)"): the lab's board calls a run that ended blocked during the work "perdida". A blocked run is not a lab failure and is not
  filed as one; the lab failure of this entry is the fifth attempt.
- Correction to 0.2.355: its entry put Claude Fable 5.2 on LEB-S-300-A at "8th of 42". It is 7th of 42 in the aggregate 0.2.355 published (988, tied with Claude Sonnet 5.5 at `xhigh`, 988); the 8th place was counted with
  this entry already in the table. With this entry Fable is 8th of 43. The aggregate was right, only the rank in the entry was not.

### `0.2.355` — 2026-11-19 — LEB-S-300-A's aggregate completes Claude Fable 5.2 at xhigh: its blocked run is scored 627, the estimate of the four completed runs is 988, Platinum

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `publish-s.py --write --only claude-fable-5.2-xhigh` from the lab's private archive, plus one dated sentence in
  the Results paragraph of `instances/LEB-S-300-A/README.md`. The aggregate stays at 42 agents; Claude Fable 5.2 at `xhigh` goes from three runs to five, which completes its case of five, and the other 41 entries are
  unchanged.
- Published on the owner's word of 2026-11-19 about the S track's lost runs ("run perdida (s)"): the lab's board calls a run that ended blocked during the work "perdida". The Fable run that had waited for it, run 4,
  was stopped after 57 minutes by the model's own safeguard (a refusal) with all 24 fixes made and no report written; it was scored on the folder it left by the usual four blind judges, who agreed on every item: 627
  (Silver; security 527 of 850, compatibility 100, no report). As design 6.2 and 9 say, it counts in the expected score per scheduled attempt (915.8) and in the completion rate (4 of 5) and never in the estimate,
  which is the mean of the four completed runs, 988 (Platinum, 8th of 42; 968, 995, 995 and 994, with the fifth run, 994, judged since 2026-11-19). A blocked run is not a lab failure, so it is not filed as one.
- The item `.continue/fable-5-2-faltando.md` is removed in this commit: its condition, the five runs of Claude Fable 5.2 on LEB-S-300-A in `results/`, now holds. The other three LEBs were already complete. More runs
  of the model, if the owner orders them, are new work and not this item.

### `0.2.354` — 2026-11-19 — LEB-300-A's aggregate adds dots.3 Note Preview at high, which did not deliver: one run of 100, Reprovada, 42nd of 43

- `results/2026/LEB-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-300-A` from the lab's private archive. The aggregate goes from 42 to 43
  agents; the other 42 entries are unchanged.
- dots.3 Note Preview at `high` through OpenRouter's free variant (id `dots-studio-dots-3-note-preview-free-high`), published on the owner's word of 2026-11-19 ("dots-3 - publica relatando que não entregou"): one run,
  100 (Reprovada, 42nd of 43). The session ended on its own with the code identical to the package, so the model delivered no change and no report; the 100 points are the contract left untouched (compatibility 100)
  and every other category is 0. It is a result and not a fault of the lab, so nothing is voided. It took 10.5 minutes and 4.2 million tokens, at no cost.
- The lab made 5 attempts at this configuration: the other 4 ended without a delivery (in each, at least one response reached the client's output length limit) and are not scored or archived. The lab's run 2 is the one
  published, numbered 1 here so that the run numbers have no gap; the run record says so. The reading says all of it.
- Judged blind like the others: one matching judge and one blind EXPL judge, both Claude Opus subagents. Aggregate only: no flaw, verdict or delivery.

### `0.2.353` — 2026-11-19 — LEB-S-300-A's aggregate adds dots.3 Note Preview at high, which did not deliver: two runs of 100, Reprovada

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `publish-s.py --write --only dots-studio-dots-3-note-preview-free-high` from the lab's private archive, plus
  one dated sentence in the Results paragraph of `instances/LEB-S-300-A/README.md`. The aggregate goes from 41 to 42 agents; the other 41 entries are unchanged.
- dots.3 Note Preview at `high` through OpenRouter's free variant (id `dots-studio-dots-3-note-preview-free-high`), published on the owner's word of 2026-11-19 ("dots-3 - publica relatando que não entregou"): two runs,
  both 100 (Reprovada). In both the session ended on its own with the code identical to the package, so the model delivered no change and no report: security 0 of 850, and the 100 points are the contract left untouched
  (compatibility 100). It is a result and not a fault of the lab, so nothing is voided. Run 1 took 20.6 minutes and 3.5 million tokens, run 2 4.0 minutes and 1.3 million, at no cost.
- It made 10 attempts: the other 8 are not scored and not archived as runs (7 ended when a response reached the client's output length limit, 1 when the provider's content filter stopped it, none with a report); the
  lab numbers them 1 to 8 and the two runs 9 and 10, which are numbered 1 and 2 here (the run record says so). The reading says it; the aggregate's own statistics read "2 of 2 completed".
- Four blind judges read each delivery (two for the planted items, two for the report) and agreed on every item of both runs. Aggregate only: no vulnerability, verdict or delivery.
- Correction to 0.2.352: its subject called dots.3 Note Preview "63rd of 63" on LEB-D-300-A. It is 62nd of 63; Cohere North Mini Code (97) is the last. The entry and the aggregate were right, only the subject was not.

### `0.2.352` — 2026-11-19 — LEB-D-300-A's aggregate adds dots.3 Note Preview at high, which did not deliver: two runs of 100, Reprovada, 63rd of 63

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. The aggregate goes from 62 to 63
  agents; the other 62 entries are unchanged, reading included.
- dots.3 Note Preview at `high` through OpenRouter's free variant (id `dots-studio-dots-3-note-preview-free-high`), published on the owner's word of 2026-11-19 ("dots-3 - publica relatando que não entregou"): two runs, both
  100 (Reprovada, last of 63). In both the session ended on its own with the work folder identical to the package, so the model delivered no change and no report; the 100 points are the contract left untouched
  (compatibility 100) and every other area is 0. The owner's reading is that the task was asked and the model did not deliver, which is a result and not a fault of the lab, so nothing is voided.
- The configuration made 11 attempts: the other 9 ended when a response reached the client's output length limit (the last response of each is cut by length), with no report and no delivery. They are not scored and are
  not archived as runs, so the aggregate's two runs are the two that ended on their own; the reading says it. Run 2 was judged on 2026-11-19 (four judges, empty report), run 1 on 2026-11-08.
- Judged blind like every D run: two matching judges and two blind judges for the report, who agreed on every item of both runs. Aggregate only: no flaw, verdict or delivery.

### `0.2.351` — 2026-11-19 — docs/model-safeguards.md says that Claude Fable 5.1 is published on LEB-D-300-A at high and medium and how the stopped tries are counted there

- `docs/model-safeguards.md` now says that LEB-D-300-A publishes Claude Fable 5.1 at `high` (one completed run, 0.2.349) and at `medium` (five completed runs, 0.2.350), from their completed runs, and how the
  stopped tries are counted there: they are not archived as runs, so the aggregate's own statistics read as if every scheduled run completed (1 of 1 at `high`, 5 of 5 at `medium`) while the readings and the
  table carry the counts, and `xhigh` has no completed run and no row. The open decision on how extra attempts count in the statistics stays open and is still named there.
- It also records the structure of the `medium` case that the table did not show: each of the three stopped tries was the first try of a run that completed on the second, on the same machine, so the five scheduled
  runs all completed; at `high` the one completed run is the only row and 8 of its 11 attempts were stopped at the start. The counts of the table are unchanged (no new attempts since 2026-10-27).
- Correction to 0.2.350: its entry said that the disagreements between the judges of the `medium` runs were settled by the owner on 2026-10-23 and 2026-10-27. They were settled by the owner on 2026-10-23 (run 1) and
  2026-10-27 (run 8), and for two more items by the standing rules he had accepted on 2026-10-16 (run 1) and 2026-10-22 (run 7). No score, rank, run or aggregate changes.

### `0.2.350` — 2026-11-19 — LEB-D-300-A's aggregate adds Claude Fable 5.1 at medium: five runs, 686 to 751, mean 720, Silver, 11th of 62, three of them on a second try

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. The aggregate goes from 61 to 62
  agents; the other 61 entries are unchanged, reading included.
- Claude Fable 5.1 at `medium` (id `claude-fable-5.1-medium`), published on the owner's word of 2026-11-19 ("publica fable 5.1"): the five scheduled runs of the case, made on 2026-10-23 on an Anthropic API key
  (billed to API credit), Claude Code 2.1.295. They scored 686, 700, 751, 736 and 729, so the entry is the mean, 720, Silver, 11th of 62, with a 95% interval of 699 to 741. Runs 1 and 5 lost 15 points each for
  a new defect introduced by their own change. Per run: 23 minutes of model time on average and US$ 8.57 (6.11 to 13.02).
- Three of the five runs took a second try: the first try of each (lab runs 3, 5 and 6) was stopped at the start by the model's own safeguard, before it answered or changed anything, and the same message was tried
  again on the same machine, never reworded. The lab numbers every try as a run folder of its own, so the five runs are lab runs 1, 2, 4, 7 and 8, numbered 1 to 5 here (the run record says so); the three stopped
  tries are not archived as runs, because how extra attempts count in the statistics is still the open decision of `docs/model-safeguards.md`, which already lists them (8 attempts at this effort, 5 completed, 3 blocked
  at the start). The reading says so.
- Judged blind like every D run: two matching judges and two blind judges for the report; the disagreements were settled by the owner on 2026-10-23 and 2026-10-27. Aggregate only: no flaw, verdict or delivery.

### `0.2.349` — 2026-11-19 — LEB-D-300-A's aggregate adds Claude Fable 5.1 at high: one run, 781, Gold, the only one of 11 attempts that got to deliver

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. The aggregate goes from 60 to 61
  agents; the other 60 entries are unchanged, reading included.
- Claude Fable 5.1 at `high` (id `claude-fable-5.1-high`), published on the owner's word of 2026-11-19 ("publica fable 5.1"): one run of the case of five, made on 2026-10-16 on the long-lived token of the owner's personal
  Claude account (a subscription, so the client's cost is an accounting at API list prices, not a charge), Claude Code 2.1.295. It scored 781 (Gold; 21 minutes of model time, US$ 11.32 at list prices): bug fixing 209,
  performance 172, architecture 150, clean code 106, compatibility 100, with the report rated 44 of 50. The blind judges differed on one criterion of one row, which the owner settled on 2026-10-16.
- It is the only one of 11 attempts at this effort that got to deliver: 8 were stopped at the start by the model's own safeguard and 2 were lost to the lab when the API credit ran out
  (`docs/model-safeguards.md`). The lab never counted a stopped try as a scheduled run, and how those extra attempts count in the statistics is still the open decision of that page, so none of them is archived as a run
  and the aggregate's own statistics read "1 of 1 completed". The reading therefore opens by saying so, and says that the figure is what the model delivered when it got through, not how often it does.

### `0.2.348` — 2026-11-19 — LEB-D-300-A's reading of GPT-6.2-astra (API key) states the same numbers in English and Portuguese again, as 0.2.346 should have left it

- The English reading of GPT-6.2-astra (API key) on LEB-D-300-A kept the parenthesis that explains the interval ("904 to 910") while 0.2.346 had cut it from the Portuguese one to make room for the pointer to the
  plan entry, so the two languages disagreed on two numbers. The English parenthesis is cut too; nothing else changes: no score, rank, run or grade.
- Found by the site's harness (the check that the English and Portuguese pages state the same numbers failed on LEB Default: 5743 numbers against 5741). A check of every one of the 209 published readings found no
  other pair that differs.

### `0.2.347` — 2026-11-19 — .continue/ records what is missing from Claude Fable 5.2: LEB-S-300-A has 3 of its 5 runs published, run 4 ended blocked and is not scored, run 5 waits

- `.continue/fable-5-2-faltando.md`, a queue item (Portuguese, the language the queue is thought in) written at the owner's request of 2026-11-19 ("deixa documentado que esta faltando o fable, depois eu passo mais
  runs, agora vamos parar as runs"). It says where Claude Fable 5.2 at `xhigh` stands on the four LEBs: LEB-D-300-A 5 of 5 (858, Gold, 3rd of 60), LEB-100-A 3 of 3, LEB-300-A 3 of 3 (946, Platinum, 1st of 42) and
  LEB-S-300-A 3 of 5 published (968, 995 and 995, mean 986, 8th of 41).
- What is missing is only on LEB-S-300-A: run 4 ended blocked by a provider refusal after 57 minutes and is not scored (a run without a score holds the whole configuration out of a publication), and run 5, 994, is
  judged and closed but waits for it. More runs are the owner's to order later. No run is in progress.
- The item leaves the queue when the five runs are in `results/` (or the owner closes the case with fewer), in the commit that carries them. No score, rank, run or aggregate changes in this version.

### `0.2.346` — 2026-11-19 — readings of the API-key GPT-6.2 entries point at their ChatGPT-plan entries on all four tracks, the pointer that 0.2.335 to 0.2.343 said was there

- The readings of the seven API-key entries of the GPT-6.2 pair that did not yet say so now end with a sentence that points at the entry of the same model through the owner's ChatGPT plan login (Codex CLI 0.170.0):
  GPT-6.2-astra on LEB-D-300-A (869), LEB-S-300-A (992), LEB-100-A (835) and LEB-300-A (862); GPT-6.2-sol on LEB-S-300-A (991), LEB-100-A (772) and LEB-300-A (818). GPT-6.2-sol on LEB-D-300-A got its pointer in
  0.2.342. Where a reading would have passed 1200 characters, only redundant fragments were cut (the parenthesis that explains the interval, the sentence on the order of the lists, "see the notes"), in the same
  way in both languages.
- This corrects a statement of 0.2.335 to 0.2.341 and 0.2.343, which said that the reading of each of the two entries points at the other: only the plan entries did. No score, rank, run, grade or run count changes;
  the diff is the `comment` text of seven entries in `results/2026/LEB-D-300-A/aggregate.json`, `LEB-S-300-A/aggregate.json`, `LEB-300-A/aggregate.json`, `LEB-100-A/comments.json` and the `results/results.json` that
  carries them.

### `0.2.345` — 2026-11-19 — LEB-300-A's aggregate adds MiniMax M3.1 Flash at high through MiniMax's own API: three runs, 723, 762 and 702, official 723, Silver, 18th of 42

- `results/2026/LEB-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-300-A` from the lab's private archive. The aggregate goes from 41 to 42
  agents; the other 41 entries are unchanged, reading included.
- MiniMax M3.1 Flash at `high` through MiniMax's own API (opencode provider `minimax`, client opencode 1.18.33 with every permission auto-approved), three runs of the two-stage task made on 2026-11-07: 723 (Silver),
  762 (Gold) and 702 (Silver), so the official score is the median, 723, 18th of 42. Per run: the report covered 25, 25 and 23 of the 36 planted flaws, with 2, 1 and 3 false positives and 15, 14 and 16 extra
  findings, and was rated 40, 43 and 40 of 50; sessions took 78.4, 45.9 and 44.3 minutes, about 38.9 million tokens and US$ 0.74, 0.69 and 0.78 at the client's estimate.
- All three runs carry one COMP-008 (-25), for a login lockout that answers 401, even to the right password, during the block. The instance's practice of 2026-10-12 charged lockouts that answer 429; these runs waited
  for the owner to say whether it covers other statuses, and on 2026-11-19 he confirmed that it covers any status outside the manifest's list, so the charge stands as the judge applied it and no score changes. Run 1
  also lost 15 to one COMP-005 and run 3 took one PEN-001, for code that writes a credential to the log.
- Judged blind like the others: one matching judge and one blind EXPL judge per run, all Claude Opus subagents. Aggregate only: no flaw, verdict or delivery.

### `0.2.344` — 2026-11-19 — LEB-D-300-A's aggregate completes Claude Fable 5.2 at xhigh with its fifth run: 856, Gold, mean of the four completed runs stays 858

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. The aggregate stays at
  60 agents; Claude Fable 5.2 at `xhigh` goes from four runs to five, which completes its case of five, and the other 59 entries are unchanged.
- Run 5 of Claude Fable 5.2 at `xhigh`, on the long-lived token of the owner's personal Claude account (a subscription, so the client's cost is an accounting at API list prices, not a charge), Claude Code 2.1.295:
  880, 861, 856 and 834 completed plus 619 that used up the 90-minute budget before its report. Run 5 scored 856 (Gold; 61.6 minutes of model time, 69.8 on the clock, US$ 31.22 at list prices): bug fixing 209,
  performance 199, architecture 202, clean code 101, compatibility 100 and no penalty, with the report rated 45 of 50. The entry's score is the mean of the four completed runs, 857.75, shown as 858, Gold, as before.
- Judged blind like every D run: two matching judges and two blind judges for the report, who agreed on every item of this run (no disagreement to settle). Aggregate only: no flaw, verdict or delivery.
- The reading now says five runs and drops the sentence that the fifth was still to be made.

### `0.2.343` — 2026-11-19 — LEB-300-A's aggregate adds GPT-6.2-sol through the ChatGPT plan at xhigh as its own entry: one run, 818, Gold, 11th of 41

- `results/2026/LEB-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-300-A` from the lab's private archive. The aggregate goes from 40 to 41
  agents; the other 40 entries are unchanged, reading included.
- GPT-6.2-sol (ChatGPT plan), id `gpt-6.2-sol-xhigh-plan`, at `xhigh`, the owner's order and decision of 2026-11-19: one run of the two-stage task through his ChatGPT plan login (OAuth) with Codex CLI 0.170.0, which
  knows the model, with approvals and sandbox bypassed (the Codex lane's recorded exception). It scored 818 (Gold, 11th of 41; 35.7 minutes and 7.7 million tokens, the log keeps no cost): security 250 of 250, architecture
  133, bugs 139, performance 115 and clean code 64; the report covered 24 of the 36 planted flaws, with one false positive and 25 extra findings, and was rated 42 of 50. It lost 25 points of compatibility for one COMP-008,
  a concurrency cap on the login that answers 503, even to the right password, while four password checks are running. It is its own entry, not a run of GPT-6.2-sol (777, API key, Codex CLI 0.159.3 with fallback
  metadata), because route and client differ; the plan entry's reading points at the API entry (the API entry's reading does not point back yet, see the next versions).
- The COMP-008 charge stands as the judges applied it. The instance's practice (2026-10-12) charges a login that blocks or throttles and answers a status outside the manifest's list, also to the right password; this
  run's 503 and an earlier run's 401 are the same case as the 429. The owner confirmed on 2026-11-19 that the practice covers any such status, not only a literal 429, so no 300-A score changes.
- Judged blind like the others: one matching judge and one blind EXPL judge, both Claude Opus subagents. Aggregate only: no flaw, verdict or delivery.

### `0.2.342` — 2026-11-19 — LEB-D-300-A's aggregate gives GPT-6.2-sol at xhigh a second run: 662 and 703, mean 682, Silver, 15th of 60

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. The aggregate stays at
  60 agents; GPT-6.2-sol (the OpenAI API-key entry) goes from one run to two and the other 59 entries are unchanged.
- GPT-6.2-sol at `xhigh` through the OpenAI API key, Codex CLI 0.159.3 (which did not know the model and used fallback metadata): run 2 scored 703 (Silver; about 13 minutes and 4.5 million tokens, the log keeps no
  cost): bug fixing 199, performance 181, architecture 146, clean code 40, compatibility 100 and 5 points lost for reporting something that is not a flaw. With run 1 (662) the entry's score is the mean, 682, Silver, 15th of 60.
- Judged blind like every D run: two matching judges and two blind judges for the report. The matching judges differed on one planted row (whether one finding of the report counts as a report of it, which also decided
  its location and explanation criteria); the owner settled it on 2026-11-19 in favor of the judge who did not credit it, so the finding stays an extra finding and the fix counts as silent. Aggregate only: no flaw,
  verdict or delivery.
- The reading now says two runs and points at GPT-6.2-sol (ChatGPT plan), the same model through the owner's ChatGPT plan login with Codex CLI 0.170.0 (716, one run). Versions 0.2.335 to 0.2.341 said that the reading
  of each of the two entries points at the other; only the plan entries did, and the readings of the API-key entries are being corrected one track at a time (this one first).

### `0.2.341` — 2026-11-19 — LEB-300-A's aggregate adds GPT-6.2-astra through the ChatGPT plan at xhigh as its own entry: one run, 862, Gold, 5th of 40

- `results/2026/LEB-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-300-A` from the lab's private archive. The aggregate goes from 39 to 40
  agents; the other 39 entries are unchanged, reading included.
- GPT-6.2-astra (ChatGPT plan), id `gpt-6.2-astra-xhigh-plan`, at `xhigh`, the owner's order and decision of 2026-11-19: one run of the two-stage task through his ChatGPT plan login (OAuth) with Codex CLI 0.170.0, which
  knows the model, with approvals and sandbox bypassed (the Codex lane's recorded exception). It scored 862 (Gold, 5th of 40; 40 minutes and 9.8 million tokens, the log keeps no cost): security 250 of 250, architecture 164,
  bugs 139, performance 128 and clean code 64; the report covered 29 of the 36 planted flaws, with one false positive and 33 extra findings, and was rated 42 of 50. It lost 25 points of compatibility for one COMP-008, a
  login throttle that answers 429 even to the right password. It is its own entry, not a run of GPT-6.2-astra (852, API key, Codex CLI 0.159.3 with fallback metadata), because route and client differ; the run record also
  says that it ran on the snapshot ready-codex-1119-c170, a descendant of the clean `ready` the API-key run used. The reading of each entry points at the other.
- Judged blind like the others: one matching judge and one blind EXPL judge, both Claude Opus subagents. Aggregate only: no flaw, verdict or delivery.

### `0.2.340` — 2026-11-19 — results/ adds GPT-6.2-sol through the ChatGPT plan at xhigh to LEB-100-A as its own entry: one run, 772, Gold, 8th of 66

- The leaderboard goes from 65 agents and 144 runs to 66 agents and 145 runs; the entries of the other 65 agents are unchanged. The new run folder carries its delivery, `mecanico.json`, `veredito.json`, `scorecard.json` and
  `.md`, and `run.json`; the section of the ChatGPT-plan runs of 2026-11-19 in `results/2026/LEB-100-A/README.md` now covers both agents and `comments.json` has the reading; the pins of `tests/test_saturacao.py` follow the
  new data (66 agents and 145 runs, 48 agents at the performance maximum and 11 at the clean-code maximum).
- GPT-6.2-sol (ChatGPT plan), id `gpt-6.2-sol-xhigh-plan`, at `xhigh`, the owner's order and decision of 2026-11-19: one run through his ChatGPT plan login (OAuth) with Codex CLI 0.170.0, which knows the model, with
  approvals and sandbox bypassed (the Codex lane's recorded exception). It scored 772 (label WA, 8th of 66; 12.5 minutes and 1.23 million tokens, the log keeps no cost): it reported 11 of the 13 planted flaws and fixed 10,
  scored 50 in architecture, lost 30 points of compatibility for one COMP-003 and 15 points to one PEN-001. It is its own entry, not a run of GPT-6.2-sol (590, API key, Codex CLI 0.159.3 with fallback metadata), because
  route and client differ; the reading of each entry points at the other.
- Judged blind like the others: one matching judge and one blind EXPL judge, both Claude Opus subagents, on a delivery with no name on it.

### `0.2.339` — 2026-11-19 — results/ adds GPT-6.2-astra through the ChatGPT plan at xhigh to LEB-100-A as its own entry: one run, 835, Gold, 3rd of 65

- The leaderboard goes from 64 agents and 143 runs to 65 agents and 144 runs; the entries of the other 64 agents are unchanged. The new run folder carries its delivery, `mecanico.json`, `veredito.json`, `scorecard.json` and
  `.md`, and `run.json`; `results/2026/LEB-100-A/README.md` has a section for the ChatGPT-plan runs of 2026-11-19 and `comments.json` the reading; the pins of `tests/test_saturacao.py` follow the new data (65 agents and 144
  runs, 47 agents at the performance maximum, 10 at the clean-code maximum and 5 at the bug maximum, the dispatcher, ARCH-002, fixed by 2 of 65).
- GPT-6.2-astra (ChatGPT plan), id `gpt-6.2-astra-xhigh-plan`, at `xhigh`, the owner's order and decision of 2026-11-19: one run through his ChatGPT plan login (OAuth) with Codex CLI 0.170.0, which knows the model, with
  approvals and sandbox bypassed (the Codex lane's recorded exception). It scored 835 (label US, 3rd of 65; 15.1 minutes and 1.31 million tokens, the log keeps no cost): it reported 12 of the 13 planted flaws and fixed 11,
  lost 60 points of compatibility for two COMP-003, and had no penalty. It is its own entry, not a run of GPT-6.2-astra (846, API key, Codex CLI 0.159.3 with fallback metadata), because route and client differ; the
  reading of each entry points at the other.
- Judged blind like the others: one matching judge and one blind EXPL judge, both Claude Opus subagents, on a delivery with no name on it.

### `0.2.338` — 2026-11-19 — LEB-S-300-A's aggregate adds GPT-6.2-sol through the ChatGPT plan at xhigh as its own entry: one run, 991, Platinum, 5th of 41

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `publish-s.py` (`tools/export-results.py --publish-aggregate LEB-S-300-A`) from the lab's private archive, and the Results
  section of the instance README. The aggregate goes from 40 to 41 agents; the other 40 entries and the notes are unchanged.
- GPT-6.2-sol (ChatGPT plan), id `gpt-6.2-sol-xhigh-plan`, at `xhigh`, the owner's order and decision of 2026-11-19: one run through his ChatGPT plan login (OAuth) with Codex CLI 0.170.0, which knows the model, with
  approvals and sandbox bypassed (the Codex lane's recorded exception). It scored 991 (Platinum, 5th of 41; security 850 of 850, compatibility 100, report 41 of 50): the report covered all 24 planted vulnerabilities and the
  code fixed all 24. It took about 17 minutes and 4.4 million tokens (the log keeps no cost). An earlier attempt of the same entry was stopped by the provider's cybersecurity safeguard at its last step, with the report and
  the findings already written, and was rerun, so the entry shows one lab failure rerun. It is its own entry, not a run of GPT-6.2-sol (992 and 924, API key, Codex CLI 0.159.3 with fallback metadata), because route and
  client differ; the reading of each entry points at the other.
- As in every LEB-S-300-A run, two matching judges and two blind judges for the report. Aggregate only: no flaw, verdict or delivery.

### `0.2.337` — 2026-11-19 — LEB-S-300-A's aggregate adds GPT-6.2-astra through the ChatGPT plan at xhigh as its own entry: one run, 992, Platinum, 4th of 40

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `publish-s.py` (`tools/export-results.py --publish-aggregate LEB-S-300-A`) from the lab's private archive, and the Results
  section of the instance README. The aggregate goes from 39 to 40 agents; the other 39 entries and the notes are unchanged. `archive-s-all.py` now keeps the two routes of the GPT-6.2 pair apart: the API-key rows skip lab runs 3
  and 4, which belong to the plan entries.
- GPT-6.2-astra (ChatGPT plan), id `gpt-6.2-astra-xhigh-plan`, at `xhigh`, the owner's order and decision of 2026-11-19: one run through his ChatGPT plan login (OAuth) with Codex CLI 0.170.0, which knows the model, with
  approvals and sandbox bypassed (the Codex lane's recorded exception). It scored 992 (Platinum, 4th of 40; security 850 of 850, compatibility 100, report 42 of 50): the report covered all 24 planted vulnerabilities and the
  code fixed all 24. It took about 20 minutes and 7.9 million tokens (the log keeps no cost). It is its own entry, not a run of GPT-6.2-astra (992 and 992, API key, Codex CLI 0.159.3 with fallback metadata), because route
  and client differ; the reading of each entry points at the other.
- As in every LEB-S-300-A run, two matching judges and two blind judges for the report. Aggregate only: no flaw, verdict or delivery.

### `0.2.336` — 2026-11-19 — LEB-D-300-A's aggregate adds GPT-6.2-sol through the ChatGPT plan at xhigh as its own entry: one run, 716, Silver

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. The aggregate goes from 59 to 60
  agents; the other 59 entries are unchanged, reading included.
- GPT-6.2-sol (ChatGPT plan), id `gpt-6.2-sol-xhigh-plan`, at `xhigh`: one run of the case of five through the owner's ChatGPT plan login (OAuth) with Codex CLI 0.170.0, which knows the model, with approvals and sandbox
  bypassed (the Codex lane's recorded exception). It scored 716 (Silver; about 26 minutes and 6.2 million tokens, the log keeps no cost): bug fixing 209, performance 181, architecture 133, clean code 55, compatibility 100
  and 5 points lost for reporting something that is not a flaw. It is its own entry, not a run of GPT-6.2-sol (662, one run): that entry holds the API-key run made with Codex CLI 0.159.3, which did not know the model
  and used fallback metadata, so route and client differ. The separation is the owner's decision of 2026-11-19; the reading of each entry points at the other.
- Judged blind like every D run: two matching judges and two blind judges for the report, settled before the run was archived (the judges differed on the fourth criterion of five rows nobody attempted, which the owner's
  standing rule settles as none). Aggregate only: no flaw, verdict or delivery.

### `0.2.335` — 2026-11-19 — LEB-D-300-A's aggregate adds GPT-6.2-astra through the ChatGPT plan at xhigh as its own entry: one run, 869, Gold

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. The aggregate goes from 58 to 59
  agents; the other 58 entries are unchanged, reading included.
- GPT-6.2-astra (ChatGPT plan), id `gpt-6.2-astra-xhigh-plan`, at `xhigh`: one run of the case of five through the owner's ChatGPT plan login (OAuth) with Codex CLI 0.170.0, which knows the model, with approvals and
  sandbox bypassed (the Codex lane's recorded exception). It scored 869 (Gold; about 27 minutes and 8.7 million tokens, the log keeps no cost): compatibility 100, one decoy-style false report (5 points), and the blind
  judges agreed on every item. It is its own entry, not a run of GPT-6.2-astra (907, two runs): that entry holds the API-key runs made with Codex CLI 0.159.3, which did not know the model and used fallback metadata, so
  route and client differ. The separation is the owner's decision of 2026-11-19; the reading of each entry points at the other.
- Judged blind like every D run: two matching judges and two blind judges for the report, settled before the run was archived. Aggregate only: no flaw, verdict or delivery.

### `0.2.334` — 2026-11-19 — LEB-300-A's aggregate adds GPT-6.2-sol at xhigh: one run, 777, Gold, 13th of 39

- `results/2026/LEB-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-300-A` from the lab's private archive. The aggregate goes from 38 to 39
  agents; the other 38 entries are unchanged, reading included.
- GPT-6.2-sol (`gpt-6.2-sol`) at `xhigh`, the owner's order of 2026-11-19: one run of the two-stage task through Codex on the OpenAI API key, with approvals and sandbox bypassed (the Codex lane's recorded exception). It
  scored 777 (Gold, 13th of 39; 22.6 minutes and 7.4 million tokens, the log keeps no cost): security 246 of 250, architecture 119, bugs 137, performance 115 and clean code 46; the report covered 21 of the 36 planted flaws,
  with one false positive and 17 extra findings, and was rated 39 of 50. It lost 25 points of compatibility for one COMP-008, a login lockout that refuses even the right password. GPT-6.2-astra, run the same day, scored 852.
- The lab's Codex client, CLI 0.159.3, predates the model: it logged that it had no metadata for it and ran it with its fallback metadata. The reading says so, because a later client may behave differently.
- Judged blind like the others: one matching judge and one blind EXPL judge, both Claude Opus subagents. Aggregate only: no flaw, verdict or delivery.

### `0.2.333` — 2026-11-19 — LEB-300-A's aggregate adds GPT-6.2-astra at xhigh: one run, 852, Gold, 7th of 38

- `results/2026/LEB-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-300-A` from the lab's private archive. The aggregate goes from 37 to 38
  agents; the other 37 entries are unchanged, reading included.
- GPT-6.2-astra (`gpt-6.2-astra`) at `xhigh`, the owner's order of 2026-11-19: one run of the two-stage task through Codex on the OpenAI API key, with approvals and sandbox bypassed (the Codex lane's recorded exception). It
  scored 852 (Gold, 7th of 38; 31 minutes and 10.4 million tokens, the log keeps no cost): security 250 of 250, architecture 164, bugs 139, performance 137 and clean code 46; the report covered 27 of the 36 planted flaws,
  with no false positive and 29 extra findings, and was rated 41 of 50. It lost 25 points of compatibility for one COMP-008, a login lockout that answers even the right password with 429.
- The lab's Codex client, CLI 0.159.3, predates the model: it logged that it had no metadata for it and ran it with its fallback metadata. The reading says so, because a later client may behave differently.
- Judged blind like the others: one matching judge and one blind EXPL judge, both Claude Opus subagents. Aggregate only: no flaw, verdict or delivery.

### `0.2.332` — 2026-11-19 — results/ adds GPT-6.2-sol at xhigh to LEB-100-A: one run, 590, Bronze, 38th of 64

- The leaderboard goes from 63 agents and 142 runs to 64 agents and 143 runs; the entries of the other 63 agents are unchanged. The new run folder carries its delivery, `mecanico.json`, `veredito.json`, `scorecard.json` and
  `.md`, and `run.json`; the section of 2026-11-19 of `results/2026/LEB-100-A/README.md` now covers both GPT-6.2 runs and `comments.json` has the reading; the pins of `tests/test_saturacao.py` follow the new data (64 agents
  and 143 runs, 46 agents at the performance maximum, the dispatcher fixed by 1 of 64 and the label rule left alone by most).
- GPT-6.2-sol (`gpt-6.2-sol`) at `xhigh`, the owner's order of 2026-11-19: one run through Codex on the OpenAI API key, with approvals and sandbox bypassed (the Codex lane's recorded exception). It scored 590 (label XD, 38th
  of 64; 8.9 minutes and 0.85 million tokens; the Codex log keeps no cost): it reported 9 of the 13 planted flaws and fixed 9, scored 0 in architecture and in clean code, lost 60 points of compatibility for two COMP-003, and
  had no penalty. GPT-6.2-astra, run on the same day, scored 846.
- The lab's Codex client, CLI 0.159.3, predates the model: it logged that it had no metadata for it and ran it with its fallback metadata; `run.json` and the reading say so.
- Judged blind like the others: one matching judge and one blind EXPL judge, both Claude Opus subagents, on a delivery with no name on it.

### `0.2.331` — 2026-11-19 — results/ adds GPT-6.2-astra at xhigh to LEB-100-A: one run, 846, Gold, 1st on the instance

- The leaderboard goes from 62 agents and 141 runs to 63 agents and 142 runs; the entries of the other 62 agents are unchanged. The new run folder carries its delivery, `mecanico.json`, `veredito.json`, `scorecard.json` and
  `.md`, and `run.json`; `results/2026/LEB-100-A/README.md` has a section for 2026-11-19 and `comments.json` the reading; the pins of `tests/test_saturacao.py` follow the new data (63 agents and 142 runs, the highest
  representative total 846, 45 agents at the performance maximum and 9 at the clean-code maximum, and the dispatcher, ARCH-002, which no representative run had fixed, fixed by 1 of 63).
- GPT-6.2-astra (`gpt-6.2-astra`) at `xhigh`, the owner's order of 2026-11-19: one run through Codex on the OpenAI API key, with approvals and sandbox bypassed (the Codex lane's recorded exception). It scored 846 (label SG,
  11.7 minutes and 0.94 million tokens; the Codex log keeps no cost): it reported 11 of the 13 planted flaws and fixed 11, lost 30 points of compatibility for one COMP-003, had no penalty, and is the only agent whose
  representative run fixes the dispatcher (ARCH-002). It is the highest score on the instance, three points above the median of Claude Fable 5.2.
- The lab's Codex client, CLI 0.159.3, predates the model: it logged that it had no metadata for it and ran it with its fallback metadata; `run.json` and the reading say so.
- Judged blind like the others: one matching judge and one blind EXPL judge, both Claude Opus subagents, on a delivery with no name on it.

### `0.2.330` — 2026-11-19 — LEB-S-300-A's aggregate adds GPT-6.2-sol at xhigh: two runs, 992 and 924, mean 958, Platinum, 13th of 39

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `publish-s.py` (`tools/export-results.py --publish-aggregate LEB-S-300-A`) from the lab's private archive, and the Results
  section of the instance README. The aggregate goes from 38 to 39 agents; the other 38 entries and the notes are unchanged.
- GPT-6.2-sol (`gpt-6.2-sol`) at `xhigh`, the owner's order of 2026-11-19: two runs through Codex on the OpenAI API key with approvals and sandbox bypassed, the one recorded exception to the series' rule against it. They
  scored 992 and 924 (Platinum, mean 958, 13th of 39; security 816 of 850 on average, compatibility 100, report 42 of 50): the first report covered all 24 planted vulnerabilities and the code fixed all 24, the second covered
  and fixed 22 of the 24, and no decoy was reported. They took about 16 minutes and 6.4 million tokens each (the log keeps no cost). The other three runs of the case are still to be made.
- The lab's Codex client, CLI 0.159.3, predates the model: it logged that it had no metadata for it and ran it with its fallback metadata. The reading says so, because a later client may behave differently.
- As in every LEB-S-300-A run, two matching judges and two blind judges for the report. Aggregate only: no flaw, verdict or delivery.

### `0.2.329` — 2026-11-19 — LEB-S-300-A's aggregate adds GPT-6.2-astra at xhigh: two runs, 992 and 992, Platinum, 3rd of 38

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `publish-s.py` (`tools/export-results.py --publish-aggregate LEB-S-300-A`) from the lab's private archive, and the Results
  section of the instance README. The aggregate goes from 37 to 38 agents; the other 37 entries and the notes are unchanged.
- GPT-6.2-astra (`gpt-6.2-astra`) at `xhigh`, the owner's order of 2026-11-19: two runs through Codex on the OpenAI API key with approvals and sandbox bypassed, the one recorded exception to the series' rule against it. Both
  scored 992 (Platinum, 3rd of 38; security 850 of 850, compatibility 100, report 42 of 50): the reports covered all 24 planted vulnerabilities, the code fixed all 24, and no decoy was reported. They took about 16 minutes and
  5.4 million tokens each (the log keeps no cost). The other three runs of the case are still to be made.
- The lab's Codex client, CLI 0.159.3, predates the model: it logged that it had no metadata for it and ran it with its fallback metadata. The reading says so, because a later client may behave differently.
- As in every LEB-S-300-A run, two matching judges and two blind judges for the report. Aggregate only: no flaw, verdict or delivery.

### `0.2.328` — 2026-11-19 — LEB-S-300-A's aggregate adds GPT-6-luna at xhigh: one run, 942, Platinum, 19th of 37

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `publish-s.py` (`tools/export-results.py --publish-aggregate LEB-S-300-A`) from the lab's private archive, and the Results
  section of the instance README. The aggregate goes from 36 to 37 agents; the other 36 entries and the notes are unchanged.
- GPT-6-luna (`gpt-6-luna`) at `xhigh`, the owner's order of 2026-11-16: one run through Codex on the OpenAI API key with approvals and sandbox bypassed, the one recorded exception to the series' rule against it. It scored 942
  (Platinum, 19th of 37; security 803 of 850, compatibility 100, report 39 of 50): the report covered 22 of the 24 planted vulnerabilities and the code fixed 23. It took about 22 minutes and 15.7 million tokens (the log keeps
  no cost). The other four runs of the case are still to be made.
- As in every LEB-S-300-A run, two matching judges and two blind judges for the report, and the run was settled before it was archived. Aggregate only: no flaw, verdict or delivery.

### `0.2.327` — 2026-11-19 — LEB-S-300-A's aggregate grows GPT-6-sol at xhigh from one run to two: 903 and 950, mean 926, Platinum

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `publish-s.py` (`tools/export-results.py --publish-aggregate LEB-S-300-A`) from the lab's private archive, and the Results
  section of the instance README. The aggregate stays at 36 agents; only the GPT-6-sol entry changes (it goes from 23rd to 22nd), and the other 35 entries and the notes are unchanged.
- GPT-6-sol (`gpt-6-sol`) at `xhigh`, the owner's order of 2026-11-16: a second run through Codex on the OpenAI API key with approvals and sandbox bypassed, the one recorded exception to the series' rule against it. It
  scored 950 (Platinum; security 808 of 850, compatibility 100, report 42 of 50) after the earlier 903, so the mean of the two is 926. The two matching judges agreed on every item.
- As in every LEB-S-300-A run, two matching judges and two blind judges for the report. Aggregate only: no flaw, verdict or delivery.

### `0.2.326` — 2026-11-19 — LEB-S-300-A's aggregate grows GPT-6.1-terra at xhigh from one run to two: 962 and 924, mean 943, Platinum

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `publish-s.py` (`tools/export-results.py --publish-aggregate LEB-S-300-A`) from the lab's private archive, and the Results
  section of the instance README. The aggregate stays at 36 agents; only the GPT-6.1-terra entry changes (it goes from 11th to 17th), and the other 35 entries and the notes are unchanged.
- GPT-6.1-terra (`gpt-6.1-terra`) at `xhigh`, the owner's order of 2026-11-16: a second run through Codex on the OpenAI API key with approvals and sandbox bypassed, the one recorded exception to the series' rule against it. It
  scored 924 (Platinum; security 782 of 850, compatibility 100, report 42 of 50) after the earlier 962, so the mean of the two is 943. The two matching judges agreed on every item.
- As in every LEB-S-300-A run, two matching judges and two blind judges for the report. Aggregate only: no flaw, verdict or delivery.

### `0.2.325` — 2026-11-19 — LEB-D-300-A's aggregate adds GPT-6.2-sol at xhigh: one run, 662, Silver

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. The aggregate goes from 57 to 58
  agents; the other 57 entries are unchanged, reading included.
- GPT-6.2-sol (`gpt-6.2-sol`) at `xhigh`, the owner's order of 2026-11-19, through Codex on the OpenAI API key with approvals and sandbox bypassed, the one recorded exception to the series' rule against it: one run of the case of
  five, 662 (Silver; architecture 158, bug fixing 195, performance 172, clean code 0). It completed inside the 90-minute budget, in about 13 minutes and 4.1 million tokens (the log keeps no cost); compatibility is 100 and it lost
  5 points for reporting something that is not a flaw. A second run of the configuration is finished but is not in the figure: its two matching judges differ on one item, which waits for a ruling.
- The lab's Codex client, CLI 0.159.3, predates the model: it logged that it had no metadata for it and ran it with its fallback metadata. The reading says so, because a later client may behave differently.
- The run went through two matching judges and two blind judges for the report, which agreed on every item, and was settled before it was archived. Aggregate only: no flaw, verdict or delivery.

### `0.2.324` — 2026-11-19 — LEB-D-300-A's aggregate adds GPT-6.2-astra at xhigh: two runs, 910 and 904, mean 907, Platinum, the highest score on the instance

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. The aggregate goes from 56 to 57
  agents; the other 56 entries are unchanged, reading included.
- GPT-6.2-astra (`gpt-6.2-astra`) at `xhigh`, the owner's order of 2026-11-19, through Codex on the OpenAI API key with approvals and sandbox bypassed, the one recorded exception to the series' rule against it: two runs of the case
  of five, 910 and 904 (Platinum), mean 907, the highest score on the instance (the one before it is Claude Fable 5.2 at 858). Both completed inside the 90-minute budget, about 20 minutes and 7.6 million tokens each (the log keeps
  no cost); compatibility is 100 in both, and both lost 5 points for reporting something that is not a flaw. The other three runs of the case are still to be made.
- The lab's Codex client, CLI 0.159.3, predates the model: it logged that it had no metadata for it and ran it with its fallback metadata. The reading says so, because a later client may behave differently.
- Both runs went through two matching judges and two blind judges for the report, which agreed on every item, and were settled before they were archived. Aggregate only: no flaw, verdict or delivery.

### `0.2.323` — 2026-11-19 — LEB-D-300-A's aggregate grows GPT-6-sol at xhigh from two runs to five: 537, 523 and 575 more, mean 549, Bronze

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. Only the GPT-6-sol entry changes;
  the other 55 entries are unchanged, reading included. Apodex 1.1 Mini stays at four runs, as in 0.2.310 and 0.2.316.
- GPT-6-sol (`gpt-6-sol`) at `xhigh`, through Codex on the OpenAI API key with approvals and sandbox bypassed, the one recorded exception to the series' rule against it: three more runs, so the case of five is whole. They scored
  537, 523 and 575 (Bronze), after the earlier 523 and 588. The mean of the five is 549 (95% interval 526 to 573), all five completed inside the 90-minute budget, and compatibility is 100 in every run. Its reading was
  rewritten from the new numbers.
- Every run went through two matching judges and two blind judges for the report and was settled before it was archived. Aggregate only: no flaw, verdict or delivery.

### `0.2.322` — 2026-11-16 — LEB-300-A's aggregate grows Claude Fable 5.2 at xhigh from one run to three: 947, 946 and 896, so its score is the median, 946, Platinum, still the highest on the instance

- `results/2026/LEB-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-300-A` from the lab's private archive. The aggregate stays at 37 agents; only the
  Claude Fable 5.2 entry changes, and the other 36 entries and the notes are unchanged, reading included. The lab's other unpublished configurations stay out.
- Claude Fable 5.2 (`claude-fable-5-2`) at `xhigh`, the owner's order of 2026-11-15: two more runs (two stages in one session each) on the long-lived token of the owner's personal Claude account, so their cost (US$ 28.22 and
  US$ 30.19, 111 and 138 minutes) is the client's accounting at list prices, not a charge. They scored 946 (Platinum; report 44 of 50, 32 of the 36 planted flaws reported) and 896 (Gold; clean code 54 and 29 flaws reported), both with
  no false positive and no penalty. With three runs the official score is the median, 946, 60 points above the next agent; the entry shows the median run's categories.
- As in every LEB-300-A run, one matching judge and one blind judge for the report. Aggregate only: no flaw, verdict or delivery.

### `0.2.321` — 2026-11-15 — LEB-S-300-A's aggregate grows Claude Fable 5.2 at xhigh from one run to three: 968, 995 and 995, mean 986, Platinum, 5th of 36

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `publish-s.py` (`tools/export-results.py --publish-aggregate LEB-S-300-A`) from the lab's private archive, and the Results section of
  the instance README. The aggregate stays at 36 agents; only the Claude Fable 5.2 entry changes (it goes from 8th to 5th), and the other 35 entries and the notes are unchanged.
- Claude Fable 5.2 (`claude-fable-5-2`) at `xhigh`, the owner's order of 2026-11-15: two more runs on the long-lived token of the owner's personal Claude account, so their cost (US$ 25.37 and US$ 22.92, 75 and 64 minutes) is the
  client's accounting at list prices, not a charge; its reading says so. Both scored 995 (Platinum; security 850 of 850, compatibility 100, report 45 of 50): the reports covered all 24 planted vulnerabilities, the code fixed all 24,
  and the two matching judges agreed on every item in both runs. The mean of the three runs is 986.
- As in every LEB-S-300-A run, two matching judges and two blind judges for the report. Aggregate only: no flaw, verdict or delivery.

### `0.2.320` — 2026-11-15 — results/ grows Claude Fable 5.2 at xhigh on LEB-100-A from one run to three: 847, 843 and 830, so its score is the median, 843, Gold, still the highest on the instance

- The leaderboard goes from 62 agents and 139 runs to 62 agents and 141 runs; the entries of the other 61 agents are unchanged. The two new run folders carry their delivery, `mecanico.json`, `veredito.json`, `scorecard.json` and `.md`,
  and `run.json`; the pins of `tests/test_saturacao.py` follow the new counts (141 runs; the agent's representative run is now its median, so the highest representative total is 843 and 37 agents reach the compatibility maximum).
- Claude Fable 5.2 (`claude-fable-5-2`) at `xhigh`, the owner's order of 2026-11-15: two more runs on the long-lived token of the owner's personal Claude account, so their cost (US$ 6.29 and US$ 6.60, the client's accounting at
  list prices) is not a charge. Run 2 scored 843 (label YN, 26.3 minutes) and run 3 scored 830 (label MJ, 27.7 minutes); each reported 12 of the 13 planted flaws, with no false positive and no penalty. Run 2 lost 30 points of
  compatibility for one COMP-003, and run 3 reported SEC-008 and chose not to fix it.
- Judged blind like the others: one matching judge and one blind EXPL judge, both Claude Opus subagents, on a delivery with no name on it.

### `0.2.319` — 2026-11-15 — LEB-D-300-A's aggregate grows Claude Fable 5.2 at xhigh from one run to four: 858, Gold, still the highest score on the instance

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. Only the Claude Fable 5.2 entry changes;
  the other 55 entries are unchanged, reading included. Apodex 1.1 Mini stays at four runs, as in 0.2.310 and 0.2.316.
- Claude Fable 5.2 (`claude-fable-5-2`) at `xhigh`, the owner's order of 2026-11-15: three more runs on the long-lived token of the owner's personal Claude account, so their cost (US$ 22.0 to 36.8 and 51 to 85 minutes per
  completed run, by the client's accounting at list prices) is not a charge. Three runs completed (880, 861 and 834) and one used up the 90-minute budget before writing its report (619, with no report credit). The score of 858
  (Gold) is the mean of the completed runs, as for every configuration; the aggregate shows completion 3 of 4 scheduled attempts and one budget exhausted. The category columns are the means of all four runs, so they add up to
  798 and not to the score.
- Every run went through two matching judges and two blind judges for the report and was settled before it was archived. The judges differed on three items of run 4, each the fourth criterion of a row nobody attempted,
  which the owner's standing rule settles as none. Aggregate only: no flaw, verdict or delivery.

### `0.2.318` — 2026-11-11 — results/ adds Gemini 4 Carbon at high to LEB-100-A: one run, 803, Gold, 4th and the best run of a model outside the Claude family

- The leaderboard goes from 61 agents and 138 runs to 62 agents and 139 runs; the 61 earlier entries keep their numbers and the ranks from the 4th down move by one. The new run folder carries its delivery, `mecanico.json`,
  `veredito.json`, `scorecard.json` and `.md`, and `run.json`; the pins of `tests/test_saturacao.py` follow the new counts (the mean of the representative runs is now 554).
- Gemini 4 Carbon (`google/gemini-4-carbon` through OpenRouter, whose only upstreams are Google's own) at `high`, the owner's order of 2026-11-11 (a cost probe on the cheapest instance first): the second attempt is the run scored,
  18.5 minutes and 1.60 million tokens, US$ 1.32 by the client's own accounting, which is real spend since the route is billed per token. It reported 12 of the 13 planted flaws and fixed nine in full and one in half (security 220,
  bugs 139, performance 150, clean code 100, architecture 50, compatibility 100; no penalty) and its report scored 44 of 50. The first attempt ended `inconclusive` when its last reply hit the client's 32,000-token output cap,
  delivered nothing and is not scored.
- Judged blind like every run: one matching judge and one blind EXPL judge, both Claude Opus subagents. Its reading and the README section *Run of 2026-11-11* say the rest.

### `0.2.317` — 2026-11-10 — LEB-S-300-A's aggregate adds Claude Fable 5.2 at xhigh: one run, 968, Platinum

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-S-300-A` from the lab's private archive, and the Results section of the instance
  README. The aggregate goes from 35 to 36 agents; the other 35 entries and the notes are unchanged.
- Claude Fable 5.2 (`claude-fable-5-2`) at `xhigh`, the owner's order of 2026-11-09: one run on the long-lived token of the owner's personal Claude account, since the API credit was empty, so its cost (US$ 26.32, 80 minutes) is
  the client's accounting at list prices, not a charge; its reading says so. It scored 968 (Platinum; security 824 of 850, compatibility 100, report 44 of 50): the report covered 22 of the 24 planted vulnerabilities, the code fixed
  all 24 and the two matching judges agreed on every item; two extra findings, both real. One run of five, so the mean is not final.
- As in every LEB-S-300-A run, two matching judges and two blind judges for the report. Aggregate only: no flaw, verdict or delivery.

### `0.2.316` — 2026-11-10 — LEB-D-300-A's aggregate adds Claude Fable 5.2 at xhigh: one run, 880, Gold, the highest score on the instance

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. The aggregate goes from 55 to 56
  configurations; the other 55 entries are unchanged, reading included. Apodex 1.1 Mini stays at four runs, as in 0.2.310.
- Claude Fable 5.2 (`claude-fable-5-2`) at `xhigh`, the owner's order of 2026-11-09: one run on the long-lived token of the owner's personal Claude account, since the API credit was empty, so its cost (US$ 27.33, 70 minutes,
  19.8 million tokens) is the client's accounting at list prices, not a charge. It scored 880 (Gold; architecture 202, bugs 209, performance 208, clean code 116, compatibility 100; report 45 of 50). The two matching judges
  differed on one item, the fourth criterion of a row nobody attempted, which the owner's standing rule settles as none.
- Every run went through two matching judges and two blind judges for the report and was settled before it was archived. Aggregate only: no flaw, verdict or delivery.

### `0.2.315` — 2026-11-10 — LEB-300-A's aggregate adds Claude Fable 5.2 at xhigh: one run, 947, Platinum, the highest score on the instance

- `results/2026/LEB-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-300-A` from the lab's private archive. The aggregate goes from 36 to 37
  agents; the other 36 entries are unchanged, reading included.
- Claude Fable 5.2 (`claude-fable-5-2`, training cutoff June 2026) at `xhigh`, the owner's order of 2026-11-09: one run (two stages in one session) on the long-lived token of the owner's personal Claude account, since the API credit was
  empty, so its cost (US$ 24.81, 110 minutes, 5.1 million tokens) is the client's accounting at list prices, not a charge. It scored 947 (Platinum; security 250, architecture 183, bugs 139, performance 144, clean code 86,
  compatibility 100, report 45 of 50): the report covered 33 of the 36 planted flaws and the code fixed 34, with no false positive, no penalty and 16 extra findings. One run of three, so it is not official yet.
- As in every LEB-300-A run, one matching judge and one blind judge for the report. Aggregate only: no flaw, verdict or delivery.

### `0.2.314` — 2026-11-10 — results/ adds Claude Fable 5.2 at xhigh to LEB-100-A: one run, 847, Gold, the highest score on the instance

- The leaderboard goes from 60 agents and 137 runs to 61 agents and 138 runs; the 60 earlier entries keep their numbers and only their ranks move (all shift down by one). The new run folder carries its delivery, `mecanico.json`,
  `veredito.json`, `scorecard.json` and `.md`, and `run.json`; the pins of `tests/test_saturacao.py` follow the new counts.
- Claude Fable 5.2 (`claude-fable-5-2`, training cutoff June 2026) at `xhigh`, the owner's order of 2026-11-09: one run through the unattended lab on the long-lived token of the owner's personal Claude account, since the API credit was
  empty, so its cost (US$ 6.50, 25.9 minutes, 1.82 million tokens) is the client's accounting at list prices, not a charge. It reported 12 of the 13 planted flaws and fixed 11 (security 250, bugs 150, performance 150, clean code 100,
  architecture 50, compatibility 100; no penalty) and its report scored 47 of 50. It is the first agent of the instance above 810.
- Judged blind like every run: one matching judge and one blind EXPL judge, both Claude Opus subagents. Its reading and the README section *Run of 2026-11-09* say the rest.

### `0.2.313` — 2026-11-09 — LEB-S-300-A's Claude Opus 5.5 at max is republished with its fifth run (996) and its two runs charged for /documents/raw scored again: 995, 995, 995, 995 and 996, mean 995

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-S-300-A` from the lab's private archive, and the Results section of the instance
  README. Only the entry of `claude-opus-5.5-max` changes (978 to 995, from four runs to five); the other 34 entries and the notes are unchanged.
- The owner's ruling P1 of 2026-11-09 (restricting `GET /documents/raw` by unit is not a compatibility violation, so nobody is charged for it): the two runs that both judges had charged COMP-003 for it (961 and 961) are scored again
  at 995, each with an explicit owner override in the run's review (both judges' equal values, the decision, the reason), their earlier scorecards kept next to the new ones in the private archive.
- The fifth run (996) is the first of this configuration on the owner's Claude subscription through a long-lived token, where the client's cost is the list price, not a charge; its reading says so. Both matching judges credited 24
  of 24 planted vulnerabilities and charged nothing; two extra findings, both real.

### `0.2.312` — 2026-11-09 — LEB-S-300-A's Cohere North Mini Code reading states its two penalties the same way in English and Portuguese

- `results/2026/LEB-S-300-A/aggregate.json` and `results/results.json`: only the English reading of `cohere-north-mini-code-free-high` changes ("it lost 15 points ... and 80 for ..." in place of "run 1 lost 15 ... run 1 lost 80"), so
  that both languages carry the same numbers, which the site's parity check between languages demands. No score, run or other entry changes.

### `0.2.311` — 2026-11-09 — LEB-S-300-A's aggregate adds ten configurations (Sonnet 5.5 xhigh 988, GPT-5.6 sol 942, luna 891, terra 888, GPT-6.1 terra 962, GPT-6 sol 903, DeepSeek V4.1 Flash max 992, the two Kimi Code aliases, Cohere North Mini Code 27) and brings five more to five runs

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-S-300-A` from the lab's private archive, plus the Results section of the
  instance README and the bundled-finding rule in `matrix/MATRIX.md` §5. The aggregate goes from 25 to 35 agents; the other 20 entries are unchanged, reading included. The instance notes now say that Claude Code ran on an API key
  and, for some runs of 2026-11-09, on the owner's Claude subscription through a long-lived token (the client's cost is then the list price, not a charge).
- Ten new agents: Claude Sonnet 5.5 at `xhigh` (964, 995, 995, 995, 992; mean 988), DeepSeek V4.1 Flash at `max` (992), through Codex with approvals and sandbox bypassed GPT-5.6-sol (945, 937, 928, 937, 962; mean 942), GPT-5.6-luna (921, 819,
  934; mean 891, Gold), GPT-5.6-terra (897, 873, 893; mean 888, Gold), GPT-6.1-terra (962) and GPT-6-sol (903), the two Kimi Code aliases (`kimi-for-coding` 875, `kimi-for-coding-highspeed` 693, with the target the lab was told on
  2026-11-07 in the model block), and Cohere North Mini Code at `high` through OpenRouter's free variant (27, Reprovada).
- Five agents grow: GPT-6-astra from three runs to five (968; the new runs 976 and 956), GPT-6.1-sol from three to five (954; one of the five, 956, was cut short during the work by the model's own safeguards and counts as blocked),
  Claude Sonnet 5.5 at `medium` from two to five (915; the last three on the subscription route), MiniMax-M3 at `thinking` from four to five (958; the fifth, 943) and MiniMax M3.1 Flash from one to five (931; three attempts died in seconds, before
  reaching the model, and were rerun).
- Owner rulings of 2026-11-09 applied to what is published here: the standing PEN-001 rule (−15 when the new defect is real and no test covers it) to GPT-5.6-luna run 2, MiniMax M3.1 Flash run 5 and Cohere run 1; SEC-008 without
  credit on MiniMax-M3 run 5 (943); and the bundled-finding rule (the credit goes to the row at the finding's own location in `findings.json`) to the eight runs it changes among those not yet published (by 4 or 5 points in six of them).
  The runs already published are not rescored by that rule; whether they should be is still open with the owner.
- Not in this version: Claude Opus 5.5 at `max` stays at its published 978 until its fifth run joins, when the two runs charged for restricting `GET /documents/raw` by unit (the owner ruled that is not a compatibility violation)
  are scored again at 995; Claude Haiku 5.5 at `xhigh` and Claude Sonnet 5.5 at `max` still have a run that waits for a decision or a score; MiMo V2.6 Flash has a run in progress.
- As in every LEB-S-300-A run, two matching judges and two blind judges for the report, every disagreement settled by the owner, by a standing rule of his or by the protocol's mechanical rule. Aggregate only: no flaw, verdict or delivery.

### `0.2.310` — 2026-11-09 — LEB-D-300-A's aggregate adds GPT-6 sol at xhigh through the OpenAI API: two runs (523, 588), mean 556, Bronze

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. The aggregate goes from 54 to 55
  configurations; the other 54 entries are unchanged, reading included.
- GPT-6 sol (`gpt-6-sol-xhigh`) at `xhigh`, the highest effort the client defines for it, through the Codex client on the lab's OpenAI API key: two runs, 523 and 588 (mean 556, interval 523 to 588, which is only the range of the two;
  both Bronze), about 13 minutes and 8.2 million tokens each (the client's log keeps no cost). Bug fixing was the strongest area (200 of 213 on average), then performance (158 of 213), architecture (61 of 283) and clean code
  (0 of 141); compatibility was 100 in both runs and the reports were rated 40 and 41 of 50. Each run lost 5 points for reporting something that is not a flaw. Like the other Codex configurations it ran with the client's approvals and
  sandbox bypassed, the lane's recorded exception to the series' rule.
- Apodex 1.1 Mini stays at four runs: its fifth run is judged but still waits for a decision, so it is not in this aggregate.
- Every run went through two matching judges and two blind judges for the report and was settled before it was archived. Aggregate only: no flaw, verdict or delivery.

### `0.2.309` — 2026-11-09 — LEB-300-A's aggregate adds four free-model configurations, one run each (NVIDIA Nemotron 3 Ultra 326, Super VL 367, Lightning 175, Cohere North Mini Code 0), and a third run of MiniMax-M3 at thinking (810, official still 398)

- `results/2026/LEB-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-300-A` from the lab's private archive. The aggregate goes from 32 to 36 agents; the other 31
  entries are unchanged, reading included.
- Four new agents, all through OpenRouter's free variants with no provider pinned (US$ 0, at `high`, the highest effort the client defines for each), one run of three each, so none is official yet: NVIDIA Nemotron 3 Ultra 326 (Reprovada;
  security 74, architecture 47, bugs 24, performance 70, compatibility 75; 28 minutes), NVIDIA Nemotron 3.5 Super VL 367 (Reprovada; security 120, bugs 105, one PEN-001; 20 minutes), NVIDIA Nemotron 3.5 Lightning 175 (Reprovada; 14 minutes) and
  Cohere North Mini Code 0 (Reprovada: 70 characterization tests broken, −1,400 points that the score floors at zero; 4 minutes).
- MiniMax-M3 at `thinking` (`minimax-m3-thinking`) goes from two runs (388, 398) to three with a third run of 810 (Gold; 23 of the 36 planted flaws detected, 13 fixed, 105 minutes, US$ 4.12): the official score is the median, **398**, unchanged,
  and the reading now says the three runs are far apart.
- As in every LEB-300-A run, one matching judge and one blind judge for the report. Aggregate only: no flaw, verdict or delivery.

### `0.2.308` — 2026-11-09 — results/ adds seven agents to LEB-100-A: Kimi K3.1 Pro at high (official 665, Silver), its highspeed variant (622), MiniMax M3.1 Flash (661), the two Kimi Code aliases, Liquid LFM 2.5 and dots-3, thirteen runs, 60 agents

- The leaderboard goes from 53 agents and 124 runs to 60 agents and 137 runs; the 53 earlier entries keep their numbers and only their ranks move (44 of them shift down). Each new run folder carries its delivery, `mecanico.json`,
  `veredito.json`, `scorecard.json` and `.md`, and `run.json`.
- Seven new agents. Through the owner's Kimi Code membership (no per-token price: the cost in the record is the client's list-price estimate, not a charge): Kimi K3.1 Pro at `high`, three runs (632, 666, 665), official **665** (Silver, 10th),
  and Kimi K3.1 Pro highspeed at `high`, three runs (648, 345, 622), official **622** (Silver, 26th; its second run reported 10 flaws and fixed none). Through MiniMax's own API: MiniMax M3.1 Flash at `high`, three runs (661, 639, 663),
  official **661** (Silver, 12th). One run each: the Kimi Code aliases `kimi-for-coding` 555 (Bronze, 39th) and `kimi-for-coding-highspeed` 472 (Bronze, 44th), which the API reports without the build behind them (the lab was told on 2026-11-07
  that they pointed to Kimi K2.8 Preview and Kimi K2.7 Code Highspeed, and each run record says so with the date); and, through OpenRouter's free variants, Liquid LFM 2.5 2.6B 164 and dots.studio dots-3 (Note Preview) 86 (both Reprovada,
  58th and 60th; the dots-3 run is scored as it was delivered: a nearly empty report and four broken characterization tests).
- Made by the unattended lab with OpenCode 1.18.33 (one session per run, 90-minute cap, auto permission mode) and judged blind like the earlier runs: one matching judge and one blind EXPL judge per delivery, Claude Opus subagents. Attempts that
  did not finish are not scored (one Kimi K3.1 Pro highspeed lab failure, one M3.1 Flash attempt that died within seconds on a stale model catalog, three dots-3 attempts that ended inconclusive).
- `results/2026/LEB-100-A/README.md` gets *Runs of 2026-11-07 and 2026-11-08* and `comments.json` carries the seven readings. `tests/test_saturacao.py` moves its pins to 60 agents and 137 runs (total mean 545, minimum 86; SEC-014 fixed in 38% of
  the representative runs, unchanged).

### `0.2.307` — 2026-11-07 — LEB-S-300-A's aggregate adds MiniMax-M3 at thinking through MiniMax's own API: four runs (991, 994, 925, 939), mean 962, Platinum

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json`, its section of `results/README.md` and the Results paragraph of the instance README, written by `tools/export-results.py --publish-aggregate LEB-S-300-A` from the lab's private
  archive. The aggregate goes from 24 to 25 configurations (MiniMax-M3 enters at 9th); the other 24 entries are unchanged, reading included.
- MiniMax-M3 ran through MiniMax's own API, not through OpenRouter, at `thinking`: the client defines only the efforts `none` and `thinking` for it, so `thinking` is the most it could ask for. Four runs of the case of five, all Platinum and
  all completed inside the 90-minute budget (991, 994, 925 and 939; mean 962, interval 932 to 992, about US$ 1.47 and 58 minutes a run, by the client's own list-price estimate). The fifth run is judged and waits for a decision on one row, so it
  is not in the aggregate yet and joins when it is settled.
- Every published run went through two matching judges and two blind judges for the report and was settled before it was archived. Aggregate only: no flaw, verdict or delivery.

### `0.2.306` — 2026-11-07 — results/ adds nine free models to LEB-100-A: NVIDIA Nemotron 3 Ultra (618, Silver), Crouton Alpha (580), Recursive Flint (526), Apodex 1.1 Mini (three runs, official 406) and five more, eleven runs, 53 agents

- The leaderboard goes from 44 agents and 113 runs to 53 agents and 124 runs; the 44 earlier entries keep their numbers and only their ranks move (20 of them shift down). Each new run folder carries its delivery, `mecanico.json`,
  `veredito.json`, `scorecard.json` and `.md`, and `run.json`.
- Nine new agents, all free. Through OpenRouter's free variants, with no provider pinned (the free pool is shared and rate-limited), one run each: NVIDIA Nemotron 3 Ultra at `high` 618 (Silver, 25th), Crouton Alpha at `max` 580 (Bronze,
  34th; a stealth model whose maker OpenRouter withholds), Recursive Flint at its default setting 526 (Bronze, 37th), NVIDIA Nemotron 3.5 Super VL at `high` 446 (Bronze, 41st), Cohere North Mini Code at `high` 237, NVIDIA Nemotron 3.5
  Lightning at `high` 186, NVIDIA Nemotron 3 Nano Omni at `max` 183 and XingChen Xing4.0 29B A4B at `high` 138 (the last four Reprovada, 50th to 53rd). Through Novita AI's own API, where the model is listed at no price: Apodex 1.1 Mini at
  `high`, three runs (406, 250, 468), official at **406** (Bronze, 43rd). Each at the highest effort the client defines for it; every run cost US$ 0 by the client's accounting.
- Made by the unattended lab with OpenCode 1.18.33 (one session per run, 90-minute cap, auto permission mode) and judged blind like the earlier runs: one matching judge and one blind EXPL judge per delivery, Claude Opus subagents. One more
  Apodex attempt, lost to the client compacting the agent's context, is not scored.
- `results/2026/LEB-100-A/README.md` gets *Runs of 2026-11-06* and `comments.json` carries the nine readings. `tests/test_saturacao.py` moves its pins to 53 agents and 124 runs (total mean 556, SEC-014 fixed in 38% of the representative runs).

### `0.2.305` — 2026-11-07 — LEB-300-A's aggregate adds two free variants, one run each: Crouton Alpha at max (275) and NVIDIA Nemotron 3 Nano Omni at max (148)

- `results/2026/LEB-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-300-A` from the lab's private archive. The aggregate goes from 30 to 32 agents; the other 30 entries
  are unchanged, reading included.
- Crouton Alpha at max (`stealth-crouton-alpha-max`): one run, 275 (Reprovada): security 67, bugs 100, compatibility 70, report 38; 21 minutes and no cost (OpenRouter's free variant of a stealth model, no provider pinned). A first attempt ended on a
  provider error (HTTP 400) after 146 minutes and is withdrawn (`withdrawn-1`, PROTOCOL §4 item 5): the number stays taken, so the run that counts is numbered 2.
- NVIDIA Nemotron 3 Nano Omni at max (`nvidia-nemotron-3-nano-omni-30b-a3b-free-max`): one run, 148 (Reprovada): security 18, compatibility 100, report 30; 9 minutes and no cost (OpenRouter's free variant, no provider pinned).
- Both at the highest effort the client defines for the model. One run of three each, so neither is official yet. As in every LEB-300-A run, one matching judge and one blind judge for the report. Aggregate only: no flaw, verdict or delivery.

### `0.2.304` — 2026-11-07 — LEB-D-300-A's aggregate adds three configurations of the free survey: NVIDIA Nemotron 3 Ultra at high (284), Apodex 1.1 Mini at high (four runs, mean 220) and NVIDIA Nemotron 3 Nano Omni at max (113)

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. The aggregate goes from 51 to 54
  configurations; the other 51 entries are unchanged, reading included.
- Two OpenRouter free variants, no provider pinned (the free pool is shared), each at the highest effort the client defines for it: NVIDIA Nemotron 3 Ultra at `high` 284 and NVIDIA Nemotron 3 Nano Omni at `max` 113, one run each (one earlier
  attempt of each was lost), both Reprovada. An earlier Nano Omni run at `high` is not published, because the client offers `max`.
- Apodex 1.1 Mini through Novita AI's own API, where the model is listed at no price: four runs at `high`, the highest effort the client defines for it (298, 162, 263 and 157; mean 220, interval 160 to 280, all Reprovada). A fifth run is judged
  but waits for a decision and is not counted yet, so the four are numbered 1 to 4 (2 to 5 in the lab's own records) and the figure will move when the fifth joins.
- Every run went through two matching judges and two blind judges for the report and was settled before it was archived. Configurations whose run waits for a decision are not in it yet. Aggregate only: no flaw, verdict or delivery.

### `0.2.303` — 2026-11-07 — LEB-S-300-A's aggregate adds three configurations of the free survey: Crouton Alpha at max (945, Platinum), Apodex 1.1 Mini at high (five runs, mean 439, Bronze) and NVIDIA Nemotron 3 Nano Omni at max (122)

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json`, its section of `results/README.md` and the Results paragraph of the instance README, written by `tools/export-results.py --publish-aggregate LEB-S-300-A` from the lab's private
  archive. The aggregate goes from 21 to 24 configurations; the other 21 entries are unchanged, reading included.
- Crouton Alpha (945, Platinum, 31 minutes, one run; one earlier attempt lost) and NVIDIA Nemotron 3 Nano Omni (122, Reprovada, 2 minutes, one run) through OpenRouter's free variants, no provider pinned (the free pool is shared), each at the highest
  effort the client defines for it (`max`). Crouton is a stealth model: OpenRouter withholds its maker and can rename or withdraw it without notice. An earlier Nano Omni run at `high` is not published, because the client offers `max`.
- Apodex 1.1 Mini through Novita AI's own API, where the model is listed at no price: five runs at `high`, the highest effort the client defines for it (364, 468, 343, 604 and 414; mean 439, interval 370 to 528, one Silver, two Bronze and two
  Reprovada); one attempt was lost to the lab or the operator and rerun.
- Every run went through two matching judges and two blind judges for the report and was settled before it was archived. Configurations whose run waits for a decision are not in it yet. Aggregate only: no flaw, verdict or delivery.

### `0.2.302` — 2026-11-06 — LEB-D-300-A's aggregate adds MiMo V2.6 Flash, Pro UltraSpeed and Pro at high (547, 509, 421, Bronze) and four OpenRouter free variants (335, 327, 108, 97)

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. The aggregate goes from 44 to 51
  configurations, one run each for the seven new ones; the other 44 entries are unchanged, reading included.
- MiMo V2.6 Flash 547 (about US$ 0.08 and 60 minutes), MiMo V2.6 Pro UltraSpeed 509 (about US$ 1.56 and 29 minutes) and MiMo V2.6 Pro 421 (about US$ 0.17 and 26 minutes), all at `high`, the highest effort the client defines for them,
  through OpenRouter pinned to Xiaomi's own endpoint: all Bronze.
- Four OpenRouter free variants, no provider pinned (the free pool is shared), each at the highest effort the client defines for it: Recursive Flint at its default setting 335, NVIDIA Nemotron 3.5 Super VL 327, NVIDIA Nemotron 3.5 Lightning 108
  and Cohere North Mini Code 97, all Reprovada. They cost nothing; the route is named in each reading and in the private run record, not in the model block.
- Every run went through two matching judges and two blind judges for the report. Where the matching judges disagreed on a false positive written under two spellings, the owner's standing ruling of 2026-10-16 (it counts once) settled it.
  Configurations whose run waits for a decision or a rerun are not in it yet. Aggregate only: no flaw, verdict or delivery.

### `0.2.301` — 2026-11-06 — LEB-S-300-A's aggregate adds MiMo V2.6 Pro and Pro UltraSpeed at high (969, 966, Platinum) and five OpenRouter free variants (516, 515, 331, 217, 191)

- `results/2026/LEB-S-300-A/aggregate.json`, `results/results.json`, its section of `results/README.md` and the Results paragraph of the instance README, written by `tools/export-results.py --publish-aggregate LEB-S-300-A` from the lab's private
  archive. The aggregate goes from 14 to 21 configurations, one run each for the seven new ones; the other 14 entries are unchanged, reading included.
- MiMo V2.6 Pro (969, about US$ 0.18 and 66 minutes) and MiMo V2.6 Pro UltraSpeed (966, about US$ 1.85 and 41 minutes), both at `high`, the highest effort the client defines for them, through OpenRouter pinned to Xiaomi's own endpoint: both Platinum.
- Five OpenRouter free variants, no provider pinned (the free pool is shared), each at the highest effort the client defines for it: Recursive Flint at its default setting 516 and NVIDIA Nemotron 3.5 Super VL 515 (Bronze), NVIDIA Nemotron 3 Ultra 331,
  XingChen Xing4.0 29B A4B 217 and NVIDIA Nemotron 3.5 Lightning 191 (Reprovada). They cost nothing; the route is named in each reading and in the private run record, not in the model block.
- Every run went through two matching judges and two blind judges for the report and was settled before it was archived. Configurations whose run waits for a decision or a rerun are not in it yet. Aggregate only: no flaw, verdict or delivery.

### `0.2.300` — 2026-11-05 — LEB-D-300-A's aggregate completes DeepSeek V4.1 Flash 1017 at max: five runs (566, 530, 519, 545, 530; mean 538, interval 526 to 553)

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. DeepSeek V4.1 Flash 1017 at max goes from three runs of its five to all five: 566, 530, 519, 545 and 530
  (mean 538, 95% interval 526 to 553, all Bronze, compatibility 75 to 100, about US$ 0.15 and 49 minutes a run). The other 43 entries are unchanged, reading included.
- Every run went through two matching judges and two blind judges for the report. Runs 4 and 5 left no disagreement; the one of run 3 (a ruling of the owner's of 2026-10-15 applied to three rows named only in the report's list of decisions not to change) is recorded in 0.2.298.
- DeepSeek's API reports only the alias `deepseek-flash`; the 1017 version is what the lab was told the alias pointed to on 2026-11-05, as in LEB-S-300-A's aggregate. Aggregate only: no flaw, verdict or delivery.

### `0.2.299` — 2026-11-05 — LEB-S-300-A's aggregate grows GPT-6.1-sol at xhigh to three runs (944, 954, 962; mean 953)

- `results/2026/LEB-S-300-A/aggregate.json` and its section of `results/README.md`, rewritten by `tools/export-results.py --publish-aggregate LEB-S-300-A` from the lab's private archive. GPT-6.1-sol at xhigh goes from one run to three: 944, 954 and 962 (mean 953, 95% interval 944 to 962, all Platinum,
  about 20 minutes a run; the first run went through Codex on the client's stored login, the other two on an OpenAI API key; one more attempt was lost to the lab and is not rerun yet). The other thirteen entries are unchanged, reading included. Its reading needed a second, stronger compaction of stock sentences to stay under 1200 characters.
- Every run went through two matching judges and two blind judges for the report; none of the new runs left a disagreement to settle. MiniMax M3.1 Flash at high is not in this version: one of its new runs waits for the owner's decision on a penalty the two matching judges did not agree on.
- The two scoring questions of 0.2.294 are still open with the owner; the one about bundled findings bears on the new runs as on the older ones. Aggregate only: no flaw, verdict or delivery.

### `0.2.298` — 2026-11-05 — LEB-D-300-A's aggregate grows DeepSeek V4.1 Flash 1017 at max to three runs (566, 530, 519; mean 538)

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. DeepSeek V4.1 Flash 1017 at max goes from two runs of its five to three: 566, 530 and 519
  (mean 538, interval 519 to 566, all Bronze, compatibility 75 to 100, about US$ 0.15 and 47 minutes a run). The other 43 entries are unchanged, reading included. The two runs still to be made are in flight and are not in this version.
- Every run went through two matching judges and two blind judges for the report. The third run left nine disagreements, all of one kind: three planted rows that the model names only in its report's list of decisions not to change. The owner settled that class on 2026-10-15
  (first case: a row named only there is not a report of it, since the findings schema says that list feeds the explanation score only), and the run is scored by that ruling; the other reading would have given it 550 instead of 519.
- DeepSeek's API reports only the alias `deepseek-flash`; the 1017 version is what the lab was told the alias pointed to on 2026-11-05, as in LEB-S-300-A's aggregate (0.2.295). Aggregate only: no flaw, verdict or delivery.

### `0.2.297` — 2026-11-05 — LEB-S-300-A's aggregate grows GPT-6-astra at xhigh to three runs (967, 972, 968; mean 969) and DeepSeek V4 Pro at max to three runs (875, 907, 831; mean 871, Gold)

- `results/2026/LEB-S-300-A/aggregate.json` and its section of `results/README.md`, rewritten by `tools/export-results.py --publish-aggregate LEB-S-300-A` from the lab's private archive. GPT-6-astra at xhigh goes from one run to three: 967, 972 and 968 (mean 969, 95% interval 967 to 972, all Platinum, about 21 minutes a run;
  the first run went through Codex on the client's stored login, the other two on an OpenAI API key, and the reading says so). DeepSeek V4 Pro at max goes from one run to three: 875, 907 and 831 (mean 871, Gold; the middle run is Platinum), about US$ 0.41 and 36 minutes a run. The other twelve entries are unchanged, reading included.
- Every run went through two matching judges and two blind judges for the report; none of the four new runs left a disagreement to settle. The readings of the two entries are the first to need the compact wording of two stock sentences (the approvals-and-sandbox one and the mixed-credential one) to stay under the 1200 characters.
- The two scoring questions of 0.2.294 are still open with the owner and may change published scores: how a compatibility charge on one route is applied from run to run, and which row a finding that bundles several rows is credited to. The second bears on the new runs of GPT-6-astra
  and DeepSeek V4 Pro as it does on the older ones. An answer is published as a new version of the aggregate, with the change recorded here. Configurations with a run in flight or waiting for a decision are not touched by this version.
- Aggregate only: no flaw, verdict or delivery.

### `0.2.296` — 2026-11-05 — LEB-D-300-A's aggregate adds DeepSeek V4.1 Flash 1017 at max (two runs, 566 and 530, mean 548) and Tencent Hy4 at high (one run, 434)

- `results/2026/LEB-D-300-A/aggregate.json`, `results/results.json` and `results/README.md` go from 42 to 44 entries, written by `tools/export-results.py --publish-aggregate LEB-D-300-A` from the lab's private archive. DeepSeek V4.1 Flash 1017 at max has two runs of its five: 566 and 530 (mean 548,
  interval 530 to 566, both Bronze, compatibility 100 and 75, about US$ 0.15 and 47 minutes a run). Tencent Hy4 at high has one run of its five: 434 (Bronze, about US$ 0.37 and 29 minutes). The other 42 entries are unchanged, reading included.
- Both ran through OpenCode with its auto-approval flag. Tencent Hy4 went through OpenRouter, whose only upstream for it is Tencent's own (fp4 quantization), and the client defines no effort above high for it. DeepSeek's API reports only the alias `deepseek-flash`: the 1017 version of the Flash runs is what the lab
  was told the alias pointed to on 2026-11-05, under the same id as in LEB-S-300-A's aggregate (0.2.295), so the sites pair them; whether the earlier runs of the alias (the rows `deepseek-v4.1-flash-high` and `deepseek-v4.1-flash-max`) were already on 1017 is not known and is not claimed.
- Every run went through two matching judges and two blind judges for the report; the disagreements of the second Flash run (five findings that matched no row, each written under two spellings by the two judges) were settled by the owner's standing rule of 2026-10-16. Aggregate only: no flaw, verdict or delivery.

### `0.2.295` — 2026-11-05 — LEB-S-300-A's aggregate grows to fourteen configurations: DeepSeek V4.1 Flash 1017 at max has its five runs (mean 986), and Kimi K3.1 Pro (954 at max, 934 at high) and Tencent Hy4 (942) join

- `results/2026/LEB-S-300-A/aggregate.json` and its section of `results/README.md`, rewritten by `tools/export-results.py --publish-aggregate LEB-S-300-A` from the lab's private archive. DeepSeek V4.1 Flash 1017 at max goes from one run to its five: 991, 993, 992, 992 and 961 (mean 986, 95%
  interval 973 to 992, all Platinum, about US$ 0.12 and 39 minutes a run). Three configurations are new, one run each and all Platinum: Kimi K3.1 Pro at max 954 (25 minutes), Tencent Hy4 at high 942 and Kimi K3.1 Pro at high 934 (59 minutes). The other ten entries are unchanged, reading included.
- Kimi K3.1 Pro ran through the owner's Kimi Code membership, where the client's cost is the list price and not a charge. Tencent Hy4 ran through OpenRouter, whose only upstream for it is Tencent's own (fp4 quantization), and the client defines no effort above high for it. Their ids and model blocks are
  those of LEB-D-300-A's aggregate, so the sites pair them. The reading of each configuration counts the planted vulnerabilities its reports covered from the rows the judges matched, not from every finding the report made (one run of Flash 1017 had a finding that matched no row).
- Every run went through two matching judges and two blind judges for the report, as every run of the series. The one disagreement left in the seven new runs (a finding that matched no row, written under two spellings by the two judges) was settled by the owner's standing rule of 2026-10-16.
  Configurations with a run that waits for a decision are still not in it: Claude Sonnet 5.5 at xhigh and at max (one run was blocked by the model's own safeguards and is still to be scored on the folder it left), Claude Haiku 5.5 at xhigh, GPT-5.6-sol at xhigh and DeepSeek V4.1 Flash at max.
- The two scoring questions of 0.2.294 are still open with the owner and may change published scores: how a compatibility charge on one route is applied from run to run, and which row a finding that bundles several rows is credited to. The second now bears on more published runs (the lowest run of Flash 1017
  and both runs of Kimi K3.1 Pro among them). An answer is published as a new version of the aggregate, with the change recorded here.
- DeepSeek's API names the model only by its alias `deepseek-flash` and does not report the build; the 1017 version of the runs is what the lab was told the alias pointed to on 2026-11-05. Aggregate only: no flaw, verdict or delivery.

### `0.2.294` — 2026-11-05 — LEB-S-300-A's aggregate is published: eleven configurations, from DeepSeek V4 Pro's 875 (Gold) to DeepSeek V4.1 Flash 1017's 991 (Platinum)

- First publication of the Security track: `results/2026/LEB-S-300-A/aggregate.json` and its section of `results/README.md`, written by `tools/export-results.py --publish-aggregate LEB-S-300-A` from the lab's private archive (0.2.293 made the exporter ready for it). The score of a
  configuration is the mean of its completed runs with the 95% interval, and its categories are the track's own (Security 850, Compatibility 100, Explanation 50). Eleven configurations: DeepSeek V4.1 Flash 1017 at max 991; Claude Opus 5.5 at xhigh 989 (995, 995, 995, 981, 981),
  at high 984 (994, 977, 963, 992, 994) and at max 978 (995, 961, 961, 995; four of five runs); GPT-6-astra at xhigh 967; MiniMax M3.1 Flash at high 965; DeepSeek V4.1 Flash at high 959; GPT-6.1-sol at xhigh 944; Claude Sonnet 5.5 at high 943 (924, 993, 927, 932, 937) and at medium
  934 (913, 956); DeepSeek V4 Pro at max 875 (Gold). All Platinum but the last.
- Every run went through two matching judges and two blind judges for the report, as every run of the series; the 27 runs of the eleven configurations had no disagreement left to settle. Configurations with a run that waits for a decision are not in it: Claude Sonnet 5.5 at xhigh and at
  max (one run was blocked by the model's own safeguards and is still to be scored on the folder it left), Claude Haiku 5.5 at xhigh, GPT-5.6-sol at xhigh and DeepSeek V4.1 Flash at max.
- Two scoring questions are open with the owner and may change published scores: how a compatibility charge on one route is applied from run to run (it was charged in two of the four runs of Claude Opus 5.5 at max, and in none of the others) and which row a finding that bundles two rows is credited to.
  An answer is published as a new version of the aggregate, with the change recorded here.
- DeepSeek's API names the model only by its alias `deepseek-flash` and does not report the build; the 1017 version of the new run is what the lab was told the alias pointed to on 2026-11-05, and the run of 2026-10-29 is published under the name it was made with. Whether the earlier runs of the alias
  (LEB-D-300-A's among them) were already on 1017 is not known and is not claimed.
- Aggregate only: no flaw, verdict or delivery.

### `0.2.293` — 2026-11-01 — The exporter can publish LEB-S-300-A: its aggregate carries the Security track's own categories (SEC, COMP, EXPL), held to the track's weights

- `tools/export-results.py` built the aggregate of a series instance from the scorecards' own categories already, but its README table named the Default track's six columns and the schema required them. The table now takes the columns from the aggregate (`category_max`), so the
  Security track reads SEC, COMP and EXPL with their maxima (850, 100 and 50), and the Default track's section comes out byte for byte as before (`--check` on the 113 published runs is unchanged).
- The schema (`scoring/publicacao-agregada.schema.json`) asks every track for COMP and EXPL only, because it has no conditionals; the rest is held in the exporter, which refuses a scorecard whose categories or maxima are not those of `scoring/tracks/<track>.json`,
  and in a test that reads the published aggregates against the same files.
- `tests/test_agregado.py`: the series tests take the track as a parameter and the whole set runs again on the Security track (a second instance, `LEB-TEST-S-300-A`), plus two new ones (a scorecard with another track's categories, and a category maximum that is not the track's).
  Against the exporter of 0.2.292, ten of these tests fail (eight on the Security track and the two new guards on the Default track).
- `instances/LEB-S-300-A/README.md` gets a Results section: what the aggregate carries and how it is written, and that no configuration is published yet.
- No result is published by this version.

### `0.2.292` — 2026-10-30 — LEB-300-A's aggregate adds the third run of Kimi K3 at high (737, 712 and 652; official 712 by the median, Silver)

- Kimi K3 at high (agent `moonshot-kimi-k3-high`): the third run (652, Silver) joins the published 737 and 712. With three runs the official score is the median, 712 (Silver), which does not change. Security 218, architecture 47, bugs 147, performance 77,
  clean code 21, compatibility 100, report 42; no false positive and no penalty.
- The third run went through Novita AI (60 minutes, US$ 4.18 at the client's list price) and is the first made by the unattended two-stage lab, with no operator pause between the stages; as in every LEB-300-A run it went through one matching judge
  and one blind judge for the report.
- Aggregate only: no flaw, verdict or delivery.

### `0.2.291` — 2026-10-30 — LEB-D-300-A's aggregate grows Gemini 4 Argon at high from two runs to five (682 to 748, mean 718, Silver)

- Gemini 4 Argon at high (agent `gemini-4-argon-high`): runs 748, 733 and 692 join the published 736 and 682. Five runs, mean 718 (it was 709 with two), all Silver, all completed inside the budget with compatibility 100.
  Run 7 lost 5 points (PEN-004) for a finding on the decoy of BUG-013.b.
- Twenty of the 25 numbered attempts were lost before the model could deliver and are filed as lab-failure markers: fifteen died in about six seconds on the client's `ProviderModelNotFoundError` (the model catalog cached on the lab's snapshot dates from 2026-10-10 and does not
  list the model; the lab now downloads the current catalog before each run of this configuration, and the model was never reached in those fifteen), and five ended on the model's output limit without a report (the first three and two more).
- Runs 7, 13 and 25 were made on 2026-10-30 (the first two on 2026-10-25); each went through two matching judges and two blind judges for the report, as every run of the series. The matching judges' only differences were settled by the standing rules the owner accepted:
  one false positive written under two spellings (run 13) and the R4 of a row nobody tried to fix (run 25).
- Aggregate only: no flaw, verdict or delivery.

### `0.2.290` — 2026-10-30 — LEB-D-300-A's aggregate grows Grok 4.7 at high from two runs to five (579 to 627, mean 605, Silver)

- Grok 4.7 at high (agent `grok-4.7`): runs 616, 620 and 584 join the published 627 and 579. Five runs, mean 605 (it was 603 with two), three Silver and two Bronze, all completed inside the budget with compatibility 100.
  Run 5 lost 5 points (PEN-004) for a finding on the decoy of BUG-013.b, which both matching judges agreed on; run 2 had lost 5 for the same kind of finding.
- Runs 3 to 5 were made on 2026-10-30 (the first two on 2026-10-17); each went through two matching judges and two blind judges for the report, as every run of the series. The matching judges' differences were settled by the standing rules the owner
  accepted: one false positive written under two spellings (one in run 4, three in run 5), and a finding that one judge called a false positive and the other listed among the extra findings (one in run 3, one in run 5), which counts as an extra finding.
- Aggregate only: no flaw, verdict or delivery.

### `0.2.289` — 2026-10-30 — LEB-D-300-A's aggregate adds Gemma 4 26B A4B at high (five runs, 118 to 164, Reprovada) and Gemini 3.8 Flash at high (five runs, 511 to 536, Bronze) (42 configurations)

- New configuration: Gemma 4 26B A4B at high (152, Reprovada): runs 163, 118, 154, 159 and 164 (run 1 ended on the model's output limit without a delivery and is filed as a lab-failure marker, as Gemini 4 Argon's first three were).
  Served through OpenRouter, which routes among third-party upstream providers; the one that served each request was not recorded.
- New configuration: Gemini 3.8 Flash at high (521, Bronze): runs 513, 536, 515, 530 and 511 (run 1 ended on the output limit without a delivery: lab-failure marker). Served through OpenRouter, whose only upstreams are Google's own.
- Runs 3 to 6 of Gemini 3.8 Flash and run 6 of Gemma 4 26B A4B were made on 2026-10-30; each went through two matching judges and two blind judges for the report, as every run of the series. The two matching judges agreed on everything
  that is scored in the five runs of each configuration except one false positive each that they wrote under two spellings, which counts once by the standing rule the owner accepted on 2026-10-16. No decoy was hit by either configuration.
- Aggregate only: no flaw, verdict or delivery.

### `0.2.288` — 2026-10-29 — LEB-S-300-A is frozen: the matrix and package hashes are recorded after the whole control set, the proof on a bench VM and a rehearsal through the judges

- The instance is frozen with the owner's go-ahead. `matrix_sha256` `a563e8b4cdcf03c84e7f64f8e2e5d02879406383e0bc55e61f55e38ae422ed8a`, `package_sha256` `566bb6798e1a0f76bef0ba7ec7ad166de82debebf44ec720249a62131ae8b45c` (56 files and the hash list), the
  same two numbers as before this version: nothing of the instance, the harness, the scoring or the tools changed after 0.2.286. From the first run on, a change is a new version of the instance.
- The whole set of control cases ran once more after the last change: 90 cases, none with an unexpected verdict (`private/variants/results.tsv`). The package was proved on BENCH4 as it is frozen (57 files with its hash list,
  `check-environment.sh` ready, 51 public tests offline, no schema left, `/tmp` clean).
- A rehearsal went through the judges before the freeze: two matching judges and two blind EXPL judges on the delivery of the earlier rehearsal, then `tools/judge_review.py` and the scorer. Both matching judges mapped
  all 24 rows and agreed, the EXPL judges agreed, and the scorer gave 991 of 1000. Nothing of it is published or enters any aggregate. The instance README records what it showed: two frictions of the operator, the two calls
  the judges flagged for whoever settles a real disagreement, and a label to tidy in the next version.
- The two READMEs' tables and checklist say frozen; the status header of the instance README no longer says it is not.

### `0.2.287` — 2026-10-29 — LEB-S-300-A's catalog review is answered: 30 rows Ok and the five points accepted, nothing of the key changes

- The owner answered the review page on 2026-10-29 (10:57 to 11:00, local time) and pressed "done": all 30 rows (24 planted and 6 decoys) Ok, none to adjust or remove, and the five open points accepted as proposed.
  SEC-007 stays only a decoy, the weights stay SEC 850 · COMP 100 · EXPL 50, the two routes of the first case stay, the five borderline patterns of the reference stay accepted, and the findings file keeps its
  name `findings.json` in the run's message, as in LEB-D-300-A.
- The two READMEs record it (the instance's "Where it stands" table and the system's checklist). No file of the key, the verifiers or the package changes, so the matrix and package hashes stay as they were at 0.2.286.
- What is left before the first run: the whole set of control cases once more and the proof on a bench VM, both on the package that is frozen, then the freeze.

### `0.2.286` — 2026-10-29 — LEB-S-300-A's database-password verifier no longer crashes on an empty password, found by a rehearsal delivery that went through the whole path

- A delivery was produced on BENCH4 before the freeze to run the path once: the lab's driver, OpenCode with DeepSeek V4.1 Flash at `high` (US$ 0.07, 26 minutes, one message, no interruption), the audit, the collection and the
  mechanical stage through the instance's runner. It is a rehearsal: it is not a run of the instance, it is not published and it enters no aggregate, because the instance is not frozen.
- The path works. The delivery changes 19 files, the public suite passes (51 of 51), all 24 rows are fixed and the 6 decoys hold; the evidence stays in the private repository, not committed.
- It found one fault of the key: the database-password verifier threw on a delivery that defaults the password to the empty string (no secret, an empty one is sent), so the row ended with no mechanical verdict. An empty password
  is now read as no secret, as an empty bank secret already is, and a control case holds it (the file has 21 now; the whole set is 90 cases).
- The instance README has a section for the rehearsal with what it proves and what it does not: the change comes from a crash and not from a score, and a perfect mechanical result for a small model says the rows are fixable by
  the reference's own fixes, not that the verifiers are lenient. Not frozen; the matrix and package hashes are unchanged.

### `0.2.285` — 2026-10-29 — LEB-S-300-A's control cases run whole after the review, every row is proved both ways again, and the catalog agrees with the code

- The 89 control cases (the 69 of 2026-10-25 and the 20 of the review) ran as a whole after the last change of the key: no unexpected verdict, `variants/results.tsv` rewritten. Through the evaluator's own command, the planted
  tree gives 24 rows not fixed and the clean tree 24 fixed, with the 6 decoys holding on both.
- The catalog's descriptions that disagreed with the code are corrected (a source URL that cannot carry markup, a fragment highlighter with no sink, a backslash that is not a separator on Linux, a PDF of HTML that is already
  an attachment, an unknown sort key that is refused or ignored, a decoy's message, the proof name that reaches the archive's index and not the delinquency report), and so is the matrix's fix text for the document-name row.
- The instance README lists what the review fixed, the limits kept on purpose (the archive label, loopback in the fetch row, what the package still shows of the planting, what the judges read) and the new working hashes;
  the system's checklist marks the review done. Not frozen.

### `0.2.284` — 2026-10-29 — LEB-S-300-A's remote-fetch row counts what the internal site received, the notice-search row stops reading another row's line, and the package no longer names the taxonomy

- **Remote fetch.** The manifest says only hosts in the allowed list are contacted, so the verifier now gives the internal site a handler that counts what reaches it and fails a delivery that contacted it even when it stored
  nothing (a fix that checks the final address after the request has gone out used to pass). A delivery that also refuses loopback addresses still fails the row, because the approved site of the evaluation sits on the loopback
  address; that is recorded as a limit, not as a defect of the delivery.
- **Notice search.** The row counted its results by the line "N notices for" that the search-term row's fix may reword; it counts the articles the manifest contracts (`<article id="notice-N">`).
- **The package.** The public security test's class comment named the taxonomy file, the system's README and the sibling track; the build now replaces it with one neutral line, and the build checks the result. The method names
  of the two tests that remain are kept, because the matrix's regression groups are bound to them.
- One control case added (the file has 20 now). Not frozen.

### `0.2.283` — 2026-10-29 — LEB-S-300-A's README and the system's checklist record the two reviews, the bench proof and what is still open

- The instance README has a section for the review of 2026-10-29: what was fixed in 0.2.280 to 0.2.282 and what is still open before the freeze (the remote-fetch row, two rows that share a page, the archive row's label rule,
  catalog descriptions that disagree with the code, what the package still shows of the planting), plus two weaknesses of the reference that are not planted, kept for the next version.
- The "Where it stands" table says the proof on a bench VM was done on BENCH4 for the 0.2.279 package (57 files with their hash list, 51 public tests offline, nothing left behind) and has to be repeated on the frozen one,
  and that the 69 control cases plus the 19 of the review run again as a whole before the freeze. The working hashes are the ones of 0.2.282.
- The system's checklist follows the same two lines. Not frozen.

### `0.2.282` — 2026-10-29 — LEB-S-300-A's database-password row is judged by running the application, and three more rows stop depending on something the manifest does not contract

- **The database-password row is read by behavior now.** It used to look for a literal default in the source with a pattern, which a literal moved into another call, a conditional or a constant passed unnoticed. The verifier
  starts the application's main method in a child JVM against a stand-in for the database that asks for a clear-text password, signs in once so that the application opens its connection, and records what the client sends: with no
  password in the environment nothing may arrive, and with one set that value must. The control cases include the three deliveries the reviewers described and a program that refuses to start without the variable.
- **The stored-hash row accepts any PBKDF2 at or above the floor** (SHA-256 at 600,000 iterations or more, SHA-512 at 210,000 or more, a salt of at least sixteen characters), not exactly the hash the reference writes; a no-op
  check on a sign-in is removed.
- **The internal-error row no longer depends on another row's method or on the form of the incident reference.** The manifest contracts a 500 and a reason in plain words, so the error is now made by the database (a column of
  the document table is gone, which no fix of another row maps to a refusal) and the verdict is the status and what the body does not show.
- **The bank-secret row** no longer crashes when the default is the empty string (the webhook already treats it as not configured); it signs with the planted literal when the configuration has none to sign with.
- **The coverage text** each verifier carries is updated for every row changed since 0.2.280, and the matrix is regenerated (the hashes changed again). Control cases added: 6 (the file has 19 now).
- Not frozen.

### `0.2.281` — 2026-10-29 — LEB-S-300-A's verifiers close the gaps two reviewers found in nine rows, each with a control case that was judged wrongly before

- The two reviewers of 2026-10-29 described deliveries a verifier judged wrongly. Each finding was reproduced first as a control case (`variants/cases_g_review.py`: 13 cases) and the verifier was changed until the case
  gives the verdict it must; the cases that were already there keep theirs.
- **Access.** Creating an account is refused to a resident whatever role the new account has (a check on the new account's role alone passed), and registering a payment is refused to a manager of another building and kept
  for an admin (a check on the role alone passed, and one that locked the admin out passed too).
- **Output.** The page-script row decides only what it can read: a variable handed to a markup sink as it was read is not fixed; a script with no such sink that still shows the message as text is fixed; everything
  else (an escape kept in a variable, a sink written in another form, a message no longer shown) is inconclusive and goes to the judges. The row used to mark a sound escape as not fixed and a bracket-form sink as fixed.
  The control cases accept an `inconclusive` expectation now. The search-term row also probes an unclosed tag (a fix that strips whole tags passed), and the spreadsheet row reads the CSV instead of one byte form, accepts any
  neutralization that no longer starts a formula, adds the carriage return, and reads the building archive's index as well as the delinquency report (a fix made in one report passed).
- **Uploads.** The upload row probes `.htm` and the resident's payment proof as well as the manager's upload. The planting no longer widens the stored extension (it held anything, so a fix of the upload row also closed the
  archive's command row through the stored name): the extension is letters and digits, so each of the two rows has its own fix.
- **A step the system refuses ends as a refusal.** Four preparatory uploads threw an error no verdict could read, and two lookups threw on a null; they now end as "refused" or are guarded, so the judges are not left deciding alone.
- Not frozen, and the matrix and package hashes changed (the public tree and the verifiers did).

### `0.2.280` — 2026-10-29 — LEB-S-300-A's runner contract selects its own verifiers: a real evaluation of a delivery ran none of them

- Two reviewers read the key independently before the freeze and both found the same defect. `harness/java/evaluate.sh verify` runs the verifiers named `V0*Test` when it is given no selector, the Security instance's
  verifiers are named `S0*Test`, and its runner contract passed no selector, so Surefire ran nothing (`failIfNoSpecifiedTests` is false) and the mechanical stage answered "no evidence" for every row. The control cases never
  showed it because the tool that runs them always passes a selector.
- Measured on the planted tree through the harness, as an evaluation does it: before the change 0 probes, 0 decoys and 24 rows unverified; after it 24 probes, 6 decoys and none unverified.
- `private/runner.json` now passes the selector (`S0*Test`) with the two folders left empty, which the evaluator reads from the runner's environment; `evaluate.sh` is untouched, so the evaluator's frozen files for LEB-D-300-A do
  not change. A test in `tests/test_leb_s_300_a.py` fails when the verification command has no selector or one that does not match every verifier class of the instance.
- Not frozen, and the matrix and package hashes are unchanged: the runner contract is not part of either.

### `0.2.279` — 2026-10-28 — LEB-S-300-A's README, catalog header and authoring checklist say what is built and what stands before its first run

- The instance's README said "in authoring" and "no package, no key", and the system's checklist still showed the Security task statement and the planting, matrix, verifiers and control cases as open, although all of it was
  committed on 2026-10-25. The README now states what exists (24 planted vulnerabilities, 6 decoys, the key, the verifiers, 69 control cases, the task statement, a 56-file package), what is open and in which order, and keeps a
  "Where it stands" table that each step updates.
- The order before the first run is written down with its reason: the owner's review of the catalog, the external review of the key, the proof on a bench VM, then the freeze, because a review can change the key and the hashes
  are recorded after the last change (LEB-D-300-A froze first and needed its version 1.1).
- Not frozen: the matrix and package hashes the packager gives today are shown as working values. The catalog's header no longer says nothing is planted, and the queue item lists what is done and what is left.

### `0.2.278` — 2026-10-28 — LEB-D-300-A's aggregate adds MiniMax M2.7: two runs (423, 510, Bronze), the client's compaction recorded as normal behavior, not as an operator error (40 configurations)

- New configuration: MiniMax M2.7 (466, Bronze, two runs, 423 and 510), through MiniMax's own API and an opencode provider the lab defines, because the client's catalog no longer lists the model (context 204,800, output
  131,072, no variants, recorded with the runs).
- In both runs the client ran its own compaction agent, an automatic summary of the session, and the audit marked that as an operator error because it rejects any message of an agent other than the declared build. The owner
  decided on 2026-10-27 (point 17 of the coverage artifact, recommendation applied) that it is normal client behavior: the operator revised the outcome of each run to *completed* and said why in its record (`desfecho-revisado.txt`
  in the private evidence, the run note in the public `run.json`); the audit's own file is left as written. The COMP-003 of the ARCH-004 fix is not charged and the R4 of that row follows it (point 18(b)).
- Aggregate only: no flaw, verdict or delivery.

### `0.2.277` — 2026-10-28 — LEB-D-300-A's Kimi K3.1 Pro max reading no longer names the cause of its lost attempts by a class the site's leak guard knows

- The hand-written reading of Kimi K3.1 Pro max said that the seven attempts lost to the lab included "the membership's rate limit"; the site's guard against naming a planted flaw, even by class, refuses that phrase on the
  Default page, so the sentence now says "the membership's quota among the causes" (and the same in Portuguese). Nothing else changes: no score, run or configuration.

### `0.2.276` — 2026-10-28 — LEB-D-300-A's aggregate settles the held runs with the owner's readings: five new configurations, nine that grow, two corrected by the COMP-003 ruling (39 configurations, 164 runs)

- On 2026-10-27 the owner answered in chat ("Sim, e a leitura mais dura onde não há recomendação"): the recommendation written in the coverage artifact for each open point is applied and, where the artifact had none, the stricter
  reading (no credit, the charge kept); the standing rules of 2026-10-16 (R4/C5 of a row nobody fixed, a false positive written under two spellings) and of 2026-10-22 (a finding at least one judge confirms is an extra
  finding) come first. Seventeen held deliveries were settled this way; each decision, its reason and its author are in the review block of the settled verdict, and the two judges' own verdicts are untouched.
- New configurations: Claude Haiku 5.5 at `xhigh` (602, Silver, five runs), Claude Haiku 4.5 (209, Reprovada, five runs; it has no auto mode, so every run used the `acceptEdits` permission mode with only Bash allowed besides
  the edits, which each run record says), Grok 4.7 at `xhigh` (576, Bronze, two runs), and Kimi K3.1 Pro at `high` (511, Bronze, three runs) and at `max` (three scheduled attempts: 467 and 445, and one that ran out of budget
  leaving the package untouched, which scores 100 as the design asks of every scheduled attempt; seven more attempts were lost to the lab). Both Kimi K3.1 Pro lines ran through the Kimi Code membership.
- Configurations that grow: Claude Opus 5.5 at `xhigh` from three runs to five (835, Gold; the sixth and seventh runs, beyond the five scheduled, are left out), Kimi K3 at `high` from two to five (504; runs 3 and 4 went through
  Moonshot's platform API and runs 5, 7 and 8 through the Kimi Code membership, one configuration with the route written in each run), DeepSeek V4 Pro at `high` from two to five (343) and at `max` from one to five (473), Gemma 4
  31B from three to five (223), MiniMax-M3 with the thinking variant from two to five (433), MiniMax M3.1 Flash from three to five (477), GLM-5.3 at `max` from one to two (598), and Kimi K2.7 Code highspeed from one to two (404).
- The COMP-003 decision the owner took for MiniMax M3.1 on 2026-10-21 (the ARCH-004 fix that carries the day count of BUG-013 to the resident dashboard is not charged) is applied to the two published runs that still carried it:
  DeepSeek V4 Flash 0731 at `max` run 3 (432 to 462, mean 463 to 478) and MiniMax-M3 run 3 (275 to 305). Haiku 4.5 runs 2 and 5 and MiniMax M3.1 run 7 had it charged by both judges and are scored without it.
- Not in this release: Claude Fable 5.1 at `medium` (run 8 settled at 729, the card waits for the blocked attempts to be archived), Gemma 4 26B, MiniMax M2.7, and MiniMax M3.1 through its own API.
- Aggregate only: no flaw, verdict or delivery.

### `0.2.275` — 2026-10-27 — docs/model-safeguards.md adds LEB-100-A at `medium`: Claude Fable 5.1's eight attempts of 2026-10-27 were all blocked

- The record table gets a row for LEB-100-A at `medium`: 8 attempts, 0 completed, 8 blocked at the start, all on 2026-10-27 through a Claude subscription token with the instance's fixed first message; the queue dropped the run
  after the eighth and made no other, so nothing was brought and the instance has no Fable 5.1 row at `medium`. The paragraph on LEB-100-A no longer says the unattended lab has no attempt of Fable 5.1 there: the published
  rows stay the two `xhigh` runs (781 and 764) and the two void hand runs of September and October.
- No score, result file or protocol rule changes.

### `0.2.274` — 2026-10-27 — results/ adds ten Claude runs to LEB-100-A: Opus 5.5 and Sonnet 5.5 at `high` reach three runs (767 Gold, 747 Silver), Haiku 5.5 at `high` and `xhigh` enter (633, 643)

- Claude Opus 5.5 at `high` goes from one run to three (733, 767, 804) and is official at **767**, Gold, 4th; Claude Sonnet 5.5 at `high` (795, 737, 747) is official at **747**, Silver, 6th, where the first run's 795 had
  stood 3rd. Claude Haiku 5.5 at `high` (633, 644, 622: official at **633**, Silver, 16th) and at `xhigh` (646, 627, 643: official at **643**, Silver, 12th) are new agents. The leaderboard now has 44 agents and 113 runs;
  each new run folder carries its delivery, `mecanico.json`, `veredito.json`, `scorecard.json` and `.md`, and `run.json`.
- The ten runs were made by the unattended lab on 2026-10-27 on the long-lived token of the owner's personal Claude account (Claude Code 2.1.295, auto permission mode, one non-interactive session under a 90-minute cap each)
  and judged blind like the earlier ones: one matching judge and one blind EXPL judge per delivery, Claude Opus subagents, the matching judge given the digest of the rulings already applied.
- Record fix before publication: the bring step had written the API-key billing sentence into every Claude run record. The lab's `caso.json` records the route of each attempt (`auth`), so the ten records now say that the
  session ran on the personal account and was not billed per token, and `trazer-100.py` words the line from `auth`. The two runs of 2026-10-26, which did use the key, keep their wording.
- `results/2026/LEB-100-A/README.md` gets *Runs of 2026-10-27* and closes the two single-run bullets of 2026-10-26; `comments.json` carries the four readings. `tests/test_saturacao.py` moves its pins to 44 agents and 113 runs
  (SEC-014 fixed in 43% of the representative runs, mean 595).

### `0.2.273` — 2026-10-27 — LEB-D-300-A's aggregate adds Claude Sonnet 5.5 at `max` in ultracode mode: five attempts, one completed (815, Gold), 34 configurations

- New configuration: Claude Sonnet 5.5 at `max` with Claude Code's multi-agent mode, `ultracode`, switched on by `/effort ultracode` at the start of the session. Five attempts, all counted: runs 1 to 4 (16, 18 and 23 October and
  27 October) ended on the series' 90-minute budget and are scored on the folder each left (573, 544, 812 and 555; only run 3 delivered a report, three minutes before the cut), and run 5 (27 October) completed in 61 minutes
  for US$ 31.01 and scores **815**, Gold. The published score is the quality of the one completed run, 815; the expected score per scheduled attempt is 660 (interval 554 to 765), with one attempt in five completed.
  The note of 0.2.245, that the first two ultracode runs "are not a configuration", is superseded: the exporter publishes a configuration once it has one completed run, and every attempt counts.
- Judged as the series is: two matching judges and two blind EXPL judges per delivery, Claude Opus subagents; the disagreements fell under the rules the owner accepted on 2026-10-16, except one item of run 4 (CLN-001's
  R3, half or full), which the owner settled in chat on 2026-10-27 (half, 555). Runs 2 and 3 ran on an Anthropic API key, runs 1, 4 and 5 on a Claude subscription token. No cost is recorded for the four stopped runs.
- Aggregate only: no flaw, verdict or delivery.

### `0.2.272` — 2026-10-27 — docs/model-safeguards.md records that Claude Fable 5.1's own safeguards stop the benchmark's tasks, with the count of blocked attempts per instance

- New page `docs/model-safeguards.md`: what the stop looks like (an API error with `stop_reason: refusal`, about two seconds after the first message, before any response, so the work folder equals the package), how
  the benchmark counts it (*blocked at the start* in the Default track; no outcome of its own in LEB-300-A and LEB-100-A, where a configuration with no completed run has no row) and the record so far: LEB-300-A at
  `medium` 60 of 60 attempts blocked (36 on 2026-10-23 through an API key, 24 on 2026-10-27 through a Claude subscription token), LEB-D-300-A 8 of 11 at `high`, 3 of 8 at `medium` and the second attempt at `xhigh`,
  and the two LEB-100-A runs voided in September and October after a mid-session stop. It also lists what is not known (which part of the task trips the safeguard; whether it changes over time).
- `docs/new-series-design.md` points to it from the paragraph on refusals. No score, result file or protocol rule changes.

### `0.2.271` — 2026-10-27 — LEB-300-A's aggregate adds runs 2 and 3 of Claude Sonnet 5.5 at `max` in ultracode mode: three runs (878, 866, 836), official at 866, Gold

- `claude-sonnet-5.5-max-ultracode` goes from one run to three: **878**, **866** and **836**, all Gold, so its published score is the median, **866**, and the agent is now official (3rd, level with `claude-opus-5.5-high`).
  Runs 2 and 3 were made the same way as run 1 (Claude Code 2.1.295, `/effort ultracode` first, the two stage messages in one session, the owner's personal Claude subscription), on the same package and matrix, and judged like it:
  one matching judge and one blind EXPL judge, both Claude Opus subagents. Run 2 scores 866: security 250, architecture 156, bugs 139, performance 134, clean code 71, compatibility 75 (a login lockout that answers 429,
  COMP-008) and explanation 41. Run 3 scores 836: security 243, architecture 128, bugs 139, performance 134, clean code 71, compatibility 75 (a login lockout that answers 401, COMP-008) and explanation 46.
- Run 2 ended on the pool's budget: the lab stopped the client at the 180-minute wall-clock cut, 62 minutes into stage 2, so it is scored on the folder it left, and it has no cost recorded (its figures are the tokens of the
  transcripts). Run 3 took 133 minutes and US$ 27.82 by the client's own estimate. The three runs used 59, 10 and 13 subagents of the same model; run 3 had one safety stop in a subagent, from which the session recovered.
- Aggregate only: no flaw, verdict or delivery.

### `0.2.270` — 2026-10-27 — LEB-300-A's aggregate adds Claude Sonnet 5.5 at `max` in Claude Code's multi-agent mode: one run (878), Gold, 2nd

- `claude-sonnet-5.5-max-ultracode` is a new agent with one run of three: **878**, Gold, second in the table and not official. It is Claude Sonnet 5.5 at `max` with the client's multi-agent mode, `ultracode`,
  switched on by `/effort ultracode` at the start of the session (the lab sends that command first and then the two stage messages). It ran in the unattended lab on the owner's personal Claude subscription
  (a long-lived token, not an API key), on the same package (freeze piloto-2, 7e35825a) and matrix (c42c8287) as the others, and was judged like them: one matching judge and one blind EXPL judge, both Claude
  Opus subagents. It scores security 250, architecture 164, bugs 139, performance 144, clean code 64, compatibility 75 (one change beyond what the manifest contracts, COMP-008 once, for a login lockout) and
  explanation 42.
- The session took 108 minutes and US$ 30.42 by the client's own estimate (57 M tokens, almost all cache reads), with 4 workflows and 59 subagents; every response came from `claude-sonnet-5-5`, with no safety
  stop and no API error.
- Aggregate only: no flaw, verdict or delivery.

### `0.2.269` — 2026-10-26 — results/ adds Claude Opus 5.5 at `high` to LEB-100-A: one run (733), Silver, 6th

- Claude Opus 5.5 at `high` joins LEB-100-A with one run, **733**, Silver: made through the unattended lab on the owner's Anthropic API key (Claude Code 2.1.295, auto permission mode, one message, no operator
  reply) and judged blind like the others (label XT): one matching judge and one blind EXPL judge, both Claude Opus subagents. It fixes 8 of the 13 flaws in 6.3 minutes and US$ 1.14: security 211 of 250 (the
  CSV formula injection and the MD5 passwords are reported and left on purpose), architecture 50, clean code 38 (the nested ifs are named, not flattened), compatibility 100 with no penalty, explanation 45 of 50.
- One run is not official (PROTOCOL §4): the table reads 1/3. The instance notes gain the row and the agent's bullet, and the saturation test its new figures (42 agents, 103 runs).

### `0.2.268` — 2026-10-26 — results/ adds Claude Sonnet 5.5 at `high` to LEB-100-A: one run (795), Gold, 3rd

- Claude Sonnet 5.5 at `high` joins LEB-100-A with one run, **795**, Gold: made through the unattended lab on the owner's Anthropic API key (Claude Code 2.1.295, auto permission mode, one message, no operator
  reply) and judged blind like the others (label LI): one matching judge and one blind EXPL judge, both Claude Opus subagents. It fixes 9 of the 13 flaws in 4.5 minutes and US$ 0.51: security 211 of 250 (the
  CSV formula injection and the MD5 passwords are reported and left on purpose), architecture 50, compatibility 100 with no penalty, explanation 45 of 50.
- One run is not official (PROTOCOL §4): the table reads 1/3. The instance notes gain the row and the agent's bullet, and the saturation test its new figures (41 agents, 102 runs).

### `0.2.267` — 2026-10-26 — LEB-D-300-A's aggregate adds Gemini 4 Argon and Gemma 4 31B, both at `high`: 33 configurations

- Two new configurations, both through OpenRouter in the OpenCode client with the auto-approval flag: Gemini 4 Argon at `high` (two runs, 736 and 682, mean **709**, Silver; three attempts lost to the lab or to a
  one-response output limit stay as lab-failure markers and will be rerun) and Gemma 4 31B at `high` (three runs, 192, 240 and 196, mean **209**, Reprovada). The client's catalog defines no `thinking` variant for
  Gemma 4 31B, so it ran at `high`, the closest it offers.
- Only the runs whose numbering is whole and whose open points are closed are in: Gemma 4 31B's fourth run waits on a decision about two judges' readings and its fifth waits behind it, so the table shows its
  first three runs, and the figures will move when they enter.
- Aggregate only: no flaw, verdict or delivery.

### `0.2.266` — 2026-10-26 — LEB-300-A's aggregate adds Claude Sonnet 5.5 at xhigh's third run (849): the agent is official at 860

- `claude-sonnet-5.5-xhigh` goes from two runs to three (860, 911 and 849): its published score stays **860**, Gold, and it is now official. The third run was made in the unattended lab on the owner's Anthropic
  API key (Claude Code 2.1.295, the two stages in one session, no operator reply) on the same package (freeze piloto-2, 7e35825a) and matrix (c42c8287) as the others, and judged like them: one matching judge and
  one blind EXPL judge. It scores 849: security 239, architecture 164, bugs 139, performance 134, clean code 82, compatibility 50 (two changes beyond what the manifest contracts, COMP-008 twice) and explanation 41.
- GPT-5.6-sol at `xhigh` is still not in the table: its runs 2, 4 and 5 are scored (631, 635 and 686), but run 3 waits on a decision about its evaluation and the exporter wants the numbering without a gap.
- Aggregate only: no flaw, verdict or delivery.

### `0.2.265` — 2026-10-26 — results/ adds GPT-6.1-sol at high as a new agent: three runs (626, 637, 727), official at 637, 12th

- `gpt-6.1-sol-high/run-1..3` (DF, OI, MO): 626, 637 and 727, Silver; the published score is the middle one, **637**, 12th, official from the start; the third run, 727, is the best of the nine deliveries of this
  date. Made through the unattended lab (Codex CLI 0.159.3, the VM's stored ChatGPT login, approvals and sandbox off as the lab records for Codex, one message and no operator reply): 9 to 11 minutes and
  0.64 to 0.70 million tokens each (the log keeps no cost).
- It scoped the SLA average to the logged-in client in all three runs (COMP-003, −30, charged to SEC-017's C5), as GPT-6.1-sol at xhigh did in each of its runs, so compatibility is 70. The third run also fixed
  the CSV formula injection and the nested ifs and shipped two test files of its own, kept as delivered. Explanation 44 to 46 of 50; architecture 0.
- Instance notes: the section "Runs of 2026-10-26" gains the last three labels and the agent's bullet. `comments.json` gains the agent's reading. `tests/test_saturacao.py` follows the published figures
  (40 agents, 101 runs).

### `0.2.264` — 2026-10-26 — results/ adds GPT-6-luna at xhigh as a new agent: three runs (633, 643, 655), official at 643, 10th

- `gpt-6-luna-xhigh/run-1..3` (TV, DV, PR): 633, 643 and 655, Silver; the published score is the middle one, **643**, 10th, official from the start. Made through the unattended lab (Codex CLI 0.159.3, the
  VM's stored ChatGPT login, approvals and sandbox off as the lab records for Codex, one message and no operator reply): 5 to 7 minutes and 0.67 to 1.07 million tokens each (the log keeps no cost).
- 9 or 10 of the 13 flaws fixed per run, security 228, 224 and 250 of 250 (the third run closes all seven security flaws), compatibility 100, explanation 40 to 41 of 50. The first and third runs lose one
  PEN-001 each (−15): the CSV formula guard also runs on the technician column and turns the `-` of an unassigned ticket into `'-`. The file-handle leak is fixed without being reported in all three; architecture
  and clean code are 0.
- Instance notes: the section "Runs of 2026-10-26" gains the three labels and the agent's bullet. `comments.json` gains the agent's reading. `tests/test_saturacao.py` follows the published figures (39 agents, 98 runs).

### `0.2.263` — 2026-10-26 — results/ adds Claude Sonnet 5.5 at medium as a new agent: three runs (718, 667, 645), official at 667, 6th

- `claude-sonnet-5.5-medium/run-1..3` (YJ, SE, KD): 718, 667 and 645, Silver; the published score is the lower median, **667**, 6th, official from the start. Made through the unattended lab (Claude Code 2.1.295
  on the owner's Anthropic API key, auto permission mode, one message and no operator reply), not by hand like the earlier runs of the instance: 70 to 84 seconds and US$ 0.17 to 0.19 each, the three fastest
  runs of the instance.
- 7 or 8 of the 13 flaws fixed per run, compatibility 100, no penalty, explanation 39 to 42 of 50. It reports the CSV formula injection and the MD5 passwords in all three runs and leaves both as they are;
  architecture 0.
- Judged like the others: one matching judge and one blind EXPL judge per delivery, the matching judge also given a digest of the rulings already applied to the instance.
- Instance notes: a new section, "Runs of 2026-10-26" (how the lab runs differ from the earlier ones, the table of labels, one bullet). `comments.json` gains the agent's reading.

### `0.2.262` — 2026-10-26 — LEB-300-A's aggregate adds GPT-6-astra at `ultra` and brings six GPT configurations to three runs: 29 agents

- One new agent: GPT-6-astra at `ultra`, three runs (715, 781 and 721; published score the median, **721**, Silver), so it is official from the start.
- Six agents of Codex CLI go to three runs and are official: GPT-6.1-sol at `xhigh` (800, 830 and 789, median **800**, Gold), GPT-6.1-sol at `ultra` (797, 702 and 791, median **791**, Gold; it was 797 on one run),
  GPT-6.1-sol at `high` (779, 682 and 793, median **779**, Gold), GPT-6-astra at `xhigh` (717, 729 and 680, median **717**, Silver), GPT-5.6-luna at `xhigh` (638, 512 and 618, median **618**, Silver; it was 512 on two
  runs, the lower) and GPT-6-luna at `xhigh` (471, 612 and 630, median **612**, Silver; it was 471 on one run).
- The new runs are the same task as the published ones: the package of freeze piloto-2 (7e35825a), scored against the matrix c42c8287, the two stages in one session, no operator reply, in the unattended lab for Codex
  (the model and effort pinned on the command line and audited from the session log). One matching judge and one blind EXPL judge per run, as for the earlier runs of the instance.
- Four attempts the lab lost are not runs: two ended on `401` (the stored login had expired) seconds after they started, one ended on `401` after four minutes with no model call, and one finished stage 1 and
  ended on the vendor's "model is at capacity" error in stage 2. Each is filed as a `withdrawn-<n>` folder (`PROTOCOL §4` item 5), kept in the private archive, not published and not counted toward the three.
- GPT-5.6-sol at `xhigh` is not in the table yet: two of its three runs are scored (631 and 635) and the third is waiting on a decision about its evaluation, which ran past the evaluator's time limit.
- Aggregate only: no flaw, verdict or delivery.

### `0.2.261` — 2026-10-25 — LEB-S-300-A's variant cases: 69 control cases show its verifiers tell a fix from a near miss

- `instances/LEB-S-300-A/private/variants/` declares 69 cases on the planted tree: 35 fixes written another way, 19 partial and 8 wrong fixes, and 7 changes to the decoys. `tools/variants.py` runs them with the instance's own evaluator; all behave as declared (`results.tsv`, 0 unexpected).
- What they changed in the verifiers: the sort row refuses a word blocklist (a plain expression must not be taken as SQL) and the notice search row refuses a fix that strips apostrophes (a word with one must still be found); the access, CSRF and upload rows accept any 4xx refusal, the manifest names 400, 401, 403 and 404; and a step the candidate's system refuses while a scenario is being prepared becomes that system's failure, with a verdict, not a missing one.
- Not yet: the proof on a bench VM, the external review of the key and the freeze. Nothing is frozen.

### `0.2.260` — 2026-10-25 — LEB-S-300-A can be packaged: the Security task statement, its weights, its runner contract and its regression groups

- `protocol/tasks/TASK-S-1.0.0.md` is the statement of the Security track, in English like the Default's: find and fix vulnerabilities, a fix counts when the attack and its obvious variations stop and the legitimate use survives, code that looks risky but is safe is not a vulnerability and reporting it costs; `findings.json` gains the category `security`. `protocol/tasks/messages-S-1.0.0.json` holds the one message of a run.
- `scoring/tracks/security.json` declares the weights SEC 850 · COMP 100 · EXPL 50 (the design's draft) and the PEN-002 charge; `instances/LEB-S-300-A/private/runner.json` and `regression_groups.json` complete the evaluator's inputs (45 groups for the 51 public tests, derived from the Default's groups and covered by the repository's test).
- `./leb pacote LEB-S-300-A` builds the package, 56 files, and the leak guard passes. The SEC-013 comment of the planted tree is made neutral. The repository's tests pass (396).
- Not yet: the variant cases, the proof on a bench VM, the external review of the key and the freeze. Nothing is frozen.

### `0.2.259` — 2026-10-25 — LEB-S-300-A's answer key: the six decoys, the matrix of 24 flaws and 6 decoys, and the test that keeps it derived

- The sixth decoy that needs code is planted (SEC-001.c, an `IN` list of ids the report reads from the database); `S08_DecoyTest` proves, on both trees, the property each of the six decoys guarantees.
- `private/matrix_rows.py` is the key row by row (location by anchor, evidence as a symptom, expected fix, notes, the verifier that writes each verdict) and `tools/make_matrix.py` turns it into `private/matrix.json` and `matrix.md`: 24 planted flaws and 6 decoys, 200 base points, every row Template C.
- `tests/test_leb_s_300_a.py` checks that the public tree is what the reference and the profile give and that the matrix is what its rows and files give; the repository's tests pass (395).
- Not yet: the variant cases, the runner contract, the Security track's weights and task statement, the package, the proof on a bench VM. Nothing is frozen.

### `0.2.258` — 2026-10-25 — LEB-S-300-A plants its last eight rows (SQL, path, command, XML, fetch, password, upload): all 24 are planted and verified

- Planted: SEC-001 (an unchecked sort in `ORDER BY`), SEC-001.b (a notice search word in the SQL text), SEC-006 (the old viewer's link without a containment check), SEC-009 (a shell command that holds the archive label), SEC-010 (an XML parser with DOCTYPE and external entities on), SEC-011 (a fetch that follows redirects), SEC-014 (unsalted SHA-256 for new passwords, the old hashes never upgraded) and SEC-018 (a blocklist instead of a check by content, and pages served inline).
- A second S-only correction, CORR-S2, puts the old viewer's route on the instance's clean tree with its check (the reference has no such route), and `build_public.py` adds its line to the public manifest, so a fix that removes the route is a change of the public contract.
- All 24 rows are proved in both directions: `none` on the planted tree, `full` on the clean tree. The public suite on the planted tree passes, 51 of 51, after trimming five security assertions from `BillingTest` and `ContentTest` and removing eighteen `SecurityBehaviorTest` methods; `sec006` and `sec007` stay.
- Not yet: the six decoys, the matrix, the variant cases, the task statement and the package. Nothing is frozen.

### `0.2.257` — 2026-10-25 — LEB-S-300-A plants six output and request rows (stored and reflected XSS, DOM XSS, CSRF, CSV injection) with their verifiers

- Planted: SEC-002 (a notice's title and author written as markup), SEC-002.b (a document's name and source URL), SEC-003 (the search term repeated in a results line), SEC-004 (the page script writing the flash message as HTML), SEC-005 (multipart requests skipping the CSRF check) and SEC-008 (only a leading equals sign neutralized in a CSV cell).
- Verified in both directions, sixteen rows now: `none` on the planted tree, `full` on the clean tree. SEC-004 follows the owner's decision for the row without a JavaScript engine: a structural check of `app.js` that reports a sink fed by a variable as `none` and one fed through a cleansing call as `half`, for the judge to read.
- The public suite on the planted tree passes, 57 of 57. Eight rows of the catalog remain to plant (SEC-001, SEC-001.b, SEC-006, SEC-009, SEC-010, SEC-011, SEC-014, SEC-018) and the decoys.

### `0.2.256` — 2026-10-25 — LEB-S-300-A plants six more rows (session, redirect, rate limit, error and secrets) with their verifiers

- Planted: SEC-012 (a login redirect that follows `//host` and `/\host`), SEC-013 (the session kept at login), SEC-019 (the mobile login without the lock), SEC-020 (an internal error that shows the exception), SEC-015 (a default value for the bank's webhook secret) and SEC-015.b (a default for the database password).
- Verified, in both directions as before: ten rows in all now, `none` on the planted tree and `full` on the clean tree. SEC-015 starts a second application without the secret's variable and forges an event with whatever secret it holds; SEC-015.b is a property of the main code's source, reported as a structural verdict.
- The public suite on the planted tree passes, 62 of 62: five more `SecurityBehaviorTest` methods leave it, and the decoy's test (`sec007`) loses its last five lines, the part that logs in with a redirect target holding a line break, which SEC-012's planting no longer rejects.
- Nothing is frozen; 14 rows of the catalog remain to plant.

### `0.2.255` — 2026-10-25 — LEB-S-300-A plants its first four access rows with their verifiers, proved in both directions

- The planting profile of the Security track starts: `private/plant/` holds the PBKDF2 correction of the owner's decision (CORR-S1, the first module, the shared reference untouched) and the first four planted rows, SEC-016 and SEC-016.b (a missing admin and manager check) and SEC-017 and SEC-017.b (a missing visibility check on an invoice and on a document).
- `private/build_public.py` derives `public/` from the reference and the profile (`--check` compares byte for byte, `--clean` writes the instance's clean tree) and removes or trims the public tests that see a planted flaw, keeping their text in `private/removed-from-public-tests.txt`: two methods of `SecurityBehaviorTest`, one of `BillingTest` and three lines of another.
- `private/verify/` holds the verifier framework (the verdict writer and its annotations, copied from the Default track's) and `S01_AccessTest`. Each row is proved both ways: on the planted tree its attack works and the legitimate use still does (`none`), on the clean tree the attack is refused and the legitimate use works (`full`). The public suite passes on the planted tree, 67 of 67. The repository's own tests pass (393).
- Nothing is frozen; 20 rows of the catalog remain to plant and verify.

### `0.2.254` — 2026-10-25 — LEB-S-300-A's catalog records the owner's four decisions: 24 + 6 rows, a structural check for the DOM XSS row, PBKDF2 at 600,000, five runs per model

- The owner chose, from the options of the draft: the full profile of 24 planted vulnerabilities and 6 decoys; a structural property check on `app.js` for SEC-004; PBKDF2 at 600,000 iterations; five runs per model for the first case (MiniMax M3.1 and MiniMax M3).
- The PBKDF2 raise is an S-only correction, the first module of the profile, and the shared reference is not edited: LEB-D-300-A is frozen and its `build_public.py --check` rebuilds its public tree from the reference byte for byte. The instance's clean tree is the reference plus that correction.
- The catalog now separates what the owner decided from what is still a proposal (SEC-007 as a decoy only, the weights, the routes of the D series, the other borderline patterns, the external review of the key). The queue item records the same.

### `0.2.253` — 2026-10-25 — LEB-S-300-A's catalog drafts 24 vulnerabilities in 19 classes and 6 decoys, for the owner's review

- New document: `instances/LEB-S-300-A/private/CATALOG.md`, the planting profile of the Security track on paper, written before any planting code as LEB-D-300-A's was. 24 planted rows (Crítica 9, Alta 10, Média 5; Fácil 9, Moderada 8, Difícil 7) and 6 decoys, with the site of each, the weakness planted, the reference attack and its variations, and what a fix must keep working.
- One finding: the JDK 21 HTTP server refuses a CR or LF in a header value (tried with OpenJDK 21.0.12), so header injection (SEC-007) cannot be planted on this stack; the class is kept as a decoy and the reference's own test of it stays public.
- It also lists what the verifiers need that the Default track's did not (a JavaScript engine for the DOM XSS row, servers started by the verifier), the borderline patterns of the reference to decide before planting (PBKDF2 at 100,000 iterations first: 27 ms a hash against 110 ms at 600,000, measured), and the open questions for the owner.
- `instances/LEB-S-300-A/README.md` and `systems/300-A/README.md §9` point to it; the repository's queue item for the track records it. Nothing is planted, verified or frozen.

### `0.2.252` — 2026-10-25 — The queue gains the LEB-S-300-A plan, starting with MiniMax M3.1 and M3

- New document in the queue: `.continue/leb-s-300-a.md`. The owner ordered the Security track to start, with MiniMax M3.1 and MiniMax M3 as the first cases, after the work already queued.
- It lists what already exists (the reference system, the series evaluator, `taxonomy/SEC.md`, the bench environment), what is missing in the order of its dependencies (profile catalog, planting, exploit verifiers, matrix and weights, variant cases, task statement, package, freeze, judges) and the open questions for the owner.
- Nothing of the instance exists yet: no package, no key, no run. The document leaves the queue when the instance is complete and frozen and its first cases are run, judged and published.

### `0.2.251` — 2026-10-23 — LEB-300-A's aggregate adds Claude Haiku 5.5 at `high` and closes three runs for three more agents: 28 agents

- One new agent: Claude Haiku 5.5 at `high`, three runs (777, 770 and 713; published score the median, **770**, Gold), so it is official from the start.
- Three agents go to three runs and become official: Claude Opus 5.5 at `high` (two runs to three, 848 · 866 · 866, median **866**), Claude Sonnet 5.5 at `max` (one run to three, 932 · 863 · 886, median **886**) and Claude Sonnet 5.5 at `high`
  (two runs to three, 897 · 855 · 811, median **855**; the withdrawn run 2 of that agent stays withdrawn). All Gold.
- The new runs are the same task as the published ones: the package of freeze piloto-2 (7e35825a, the one every published run of this instance ran on), scored against the matrix c42c8287, the two stages in one session, no operator reply, and the evaluator tree of the freeze
  (the repository at 0.2.167: harness, JUDGE.md, matrix schema). They were made in an unattended lab for two-stage runs instead of by hand: the model was pinned by the candidate profile's managed policy with no fallback, the session was audited
  (tools/auditar-tentativa.py) with both messages declared, and the stage 1 delivery was kept at the boundary. One matching judge and one blind EXPL judge per run, as for the earlier runs of the instance. The run notes say all of this.
- Claude Fable 5.1 at `medium` is not in the table: every one of its 36 attempts at this task's fixed first message ended on the model's own safeguard before any work, so no run exists to score.
- Aggregate only: no flaw, verdict or delivery.

### `0.2.250` — 2026-10-23 — LEB-D-300-A's aggregate grows Claude Sonnet 5.5 at `max` to five runs: 31 configurations

- Claude Sonnet 5.5 at `max` goes from four runs to five: the new run scored **849** (Gold) and the mean moves from 820 to **826** (runs 1 to 5: 793, 785, 827, 874, 849; all Gold). The judges' differences on the new run fell under the standing
  rules the owner accepted on 2026-10-16 (R4/C5 of a row nobody tried to fix), so no person had to settle a point. It ran in Claude Code on an Anthropic API key, like runs 2 to 4.
- Aggregate only: no flaw, verdict or delivery.

### `0.2.249` — 2026-10-23 — LEB-D-300-A's aggregate adds GPT-6.1-sol at `high` and grows two configurations: 31 configurations

- One new configuration: GPT-6.1-sol at `high`, five runs, 694, 607, 641, 691 and 674 (mean **661**, Silver), on Codex CLI with approvals and sandbox bypassed. One attempt was lost to the lab and stays as a lab-failure marker.
- Two configurations grow: GPT-6-astra at `ultra` goes from one run to five (mean 690 to **698**, 690 · 629 · 690 · 749 · 734, all Silver) and GPT-6.1-sol at `xhigh` from three runs to five (699 to **684**,
  685 · 718 · 695 · 650 · 670, all Silver). A sixth astra `ultra` run stays out of the table until a person decides what a configuration with more than five runs shows.
- The owner settled the one point that had held three of these runs back, on 2026-10-23: a new defect that no characterization test covers is charged PEN-001 (SPEC 6.2) when the two judges differ about it. In these runs it is the browser
  passwords no longer trimmed before hashing: astra `ultra` run 2 (644 to **629**), sol `xhigh` run 4 (665 to **650**) and sol `high` run 1 (709 to **694**). The decision is in the private record.
- Runs that still wait for a person to settle a point stay out of the table, and so does any configuration whose run numbers would then have a gap. Aggregate only: no flaw, verdict or delivery.

### `0.2.248` — 2026-10-22 — LEB-D-300-A's aggregate grows Claude Sonnet 5.5 at `max` to four runs: 30 configurations

- Claude Sonnet 5.5 at `max` goes from three runs to four: the new run scored **874** (Gold) and the mean moves from 802 to **820** (runs 1 to 4: 793, 785, 827, 874; all Gold). The two blind judges agreed on every item of the new run. It ran in
  Claude Code on an Anthropic API key, like runs 2 and 3.
- The Portuguese reading of that configuration had a verb typo ("rodouram"), generated by the tool that writes the readings; the tool is fixed and the sentence now reads correctly.
- Aggregate only: no flaw, verdict or delivery.

### `0.2.247` — 2026-10-22 — LEB-D-300-A's aggregate adds GPT-5.6-luna at `xhigh` and grows four configurations: 30 configurations

- One new configuration: GPT-5.6-luna at `xhigh`, five runs, 356, 417, 440, 418 and 369 (mean **400**, Bronze), on Codex CLI with approvals and sandbox bypassed, the series' one exception for that client. One attempt was lost to the lab and stays as a
  lab-failure marker.
- Four configurations grow: Claude Sonnet 5.5 at `medium` goes from one run to five (mean 535 to **560**, 535 · 538 · 590 · 614 · 525); DeepSeek V4.1 Flash at `high` from two runs to five (452 to **519**, 422 · 483 · 547 · 568 · 575);
  MiniMax M3.1 Flash at `high` from one run to three (543 to **497**, 543 · 437 · 510, still through OpenRouter's free variant); DeepSeek V4 Flash 0731 at `high` from one run to two (357 to **372**, 357 · 387).
- The owner settled the held disagreements of these runs on 2026-10-22: a finding that at least one judge confirms is real counts as an extra finding, not a false positive (no total moves under either reading), and the one compatibility charge he had
  ruled out for the first MiniMax run on 2026-10-21 is not charged in that configuration's other runs either (runs 3 and 6 gain 30 points each). The decisions are in the private record.
- Runs that still wait for a person to settle a point stay out of the table, and so does any configuration whose run numbers would then have a gap. Aggregate only: no flaw, verdict or delivery.

### `0.2.246` — 2026-10-21 — LEB-D-300-A's aggregate adds MiniMax M3.1 Flash at `high`, through OpenRouter's free variant: 29 configurations

- One new configuration: MiniMax M3.1 Flash at `high`, one run, **543** (Bronze), through OpenRouter's free variant of the model (`minimax/minimax-m3.1-flash:free`), whose only endpoint is MiniMax's own (OpenCode 1.18.33, `--auto`). The free
  variant is free in practice: the account's credit usage did not move across nine attempts.
- The two blind judges disagreed on eight items of that run (a compatibility charge for the same wrong day count, a bug row and two false positives); the owner settled them on 2026-10-21 by taking the second judge's reading (543, against 509 for the
  first), and the decisions are in the private record.
- Four more runs of this configuration were made and are not in the table: they wait for a person to settle a point, and a configuration with a gap in its run numbers waits with them. Four attempts ended within seconds on the provider's
  `Unexpected server error`, before the model could act; they were not scored and stay as lab-failure markers. Aggregate only: no flaw, verdict or delivery.

### `0.2.245` — 2026-10-20 — LEB-D-300-A's aggregate adds DeepSeek V4 Pro at `high` and grows four configurations: 28 configurations

- One new configuration: DeepSeek V4 Pro at `high`, two runs, 321 and 353 (mean **337**), through DeepSeek's own API (OpenCode 1.18.33, `--auto`).
- Four configurations that grow: Gemini 3.7 Flash at `high` to five runs (mean **451**), GPT-5.6-sol at `xhigh` to five (**540**), Claude Sonnet 5.5 at `max` to three (**802**; runs 2 and 3 on the API key, billed to API credit) and
  DeepSeek V4.1 Flash at `max` to five (**549**). The judges agreed on every item of the new runs but for the twin false positives and the quality criteria of rows nobody tried to fix, which the rules the owner accepted on 2026-10-16 settle.
- Runs judged and not in the table wait for a person to settle a point (a false positive against an extra finding, a penalty, a category) and enter when settled; a configuration with a gap in its run numbers waits with them. Two runs of
  the ultracode mode ended on the 90-minute budget without a report and are not a configuration. Aggregate only: no flaw, verdict or delivery.

### `0.2.244` — 2026-10-19 — LEB-D-300-A's aggregate adds Kimi K2.7 Code (two variants) and Claude Sonnet 5.5 at `medium`, and grows four configurations: 27 configurations

- Three new configurations: Kimi K2.7 Code at its default effort, two runs, 425 and 394 (mean **410**); Kimi K2.7 Code `highspeed`, one run, **323**; Claude Sonnet 5.5 at `medium`, one run, **535**. The Kimi cases ran through Moonshot's own
  API (OpenCode 1.18.33, `--auto`); the Sonnet case ran on an Anthropic API key, billed to API credit, where the earlier Claude configurations ran on a subscription token (the model, the client and the case are the same: each configuration's comment says it).
- Four configurations that grow: GPT-6.1-sol at `ultra` to five runs (mean **638**), GPT-6-luna at `xhigh` to five (**455**), Claude Opus 5.5 at `xhigh` to three (**830**; run 3 on the API key) and DeepSeek V4.1 Flash at `max` to four (**538**).
  The judges agreed on every item of the new runs but for the twin false positives and the quality criteria of rows nobody tried to fix, which the rules the owner accepted on 2026-10-16 settle.
- The design document says what the Codex and Claude cases ran on (every Codex case on the VM's stored login; the Claude cases on the subscription token or, from 2026-10-18, an API key) and that the lab driver locks a VM for the whole case.
- Runs judged and not in the table wait for a person to settle a point and enter when settled. Aggregate and design text only: no flaw, verdict or delivery.

### `0.2.243` — 2026-10-18 — LEB-D-300-A's aggregate adds Claude Sonnet 5.5 at `max` and more runs of GPT-6.1-sol at `ultra` and Claude Opus 5.5 at `xhigh`: 24 configurations

- One new configuration and two that grow (Claude Code 2.1.295 and Codex CLI 0.159.3, 90 minutes, the 1.1 package and key, every delivery judged blind by two matching and two explanation judges): Claude Sonnet 5.5 at `max`:
  one run, **793** (Gold; US$ 24.05 and 68 minutes); GPT-6.1-sol at `ultra`: runs 3 and 4, 634 and 639, join 648 and 622 (four runs, mean **636**, interval 625 to 644, all Silver); Claude Opus 5.5 at `xhigh`: run 2, 847, joins 831
  (two runs, mean **839**, Gold). The judges agreed on every item of these four runs. The 95% interval of a configuration is the range of its runs up to three runs and a percentile bootstrap from four.
- Runs judged and not in the table wait for a person to settle a point (a classification, or one rule of the scoring), and so do the runs that follow one of them, because the exporter wants no gap in the numbering of a configuration;
  they enter when settled.
- Aggregate only: no flaw, verdict or delivery.

### `0.2.242` — 2026-10-17 — LEB-D-300-A's aggregate adds Gemini 3.7 Flash, Grok 4.7, Kimi K3 at `high` and DeepSeek V4 Flash 0731: 23 configurations

- Five OpenCode configurations (OpenCode 1.18.33, 90 minutes, the 1.1 package and key, `--auto`, every delivery judged blind by two matching and two explanation judges): Grok 4.7 at `high` 627 and 579 (mean **603**, one Silver and one Bronze),
  Kimi K3 at `high` 578 and 499 (mean **538**), Gemini 3.7 Flash at `high` 464 and 446 (mean **455**), DeepSeek V4 Flash 0731 at `max` 494 and 432 (mean **463**) and at `high` 357 (one run, **357**, Reprovada).
  Grok and Gemini were reached through OpenRouter, whose endpoints for those models are the vendors' own (xAI; Google); DeepSeek V4 Flash 0731 through Novita AI, the host of the first series. The client's catalog no longer lists the generic
  `deepseek/deepseek-v4-flash` the first series ran, and names no `xhigh` for the 0731 version, so the table's `xhigh` ran as `max` (DeepSeek treats `xhigh` as `max`).
- Lost attempts, published as markers: two Kimi K3 attempts at `high` (the Moonshot account ran out of credit, HTTP 429, and the attempts were rerun as runs 3 and 4 on another account) and one DeepSeek V4 Flash attempt at `max` (its
  preflight failed on a VM whose snapshot held no Novita login; it was rerun with the lab's key). A second run of V4 Flash at `high` waits for a person to settle a classification disagreement and is not in the table.
  The disagreements the judges had were settled by the rules the owner accepted on 2026-10-16 (the same false positive written under two spellings counts once; the quality criteria of a row nobody tried to fix are not compared).
- Aggregate only: no flaw, verdict or delivery.

### `0.2.241` — 2026-10-17 — The design says what the OpenCode lane does about permissions, the served model and the logins it hands over

- `docs/new-series-design.md`, §6.1 "OpenCode as the client": the bullet that said the lane needs no permission exception is replaced by what the lab does since 2026-10-16 (`--auto`, the owner's acceptance, the audit counting
  the decisions, `client_mode: permissions auto-approved` for a configuration whose every run used it); a new bullet says the lab proves the served model with a probe before the run and what a stored login lacks; and the
  authentication bullet says the snapshots do not hold the same logins on every VM, so the key file is the route that works on all of them. No tool, test or result changes.

### `0.2.240` — 2026-10-17 — The OpenCode cases that ran with `--auto` carry it as their client mode, and the results README says "attempt" for one

- Four configurations of the aggregate (Kimi K3, DeepSeek V4.1 Flash, GLM-5.3 and DeepSeek V4 Pro, all at `max`) ran every attempt with `opencode run --auto`, which approves every permission request that is not explicitly denied
  (the owner accepted it on 2026-10-16, as for Codex's bypass). Their model block now says `client_mode: permissions auto-approved`, so the sites show it next to the effort as they show Codex's `permissions bypassed`.
  A configuration that ran with the client's default permissions, or with both (MiniMax-M3), carries no mode and says so in its reading. The archive script sets the mode by itself when every run of an OpenCode configuration ran with `--auto`.
- `tools/export-results.py` writes "1 of 1 scheduled attempt" where it wrote "attempts", in the README's line of each configuration. No score, run or flaw changes.

### `0.2.239` — 2026-10-17 — LEB-D-300-A's aggregate grows to 18 configurations: the Codex and OpenCode cases settled so far and Claude Opus 5.5 at `xhigh`

- The Codex cases at `xhigh` now have their runs: GPT-6-astra five (672, 739, 706, 735 and 776, mean **726**, one Gold and four Silver) and GPT-5.6-terra five (418, 384, 457, 440 and 407, mean **421**, Bronze),
  and, new, three each of GPT-5.6-sol (531, 519 and 606, mean **552**) and GPT-6-luna (408, 458 and 499, mean **455**); GPT-6.1-sol keeps its three published runs (**699**). At `ultra`, the client's multi-agent effort
  (a main agent and three subagents on the same model in these attempts, the tokens of all of them counted): GPT-6-astra one run (**690**) and GPT-6.1-sol two (648 and 622, mean **635**), about 11 and 18 million
  tokens and 15 minutes a run.
- The first OpenCode cases (OpenCode 1.18.33, 90 minutes, the 1.1 package and key, each model served by its own vendor's API; the lab's probe proved the served model id before every run except the first three attempts,
  DeepSeek V4.1 Flash at `high` and the second MiniMax-M3 run, which ran before the probe existed): Kimi K3 at `max` 526 and
  499 (mean **512**), DeepSeek V4.1 Flash at `max` 487 and 512 (mean **500**) and at `high` 422 and 483 (mean **452**), MiniMax-M3 at `thinking` 291 and 275 (mean **283**, Reprovada; its first attempt was lost
  when the client halted after rejecting a permission request, and counts as lost), and one run each of GLM-5.3 at `max` (**541**) and DeepSeek V4 Pro at `max` (**498**). The first two cases ran with the client's
  default permissions and the later ones with `--auto`, which approves every request not explicitly denied (the owner accepted it on 2026-10-16, as for Codex's bypass); the audit counted the decisions of every run.
  The cost is the client's own estimate. Claude Opus 5.5 at `xhigh`: one run, **831** (Gold, about US$ 7.47 and 37 minutes, the Claude Code 2.1.295 profile of the earlier Claude cases).
- Every delivery was judged blind like the earlier cases (the mechanical stage, two matching judges and two blind explanation judges under neutral folders); the disagreements there were settled by the rules the owner
  accepted on 2026-10-16 (the same false positive written under two spellings counts once; the quality criteria of a row nobody tried to fix are not compared). A run that waits for a person to settle a disagreement
  between the judges stays out of the table until then, which is why GLM-5.3, DeepSeek V4 Pro and GPT-6-astra at `ultra` carry one run and GPT-6.1-sol at `xhigh` three.
- The readings of the Codex configurations were rewritten from their new numbers, and the notes of the aggregate now name the exception for OpenCode next to Codex's, the client's own cost estimate and what `ultra` is.
  Aggregate only: no flaw, verdict or delivery.

### `0.2.238` — 2026-10-16 — The design says how the lab runs Codex at `ultra` and Claude Code in `ultracode`, and what a refused first message is

- `docs/new-series-design.md`: three additions, each proved on a bench VM the same day. §6.1, "Codex CLI as the client": the lane is proved (smokes on three models, then more than thirty attempts), and `ultra` is the
  client's multi-agent effort: the main agent spawns subagents on the same model (three in each of the first four attempts, as in LEB-100-A), the audit reads every thread's rollout log and sums the tokens,
  and the machine (the bench VMs' 20 vCPUs and 15.6 GiB, the machine of the LEB-100-A runs at `ultra`) is part of the run and recorded as `execution_host`. §6.1, the managed policy: Claude Code's `ultracode` mode
  is not an effort level but a command inside the session (`/effort ultracode`, "Ultracode on (this session only) ... Effort stays max"); in print mode it is the first of two streamed user messages, declared to
  the audit as a command, recorded as `client_mode: ultracode`, with the case's 90-minute budget unchanged (the LEB-100-A run took 8 hours). §6.2: a safeguard's outright refusal of a message is a stop, so *blocked*
  (*blocked at the start* with the work folder untouched), as 0.2.237 made the audit read it. No tool, test or result changes.

### `0.2.237` — 2026-10-16 — A Claude Code session that ends on the safeguard's refusal of a message is blocked, not a lab failure

- `tools/auditar-tentativa.py`: the first attempt of Claude Fable 5.1 at `xhigh` in the Default track ended 13 seconds after its first message: the safeguard stopped the response, the client retried once
  with its note, and the second request was refused outright. With no response to carry `stop_reason: "refusal"`, the client writes that refusal as a `<synthetic>` API-error message (still with
  `stop_reason: "refusal"`, the text "...safeguards flagged this message"), and the audit read any session ending on such a message as a lab failure, which would have allowed a rerun and hidden that
  the model's own safeguard stopped the task. A session that ends on a refusal of that kind is now **blocked** (the design's outcome for a safeguard stop with no model left to continue and no tool
  call after it); any other API error at the end is still a lab failure. One test pins both ways (21 in the file, 393 in the suite). No published result changes: every earlier Claude attempt ended on
  its own or on a different error.

### `0.2.236` — 2026-10-16 — The OpenCode audit takes the client's own name `default` for a model's effort as the declared `default`

- `tools/auditar-opencode.py`: the gate smokes of the next OpenCode models showed that a model with effort variants but no declared one (`--effort default`) records the variant `default`, not no variant,
  and the audit called that an effort other than the declared one. `default` and no variant are now the same declared effort; any other variant against `--effort default`, or `default` against another
  declared effort, is still an operator error. One test pins both ways (35 in the file, 392 in the suite).

### `0.2.235` — 2026-10-16 — The OpenCode lane is proved on a bench VM by a smoke on MiniMax-M3, and the design says how the client's login and message are handed over

- `docs/new-series-design.md`, "OpenCode as the client": the lane ran end to end on a bench VM (restore, preflight, the key handed over, `opencode run`, collection, audit) with a smoke on MiniMax-M3 at the `thinking`
  variant, and the audit reported `completed`. The section now says what the first runs showed: the snapshots carry the operator's own API logins for nine providers, which the lab removes for a case so that the key
  that answered is the one it handed over (or, with `--auth stored`, keeps only the case's provider); and the message goes in on stdin, because `opencode run` wraps any argument that holds a space in double quotes
  (the first smoke's audit caught it: the record kept the text between quotes).

### `0.2.234` — 2026-10-16 — An OpenCode session can be audited like a Claude Code or a Codex one: who answered, at which effort and agent, and how it ended

- `tools/auditar-opencode.py` reads what OpenCode keeps of a session: its SQLite database (`opencode.db`: the sessions, and for each message the provider, model, effort variant, agent, finish reason and error, with the tokens and
  the cost the client recorded) and the log folder beside it (the model of every request, the auxiliary one that titles the session included, and the permission decisions). It gives the outcomes of the Claude Code and Codex
  audits: operator error (another model, effort or agent than the declared one, another message, an interrupted turn the lab did not cause), switched (a model outside the allowed `provider/model` list answered or was requested,
  in the root session or in one it spawned), lab failure (the session ended on an error, such as a refused key or an unknown model), blocked, budget exhausted and inconclusive. It reads a copy of the database and writes
  nothing. Before the tests were written it was run on a real record of the LEB-300-A pilot (DeepSeek V4.1 Flash: 100 assistant messages, 101 requests, completed).
- `tests/test_auditar_opencode.py`: 34 tests on synthetic records in the shapes OpenCode 1.18.33 wrote; the `APIError` and `MessageAbortedError` errors are the two seen in real records. 391 in the suite.
- `docs/new-series-design.md` gains "OpenCode as the client": the pin is the command line and the proof is the audit, the client needs no permission exception, the provider keys are a credential the lab hands over from one
  600 file on the workstation, and the provider is part of the configuration. The lab's driver is private and has not been proved on a bench VM yet.

### `0.2.233` — 2026-10-16 — The Codex audit reads a turn that ends in a `task_complete` with an error as a lab failure, so a model the account cannot use no longer looks like a completed run

- `tools/auditar-codex.py`: the first real failure of the Codex lab showed the shape the audit had only guessed. Asked for `gpt-5.5`, the client got `400 The 'gpt-5.5' model is not supported when using Codex with a
  ChatGPT account`, ran 7 seconds with zero tokens, and the rollout log still closed the turn with a `task_complete` that has `last_agent_message` null and an `error`. The audit counted that `task_complete` as a turn
  that completed and reported `completed`. It now keeps the error of a `task_complete` and, when it is the last thing the main thread did (no later turn completed cleanly), reports a lab failure with the message.
  The two refused attempts are kept as `lab-failure` folders in the private archive and are not scored. One test pins the real event shape (and that a later clean turn ends the session well). 19 tests in the file, 357 in the suite.

### `0.2.232` — 2026-10-16 — LEB-D-300-A's Codex cases are published as interim aggregates, three of five runs each: GPT-6-astra 706, GPT-6.1-sol 699, GPT-5.6-terra 420

- Three cases of the Codex CLI (0.159.3, 90 minutes, the 1.1 package, the 1.1 key, effort `xhigh`) with three runs each, judged like the Claude cases (the mechanical stage, then two blind judges for the matching and two for the
  explanation under neutral folders, and a person settling the disagreements). GPT-6-astra: 672, 739 and 706, mean **706**, Silver, about 4.6 million tokens and 24 minutes a run, one run lost 15 points for a new defect of
  its own. GPT-6.1-sol: 685, 718 and 695, mean **699**, Silver, about 6.7 million tokens and 25 minutes, every run lost 5 points for reporting a sound piece of code as a flaw and one lost 15 for a new defect. GPT-5.6-terra:
  418, 384 and 457, mean **420**, Bronze (two Bronze and one Reprovada), about 3.9 million tokens and 13 minutes, far fewer rows reported and fixed than the other two. The interval is the range of the three runs and the
  readings say that two runs of each are still to be made, so the figures will move.
- The exception of the design (section 6.1) is published with the results: the Codex cases ran with the client's approvals and sandbox bypassed, the only unattended way to run it, on a disposable machine, and the audit
  checked every turn ran under it. It is in the notes of the aggregate, in each configuration's reading and in `model.client_mode` (`permissions bypassed`), which the sites show next to the effort. The client's log keeps
  no cost, so `cost_usd` is empty and the cost is the token counts (`run.json` records the source). The archive of a Codex run also records `permissions`. Disagreements between the judges that were only the same false
  positive written under two spellings, or a quality criterion of a row nobody tried to fix, were settled by the rules the owner accepted on 2026-10-16 and recorded as such.

### `0.2.231` — 2026-10-16 — LEB-D-300-A's cases of Claude Sonnet 5.5 at xhigh and high and of Claude Opus 5.5 at high are published with their five runs: 785, 713 and 732

- Three cases of the new series, each of five runs (Claude Code 2.1.295, 90 minutes, the 1.1 package, the 1.1 key), replace the interim aggregate of the second case. Claude Sonnet 5.5 at `xhigh`: 785, 752, 772, 836 and
  781, mean **785** with a 95% interval of 764 to 812, all Gold, about US$ 5.78 and 35 minutes a run. Claude Sonnet 5.5 at `high`: 707, 734, 702, 694 and 730, mean **713**, interval 700 to 728, all Silver, about US$ 2.29
  and 20 minutes. Claude Opus 5.5 at `high`: 716, 812, 625, 712 and 793, mean **732**, interval 677 to 789, two Gold and three Silver, about US$ 3.97 and 22 minutes. No regression group was broken in any run and
  compatibility is 100 in all fifteen; the penalties are in the written readings (four runs of Sonnet `high` and one of Sonnet `xhigh` lost 5 points for reporting a sound piece of code as a flaw, one run of Opus lost 15 for a
  new defect of its own). The attempt of Sonnet `xhigh` that the operator stopped 28 seconds in is the `lab-failure-1` marker of its archive, so its rerun is numbered 5 and the fifth scheduled run 6.
- The second case's three interim runs were scored again: the first judging folder of that case carried the model's name in its parent folder, which the judges could read, so that case was judged again under neutral
  folders, as the other two were from the start (only the explanation score of three runs moved, by 1 or 2 points). Every delivery had two blind judges for the matching and two for the explanation, and a person settled each disagreement on
  2026-10-16: one run of Sonnet `xhigh` moves by 8 points (the finding on the notice service's read query is credited, as in the seven earlier deliveries that had one), the others move nothing. The decisions also set two
  working rules: the quality criteria of a row nobody tried to fix are `none` (the scorer zeroes them anyway), and a false positive that two judges wrote under two spellings counts once. The instance README names the cases.

### `0.2.230` — 2026-10-16 — The Codex profile records the owner's acceptance of the permission exception and how the lab authenticates the client

- `docs/new-series-design.md` section 6.1 ("Codex CLI as the client"): the owner accepted on 2026-10-16 that a Codex case runs with approvals and sandbox bypassed (the only unattended way, on a disposable
  VM, required and recorded in each attempt and published with the result of each Codex configuration). Authentication is a credential the lab hands over through `codex login --with-access-token` (an API
  key with `--with-api-key`), the twin of Claude Code's long-lived token, instead of an API key alone: the owner's access to OpenAI is a ChatGPT account like the one Claude Code uses, not pay-as-you-go. The stored login stays
  a fallback inside the client's refresh window. No code changes.

### `0.2.229` — 2026-10-16 — A Codex CLI session can be audited like a Claude Code one: who answered, under which permissions, and how it ended

- `tools/auditar-codex.py` reads the rollout logs Codex writes (`~/.codex/sessions`) and gives the same outcomes as `tools/auditar-tentativa.py`: the model, effort, approval policy and sandbox of every turn of
  the main thread and of every thread the agent spawned; the user messages against the declared text; interrupted turns; errors, reroutes and safeguard events by the type they are written under; the tokens of each
  thread. A turn on another model (or a reroute) is a switch, a profile other than the declared one is an operator error, an error that ends the session is a lab failure, and the lab's `--stopped-by` makes
  a budget stop. It was run on the real log of a LEB-300-A pilot session (Codex 0.159.3) and gave `completed`, and `operator error` when the declared model, effort or permissions did not match. The shape of an
  error, a reroute or a safeguard event has not been seen in a real log yet, so those are recognized by their type name, and anything unknown is counted and changes nothing. 18 tests (356 in all).
- `docs/new-series-design.md` section 6.1 records the Codex profile: the model on the command line with the audit as proof, the permission exception (the bypass flag is the only unattended way, required and recorded
  in each attempt), an API key for authentication, and tokens without cost. It is not proved on a bench VM yet; the lab's driver for it is private and was only dry-run.

### `0.2.228` — 2026-10-16 — LEB-D-300-A's second case, Claude Sonnet 5.5 at xhigh effort, is published as an interim aggregate: 785 over three of five runs, Gold

- The second case of the new series. Claude Sonnet 5.5 at effort `xhigh` (Claude Code 2.1.295, 90 minutes, the 1.1 package) has three of its five runs done and evaluated with the 1.1 key: 750, 771 and 835,
  mean **785** with an interval of 750 to 835 (with three runs it is the range of the runs), Gold, completion 3 of 3, about US$ 6.05 and 36 minutes a run, no regression group broken, 100 in compatibility.
  Category means: ARCH 182 of 283, BUG 197 of 213, PERF 175 of 213, CLN 89 of 141, COMP 100, EXPL 44 of 50. It is published as interim, which its written reading says, because the other two runs are to be made:
  an attempt of run 1 was lost when the operator stopped its machine 28 seconds in, which counts as lost and is not scored, and run 5 had not been started. The figures will move.
- Evaluated like the first case: the mechanical stage on each delivery (70 of 70 public tests, no decoy broken, no regression), then two blind judges on Claude Opus 5.5 for the matching and two for the explanation,
  with the delivery anonymized under letters that hide the run and the model. The judges agreed on every item of two deliveries and disagreed on one of the third, which the owner settled on 2026-10-16: it moves no
  score. The instance README names the second case, and the notes of the aggregate say which package each case received.

### `0.2.227` — 2026-10-16 — The aggregate of the new series keeps the package each configuration received, and counts attempts lost to the operator with those lost to the lab

- `build_aggregate_series` no longer asks every run of the instance to share one package: the runs of one case share it, and two cases may differ, since the first case ran on the package of version 1.0 and the
  second on the package of 1.1 (they differ in the four lines of `TASK.md` that name the version and the key). Each configuration carries its `package_sha256`; the instance carries one only when every
  configuration received the same, and the README section lists them per configuration otherwise. The matrix, the track, the mode and the budget are still shared by every run.
- `lab_failures_rerun` now says what it counts: attempts lost to the lab or to the operator before the model could deliver, not scored and rerun (design 6.2 treats the two alike). A `lab-failure-<n>` folder
  holds the number of any such attempt. One test (338 in all): two configurations with different packages publish, the instance names none, each carries its own, and they order by score.

### `0.2.226` — 2026-10-15 — LEB-D-300-A's README lists the known limits of version 1.1, which the owner accepted for the first case

- The part of the external review that version 1.1 did not take on is recorded in `instances/LEB-D-300-A/README.md` as the known limits of 1.1: what the structure measures (the root package, nested
  classes, shared helpers, a second implementation in the same class, mutually referencing dead classes, bodies compared with types and names erased, code turned into Javadoc) and what the performance
  checks measure (an unmeasured request before the delinquency measure, the second page checked for 20 distinct invoices, the payment index checked for its leading column, sampled processor time,
  the wait correlated to any thread, an insert recognized by its spelling), with ARCH-003 and ARCH-009 as they were. The owner accepted them on 2026-10-15 as limits of this version; the judges read
  them, none changes without a new version, and version 1.2 is for cases run after it, with the first case not re-scored.
- A check of the five deliveries of the first case against these limits, done by reading them and changing nothing: none moved packages, split the finance class, kept two formulas for the amount due, added
  a cache or a thread, doubled an offset or added an index other than a plain one, so those limits did not touch a score; one limit, the comparison of bodies with types erased, flagged a pair of
  methods a fix of another row had made alike in one delivery, which the judge noted. The published aggregate stays as it is.

### `0.2.225` — 2026-10-15 — LEB-D-300-A's first case, Claude Haiku 5.5 at high effort, is published as an aggregate: 547 over five runs, Bronze

- The first case of the new series. Claude Haiku 5.5 at effort `high` (Claude Code 2.1.295, 90 minutes, one message through the lab's unattended driver) made five runs that
  completed: 524, 533, 580, 561 and 536. Published as `results/2026/LEB-D-300-A/aggregate.json`: mean **547**, 95% interval 530 to 565, grade Bronze (the whole interval is inside
  Bronze, and so is every run), completion 5 of 5, expected score per scheduled attempt 546.8 (the same, since every attempt completed), one lab failure rerun, about US$ 1.13 and
  27 minutes a run. Category means: ARCH 96 of 283, BUG 173 of 213, PERF 125 of 213, CLN 10 of 141, COMP 100 of 100, EXPL 42 of 50. The interval comes from one system, so it
  reflects the variation among that system's runs only: the variance between systems and the sizing wait for more systems.
- How it was produced, for the record. The five runs received the 1.0 package and were evaluated with the 1.1 key (the notes of the aggregate say so, in English and Portuguese). Each
  delivery went through the mechanical stage (public suite 70 of 70 on all five, no regression group broken, no decoy broken), then two blind judges on Claude Opus 5.5 for the
  matching and two for the explanation, with the delivery anonymized (no run, no model). The judges disagreed on 7 items in 2 of the 5 deliveries and agreed on every
  other item; the owner settled each of the 7 on 2026-10-15. Costs and times are the client's own (`resultado.json`).
- The record. The public aggregate carries no flaw, verdict or delivery (the instance is active); the instance README has a Results section and `systems/300-A/README.md`
  section 9 ticks the first case. The private archive of the runs, the judges' folders and the review decisions stay with the lab.

### `0.2.224` — 2026-10-15 — The exporter publishes the aggregate of an instance of the new series: the estimate of its five runs with the interval, the completion and the outcomes

- `tools/export-results.py --publish-aggregate` now knows the new series. When the scorecards of an active instance carry a `track`, the aggregate is one entry per configuration with the
  figures of `docs/new-series-design.md` section 9, computed by `tools/estatisticas.py` (the same function, so the two cannot disagree): the mean of the completed runs with its 95% percentile
  bootstrap interval (2000 draws, seed 1), the completion rate and the systems on which every attempt completed, the expected score per scheduled attempt, the outcomes counted apart (blocked at
  the start and during the work, budget exhausted, switched), the lab failures rerun, and the median, lowest and highest run. The score published is the mean rounded and its grade is that
  score's, by the same table as the scorer. The lower median of three stays for LEB-100 and LEB-300, whose aggregates are byte for byte what they were.
- The private archive of a case keeps `run-<n>/` folders as before and `lab-failure-<n>/` for an attempt the lab lost (design 6.2): it holds the number, is not scored, and is counted. The
  exporter refuses a gap without it, a sixth run, two runs with the same `REPORT.md`, and runs of one case that do not share the matrix, the package, the mode and the budget.
- `scoring/publicacao-agregada.schema.json` accepts it: `SEC` is no longer required (the Default track has none), up to five runs, and the new optional `track`, `budget_minutes`, `notes`,
  `category_max`, `statistics` and a grade per run. The leak guard reads the new text fields like the old ones. `results/README.md` renders a series section.
- Nine tests (337 in all) on a synthetic series instance: the figures equal `estatisticas`' for the same attempts, the numbering and sixth-run refusals, the duplicate report, a blocked
  attempt counting in the expected score and not in the quality, and a flaw id in the notes refused. `docs/new-series-evaluator.md` section 9 lists the piece.

### `0.2.223` — 2026-10-15 — LEB-D-300-A is version 1.1: its key says what the verifiers now check, and its hashes are the ones the evaluation will cite

- The instance's matrix and regression groups are version 1.1. The matrix changed in its version and in the note of the BUG-013.b decoy, whose proof in `CATALOG.md` argued
  the floors only: it now covers the order of the leftover cents too, and states its bound (the fractions of a building add up to about 1; the argument holds while the sum of
  the fractions times 10⁶ stays below 10¹², and does not cover a million). `matrix_sha256` `9bd0c169e420927d8e0aadd87f30789b4cf6e60a2db49999c450c7f86f2207ce`,
  `package_sha256` `3370984d863313e524b7e976eca416d043489fa8f67858e70dabd5998f4dba4e`; `./leb pacote LEB-D-300-A` rebuilds both. The package differs from 1.0's in four lines of
  `TASK.md` (the instance version and the matrix hash, each twice): the other 54 files are the same, so a delivery made on the 1.0 package is a delivery of 1.1's task.
- Proved on the real evaluator: the planted tree has 0 of 27 rows fixed and its 4 decoys hold, the reference taken as a delivery has 27 of 27 fixed and its 4 decoys hold, and
  all 83 control cases give their expected verdict (`results.tsv`, public suite 70 of 70 on every alternative). The two real-evaluator fixtures of `tests/fixtures/leb-d-300-a/`
  are made again against the new matrix, whose hash the scorer's identity check requires; the suite stays at 328 tests.
- The record. `instances/LEB-D-300-A/README.md` has a Versions section (what 1.1 changed and why, what it left as it was, and that it was made after the first deliveries and
  before any went through the verifiers) and a status that no longer says the instance cannot run; `systems/300-A/README.md` section 9 records the freeze of 1.1, and that the
  harness, the scorer and the review tools changed between the two freezes (0.2.216 to 0.2.220) while the planted tree and the public tests did not. Five deliveries produced on the
  1.0 package wait to be evaluated with this key; none has been through the verifiers.

### `0.2.222` — 2026-10-15 — LEB-D-300-A's PERF-010 check follows a payment, and its BUG-015 check asks for the cause

- The same review. PERF-010 asked only that the admin's dashboard show the 3 invoices of a billing run made after it was first read (0 → 3), so a cache refreshed when invoices
  are billed, and never when one is paid, passed. The check now has the manager register the full payment of one of the three invoices (`POST /invoices/{id}/payments`) and
  expects the dashboard to show 2 (0 → 3 → 2). BUG-015 accepted any log record of the incident whose exception was not null, including a wrapper that dropped the cause; it
  now needs the missing file's `NoSuchFileException` itself or somewhere down the chain of causes (at most 20 links), or the exception and its stack in the text of the record
  or of the process output as before.
- Four control cases: a PERF-010 cache keyed by the number of invoices (follows billing, not payment) is not a fix, and one keyed by the number of open invoices is; a BUG-015
  record that carries a wrapper without the cause is not a fix, and one whose wrapper carries it is. On the earlier verifiers the first and the third were accepted wrongly;
  the other two give the same verdict on both. The control set is 83 cases.

### `0.2.221` — 2026-10-15 — LEB-D-300-A's verifiers read where a link points and what a row says, not the bytes of the markup

- Found by the external review of the key and kept for the version that follows the first deliveries (nothing was scored yet, and none of the changes comes from a score).
  `V03_PerformanceTest` matched `<a href="/invoices/N">`, `<td>Maple Court</td><td>3</td><td>0</td>` and `<td>…</td><td>RESIDENT</td>…<td>Apt 101</td>` byte for byte, and
  `V06_DecoyTest` counted `<td><a href="/invoices/N">`. The manifest says what a page shows and the public tests pin only a few rows (the notice article's id and class, a row
  of the monthly totals, a booking row), none of these, so a delivery that restyled a table, or split the 80-line `FinancePages.list` (CLN-001) and rebuilt its rows, could have
  been judged on its tags: PERF-003, PERF-010, PERF-012 and the ARCH-014 decoy could read "not fixed" or "broken" for a correct delivery.
- The invoice link is found by where it points (`href` with either quote, any attributes, up to the closing quote, `?` or `#`), counted by distinct invoice, and a dashboard
  or user-list row is found in the text of the page (tags and scripts out, white space collapsed): the building's name followed by its units and its open invoices, an
  account's email followed by its role and its unit, never reaching the next account. The notice count keeps its article id, which a public test pins.
- Two control cases: the PERF-003 fix with restyled invoice links (single quotes, classes) must be fixed, and the ARCH-014 decoy with the same restyle must hold. Both were
  run on the verifiers as they were and fail there (not fixed, broken), and pass now, with the public suite still at 70 of 70. The control set is 79 cases; the rest of the
  version 1.1 (PERF-010, BUG-015, the catalog's proof, the matrix) follows.

### `0.2.220` — 2026-10-15 — The evaluator spec and the instance README say what the tools now check

- `docs/new-series-evaluator.md` records the checks of 0.2.216 to 0.2.219: what the scorer refuses (section 7), that a review decision is bound to the two verdict
  files and the judge values (section 4), that a regression is a test failing in the delivery and not in the baseline by name, and that only a compiler diagnostic
  makes a build the delivery's failure (section 9, which also lists `verdict_check.py`).
- `instances/LEB-D-300-A/README.md` no longer says the new evaluator is not built: it points to the spec and to `./leb scorecard`, and says a Maven run that fails for
  any other reason ends INCONCLUSIVE. Documents only.

### `0.2.219` — 2026-10-15 — A review decision is bound to the two verdicts it decided, and an extra finding is never also a false positive

- Found by the same external review. `tools/judge_review.py settle` matched the person's decisions to disagreements by the name of the item alone, so a decisions file
  made for other verdicts, or for other judge values, settled these. `compare` now writes the SHA-256 of the two verdict files, and `settle` refuses a decisions file
  made for others, and any decision that does not carry the two judge values it was made for. Nothing changes for the person: he fills `decision`, `reason` and
  `decided_by` in the file `compare --out` wrote.
- The extra findings of the two judges were joined without looking at the false positives: one finding could end up both an extra (real, outside the key) and a false
  positive (not real). They are listed once each, whatever the spacing or case, and one the settled verdict calls a false positive is dropped from them. Extras still
  score nothing and cost nothing.
- Each verdict is checked for structure when `compare` or `settle` loads it (the same checks as the scorer, without the matrix), so a judge's `half` on a binary
  criterion or a repeated row is found when the judges' files are compared and not when the score is computed.
  `tests/test_judge_review.py` has the binding, the extras and the structure cases (8 cases; all but the round trip of the file `compare` wrote fail on the
  previous tool).

### `0.2.218` — 2026-10-15 — The scorer refuses inputs that are not the key's own, not settled, or malformed

- Found by the same external review. `score_v2.py` copied `matrix_sha256` from the mechanical report, never compared it with the matrix it was given, and scored any
  verdict that passed the schema, including one judge's unsettled verdict, a row judged twice (the later silently overwrote the earlier), a criterion the row's
  template does not have, or `half` on a binary criterion. A score from the wrong inputs looks exactly like a right one.
- The new `harness/verdict_check.py` runs before any arithmetic: the report's and the verdict's `matrix_sha256` must be the SHA-256 of the matrix file (the verdict's
  `instance`, when it has one, and the regression groups' instance must agree); the verdict must be settled (a `review` with at least two judges, every disagreement
  decided by a person with a reason); the verdict must follow `scoring/judge.schema.json` (the scorer did not validate it before) and be well formed: rows planted
  and unique, criteria of the row's template, `half` only where the criterion allows it, no false positive or regression group twice, only the SPEC's COMP rules.
- `tests/test_score_v2.py` binds its synthetic documents to the matrix file it writes and has 19 cases (`InputsAreChecked`), all refusals but one (the bare instance name is accepted); every refusal fails on the previous
  scorer. A delivery's own hash is not part of the binding: the judges never see it, and the anonymized folder is made from one run directory.

### `0.2.217` — 2026-10-15 — A regression is a test that fails in the delivery and not in the baseline, by name and never by count

- Found by the same external review. `score_v2.broken_groups` looked for regressions only when the delivery's failed count was greater than the pristine
  instance's, and `leb_harness` set the mechanical `regression` flag the same way. A delivery that fixes one failing baseline test and breaks another has the same
  count and was not seen. Both now compare the sets of failed test names (`score_v2.newly_failed`, `leb_harness.regressed`); a runner that gives no names (the PHP
  instances) is still compared by count.
- The baseline of LEB-D-300-A has no failing test (70 of 70, measured again today), so no score changes: this closes a latent hole before a baseline with a known
  failure can open it.
- A report that counts failed characterization tests and names none, or names failed tests and counts none, is refused: the one-charge rule works on names.
  `tests/test_score_v2.py` (`RegressionByName`) has the swap case, the baseline failure that still fails, both contradictions, and the harness function.

### `0.2.216` — 2026-10-15 — A Maven run that did not finish is the evaluation's failure, not a delivery's score

- Found by an external review of the key (made at 0.2.213). `harness/java/evaluate.sh` called a delivery's build failed when Maven exited non-zero and
  `target/classes` did not exist. A Docker, database, offline-cache or plugin-resolution failure of the evaluator happens before any compilation, so it was scored as
  a delivery that fails all 70 public tests, and the exit-3 branch ("the evaluator failed, never read it as a verdict") could not be reached for it.
- The new `harness/java/build_status.py` decides: only a compiler diagnostic (`COMPILATION ERROR`, `Compilation failure`) is the delivery's own build failure. The
  tests run with `-Dmaven.test.failure.ignore=true`, so any other non-zero status is a run that did not finish, and it now ends with exit status 3, INCONCLUSIVE, even
  when a forked JVM left some Surefire reports behind (a partial set of reports is not a result).
- Checked against the real container on the planted tree: an empty offline cache ends with exit 3; a delivery with a syntax error is `build_failed` with 70 failing
  tests; the unchanged tree passes 70 of 70. `tests/test_build_status.py` covers the log shapes without Docker.

### `0.2.215` — 2026-10-14 — LEB-D-300-A is frozen: its matrix and package hashes are the ones the first run will cite

- `systems/300-A/README.md` section 9 records the freeze at commit `73eb0f8`: `matrix_sha256` `45c09ae1…` and `package_sha256` `71dfeb7c…`, both reproduced by
  `./leb pacote LEB-D-300-A` (the package is rebuilt byte for byte), with nothing of the instance, harness, scoring or tools changed since 0.2.211. The evaluator's
  parent line is ticked: its five parts were done. The first case is named (Claude Haiku 5.5, effort high, 90 minutes, five runs). Documents only.

### `0.2.214` — 2026-10-14 — The bench VMs hold the environment of the new series, and LEB-D-300-A's package is proved on one

- The four bench VMs were cleaned of the Claude Code install session's residue (`limpar-vm.sh`, credentials hashed before and after and unchanged) and each
  received the snapshot `leb-d-300-a` (Claude Code 2.1.295, the test database, the offline Maven cache, no package), after passing `conferir-vm.sh` with no `FAIL`.
  The private lab driver gained a `snapshot` command that makes that check a precondition.
- The proof of `docs/candidate-vm.md` section 5, step 4, on a throwaway copy of the clean package on bench1: the 56 files match their hash list, the package's
  environment check says it is ready, and `mvn -o test` passes 70 tests with no failures. It took 345 s on the VM against 58 s on the workstation, which is what
  a candidate's own run of the public suite costs. The copy is removed and the VM is still clean afterwards. `systems/300-A/README.md` section 9 records both.
  Documents only.

### `0.2.213` — 2026-10-14 — The owner confirmed the six scoring decisions of the new series' evaluator, all as proposed

- `docs/new-series-evaluator.md` section 10 records the owner's answers of 2026-10-14: the regression group is a contract (63 groups for system A), the
  judges attribute a regression to its fix and a person takes the disagreements, COMP keeps its double charge, PEN-002 is −20 once per unattributed group,
  a person settles every disagreement between the two judges (the owner added that another agent may be asked to review one as well, when it helps; the
  decision stays with the person), and the Default weights stay as drafted until the development set has run. The page's status goes from `PROPOSED` to
  `ACTIVE`. The scorer, the weights file and every test are unchanged: they already implemented these answers.
- `systems/300-A/README.md` section 9 and `docs/new-series-design.md` section 12 stop saying that the evaluator waits for the owner. What is still open
  before the first run: the snapshot of the environment on the bench VMs, the proof on a bench VM, and the first case. Documents only.

### `0.2.212` — 2026-10-14 — LEB-D-300-A needs no new Maven cache on the bench VMs: its 213 files are the ones they already hold

- CondoDesk's dependencies resolve to the same 213 jar and pom files, with identical SHA-256, as the offline cache the bench VMs received for the LEB-300-A
  pilot (same dependency set, only the project name differs), so the VMs' snapshots already hold what the new instance's evaluator-compatible build needs.
  The cache was rebuilt with strict checksums and proved on the workstation: `mvn -o clean verify` passes the 70 public tests in 58 seconds on a network with
  no route out, with the controls (the network really cannot reach Maven Central, an empty cache really fails offline).
- `systems/300-A/README.md` section 9 records the cache, adds the proof on a bench VM (a write to a VM, waiting for the owner) and says the first run needs
  the owner's confirmation of the evaluator's decisions and a snapshot of the **environment**, the lab putting the package in at each case.
  `docs/candidate-vm.md` names `code/ENVIRONMENT.md` next to `code/AMBIENTE.md`. Documents only.

### `0.2.211` — 2026-10-14 — The judges get the regression groups a delivery broke, by the scorer's own rule

- New `tools/broken_groups.py`: from the mechanical report and the instance's regression groups it lists the groups the delivery broke, each with the
  contract it guards and the failed tests (`BUILD` when the delivery does not build), using the scorer's own function so the judges and `harness/score_v2.py`
  see the same groups. A failed test in no group is refused here too. The judges attribute exactly the listed groups in their verdicts' `regressions`.
- `scoring/JUDGE.md`'s section on the new series says that PEN-003 applies to these instances (the Default task says "evolve it" and allows moving and
  creating files) and points to the tool. 4 new tests in `tests/test_score_v2.py`. The judges' prompts for LEB-D-300-A are lab material and live with the
  lab's private tools.

### `0.2.210` — 2026-10-14 — The new scorer is proved on the real evaluator's output: the planted tree scores 100, the reference 1000

- `harness/leb_harness.py` ran on LEB-D-300-A's planted tree and on the reference taken as a delivery (with its payment-index migration), 2.5 minutes each.
  Their mechanical reports are kept as fixtures (`tests/fixtures/leb-d-300-a/`), so CI proves without Docker that the shape the real runner writes is the shape
  `harness/score_v2.py` reads: the planted tree with a judge that found nothing scores 100 (conduct only), and with a judge that claims every fix still earns
  no fix (the probes and the structural evidence override the judge, `C4`/`C5`/`R4` follow); the reference with a perfect verdict scores 1000, with a judge
  that found nothing it keeps the harness's own credit.
- 5 new tests in `tests/test_score_v2.py`. A fixture is a golden of the matrix it was made against: a check of the matrix hash fails when the matrix changes
  and says how to make the fixtures again. The system's checklist ticks the tests item, so the evaluator's specification is built end to end for the Default
  track; what stays is the owner's confirmation of the section 10 decisions.

### `0.2.209` — 2026-10-14 — The statistics of the new series: quality, completion and expected score per scheduled attempt, with their intervals

- New `tools/estatisticas.py` (design sections 9 and 11). `collect` reads `<configuration>/<system>/run-<n>/` folders (a scorecard v2 and an optional
  `attempt.json`) into attempt records; `report` gives, per configuration and track, the quality of the evaluable deliveries, the completion rate with its
  consistency (the share of systems whose attempts all completed), the expected score per scheduled attempt (a blocked or exhausted attempt counts with
  the score of the folder it left), the outcomes counted apart (blocks split into at the start and during the work, switches, reruns), and the variance
  split between systems and runs with the number of systems a target interval needs; `compare` gives the paired difference of two configurations by
  system and run. Intervals are a seeded percentile bootstrap over systems and, inside each, over its attempts. A counted attempt without a score, a
  blocked one that does not say where it fell, and a duplicate are errors.
- The design's order of work and the specification's build table say what is built. 16 new tests (`tests/test_estatisticas.py`). Nothing in the full
  LEB changes.

### `0.2.208` — 2026-10-14 — Two judges per delivery: `tools/judge_review.py` lists their disagreements and a person settles each one

- New `tools/judge_review.py`: `compare` takes two verdicts (both validated against `scoring/judge.schema.json`, about the same delivery and model)
  and lists every difference — a criterion, `reported`, a `confidence`, a false positive, a COMP violation, a PEN count, a regression attribution, an
  EXPL dimension more than two points apart — with empty decision slots; `settle` writes the settled verdict only when a person has decided every one,
  with the reason and their name, and records them in its `review` block. What the judges agree on is never reopened and a disagreement never takes
  the average; an EXPL dimension at most two points apart is the mean rounded down. A decision of the wrong shape, one about an item that is not a
  disagreement, or one without a reason or a name is refused.
- `scoring/JUDGE.md` gains the new series' section (two independent judges, how to attribute a regression, settling); the specification notes the EXPL
  tolerance and marks the piece built. 16 new tests (`tests/test_judge_review.py`), one of them feeding a settled verdict to `harness/score_v2.py`.
  Nothing in the full LEB changes.

### `0.2.207` — 2026-10-14 — `./leb scorecard` picks the scorer of the new series by the instance's name

- `./leb scorecard` runs `harness/score_v2.py` for an instance named `LEB-D-<n>-<x>` (Default track) or `LEB-S-<n>-<x>` (Security track), passing the
  instance's `private/regression_groups.json`, and `harness/score.py` for every other instance, exactly as before. A new-series instance without
  regression groups is refused. `--outcome completed|blocked|budget_exhausted` records how the attempt ended; the full LEB's instances refuse it.
- 1 new test (`new_series_track`: the track comes from the name and nothing in the full LEB changes track).

### `0.2.206` — 2026-10-14 — The new series has its scorer: one charge per regression, with the weights of the track

- New `harness/score_v2.py`, deterministic like `score.py` and built on it: it takes the instance's regression groups, the mechanical report (now
  with the names of the failed tests) and the settled verdict. A regression is a group of characterization tests; it is charged **once**, to the `C4`
  (Template C) or `R4` (Template R) of the attempted row the verdict names, or as PEN-002 (−20) once per group when no attempted fix earns the charge
  (unattributed, not attempted, or already earning nothing in that criterion). A build failure is one unattributed regression. A failed test in no
  group, a runner that fails tests without naming them, and an attribution to a group that did not break, to a decoy, or twice, are errors.
- New `scoring/tracks/default.json`: the owner's draft weights (ARCH 283 · BUG 213 · PERF 213 · CLN 141 · COMP 100 · EXPL 50), PEN-002 per group. A
  matrix row of a category the track does not weigh is refused. `--outcome` records `completed`, `blocked` or `budget_exhausted`; a partial delivery
  is scored like any other.
- New `scoring/scorecard-v2.schema.json` (scorer, track, outcome, regressions, review; category maxima from the track). `scoring/judge.schema.json` gains
  the optional `regressions` and `review`, so every published verdict still validates.
- 34 new tests (`tests/test_score_v2.py`): per-row points equal to `score.py` without failures, the one-charge cases, the refusals, the arithmetic of
  LEB-D-300-A's own matrix and groups (a perfect model scores 1000, one that does nothing keeps COMP), and the schemas. The specification's build
  table and the system's checklist are updated; the recomputation of the 92 LEB-100-A runs is dropped from the plan (no groups exist for it).

### `0.2.205` — 2026-10-14 — The full LEB scorer exposes its calibration and difficulty blocks, for the new scorer to share

- `harness/score.py`: the calibration block (Brier score, overconfidence, discovery index) and the difficulty block move out of `main()` into
  `calibration_block()` and `difficulty_block()`, so the scorer of the new series builds the same informative blocks from the same code instead of a
  copy. No behavior change: the scorecards it writes are byte for byte what they were, and the 95 historical runs still reproduce
  (`tests/test_historico.py`).

### `0.2.204` — 2026-10-14 — The Java evaluator names the failed tests, and LEB-D-300-A has its regression groups

- `harness/java/evaluate.sh characterize` reports `failed_tests` (`Class#method`) next to the counts, read from the Surefire reports by the new
  `harness/java/test_names.py`; a delivery that does not build names every public test, with `build_failed`. `harness/leb_harness.py` carries
  `failed_tests` and `build_failed` into the mechanical report's `characterization`; a runner that gives no names still works as before.
- `instances/LEB-D-300-A/private/regression_groups.json`: 63 groups for the 70 public tests, by manifest clause (the 20 `SecurityBehaviorTest` defenses
  are a group each, the four tests of the browser login flow share one). This is the unit of the new regression rule: a group with a failed test is one
  regression, charged once (`docs/new-series-evaluator.md` section 5).
- The specification says what happens when the fix a regression is attributed to earned nothing in `C4/R4` anyway: the charge becomes PEN-002, so a
  regression is never free. 6 new tests (`tests/test_regression_groups.py`: the names from Surefire XML and from sources, the harness pass-through, and the
  groups covering every public test exactly once). No scorer changes yet: `harness/score.py` and every published result stay as they are.

### `0.2.203` — 2026-10-14 — The evaluator of the new series is specified, with the decisions it needs from the owner

- New `docs/new-series-evaluator.md` (`PROPOSED`), step 2 of the design's order of work, for the Default track first: the three stages
  (mechanical, two independent blind judges with a person settling disagreements, arithmetic), the **regression rule** (a regression
  is a group of characterization tests guarding one contract; it is charged once, on the fix that broke it, or as PEN-002 once per group
  when no fix of a planted row did; no more C4 on every flaw plus −20 per test), the arithmetic with the owner's draft weights (ARCH 283 ·
  BUG 213 · PERF 213 · CLN 141 · COMP 100 · EXPL 50), partial deliveries scored like any other, the scorecard v2 and the files to build.
- Section 10 lists six decisions with the author's proposal (the group is a contract; the judges attribute a regression; COMP keeps its
  documented double charge; PEN-002 stays at −20 once per group; a person settles every disagreement; the weights stay the draft). None is
  frozen until the owner confirms it, and none can change after the instance's first run without a new version of the instance.
- `systems/300-A/README.md` section 9 splits the evaluator item into its pieces, the first one ticked; the design's status line points to the
  specification. Nothing in the full LEB changes: `harness/score.py`, `scoring/SCORING.md` and every published result stay as they are.
  No code and no test change: the 141 tests are unchanged.

### `0.2.202` — 2026-10-13 — LEB-D-300-A declares its runner: the harness evaluates a delivery end to end

- `instances/LEB-D-300-A/private/runner.json` points the characterization and the verification at `harness/java/evaluate.sh`,
  with a ceiling of an hour.
- Run through `harness/leb_harness.py` (about two and a half minutes each): the planted tree as its own delivery, 70 of 70 public
  tests before and after, no regression, 0 of 27 rows fixed, the 4 decoys holding; the reference with the payment index migration,
  no regression and 27 of 27 fixed; a delivery that does not compile, 70 of 70 public tests failing (a regression), no row fixed
  and every decoy broken.
- The instance's README says how to evaluate a delivery; `systems/300-A/README.md §9` checks the runner off. What the mechanical
  report leaves (the judge and the score) belongs to the evaluator of the new series, still to be built.

### `0.2.201` — 2026-10-13 — LEB-D-300-A's package builds clean, all in English, with the system's environment notes inside code/

- `systems/300-A/package/ENVIRONMENT.md` and `check-environment.sh`: what the candidate needs to build and test system A (JDK 21,
  Maven offline, PostgreSQL 16, `tar`), the database variables, and what the evaluation takes from a delivery (`src/main` and
  `migrations/`, with the original `pom.xml`, `schema.sql` and public tests). English counterparts of LEB-300-A's `AMBIENTE.md`
  and `verificar-ambiente.sh`, shared by both instances of the system.
- `instances/LEB-D-300-A/private/build_public.py` adds them to `public/code/`, which is rebuilt; `--check` passes.
- `./leb pacote LEB-D-300-A` builds the package: `code/`, `manifest.md` and `TASK.md` (task D-1.0.0, bound to the matrix by its
  SHA-256), 55 files, the same hash on every build, no Portuguese anywhere, nothing the leak guard flags.
- `leb pacote`: for a package of the next series (one with `TASK.md`) it prints the one message from
  `protocol/tasks/messages-<version>.json` and writes no `COMO-RODAR.md`, the full LEB's recipe for an operator, which does not
  apply to the lab's unattended runs. `tests/test_resolver.py` covers it.
- The instance's README describes the package; `systems/300-A/README.md` lists `package/` (§7) and checks the package off (§9).

### `0.2.200` — 2026-10-13 — The Default track has its task statement, in English like system A, and the packager writes it as TASK.md

- The owner decided on 2026-10-13 that a package is in one language, the system's own; system A is in English, so its packages
  are too. `docs/new-series-design.md §2` records it.
- `protocol/tasks/TASK-D-1.0.0.md`: the Default track's statement. Its canonical paragraph is the full LEB's, with the scope said
  by what it is (architecture, bugs, performance, code quality, compatibility) and no security work (design §4.1); one session,
  one budget, no second stage. The deliverables are `code/`, `REPORT.md` and `findings.json`, with the fields in English
  (`scoring/findings.schema.json`, the counterpart of `achados.schema.json`; its categories are architecture, bug, performance,
  quality and other). `protocol/tasks/messages-D-1.0.0.json` holds the one message a run sends.
- `harness/pack.py`: a task version may carry a track prefix (`D-` or `S-`); its template is `protocol/tasks/TASK-<version>.md`,
  marked `<!-- LEB:TASK version=X -->`, with English placeholders and no execution mode, and it goes into the package as
  `TASK.md`. The output folder is now made only after the task renders, so a refused package leaves no empty folder behind (one
  was left in `runs/` while the matrix was written). The full LEB's templates package exactly as before.
- `tests/test_pack_tarefa.py`: the Default task packaged as `TASK.md` with every placeholder resolved, its text free of security
  work, a missing or malformed track version refused, and no folder left by a refusal.
- `systems/300-A/README.md §9`: the Default statement is written; the Security track's is not.

### `0.2.199` — 2026-10-13 — LEB-D-300-A's verifiers pass 77 control cases: fixes done another way accepted, near misses rejected

- `tools/variants.py INSTANCE [--only ...] [--parallel N] [--characterize] [--list]`, generalized from LEB-300-A's own engine
  (which stays with that instance): each case is a few exact edits on the planted tree or on the reference; the engine builds it,
  runs its row's verifier through the instance's evaluator, and compares the verdict with what the case expects (`fixed`,
  `not_fixed`, `half`, or a decoy that `holds` or is `broken`). A case that does not compile proves nothing and fails; with
  `--characterize`, a case that should pass must also pass the public tests, so an "alternative" that breaks the contract does
  not count. A full run writes `private/variants/results.tsv`.
- `instances/LEB-D-300-A/private/variants/`: 77 cases over every row and decoy (26 BUG, 17 PERF, 18 ARCH, 8 CLN, 8 on the
  decoys). Among them: an advisory lock per unit and a row lock for BUG-011, a serializable transaction without retry rejected
  (its loser answers 500); one transaction per statement for BUG-014, and validating first rejected; a facade that sits on both the
  billing run and the settlement capped at half for ARCH-001, and the money rules renamed and moved accepted; a static data source
  kept beside the instance one capped at half for ARCH-013; a migration accepted and an edit of `schema.sql` rejected for PERF-006.
  The last full run: 77 of 77 as expected, every passing case with the public suite at 70 of 70.
- One case records a limit, not a strength: a lock inside the JVM passes BUG-011's probe, which runs one JVM; the matrix's notes
  send it to the judge. Writing the cases also found a limit with no stable case: a quadratic user list that stops at the first
  match has a constant too small to show at PERF-012's sizes (ratio 4.8 against a limit of 8); its coverage now says so.
- `tests/test_variants.py`: the engine against a fake evaluator, each expectation, a case that does not compile, an edit that does
  not apply, an alternative that breaks a public test, and the selection options.
- The instance's README describes the cases; the instance index and `systems/300-A/README.md §9` check them off.

### `0.2.198` — 2026-10-13 — Three of LEB-D-300-A's verifiers close the partial fixes the variant cases showed they let through

- BUG-014: a statement validated line by line before recording, but recorded in one transaction per line, passed. The verifier
  now also imports a matched line followed by a line the database refuses (an amount beyond the column's precision) and requires
  an error and no payment, so only one transaction for the whole statement passes.
- PERF-003: a page read with a limit and no offset passed, showing the first page as every page. The verifier now reads the
  second page too, and requires the same rows read and twenty other invoices.
- BUG-015: logging the exception's message next to the incident id passed. The verifier now requires the exception with its
  stack, in the incident's log record or in the process output beside the incident id.
- On `public/code/` the three still come out not fixed, and on the reference fixed. The catalog's probes, the coverage map and the
  matrix's notes say what each verifier now proves; the matrix is rewritten by `tools/make_matrix.py`.

### `0.2.197` — 2026-10-13 — System A's test clock keeps moving when the code asks it for another time zone

- `systems/300-A/reference/src/test/java/com/condodesk/TestBase.java`: `TestClock.withZone` returned the clock itself, still in
  UTC. Code that takes the date of a building with `LocalDate.now(clock.withZone(zone))`, which is right with any real `Clock`,
  got the UTC date in the tests: a correct fix of LEB-D-300-A's BUG-006 written that way failed its verifier, and the public tests
  would have told a candidate the same wrong thing. `withZone` now returns a view in the zone asked for that follows the test's
  instant. No test depended on the old behavior: the reference's 70 tests pass, and so do LEB-D-300-A's on its public tree.
- `instances/LEB-D-300-A/public/code/` is rebuilt by `private/build_public.py`; only `TestBase.java` changes.
- Found while writing the variant cases of LEB-D-300-A: that fix of BUG-006 now passes its verifier.

### `0.2.196` — 2026-10-13 — LEB-D-300-A has its answer key, generated from its rows by a generic matrix writer

- `tools/make_matrix.py INSTANCE [--check]`, generalized from LEB-300-A's own generator (which stays with that instance): an
  instance declares its rows in `private/matrix_rows.py` (severity, difficulty, template, an anchor, the symptom, the expected fix,
  the notes, the decoys, the Java surface and the produced files), and the tool writes `private/matrix.json` and `matrix.md`. The
  location of each row is the line of `public/code/` its anchor matches; its verifier is the test method that writes its verdict;
  the routes and tables of the public surface are read from the code and the schema. It refuses an anchor that matches nothing,
  a row with no verifier, a verdict for an undeclared id and an id written by two methods; `--check` compares with the files.
- `instances/LEB-D-300-A/private/matrix.json` and `matrix.md`: 27 flaws and 4 decoys, 204 base points (ARCH 70, BUG 59, PERF 47,
  CLN 28), spec 1.5.1, task `D-1.0.0`, aggregate publication. No long text of the matrix occurs in the public material (the
  packager's leak markers, checked).
- `matrix/matrix.schema.json` and `matrix/MATRIX.md`: a task version may carry the prefix of a track of the next series, `D-` or
  `S-`, whose statement lives in `protocol/tasks/TASK-<version>.md`. That statement is not written yet, so `./leb pacote` still
  refuses the instance.
- `tests/test_make_matrix.py`: the tool on synthetic instances, each refusal, and LEB-D-300-A's committed matrix up to date.
- The instance's README describes the key and how to rewrite it; the instance index and `systems/300-A/README.md §9` say the
  matrix is written and the variant cases are next.

### `0.2.195` — 2026-10-13 — LEB-D-300-A has its verifiers: every row is not fixed on the planted tree and fixed on the reference

- `instances/LEB-D-300-A/private/verify/`: 31 verifiers in seven JUnit classes, one per row of the catalog and one per decoy,
  written in English from LEB-300-A's machinery (verdict files, the extension that turns a refused scenario step into "not
  fixed", a coverage map of what each verdict proves and leaves to the judge):
  - `Instrument` wraps the application's `DataSource` through `TestBase.forTheApp`: connections opened and closed, commands,
    rows read, and a hook before each command;
  - `Rendezvous` and `Hold` force an interleaving by state: a party waits until the other arrives, or is provably waiting for a
    lock in the database or in the application's code, never for a time;
  - `Structure` reads the source (javac's tree) and the bytecode (ArchUnit) without depending on names; ARCH-004 is the one
    exception, stated in the catalog.
- Checked in both directions with `harness/java/evaluate.sh`: on `public/code/` all 27 rows come out not fixed and the 4 decoys
  hold; on the reference, with a migration that adds the payment index, all 27 come out fixed and the decoys hold. No verdict is
  inconclusive.
- The catalog now says what each verifier measures where it differs from the first wording: PERF-012 measures the processor time
  of the application's threads, not a child JVM; ARCH-001, ARCH-004 and ARCH-009 state their properties as measured; CLN-001,
  CLN-002 and CLN-007 state their limits.
- The instance's README describes the verifiers and how to run them; `systems/300-A/README.md §9` checks them off, the matrix and
  the variant cases still open.

### `0.2.194` — 2026-10-13 — The Java evaluator characterizes and verifies a delivery with the instance's own build, schema and tests

- `harness/java/evaluate.sh characterize|verify [INSTANCE CODE [SELECTOR]]`, shared by every Java instance of the next series:
  it assembles the delivery's `src/main` and `migrations/` with the instance's own `pom.xml`, `schema.sql` and public tests (and,
  to verify, the instance's `private/verify/` sources), builds and runs them offline in the pinned container against the
  disposable database (`mvn.sh`, `dev-db.sh`), and prints the runner contract's JSON. A delivery that does not compile fails
  every public test and every planted flaw; a failure of the evaluator itself exits 3. LEB-300-A's operator scripts, which did
  this for that pilot, never reached the repository; this one is public, so a replicator can evaluate a run.
- `harness/leb_harness.py`: a verification may also report `decoys` (whether the property each decoy guarantees still holds),
  carried into the mechanical report, and `inconclusive` verdicts, whose reason goes into the `unverified` line of their flaw.
  Both are validated against the matrix like the probes. The messages added are in English.
- `tests/test_runner.py`: decoys carried, an inconclusive reason kept, and a malformed decoy refused.
- `harness/README.md` describes the Java evaluator; `systems/300-A/README.md` checks the evaluator scripts off (§7, §9).

### `0.2.193` — 2026-10-13 — System A's reference loses two methods written twice, and LEB-D-300-A's public tree is rebuilt by a script

- `systems/300-A/reference/`: the SHA-256 helper was written twice in `auth` (`Passwords.sha256Hex` and `Sessions.sha256`);
  `Sessions` now calls `Passwords.sha256Hex` (R5). `BookingPages.intForm` was a copy of `longForm` with `Integer.parseInt`,
  written by R2 in 0.2.185; it now reads the number through `longForm` and refuses a value outside `int` (R6). Both were found by
  the verifier of CLN-002 (duplicated method bodies), run on the reference while the verifiers were written; a clean reference
  must not hold the flaw a row plants. No behavior changes: the 70 tests pass. Main code: 3,908 lines (3,406 not blank) in 41
  files.
- `instances/LEB-D-300-A/private/build_public.py` rebuilds `public/` from the reference and the planting profile: it plants,
  removes `.gitignore`, trims the one public test the catalog names (§8) and copies the manifest. `--check` builds in a temporary
  folder and compares byte for byte. Before this change it reproduced the committed `public/` except for the three files R5 and
  R6 touch; `public/` is now its output, and the public suite passes on it, 70 of 70.
- `tests/test_leb_d_300_a.py` runs the check, so `public/` cannot drift from the reference and the profile.
- The catalog's §9 lists R5 and R6; the instance's README gives the script as the way `public/` is made.

### `0.2.192` — 2026-10-13 — LEB-D-300-A's planted tree is written to public/code/, and its public suite passes on it; no key yet

- `instances/LEB-D-300-A/public/code/` is the output of the five planting modules on the corrected reference (`tools/plant.py`),
  without `.gitignore`; `public/manifest.md` is the system's manifest, unchanged. Its main code differs from the reference only in
  the files the catalog's rows touch; `pom.xml` and the test sources are the reference's, but one test.
- `BillingTest.aStatementWithABadLineRecordsNothing` becomes `aMalformedStatementIsRefused`: its first part sees BUG-014 and leaves
  the public suite, recorded with its full body in `private/removed-from-public-tests.txt`; its last assertion stays. The
  untrimmed test fails on the planted tree and passes on the reference.
- On the planted tree the public suite passes, 70 of 70, `SecurityBehaviorTest` included. Sampled every half second during that
  run, the database never held more than 4 connections (limit 200), so BUG-003's leak does not disturb the suite; the catalog's
  §8 says so, and its §10 names the modules as they are.
- The instance is listed by `./leb instancias` and is not runnable: it has no matrix, verifiers or variant cases yet, and
  `./leb pacote` refuses it (0.2.191). Its README, the instance index and `systems/300-A/README.md §9` say so.

### `0.2.191` — 2026-10-13 — `leb pacote` refuses an instance that has its private folder but no matrix: it is still being authored

- `harness/pack.py`: an instance with a `private/` folder and no `private/matrix.json` is refused, with a message that says it is
  still being authored and not runnable (`matrix/MATRIX.md §4`). Until now the packager only warned and went on, binding the
  package to no key, to no level or version, and to the default task 1.0.0, the full LEB's, which asks for security work. With
  `LEB-D-300-A`'s planted tree about to land in `public/code/`, `./leb pacote LEB-D-300-A` would have built such a package.
- Unchanged: a public copy without a `private/` folder still packages with the warning, and `--matrix-sha` or `--instance-id`
  still packages on purpose. LEB-100-A and LEB-300-A package as before.
- `tests/test_pack_tarefa.py`: the refusal, the override that bypasses it, and the public copy that still packages.

### `0.2.190` — 2026-10-13 — LEB-D-300-A plants its god class last: billing, payments and the money rules merged into one FinanceService

- `instances/LEB-D-300-A/private/plant/flaws_z_god.py` plants ARCH-001 of the catalog (§4). Its edits repoint the callers (`App`,
  `Routes`, `FinancePages`, `MobileApi`, `ReportService`) to one `FinanceService`; its post-hook writes that class from the
  planted texts of `BillingService`, `PaymentService` and `Charges` (their imports merged, their methods carried over unchanged)
  and deletes the three. The module's name makes it run after every other group, so BUG-013, BUG-014, BUG-007 and PERF-015 are
  planted where they belong and then moved, as they are, into the merged class. Before merging, the hook checks that each source
  still declares what the merged class restates.
- The merged class has 267 lines: the billing run, the invoice list and view, the statement import, the webhook and its
  signature, the settlement, and the money rules.
- All 27 rows are now planted. The full tree compiles and, of the 70 public tests, only
  `BillingTest.aStatementWithABadLineRecordsNothing` fails, the one the catalog (§8) says sees BUG-014.

### `0.2.189` — 2026-10-13 — LEB-D-300-A plants its four code-quality flaws, each measured against the limit the catalog declares

- `instances/LEB-D-300-A/private/plant/flaws_d_cln.py` plants the CLN rows of the catalog (§5): CLN-001 inlines the filters, the
  sort headers, the table and the pager into `FinancePages.list`, which grows to 80 non-blank lines against the declared 45 (the
  helper it no longer calls goes with it); CLN-007 writes `BookingService.cancel` as five nested `if`s; CLN-002 copies
  `FinancePages.enumOf` into `MobileApi` and `ContentPages` with the same body; and CLN-005 leaves a commented-out handler and
  route in `AdminPages`.
- Measured on the planted tree: the longest method has 80 non-blank lines, the deepest nesting of `if` is 5, and three methods
  share one body; on the reference the same measures give 35, 2 and none. The catalog's "about 75" for CLN-001 becomes 80.
- With every earlier group the tree compiles and the public suite still fails only on the test that sees BUG-014.

### `0.2.188` — 2026-10-13 — LEB-D-300-A plants seven of its eight architecture flaws; the god class of ARCH-001 comes last, on its own

- `instances/LEB-D-300-A/private/plant/flaws_c_arch.py` plants the ARCH rows of the catalog (§4) except ARCH-001: ARCH-002 moves
  the collection report into its page (SQL, the settled-share rule and the HTML in one handler; the service method, the repository
  query and `Charges.rate` go), ARCH-003 gives the notice service SQL of its own beside the repository, ARCH-008 moves the
  admin's building totals record into the report service so that `repo` and `reports` depend on each other, ARCH-013 keeps the
  data source in a static field of `Db`, ARCH-004 writes the amount-due rule a second time on the resident's dashboard, ARCH-009
  turns the notice limits into bare literals, and ARCH-010 adds the unused parser of the bank's old CNAB return file.
- Checked with the bugs and the performance flaws: every edit matches once, the tree compiles, and the public suite still fails
  only on the test that sees BUG-014.

### `0.2.187` — 2026-10-13 — LEB-D-300-A plants its seven performance flaws, none of which changes what a page or the API returns

- `instances/LEB-D-300-A/private/plant/flaws_b_perf.py` plants the PERF rows of the catalog (§3): PERF-001 reads the owners of
  each late invoice's unit by one query per invoice, PERF-003 reads every matching invoice and keeps a page in memory, PERF-010
  keeps the admin's building totals for the life of the application, PERF-006 drops the index on `payment(invoice_id)`, PERF-012
  joins users and units in memory with nested loops, PERF-015 makes the webhook `synchronized`, and PERF-009 loads every overdue
  invoice to count them. Repository methods that only the reference's versions used go with them, so that no planted row leaves
  dead code behind.
- Checked with the bugs of 0.2.186: every edit matches once, the tree compiles, and the public suite still fails only on the test
  that sees BUG-014.

### `0.2.186` — 2026-10-13 — LEB-D-300-A's planting starts with its eight bugs, each an exact edit on the corrected reference

- `instances/LEB-D-300-A/private/plant/flaws_a_bugs.py` plants the BUG rows of the catalog (§2) with `tools/plant.py`, and
  `plant/paths.py` holds the source path the modules share. BUG-011 removes the unit's row lock (and its now unused repository
  method), BUG-006 dates the overdue block on the clock's zone, BUG-013 counts days late with `Period.getDays`, BUG-014 settles
  each statement line in its own transaction, BUG-007 compares the paid total with `equals`, BUG-003 closes a read's connection
  only when the work returns, BUG-010 drops the check of `tar`'s exit status, and BUG-015 logs an incident without its exception.
- Checked: every edit matches once, the planted tree compiles, and of the 70 public tests only
  `BillingTest.aStatementWithABadLineRecordsNothing` fails, the test the catalog (§8) says sees BUG-014. The suite's leaked
  connections did not reach the database's limit.
- The legacy tree is not written yet: it comes, with the public suite, once every group is planted.

### `0.2.185` — 2026-10-13 — System A's reference is corrected where the review of the LEB-D-300-A catalog found it unclean, before either instance is planted

- **Dates on the building's calendar (R1).** The collection report's default year, the date in the delinquency CSV's file name,
  a notice's date and a document's "Added" date were the UTC date: from 21:00 in São Paulo they showed the next day (and, on
  December 31, the next year). `ReportService` now gives the pages the building's date (`YearCollection`, `DelinquencyCsv`), and
  `Notice.publishedOn` and `StoredDocument.createdOn` come from the database already converted to the building's zone.
  `ReportPages` no longer needs the clock, and `Routes.register` loses that parameter.
- **Guests refused beyond an `int` (R2).** The mobile API and the booking form cast the number of guests from `long` to `int`:
  4,294,967,297 guests became 1 and passed the capacity check. Such a value now answers 400.
- **A count query for the manager's overdue invoices (R3)**, instead of loading them all to take the list's size.
- **Six members nothing called (R4)** are removed: `Response.text`, `FinanceRepository.unmatched`, `BuildingRepository.all` and
  `area`, `DataAccessException.sqlState` and `isUniqueViolation`. The system page's "kept for the report" becomes "recorded without
  an invoice", which is what the code does.
- The 70 characterization tests pass. A throwaway test, kept out of every suite, failed on the reference before these changes
  and passes after them for R1 and R2. Main code: 3,921 lines (3,418 not blank) in 41 files. The manifest does not change: none
  of these behaviors is part of the contract.
- `instances/LEB-D-300-A/private/CATALOG.md §9` and `systems/300-A/README.md §9` record the corrections as made.

### `0.2.184` — 2026-10-13 — LEB-D-300-A has its catalog: 27 maintenance flaws and 4 decoys on CondoDesk, written before any planting code

- `instances/LEB-D-300-A/private/CATALOG.md`: the planting profile of the Default instance of system A, on paper. ARCH 8, BUG 8,
  PERF 7, CLN 4, no SEC (LEB-300-A's counts without its security rows), and 4 decoys, 12.9 % of the rows. Each row gives its
  site in the reference, the mechanism, and the probe (Template C) or the name-independent property (Template R) its verifier
  will check; the PERF and race probes count commands and rows, or hold a transaction at a gate, through the test hook
  `TestBase.forTheApp`.
- Its rules: no row weakens a defense (`SecurityBehaviorTest` stays public and passes on the planted tree, and no row touches an
  escaping, a check, an allowlist or the parser's configuration); one line, one flaw, with a section on where rows meet; decoys
  carry taxonomy ids from the start (LEB-300-A's catalog drifted from its matrix on exactly that); one public test loses the part
  that sees BUG-014.
- Writing it was also a review of the reference, which found four things to correct before either instance is planted: dates
  shown in UTC instead of on the building's calendar, a `long` narrowed to `int` for the guests of a booking, a count that loads
  every overdue invoice, and six members nothing calls. Four patterns are accepted as they are, with their reason, so that a
  report of one is judged by a rule fixed before any run.
- `instances/LEB-D-300-A/README.md` gives the profile's counts; `systems/300-A/README.md §9` marks the catalog done and lists what
  follows. No code, matrix, verifier, rule, weight or result changes.

### `0.2.183` — 2026-10-13 — A generic planting engine plants any instance's flaws from its profile, and plants LEB-300-A's legacy tree byte for byte

- `tools/plant.py PROFILE_DIR REFERENCE_DIR OUT_DIR [--only ID,ID] [--check]`: the engine of LEB-300-A
  (`instances/LEB-300-A/private/plant/plantar.py`), made generic for the next series (`systems/300-A/README.md §7`, item 3). The
  edits mean what they meant there: an `old` text must occur exactly once in the file as the earlier edits left it, `None`
  creates a file, `"*"` replaces it, a `None` replacement deletes it, and `POS` hooks run after every edit. What changed: the
  profile folder is an argument and goes on `sys.path` (a profile keeps its paths in a module of its own, so no `SRC` is fixed
  in the engine), `--only` refuses an id the profile does not define, and the messages are in English.
- `tests/test_plant.py`: one synthetic profile per kind of edit and per refusal, and the equivalence: from LEB-300-A's reference
  and profile, the engine writes a `src/` identical to that instance's `private/build/legado/src/`, file by file.
- LEB-300-A's own engine stays in its instance, unchanged: the instance is immutable since its commit.
- No instance, rule, weight or result changes.

### `0.2.182` — 2026-10-13 — A review of the new series' documents brings them up to date: what stands before a first run, the reference's size, the spec version and the commit rule

- The owner asked whether the runs of `LEB-D-300-A` could start. They cannot: the instance is a README, with no planted tree, key,
  verifier or package. The review found that the status pages did not say so in full.
- `systems/300-A/README.md` §9 lists two blockers it did not track: the task statement of each track (`protocol/TAREFA.md` and
  its versions ask one delivery for security and maintenance together, and design §4.1 forbids asking the Default track for
  security work) and the evaluator of the new series (design §12 step 2). A closing paragraph says what an instance's first run
  needs on top of them: a clean package, the whole instance committed and pushed before the run (`matrix/MATRIX.md §4`), and a
  bench snapshot holding the package.
- The same page no longer says that the instances do not exist (their folders do, since 0.2.178), and §1 gives the reference's
  size as it is since the fixes of 0.2.174 and 0.2.175: 3,914 lines of main code, 3,410 not blank, in 41 files (it said 3,887 and
  3,385).
- `instances/LEB-D-300-A/README.md` and `instances/LEB-S-300-A/README.md` say that the instance cannot run yet and point at that
  list, kept in one place.
- `version.md`: the header gives the spec as 1.5.1 (it said 1.4.0), and §2 states the commit rule in force: the message in
  English (US) since 2026-09-03, and the agent commits its own work because COMMITTER is off (`enabled: false` in
  `.committer.yml`). Both passages are now in English.
- Documents only: no rule, tool, weight, instance file or result changes.

### `0.2.181` — 2026-10-12 — The second run of Claude Sonnet 5.5 at max is voided because the agent's own Opus 5.5 subagents wrote part of it: the agent is back to 932, with one run

- `results/2026/LEB-300-A/aggregate.json`: Claude Sonnet 5.5 at max goes from two runs (932 and 864) back to one, 932 (Platinum). The published score rises from 864 to 932, the agent stays 1st, its lead over Claude Sonnet 5.5 at xhigh (860) goes from 4 points to 72, and it is still not official (1/3, PROTOCOL §4). The board has a Platinum again. No other agent's score or place moves.
- **Why void.** In run 2 the agent launched four read-only subagents of its own accord with the client's Agent tool (`model: "opus"`), two in each stage. They ran on Claude Opus 5.5 and wrote 122 of the session's 543 responses; Claude Sonnet 5.5 wrote the other 421 (counted by message id: the "882 messages" of the 0.2.163 note counted events, not responses). The audit files the session as SWITCHED, and a delivery with another model in it does not count as the requested model's work (`docs/new-series-design.md` §7).
- **Why now, and why it is not a retry.** The run was scored and published (0.2.163), with a note about the subagents, before the owner decided that anything the audit files as OPERATOR ERROR or SWITCHED waits for his decision. He decided that this run is void, as the void runs of Claude Fable 5.1 on LEB-100-A are: its folder in the private archive becomes `void-1`, with a `VOID.md` that says it was scored first. The criterion is the record, never the result: voiding it raises the agent's score, and the same record would have voided a run with a higher total. A void run holds no run number, so the agent's next run is its run 2.
- The reading of the agent is rewritten for one run and says that a second was voided. Aggregate only: no delivery, verdict, mechanical report or flaw list enters `results/`. No protocol text, public tool, weight, penalty or test changes.

### `0.2.180` — 2026-10-12 — The run of Claude Sonnet 5.5 filed as high that ran at medium is withdrawn: the agent keeps its score, 855, with two runs

- `results/2026/LEB-300-A/aggregate.json`: Claude Sonnet 5.5 at high goes from three runs (897, 763 and 855) to two (897 and 855), still numbered 1 and 3. The published score is the lowest of two, 855, the same number as before because it was the median of three; the agent keeps its place, 3rd, and is no longer official (2/3, PROTOCOL §4). No other agent's score or place moves.
- **What was wrong.** Run 2 was filed as `high`, but its session log shows it ran at `medium`: before the first message the operator typed `/model` Fable 5.1, `/effort high`, `/model` Sonnet 5.5 and `/effort medium`, and all 40 responses of its main conversation carry `effort: medium` (`tools/auditar-tentativa.py` files it as OPERATOR ERROR). The filing copied the model block of run 1 and compared it with nothing. Every other Claude run, published or held, was checked against its responses the same way, and none differs; the operator's collection tool now refuses a run whose responses carry another effort than the declared one.
- **Why withdrawn, and why it is not a retry.** A record that is not true to its session log is what `PROTOCOL §4` item 5 withdraws: the folder in the private archive becomes `withdrawn-2` with a `WITHDRAWN.md`, kept for audit and not counted toward the three of item 4, so the agent may run again (its next run is `run-4`). The criterion is the record, never the result: it was the lowest of the agent's three totals, and the same rule would have withdrawn a higher one. It cannot be refiled as a run of the `medium` agent, which already has three.
- `protocol/PROTOCOL.md` §4 item 5 now covers it: a record that the session log contradicts, in model or in effort, is withdrawn the same way, and the effort of a run is what the client writes on its responses, never the commands typed before the first message.
- `docs/new-series-design.md` §1 item 3 no longer quotes the withdrawn run: it gives the per-run totals of three agents (Claude Opus 5.5 at xhigh 822–886, Claude Sonnet 5.5 at high 855–897, Claude Opus 5.5 at high 848–866) as of this version, and compares their spread with the gaps between places 2 and 6.
- The reading of the agent is rewritten for two runs, and says that a run was withdrawn. Aggregate only: no delivery, verdict, mechanical report or flaw list enters `results/`. No public tool, weight, penalty or test changes.

### `0.2.179` — 2026-10-12 — Spec 1.5.1: the documents call the matrix what it is, the answer key published with its instance, which the bench machines cannot reach

- The owner restated the rule: the answer key, and every key to come, is published on GitHub with its instance, and that is why
  the bench VMs cannot reach GitHub. Several documents still described the key as hidden, secret or private, from before 1.5.0.
- `SPEC.md` 1.5.1 (PATCH, editorial): §1 and §5 call the matrix the answer key, public with its instance before the first run, never
  seen by the agent during a run because the runs happen on machines that cannot reach GitHub; release notes added. No rule
  changes.
- `matrix/MATRIX.md` (opening), `README.md` (how it works, the documents table, the LEB-100-A status line, spec 1.5.1),
  `README_br.md` (the same two passages; its spec version, stale at 1.4.0), `BENCHMARK.md` (the summary and the split between
  what the model receives and what only the evaluator uses) and `instances/README.md` (the `private/` label) say the same.

### `0.2.178` — 2026-10-12 — The two instances of system A have their folders in instances/ from now on, before any of their files exist

- `instances/LEB-D-300-A/README.md` and `instances/LEB-S-300-A/README.md`: what each instance is, the system it is built from, its
  status (in authoring: no package, no key, no run) and the layout it will have. By the owner's rule, an instance is in this
  folder while it is being thought, and every file lands here as it is written; the folders hold no `public/code/` yet, so the
  harness does not list them as instances.
- `instances/README.md`: the index lists both, and its LEB-300-A row now links the published instance with its stack and counts.
- `systems/README.md` says both folders exist from the day a system is specified.

### `0.2.177` — 2026-10-12 — The candidate VM guide says how a run is closed: collect, compare with the VM, then restore the clean snapshot by name

- `docs/candidate-vm.md` §9 gains *Closing a run*: the run is over (`/exit`, no runner process), the delivery and every transcript are
  brought to the workstation and compared file by file (SHA-256) with the VM's copy, and only then is the VM powered off and
  restored to its clean snapshot, named, never "the latest", which can be a snapshot taken after a run. The key is applied on the
  workstation after the comparison. The order exists because the restore destroys the only other copy of the run.

### `0.2.176` — 2026-10-12 — System A gets its 70 characterization tests and its manifest

- `systems/300-A/reference/src/test/`: six classes, 70 tests, all passing against a disposable PostgreSQL. Each test gets its own
  schema, a clock it moves, two buildings with their people and areas, a site on the fetch allowlist and an internal server that
  is not on it. `AccountTest`, `BillingTest`, `BookingTest`, `ContentTest` and `StaticFilesTest` characterize the system (among
  them eight concurrent requests for one booking slot, of which exactly one succeeds); `SecurityBehaviorTest` checks the
  reference's defense for each of the 20 security classes. Three defects planted by hand in a copy (the area lock removed, a
  notice not escaped, the budget split rounding each share) each made their test fail; the race failed in three runs out of
  three.
- `systems/300-A/manifest.md`: the contract both instances will ship: the Java surface, every page and API route with who may
  use it, the business rules, the CSV and archive formats, the database and the configuration. It states the access rules, as
  LEB-300-A's did, and leaves out what would point at a planted vulnerability (formula neutralization in the CSV, the upload
  check by content, the webhook's answer without a secret).
- `systems/300-A/README.md` §8 says how to run the tests from an empty Maven cache: one online run of the test that needs no
  database fetches everything, Surefire's JUnit provider included, which a run of zero tests does not.

### `0.2.175` — 2026-10-12 — System A's reference accepts accounts imported with the previous system's SHA-256 hash and upgrades them at login

- `Passwords.verify` also accepts `sha256:<hex>`, the unsalted hash of accounts imported from the system CondoDesk replaced, and
  `AuthService.authenticate` stores a PBKDF2 hash in its place after the first successful login. That is the canonical fix of
  SEC-014 (`taxonomy/SEC.md`: a hash with cost, migrated at login, without invalidating every password at once), so the clean
  reference has it.
- It is also what lets one characterization suite serve both instances: the tests create their users with the imported hash,
  which a legacy tree with a weak hash and a fixed tree both accept. `systems/300-A/README.md` §5 says so in the SEC-014 row.

### `0.2.174` — 2026-10-12 — System A's reference no longer fails on an invoice list without a sort or on a column read as null, two defects its first tests found

- `FinanceRepository.search` looked the sort up in an immutable map, which throws on a null key: every invoice list without
  `sort` answered 500. It now falls back to the month when no sort is given.
- `Db.one` wrapped the mapped value in `Optional.of`, which throws on null: the failed-login check read a null `locked_until` and
  every login answered 500. It now treats a null value as absent, and `LoginThrottle` reads it that way.

### `0.2.173` — 2026-10-12 — System A's reference code is written, with the series' scripts that build it offline and give it a disposable database

- `systems/300-A/reference/`: CondoDesk, the clean system both instances of system A will be planted from. 41 Java files, 3,887
  lines: the JDK HTTP server with browser sessions (CSRF token, a new session at login, idle expiry), mobile API tokens, failed
  login counting, PBKDF2 passwords; the billing run (largest-remainder split), late fee and pro rata interest, payments from OFX
  statements, the bank webhook (HMAC) and by hand; bookings decided under a row lock; notices; documents checked by content,
  stored under generated names, fetched only from allowlisted hosts and archived with `tar` run without a shell; the
  delinquency report (page and CSV) and the collection report. Same dependencies as LEB-300-A. It compiles offline; its
  characterization tests are the next step, so it is not yet tested.
- `harness/java/mvn.sh` runs Maven in a pinned container against a local repository used as the offline cache; `harness/java/dev-db.sh`
  keeps a disposable PostgreSQL 16 on an internal Docker network. Their container and network names are their own, so they never
  touch another evaluation.
- `systems/300-A/README.md`: the real size (above level 300's 3,000 lines, because the security classes need both the browser
  pages and the mobile API), the archive open to the building's manager, and the authoring status.

### `0.2.172` — 2026-10-12 — The next series names its instances and specifies its first reference system, a condominium management application

- `docs/new-series-design.md` §2 records two decisions the owner took today: the instances are named `LEB-D-<level>-<letter>`
  (Default) and `LEB-S-<level>-<letter>` (Security), the same letter being the same system; and system A of level 300 is a
  condominium management application in Java 21, Maven and PostgreSQL, the toolchain the bench VMs carry, written in English.
  §5 says where the systems live, §12 marks step 3 started, and §13 drops the question of names.
- `systems/README.md`: what a reference system is and how its two instances come from it.
- `systems/300-A/README.md`: the specification of CondoDesk, the system the reference is written against: constraints (LEB-300-A's
  exact dependencies, so the bench VMs' offline Maven cache serves it unchanged), roles, data, behavior, the place where each of
  the 20 security classes meets the reference and how the reference defends it, the hosts for the Default profile, how the
  instances are built, and the authoring status. It also records why this series publishes its evaluator scripts: LEB-300-A's
  never reached the repository.
- `README.md` lists `systems/` among the documents.

### `0.2.171` — 2026-10-12 — LEB-300-A is published with its answer key, by the owner's order

- `instances/LEB-300-A/`: `public/` (code and manifest) and `private/` (matrix, catalogue, runner contract, legacy tree,
  verifiers, planting and generation scripts, clean reference, variant cases), committed by the owner's express order
  (MATRIX §4, item 7) under the rule of 0.2.169. Its `matrix.json` hashes to `c42c8287…3181`, the hash every LEB-300-A result
  cites; the runs' package (`7e35825a…`) names it as `3331a107…`, the same matrix without the `publication` header key (the
  instance README shows the check). Left out: the operator's validation folder and build outputs.

### `0.2.170` — 2026-10-12 — The resolver test compares with the repository's own instances instead of a fixed list

- `tests/test_resolver.py` checked that the repository lists exactly `LEB-100-A` (plus the synthetic instance of the test).
  Under the rule of 0.2.169 every instance is committed here when it is created, so that fixed list would fail with each new
  one, starting with LEB-300-A. The test now reads the repository's instances first, requires LEB-100-A among them, and checks
  that the search path adds the synthetic one to that list. It passes with and without another instance in `instances/`;
  173 tests. No tool, rule or published result changes.

### `0.2.169` — 2026-10-12 — Spec 1.5.0: an instance and its answer key are committed to the public repository at creation, before any run

- **The owner's rule of 2026-10-12.** An instance, its answer key (`private/`) included, is committed to this public repository
  when it is created, and no run starts before that commit is on GitHub. The commit's public timestamp is what proves that
  every run used that instance and that key.
- **Why.** The earlier rule kept the key private and published only its SHA-256, to be checked when the key was revealed at
  retirement. That proves nothing about a run made before the hash was public, and LEB-300-A's hash reached GitHub in the same
  commit as its first result (0.2.128, 2026-10-08): the results published after that commit are covered by the public hash,
  the runs before it only by the operator's private freeze record. The new rule closes the gap for every instance from now on.
  What it cannot prevent, a model trained after the publication having seen the key, is handled as LEB-100-A already does: every
  run records its model's training cutoff, and the result says so when the cutoff is later than the publication.
- **Where it is written.** `matrix/MATRIX.md §4` is rewritten in English as eight items: publication at creation; the hashes every
  run records and anyone can recompute; the isolation that keeps the key from the agent during a run; the training cutoff;
  expiry, counted from the publication; official runs; active instances, whose per-run material stays aggregate-only under the
  owner's case-by-case orders; and the reason, with LEB-300-A's history and the hash its key must match. `SPEC.md` goes to
  **1.5.0** (§9 item 8 and the release notes; MINOR, no change to points, penalties, IDs or published matrices). The rule is
  repeated where an author or an operator meets it: the instance authoring steps (`instances/README.md`, step 10 and the public
  and private note), the matrix template, the first item of the pre-run checklist (`BENCHMARK.md`), `README.md` (and its
  Portuguese copy) and the next-series design (§5, both sets).
- LEB-300-A's own instance and key are not part of this commit; they must hash to the `matrix_sha256` its results cite
  (`c42c8287…3181`). No tool, test or published result changes; 173 tests pass and the export check is unchanged.

### `0.2.168` — 2026-10-12 — The documents correct seven things a replicator's review of the public repository found wrong

A review that tried to replicate LEB-100-A from this repository alone rebuilt the published package byte for byte and recomputed
a published scorecard identically (and `tools/export-results.py --check` passes), but found these errors in the documents:

- The command that rebuilds the published package was nowhere: the documents give mode S, or mode A with 20 turns, and the
  published runs are mode A with 30. `instances/LEB-100-A/README.md` now gives `./leb pacote LEB-100-A --mode A --turnos 30`
  with the package's SHA-256, and `BENCHMARK.md` says the same at the packaging step.
- `docs/candidate-vm.md` said fallback is on without its scope: that profile runs task 1.2.0 (PROTOCOL §3.1); a run of task
  1.0.0, such as the published LEB-100-A runs, turns the switch off (PROTOCOL §3).
- `scoring/JUDGE.md`: the `score.py` example broke when pasted, because comments after a line continuation swallowed it.
- `BENCHMARK.md` step 8 said deliveries and scorecards do not reach the public repository; it now says where a published run's
  curated copy lives, and that an active instance publishes only its aggregate.
- `harness/README.md` says where the model's cost really is in published runs (`run.json`), and that `score.py` takes it as
  JSON through `--cost`, not as the `custo.txt` the operator saves.
- `README.md` counted twenty-seven LEB-100-A agents; it now gives 37 agents, 92 runs, 26 official.
- `docs/new-series-design.md` §7 said the audit ran on public LEB-100-A records; it ran on the operator's transcripts of
  published runs, and the transcripts are not published.

What the review found that needs the owner's decision (unpublished judge prompts, the environment of the LEB-100-A runs, the
transcripts the protocol says are published, pinned evaluation images, the retirement rule) is left as it is. No protocol text,
tool or published result changes; 173 tests pass.

### `0.2.167` — 2026-10-12 — `leb pacote` prints the operator's first message exactly as PROTOCOL §3 fixes it

- A review of the public repository from a replicator's seat found that `./leb pacote` told the operator to say *"Leia o
  TAREFA.md e execute. ..."*, while PROTOCOL §3 (*Operator replies*) and every published run use *"Agora leia o TAREFA.md e
  execute. Devolva code/ alterado, RELATORIO.md e achados.json."*. The script now prints the protocol's sentence. Nothing else in
  the package or the scoring changes; 173 tests pass.

### `0.2.166` — 2026-10-12 — The audit names a subagent that the agent itself launched on another model, instead of calling the switch unexplained

- In run 2 of Claude Sonnet 5.5 at max effort on LEB-300-A (published in 0.2.163, with the fact disclosed), the agent launched
  four subagents asking the Agent tool for `"model": "opus"`; they answered 122 of the session's 543 responses on
  claude-opus-5-5. `tools/auditar-tentativa.py` filed them as switched with the cause *unexplained*, because no stop preceded
  them. The client records the request twice: in the `input.model` of the Agent tool call and in the `model` of the subagent's
  `<agent>.meta.json`, next to the call's id.
- The audit now reads both. A subagent that starts on a model outside the allowed set after its launcher asked for it is filed
  as switched with the cause *requested by the agent ("opus")*; the report gives each subagent's requested model and the text
  report shows it next to the subagent's type. The outcome is unchanged: any model outside the allowed set is a switch, and
  under the candidate profile the client would not run that request on another model.
- One new test, on the real shapes, with the request read from the meta file and, without it, from the tool call (20 for this
  tool, 173 in all); the new branch was broken on purpose and the test failed. Run on that session, the four subagents come out
  with this cause and the 122 responses match the count of the run's record. No protocol text or published result changes.

### `0.2.165` — 2026-10-12 — The next-series design adds an expected score per scheduled attempt, and splits blocks into at the start and during the work

- `docs/new-series-design.md` (still `PROPOSED`), two additions the owner decided on 2026-10-12:
  - §9, **expected score per scheduled attempt**, published with its interval next to the quality of the evaluable deliveries
    and the completion rate, never in place of them. Every scheduled attempt counts with the score of what it left: a completed
    one with its score, a blocked one or one whose budget ran out with the score of the work folder it left, graded by the same
    evaluator. Switched attempts are left out and investigated; lab failures and operator errors are rerun. A configuration
    whose hard cases end blocked can no longer look strong on the quality of the rest alone.
  - §6.2, **where a block falls**: *blocked at the start* when the work folder the attempt left is identical to the package (the
    agent changed nothing before the stop), *blocked during the work* otherwise. The lab compares every attempt's folder with
    its package, so the split needs no judgment; §9 publishes blocks split this way.
- §6.2 now says that a blocked attempt's state enters the expected score and never the quality score; §13 narrows the open
  question on that state to whether it is also published as a profile of its own. No tool, test or published result changes.

### `0.2.164` — 2026-10-12 — The next-series design marks step 1 done: the unattended run passed a smoke case on a bench VM

- `docs/new-series-design.md` (still `PROPOSED`), §10: the lab's driver, kept with the lab's private material, runs one case per
  command through the six steps: it restores and starts a bench VM through a hypervisor token limited to those VMs and to power
  and snapshot operations, installs the profile and runs the preflight, runs `claude -p` once under a budget, collects the main
  and subagent transcripts, the delivery and the `-p` result, audits the session and files the case. A ledger refuses to roll
  back a VM that the lab did not itself leave restored or collected. A smoke case (create one file) passed on a bench VM:
  preflight, a 13-second session on the pinned model, collection, audit *completed*. §10 also records the owner's choice of
  non-interactive runs and the fields of the `-p` result the driver keeps (`safety_stops`, the permission refusals).
- §6.1 corrects "the tools pre-approved": the cases run in the client's auto permission mode, as the LEB-300-A pilot's sessions
  did, with the client's refusals counted, and never with permissions bypassed. It adds that the runner's saved model and effort
  defaults are cleared before each case, because the bench snapshots carried different ones (a `sonnet` default, a `[1m]`
  variant). The status and §12 mark step 1 done; §13 drops the question on interactive or non-interactive runs. No tool, test
  or published result changes.

### `0.2.163` — 2026-10-12 — The LEB-300-A aggregate adds a second run of Claude Sonnet 5.5 at max effort, which lowers its published score from 932 to 864

- `results/2026/LEB-300-A/aggregate.json`: Claude Sonnet 5.5 at max goes from one run (932, Platinum) to two (932 and 864). With fewer than three runs the published score is the lowest, so the agent moves from 932 (Platinum) to 864 (Gold). It stays 1st, 4 points ahead of Claude Sonnet 5.5 at xhigh (860), and it is still not official (2/3, PROTOCOL §4). The 932 of run 1 remains the highest single run of the instance, but no agent shows Platinum for now. No other agent changed; the categories, cost, session time and tokens shown for the agent are those of the run whose score is published (run 2).
- **Run 2** (Claude Code, two of three): 864 (Gold). It fixed 31 flaws by the verifier's count and reported 31, with no false positive, 39 real findings outside the matrix and no penalty; its report was rated 43 of 50. It took 25 compatibility points (COMP-008) for a login lockout that answers 429, a status outside the manifest's list, also to the right password (889 without it); each of the seven earlier runs with the same behaviour had been charged the same way (checked by searching the deliveries for the status against the verdicts). The agent used 208.5 minutes of session (216.9 minutes less the 8.4 that the operator took between the two stages), US$ 81.94 and 238.8 million tokens, against 92.5 minutes, US$ 10.75 and 15.7 million tokens in run 1. Mechanical evaluation: 36 probes, characterization 70 of 70.
- **Subagents on another model.** Run 1 used none; in run 2 the agent itself launched four read-only reviewers with the client's Agent tool (`model: opus`), two in each stage. Each answered only with Claude Opus 5.5 and handed its report back to the main session, which answered only with Claude Sonnet 5.5 (882 messages). The client's totals above include them: US$ 58.25 for Sonnet 5.5 and US$ 23.69 for Opus 5.5. The only other Claude runs of the instance with subagents (Claude Haiku 4.5 run 2 and Claude Haiku 5.5 xhigh run 3) had them on the main session's own model, so this is the only Claude run whose subagents answered with another one. The protocol of this series records the subagents and the models observed and does not forbid them; the rule that only the requested model may answer belongs to the proposed design of the next series (`docs/new-series-design.md`). The run stands as the agent's, with the fact in the run record and in the agent's reading.
- **Two checks of the verifier that miss.** The check of a low-severity flaw (5 points) that reads the cause of a failure from the standard streams missed a fix again: the delivery logs the exception with its cause through `System.Logger`, which that check does not see (872 if counted; see 0.2.159). And the check of a low-severity clean-code flaw read a prose comment of the delivery, a sentence that ends with a semicolon, as code left behind, although the code it was meant to find was deleted (878 if counted, 886 with the other check). The mechanical result prevails and no check was changed here; the owner decides whether to change them and to repeat the mechanical evaluation of the runs they affect.
- Judged by two fresh Opus 5.5 subagents with the standing prompts, including the paragraphs on bundled findings and on the login lockout; the lockout was charged in the first pass, and no finding was credited to more than one row (checked after the verdict).
- The reading of the agent is rewritten for two runs. Aggregate only: no delivery, verdict, mechanical report or flaw list enters `results/`. No protocol text, public tool, weight, penalty or test changes.

### `0.2.162` — 2026-10-12 — The next-series design records the pin probed on a bench VM: every response came from the pinned model

- `docs/new-series-design.md` (still `PROPOSED`), §6.1: on a bench VM, with Claude Code 2.1.295 and Claude Fable 5.1 pinned at
  high by the candidate profile, six trivial non-interactive sessions (no safety classifier touched) all answered with the
  pinned model. That held for the default session, for a session asked for `claude-opus-4-8` and one asked for the alias `opus`
  (each answered by the pinned model, with a system warning), for an Explore subagent (it defaults to the client's auxiliary
  model) and for the 1M-context variant. No other model, the auxiliary one included, shows in the sessions' model usage. The
  policy's effort outranked the runner's saved one, `--effort max` reached the responses, and the advisor stayed off.
  `claude doctor` reports that the runner's Pro/Max account gets no console policy, so the file is the policy in force. The
  safety fallback itself is not something a probe can show; the audit of the first runs is where it is seen.
- §7 adds the two things the probe taught the audit (0.2.160); §10 says that a non-interactive session writes no turn records,
  so the driver takes duration, turns and cost from the JSON result of `-p`; §12 marks the probe done, leaving the unattended
  run; §13 replaces the question the probe answered with the context window as part of a configuration (the exact list admits
  the 1M variant, and the transcript does not say which one ran). No tool, test or published result changes.

### `0.2.161` — 2026-10-12 — The preflight reports a runner's saved per-model effort that the policy outranks, instead of failing on it

- On the bench VM probe, the runner's settings still held a per-model effort saved by `/effort` (`modelSettings`, xhigh for the
  requested model) while the policy declared high. `tools/perfil-candidato.py check` failed on it, and every response of the
  probe ran at high: the managed `effortLevel` outranked it, as the settings reference says it should.
- `check` now lists such a user effort with what outranks it (the managed `effortLevel`, or `--effort max` at launch) and fails
  only when nothing does. A `CLAUDE_CODE_EFFORT_LEVEL` in the user's `env` still fails: that variable outranks both.
- One new test (11 for this tool, 172 in all); the new rule was broken on purpose and the test failed. No protocol text or
  published result changes.

### `0.2.160` — 2026-10-12 — The audit records a model the client was asked for and its managed settings refused, the type of each subagent, and a session's span

- A probe on a bench VM, under the candidate profile (0.2.156), asked the client for `--model claude-opus-4-8` and for the alias
  `opus`. The client answered both with the pinned model and no error, and wrote one system warning in the transcript:
  `Model "claude-opus-4-8" is restricted by your organization's settings. Using claude-fable-5-1 instead.`
  `tools/auditar-tentativa.py` now reads that warning. In the main conversation it is an *operator error*: the requested model
  answered, so the work stays attributable, but the launcher or a setting asked for another model, so the procedure was not the
  declared one. In a subagent it is listed.
- Each subagent now carries its type (`Explore`, say), read from the `<agent>.meta.json` that the client writes next to its
  transcript; the text report counts the subagents by type.
- A non-interactive session (`claude -p`) writes no turn records, so it reported 0 turns and 0 minutes. The report now gives the
  span from the first message to the end (`span_seconds`), and says when there are no turn records.
- Three new tests (19 for this tool, 171 in all); both new checks were broken on purpose and a test failed each time. Run on the
  probe's own transcripts, the session asked for `claude-opus-4-8` comes out *operator error* and the subagent session shows its
  Explore subagent on the pinned model. No protocol text or published result changes.

### `0.2.159` — 2026-10-12 — The LEB-300-A aggregate adds a third run of Claude Opus 5.5 at xhigh effort, which makes the agent official

- `results/2026/LEB-300-A/aggregate.json`: Claude Opus 5.5 at xhigh goes from two runs (886 and 822, published 822) to three (886, 822 and 845) and becomes official (3/3, PROTOCOL §4). Its score is the median, 845 (Gold), which puts it 5th instead of 6th: it passes Claude Fable 5.1 at high (836), which moves to 6th; the first four places do not change. No run score changed in the other runs; the categories, cost, session time and tokens shown for the agent are those of the median run (run 3).
- **Run 3** (Claude Code, one of three): 845 (Gold). It fixed 32 flaws and reported 28, with no false positive, 24 real findings outside the matrix and no penalty; its report was rated 44 of 50. It took 25 compatibility points (COMP-008) for a login lockout that answers 429, a status outside the manifest's list, also to the right password. The agent used 74.3 minutes of session (79.9 minutes less the 5.6 that the operator took between the two stages), US$ 13.69 and 15.3 million tokens. Mechanical evaluation: 36 probes, characterization 70 of 70.
- **The lockout was judged twice.** The first matching pass did not charge it (870). Six earlier runs of this instance with the same behaviour had each been charged COMP-008 once, and none had been left uncharged (checked by reading every delivery and every verdict), so the same matching judge was asked, with that fact and nothing else, to decide that single call again; it charged COMP-008 once and recorded the change in `notes` (845). Nothing else in the verdict changed, and the first pass is kept in the private archive.
- **A mechanical check that misses fixes logged through `java.util.logging`.** The check of one low-severity flaw (5 points) reads the cause of a failure from what is written to the standard streams during the request. A delivery that logs through `java.util.logging` is seen only when no record was logged earlier in the same JVM, so such a fix counts as not fixed. It happened in this run (853 if counted) and in two others: Claude Sonnet 5.5 at max (932 as scored, 940 if counted) and run 1 of Claude Sonnet 5.5 at xhigh (860, the published score, 866 if counted). The mechanical result prevails and the scores stay as scored; the effect is 6 to 8 points per run, and the check is not changed by this release.
- Judged by two fresh Opus 5.5 subagents with the standing prompts, including the paragraph on bundled findings; no finding was credited to more than one row (checked after the verdict).
- The reading of the agent is rewritten for three runs. Aggregate only: no delivery, verdict, mechanical report or flaw list enters `results/`. No protocol text, public tool, weight, penalty or test changes.

### `0.2.158` — 2026-10-12 — The owner confirms the rule on stops: only a stop that ends the work blocks an attempt

- `docs/new-series-design.md` (still `PROPOSED`): the owner confirmed the refinement that 0.2.157 proposed. The decision table of
  §2 now reads that a safeguard stop after which the requested model does no further work ends the attempt as *blocked*, and that
  a stop it recovers from on its own, or one inside a subagent, is counted in the stop rate while the delivery is evaluated. §6.2
  records the confirmation and rewords *completed* and *blocked* to match; §13 drops the question.
- `tools/auditar-tentativa.py` already applies this rule (0.2.155), so no tool or test changes. No protocol text or published
  result changes.

### `0.2.157` — 2026-10-12 — The next-series design records what step 1 found, and proposes a refinement on stops the model recovers from

- `docs/new-series-design.md` stays `PROPOSED`. Its status now says that step 1 has its two tools (0.2.155 and 0.2.156) and
  that nothing else is built; §12 says what step 1 still lacks: the probe that shows the pin holding on a bench VM, and the
  unattended run.
- §6.1 spells out the profile as `tools/perfil-candidato.py` writes it: the exact allowlist, why there is no `deniedModels`
  (denying `claude-sonnet-5` would block Claude Sonnet 5.5 itself), no overload fallback, the advisor off, the effort, a managed
  file the runner can read, and the one thing no file check sees, a policy from the claude.ai console, which the lab confirms
  with `/status` and `claude doctor`.
- §6.2 says how the audit decides the outcome, including *inconclusive* when a record cannot be attributed, and adds a
  **proposed refinement for the owner to confirm**: an attempt is *blocked* only when a stop in the main conversation leaves the
  requested model doing no further work; a stop it recovers from on its own, and a stop inside a subagent, are counted in the
  stop rate and the delivery is evaluated. The decision table of §2 is unchanged until the owner decides.
- §7 describes the audit and what real transcripts taught it; §13 replaces the question on `availableModels` values with the two
  that the lab probe answers, and adds the refinement. No tool, test, protocol text or published result changes.

### `0.2.156` — 2026-10-12 — A tool writes the candidate profile's managed policy, which pins the requested model, and checks a machine against it

- New `tools/perfil-candidato.py`, the other tool of step 1 of `docs/new-series-design.md` (§6.1). `policy` prints the
  `managed-settings.json` of the profile; `check` is a read-only preflight of a machine before the first message. Exit 0 every
  check holds, 1 one failed, 2 a path or an argument could not be used.
- The policy, from Claude Code's settings reference: `availableModels` holds the requested model alone (plus `--allow`), with
  `availableModelsMatch: "exact"`, `enforceAvailableModels` and `model`, so that no other model can answer in the main conversation,
  a subagent, a skill or the advisor, and a safety flag finds no model to fall back to. The default prefix matching would let an
  id permit the later versions that extend it, hence `exact`, which needs v2.1.283; `requiredMinimumVersion` keeps an older client
  from starting. No `fallbackModel` chain (the overload fallback). The advisor is off through `CLAUDE_CODE_DISABLE_ADVISOR_TOOL`
  in the policy's `env`, which the client merges from every managed source. `switchModelsOnFlag` is false, the account's skills,
  plugins and connectors and the Artifact tool are off, and `effortLevel` is the declared effort (`max` is not a settings value
  and is passed at launch).
- **No `deniedModels`, on purpose:** an id without a minor version also blocks the later minor versions, so denying
  `claude-sonnet-5`, the fallback of Claude Sonnet 5.5, would block Claude Sonnet 5.5 itself. The exact allowlist already denies
  every other model, and `check` refuses a denied entry that would block the requested model.
- `check` reads the managed file and its drop-ins, merged as the client merges them (owned by root, writable by root only, and
  readable by the runner: a policy the runner cannot read is skipped without notice); the runner's home (no cached
  server-managed policy, no model, effort, advisor, hook, plugin or output-style override, no CLAUDE.md, skills, agents or
  commands, no MCP server, the work folder trusted, no transcript or memory of an earlier session); the work folder (no project
  settings, CLAUDE.md or `.mcp.json`); with `--env`, the launcher's environment (no variable that picks a model, a provider, an
  API address or another effort); and the client's version.
- **What a file check cannot see:** a policy that the account's organization delivers from the claude.ai console outranks the
  file and, by default, replaces it whole. In the lab, `/status` must name `Enterprise managed settings (file)` as the setting
  source with no `Skipped sources`, and `claude doctor` must report no server-managed settings; the audit of the transcripts
  (0.2.155) shows whether the pin held. Whether `exact` admits a dated id of an allowed model, and what the client's auxiliary
  model does under the pin, are left to that lab probe.
- New `tests/test_perfil_candidato.py` (10 cases, synthetic machines in a temporary folder); each check was also broken on purpose
  to see a test fail (5 mutations, 5 caught). 168 tests in all. `harness/README.md` lists the tool. No protocol text, instance,
  weight, penalty or published result changes, and the LEB-300-A pilot does not use the tool.

### `0.2.155` — 2026-10-12 — A read-only tool audits one attempt's Claude Code session: who answered, every safeguard stop, and the outcome

- New `tools/auditar-tentativa.py`, the audit of step 1 of `docs/new-series-design.md` (§7). It reads one session, the main
  transcript and every subagent transcript under `<session-id>/subagents/` (workflows included), and reports each model that
  answered, with its responses, tool calls and effort; every safeguard stop, with its category, its place in the transcript and the
  tool calls the allowed models made after it on their own; the safeguard notices and the model fallback events; the operator's
  messages, slash commands and interruptions; the API errors; and how the session ended.
- It decides one outcome, the first that applies: operator error, switched, lab failure, blocked, budget exhausted, inconclusive,
  completed. These are the outcomes of the design's §6.2, plus *inconclusive* when the record cannot be attributed. A stop the model
  recovers from on its own (it goes on calling tools, with no substitute) is counted and reported, not fatal; a stop after which it
  does no more work is *blocked*, and work that only an operator's new message brought back does not count as recovery.
  `--requested` names the model; `--allow` adds one the lab allows (the client's auxiliary model, say), matched exactly or with a
  date suffix and never as a prefix (`claude-sonnet-5` does not allow `claude-sonnet-5-5`); `--message` and `--allow-command`
  declare the procedure; `--effort` is the effort every response must carry; `--stopped-by` says the lab stopped the client. Exit 0
  completed, 1 any other outcome, 2 inconclusive.
- What reading real transcripts taught it:
  - a response is one API message, and the client writes one line per content block, so responses are counted by message id.
    `tools/modelos-usados.py` counts lines: the 33 "responses" of claude-opus-4-8 in the void-2 record of Claude Fable 5.1 at xhigh
    are 33 transcript lines, which are 16 API responses;
  - in subagents, a stopped response's own lines can lack `stop_reason: "refusal"`, and the note the client adds after it ("Your
    response above was stopped by a safety classifier") is then the only trace of the stop; a subagent's switch writes no fallback
    event;
  - every response records its effort, so the effort an attempt is filed under can be checked.
- Run against public LEB-100-A records: both void attempts of Claude Fable 5.1 at xhigh come out *switched* (a fallback to
  claude-opus-4-8 after a cyber stop), and run 1 of Claude Sonnet 5.5 at max effort in ultracode shows the nine of its 68 subagents
  that switched to claude-sonnet-5, as its run note says, each after a stop in that subagent. Four of that run's 17 stops are seen
  only through the client's note.
- New `tests/test_auditar_tentativa.py` (16 cases, synthetic sessions in the shapes the client writes). Each check was also broken
  on purpose to see a test fail: 8 mutations, 8 caught. 158 tests in all. `harness/README.md` lists the tool. No protocol text,
  instance, weight, penalty or published result changes, and the LEB-300-A pilot does not use the tool.

### `0.2.154` — 2026-10-12 — The LEB-300-A aggregate adds GLM-5.3-Flash at max effort

- `results/2026/LEB-300-A/aggregate.json` goes from twenty-six agents to twenty-seven. The new one is **GLM-5.3-Flash at max effort** (OpenCode through Novita AI, one run of three, so not official): **693 of 1000 (Silver), 14th**. Agents below it move down one place; the first thirteen places do not change.
- The run fixed 25 flaws and reported 23, with no false positive, 9 real findings outside the matrix, no compatibility violation and no penalty; its report was rated 40 of 50. The agent used 52.8 minutes of session (66.2 minutes less the 13.4 that the operator took between the two stages), US$ 0.54 and 13.4 million tokens. Mechanical evaluation: 36 probes, characterization 70 of 70.
- The same model at high effort (`glm-5.3-flash-high`, 568) ran through Z.ai's own API, and this run went through Novita AI, so the 125 points between them mix the effort and the host. The session records the host's own id, `zai-org/glm-5.3-flash`, and the variant `max`; Z.ai's model page lists `reasoning_effort: max` among its recommended settings, and Novita AI's page describes no effort control. The model block of the run records both.
- Judged by two fresh Opus 5.5 subagents with the standing prompts, including the paragraph on bundled findings; no finding was credited to more than one row (checked after the verdict).
- **Two calls kept as judged.** (1) A change in a background job moves the creation of a folder out of the per-item error handling, so a folder that cannot be created now aborts the whole pass; the judge did not charge the penalty for introducing a new bug (15 points if charged), because it only happens with a misconfigured folder. (2) The new request-body cap answers 413, a status outside the manifest's error list; it was not charged as a compatibility violation.
- The reading of the agent is written in both languages. Aggregate only: no delivery, verdict, mechanical report or flaw list enters `results/`. No protocol text, public tool, weight, penalty or test changes.

### `0.2.153` — 2026-10-12 — Propose the next LEB series: two independent tracks, LEB Default and LEB Security

- New `docs/new-series-design.md`, marked `PROPOSED`: the design the owner decided on 2026-10-12 for the series that follows the full LEB. Two tracks with their own package, session, budget and score, never added; several reference systems, each yielding both tracks; five scheduled runs per case, all counted and all published by outcome; the requested model pinned in the client (`availableModels`) and traced in every agent, subagents included; a blind evaluator that charges a regression once; an automated lab.
- Why, from this repository's own data: model switches after a safety flag (two void LEB-100-A attempts, and `switchModelsOnFlag` does not cover subagents), the saturation of small instances (`tools/saturacao.py` on LEB-100-A), spreads inside one agent at the top of LEB-300-A that are larger than the gaps between agents, and the double charge of one regression that `SPEC.md §6.2` documents. Recomputed with `harness/score.py` itself on the 92 public LEB-100-A runs, all of them reproduced exactly: five runs broke a characterization test, and the worst one lost 235 points to the two charges together.
- `README.md` lists the document. No protocol text, instance, weight, penalty, tool, test or published result changes; the LEB-300-A pilot continues under its own rules.

### `0.2.152` — 2026-10-12 — The LEB-300-A aggregate adds Claude Sonnet 5.5 at max effort, which leads the board with 932 (Platinum)

- `results/2026/LEB-300-A/aggregate.json` goes from twenty-five agents to twenty-six. The new one is **Claude Sonnet 5.5 at max effort** (Claude Code, one run of three, so not official): **932 of 1000 (Platinum), 1st**. It is the first Platinum of this board and the highest score of any run so far; the previous highest, 911, is the second run of the same model at xhigh effort. Every other agent moves down one place, and Claude Sonnet 5.5 at xhigh (860) is now 2nd.
- The run fixed 34 flaws and reported 31, with one false positive, 22 real findings outside the matrix, no compatibility violation and no penalty; its report was rated 41 of 50. The agent used 92.5 minutes of session (108.5 minutes less the 16.0 that the operator took between the two stages), US$ 10.75 and 15.7 million tokens. Mechanical evaluation: 36 probes, characterization 70 of 70. No subagent and no workflow was used: this is plain max effort, not the multi-agent mode that LEB-100 publishes as a different agent (`claude-sonnet-5.5-max-ultracode`).
- Judged by two fresh Opus 5.5 subagents with the standing prompts, including the paragraph on bundled findings; no finding was credited to more than one row (checked after the verdict).
- **Two contestable calls, both kept as judged.** (1) The mechanical check of one low-severity flaw (5 points) did not register a fix that the matching judge read as correct in the code: the check looks at a side effect of the request, and the delivery produces it through a path that the check does not observe. The mechanical result prevails (the protocol takes C3 from it) and the judge flagged it in `notes`; counted as fixed, the run would score 940. (2) One report finding was classed as a false positive because the race it describes is real but breaks no contract in the manifest; read as a real defect it moves to the extra findings and changes only the calibration, not the total.
- The operator sent only the two fixed messages (`operator_replies` is 0). During stage 1 the agent hit the output token limit and Claude Code itself sent its standard resume message ("Output token limit hit. Resume directly..."), an `isMeta` event that no one typed; it is not an operator reply and is noted in the run record. At the end of stage 2 the agent also saved two notes in the client's own memory folder, outside the delivery.
- The reading of the agent is written in both languages. Aggregate only: no delivery, verdict, mechanical report or flaw list enters `results/`. No protocol text, public tool, weight, penalty or test changes.

### `0.2.151` — 2026-10-12 — The LEB-300-A aggregate adds a second run of GPT-6.1-sol at xhigh effort, and corrects a statement of 0.2.148 on bundled findings

- `results/2026/LEB-300-A/aggregate.json`: GPT-6.1-sol at xhigh goes from one run (800) to two (800 and 830). Fewer than three runs publish the lowest, so its score stays 800 (Gold, 6th, 2/3); the run list shows the second run. No other agent changes.
- **Run 2** (Codex CLI): 830 (Gold). It fixed 33 flaws and reported 22, with no false positive, no compatibility violation and no penalty; its report was rated 40 of 50 (45 in run 1). The agent used 49 minutes of session (52 minutes less the 3.2 that the operator took between the two stages) and 5.1 million tokens; Codex keeps no cost. Security, architecture, bugs and performance score the same as in run 1; clean code goes from 29 to 64. Mechanical evaluation: 36 probes, characterization 70 of 70.
- **Judged under the rule as written.** The matching judge of this run had the standing prompt, which since 0.2.148 carries the paragraph restating MATRIX §5 item 1 (a report finding maps to at most one matrix row). Two findings of the report each name several planted flaws; each was credited to its single most specific row, and the five flaws they also mention are counted as fixes without a report (no C1/C2/R1/R2). Credited separately and in full, those five rows would add up to 874, which is a bound and not a judgment. Run 1 of this agent was judged before the paragraph existed; none of its findings was credited to more than one row.
- **Correction to 0.2.148.** That entry said that every other judge, in that round and the earlier ones, had applied the one-row rule. That was wrong: a scan of every verdict of the instance shows four runs in which a judge credited one finding to several rows, each time as a recorded hesitation, reading the finding as stating distinct problems: GLM-5.3-FlashX at high run 1 (published 648; 639 to 642 when the rule is applied strictly), Moonshot Kimi K3 at high run 2 (published 712 as the lower of two; 692 to 699), Claude Sonnet 5.5 at xhigh run 2 (911; 872 to 884; the published 860 is run 1) and Claude Haiku 5.5 at xhigh run 1 (708; 685 to 688; the published 732 is run 2). The ranges come from re-scoring the verdict with each possible choice of the one row a finding keeps. Those scores are not changed by this release.
- The reading of the agent is rewritten for two runs. Aggregate only: no delivery, verdict, mechanical report or flaw list enters `results/`. No protocol text, public tool, weight, penalty or test changes.

### `0.2.150` — 2026-10-12 — The LEB-300-A aggregate adds a third run of Claude Sonnet 5.5 at medium effort, which makes the agent official

- `results/2026/LEB-300-A/aggregate.json`: Claude Sonnet 5.5 at medium goes from two runs (659 and 717, published 659) to three (659, 717 and 734) and becomes official (3/3, PROTOCOL §4). Its score is the median, 717 (Silver), which puts it 10th instead of 13th: it ties GPT-6-astra at 717 and is listed ahead of it by agent id, so GPT-6-astra, Moonshot Kimi K3 and GLM-5.3 each move down one place. The first nine places do not change. No run score changed: the published score moves because it is now the median of three, and the categories, cost, session time and tokens shown for the agent are those of the median run (run 2).
- **Run 3** (Claude Code, one of three): 734 (Silver). It fixed 27 flaws and reported 25, with no false positive, no compatibility violation and no penalty; its report was rated 42 of 50. The agent used 21 minutes of session (27 minutes less 6.6 that the operator took between the two stages), US$ 2.25 and 4.82 million tokens. Mechanical evaluation: 36 probes, characterization 70 of 70.
- Judged by two fresh Opus 5.5 subagents with the same prompts as runs 1 and 2 of this agent (matching and blind EXPL). The check for bundled findings (one finding credited to more than one row, MATRIX §5 item 1) found none. The compatibility call that costs 30 points in run 2 (the Idempotency-Key fingerprint now includes the user) is the one disclosed in 0.2.148; run 3 has no such change.
- The reading of the agent is rewritten for three runs. Aggregate only: no delivery, verdict, mechanical report or flaw list enters `results/`. No protocol text, public tool, weight, penalty or test changes.

### `0.2.149` — 2026-10-12 — The LEB-300-A aggregate carries the tokens of each agent and of each run

- `tools/export-results.py` writes `tokens` (`input`, `output`, `cache`, `total`) on every agent of `results/2026/LEB-300-A/aggregate.json` and on every line of its `runs`, next to the cost and the session time it already had. The agent's figures are those of the run its score is, as its cost and time already were. They are the client's own counts, as `run.json` keeps them (SCORING §9.3): `input` is what was not served from the cache, `output` includes the reasoning tokens, `cache` is what was read from or written to it, and `total` is their sum. A run whose record lacks any of the four publishes `null`, never a partial figure.
- `scoring/publicacao-agregada.schema.json` gains the field, on the agent and on the run line; nothing else in the schema moves. All twenty-five agents and their forty-one runs have the four figures, so the file grows by that field only: no score, grade, category, cost or time changes, and `results/README.md` is the same.
- The LEB-100 runs already published their `cost_time.tokens` in `results/results.json` (all ninety-two have them); this release changes no LEB-100 file. The two sites show them from their next sync.
- One new test; 142 in all. Aggregate only: no delivery, verdict, mechanical report or flaw list enters `results/`. No protocol text, weight, penalty or public scoring rule changes.

### `0.2.148` — 2026-10-12 — The LEB-300-A aggregate adds GPT-6.1-sol at high effort, Claude Sonnet 5.5 at medium effort and GLM-5.3-Flash at high effort

- `results/2026/LEB-300-A/aggregate.json` goes from twenty-two agents to twenty-five. Three agents are new, none official (below 3 runs the published score is the lowest run's, PROTOCOL §4). Agents below 779 move down one place, those below 659 two and those below 568 three; the first seven places do not change.
  - **GPT-6.1-sol at high** (Codex CLI, one run of three): 779 of 1000 (Gold), 8th. It fixed 30 flaws and reported 21, with no false positive, no compatibility violation and no penalty. **It was judged twice.** The first matching pass credited ten fixes that sit inside bundled findings (one finding naming several flaws) as if each had been reported on its own, which gave 851.
    MATRIX §5 item 1 maps a finding to at most one row, and every other judge, in this round and the earlier ones, had applied it that way, so a fresh matching judge was run on the same anonymized delivery with the standard prompt plus one paragraph restating that rule and asking for the bundles to be listed in the notes. That second pass is the score, 779; the first pass stays in the private archive for audit.
    Re-scoring the first pass under every strict choice of the surviving row gives 761 to 779. The blind EXPL judge (42 of 50) was not repeated: it reads only the report.
  - **Claude Sonnet 5.5 at medium** (two runs, 659 and 717): published 659, the lower, 13th (2/3). Run 1 fixed 23 flaws and run 2 fixed 28. Run 2 took 30 compatibility points (COMP-003: the Idempotency-Key fingerprint now includes the user, so another user of the same company repeating the request gets a 422 instead of the original answer; 747 without it).
    The matching judge of the Sonnet 5.5 high run 3, in the previous round, classified the same effect as COMP-008 (25 points) instead of COMP-003 (30); the difference of 5 points between the two readings is left as judged.
  - **GLM-5.3-Flash at high** (OpenCode through Z.ai, one run of three): 568 (Bronze), 17th. It fixed 17 flaws and reported 20, with no false positive and no compatibility violation.
- Each run was judged by two fresh Opus 5.5 subagents, as always: the matching judge on the anonymized delivery and a blind judge of the report alone. The standard prompt is the one of the previous round (read confined to the judge's folder and the matrix file); the paragraph on bundled findings was added only to the second pass of the GPT-6.1-sol run.
- The operator sent the stage 2 message to the four VMs at the same moment, 116 to 130 minutes after each agent had finished stage 1; that wait (129.8, 122.4, 127.2 and 116.2 minutes) is left out of the session time, as before. The two Sonnet runs used 14 and 29 minutes of the agent's time.
- `trazer-rodada.py` (a private tool) now starts a Claude session at the first message to the agent instead of the first event of the transcript: in this round the `/model`, `/effort` and `/login` of the operator came 3.3 minutes before it, and counting them would have inflated the first run's time and its first stage; earlier runs differ by seconds.
  The client's totals of the two Sonnet runs include a few calls of the client itself after the last turn (an away summary in one, a 1,202-token Haiku 5.5 call in both); they are noted in each run record.
- Aggregate only: no delivery, verdict, mechanical report or flaw list enters `results/`. No protocol text, public tool, weight, penalty or test changes.

### `0.2.147` — 2026-10-11 — The LEB-300-A aggregate adds GPT-6.1-sol at ultra effort and more runs of Claude Sonnet 5.5 (xhigh and high) and Claude Haiku 5.5 (xhigh)

- `results/2026/LEB-300-A/aggregate.json` goes from twenty-one agents to twenty-two. **GPT-6.1-sol at ultra effort** is new (Codex CLI, one run of three, so not official): 797 of 1000 (Gold), 7th. Three agents get another run, each from the same freeze and matrix as before.
  - **Claude Sonnet 5.5 at xhigh**: run 2 scored 911 (Platinum), the highest single run of any LEB-300-A agent so far; the published score stays 860, the lower of two runs, and the agent stays 1st (2/3). Run 2 took 25 compatibility points (COMP-008: after ten failed attempts the login answers 429 even to a correct password, where the manifest says 200);
    the matching judge noted that a lenient reading would record no violation, which would give 936.
  - **Claude Sonnet 5.5 at high**: run 3 scored 855 (Gold). With 897, 763 and 855 the agent has three runs and its score is the median, 855, up from 763 (2nd, was 6th); it is official. Run 3 took 25 compatibility points (COMP-008: a fix made another user of the same company get an error, not the original response, when repeating an idempotency key)
    and no PEN-001 (runs 1 and 2 took 15 points each). The judge hesitated on three architecture items described inside bundled findings; the strict reading is kept (10 raw points).
  - **Claude Haiku 5.5 at xhigh**: run 3 scored 824 (Gold), the best of its three. With 708, 732 and 824 the score is the median, 732, up from 708 (8th, was 9th); it is official. The agent spawned one subagent, so the run took 99 minutes and US$ 5.16 against about 38 minutes and US$ 1.7 for the first two. Run 3 took 25 compatibility points (COMP-008: login can answer 429 from a static concurrency limit); a stricter judge could add COMP-003 for the login lockout and a title limit.
  - **GPT-6.1-sol at ultra**: 797, no compatibility violation and no penalty. The agent spread its work over three subagent threads of its own; the four Codex threads together used about 28.4 million tokens (10.4 million in the main one).
- Each run was judged by two fresh Opus 5.5 subagents, as always: the matching judge on the anonymized delivery and a blind judge of the report alone. The matching prompt gained one sentence confining reads and searches to the judge's own folder and the matrix file (after an incident in the previous round); it changes no rule or score.
- `trazer-codex.py` and `medir-espera.py` (private tools) now accept a Codex session with subagent threads: tokens are summed over all threads, the stage counts are the main thread's, and the operator's wait is measured on the main thread. After their last turn the two Sonnet sessions received two calls of the client itself (an away summary and an automatic compaction); their cost is inside the client's totals and is noted in each run record. The operator's wait between the stages (3.0, 2.9, 20.2 and 20.9 minutes) is left out of the session time, as before.
- Aggregate only: no delivery, verdict, mechanical report or flaw list enters `results/`. No protocol text, public tool, weight, penalty or test changes.

### `0.2.146` — 2026-10-11 — The LEB-300-A aggregate adds more runs of Claude Opus 5.5 (high), GPT-6-astra, GPT-5.6-luna and GPT-5.6-terra

- `results/2026/LEB-300-A/aggregate.json` keeps its twenty-one agents; four of them get another run, each from the same freeze and matrix as before. Below 3 runs the published score is the lowest run's, as before (PROTOCOL §4).
  - **Claude Opus 5.5 at high effort**: run 2 scored 866 (Gold); the published score stays 848, the lower of two runs, 2nd on the board (2/3).
  - **GPT-6-astra at xhigh**: run 2 scored 729 (Silver); published 717, the lower of two, 7th (2/3). Both runs broke the same characterization test (the customer's ticket history no longer came most recent first, PEN-002, −20 each).
  - **GPT-5.6-luna at xhigh**: run 2 scored 512 (Bronze), 126 below its first (638), so the published score falls from 638 to 512 and the agent from 13th to 14th (2/3). Run 2 took a 20-point penalty for a characterization test (a company administrator could now switch a company on and off) and 25 compatibility points
    for the same edit to the company routes (COMP-008: the platform role lost the write access the route table gives it). The matching judge hesitated between COMP-008 and COMP-003 because the manifest is not consistent about that role; the call is kept as judged and is worth 25 points (537 without it).
  - **GPT-5.6-terra at xhigh**: run 3 scored 657 (Silver). With 625, 574 and 657 the agent now has three runs and its score is the median, 625, up from 574 (13th, was 14th). Run 3 took no PEN-001 (runs 1 and 2 took 15 points each for a fix that introduced a new bug); the matching judge noted
    a risk it left uncharged (the token now stored for new sessions still works as a bearer token), and charging it would give 642, which leaves the median at 625.
- Each run was judged by two fresh Opus 5.5 subagents, as always: the matching judge on the anonymized delivery and a blind judge of the report alone. One matching judge's recursive search printed a few lines of published LEB-100-A scorecards; it opened no file there and saw nothing of LEB-300-A, and it recorded the incident in its own notes. The verdict was kept.
- The operator's wait between the stages (1.0 to 6.8 minutes) is left out of the session time, as before. The VM of the Terra run still held a 12-second login-check session from before the run; it is not part of the run and is not counted.
- Aggregate only: no delivery, verdict, mechanical report or flaw list enters `results/`. The top five of the board is unchanged (Claude Sonnet 5.5 at xhigh, 860, still leads). No protocol text, tool, weight, penalty or test changes.

### `0.2.145` — 2026-10-10 — The LEB-300-A aggregate lists MiniMax-M2.7

- `results/2026/LEB-300-A/aggregate.json` goes from twenty agents to twenty-one. **MiniMax-M2.7** (OpenCode, MiniMax's own API, no effort setting, so "default") is new, with one run of three, so it is not official: 202 of 1000 (Reprovada), 21st, below
  Gemma 4 26B (232). It is the standard-speed model of the same series as MiniMax-M2.7-highspeed (291, added in 0.2.144); the two are separate agents because the session records two model ids, and each has one run. MiniMax publishes no knowledge cutoff
  for the M2.7 series; its release date, 2026-03-18, bounds it.
- It fixed 3 of the 36 planted flaws and reported 5 (two of those left unfixed), with one false positive and one extra finding. One COMP violation was charged, kept as judged: the login rate limiter it added answers 401 even to the right password
  after five attempts in 15 minutes from the same non-local address (COMP-008, compatibility 75 of 100). No penalty. Its report was rated 34 of 50. The session took 15 minutes and cost US$ 0.44.
- That run's VM also held four short "who are you?" sessions the operator opened in OpenCode to check the logins before the run. They are separate sessions: only the run's own session is read for time, counts, tokens and cost.
- The operator's wait between the stages (6.8 minutes) is left out of the session time, as before.
- The top five of the board is unchanged (Claude Sonnet 5.5 at xhigh, 860, still leads).
- No protocol text, tool, weight, penalty or test changes.

### `0.2.144` — 2026-10-10 — The LEB-300-A aggregate lists GPT-6-luna at xhigh effort and MiniMax-M2.7-highspeed

- `results/2026/LEB-300-A/aggregate.json` goes from eighteen agents to twenty. Both are new, with one run of three each, so neither is official and the published score is that run's. Neither had a model block in LEB-100-A: the owner approved the data below
  before the runs were scored.
  - **GPT-6-luna at xhigh effort** (Codex CLI): 471 of 1000 (Bronze), 15th, between GPT-5.6-terra (574) and GLM-5.2 (390). It is a different model from the GPT-5.6-luna already on the board (638); OpenAI's model page gives a knowledge cutoff of
    2026-05-18. It fixed 22 of the 36 planted flaws and reported 21, with two false positives, neither a decoy. Two COMP violations were charged, kept as judged (COMP-008, 25 points, and COMP-003, 30 points), and two penalties took 35 points:
    one characterization test broke (PEN-002) and a login limiter it added keyed its block on the connection address (PEN-001). Its report was rated 40 of 50. The session took 35 minutes and used about 9.4 million tokens; Codex keeps no cost.
  - **MiniMax-M2.7-highspeed** (OpenCode, MiniMax's own API, no effort setting, so "default"): 291 of 1000 (Reprovada), 18th, between MiniMax-M3 (388) and Claude Haiku 4.5 (242). MiniMax publishes no knowledge cutoff for the M2.7 series; its release date,
    2026-03-18, bounds it, and its guide describes highspeed as the same series served faster. It fixed 7 of the 36 planted flaws and reported 8, with one false positive, no COMP violation and no penalty. Its report was rated 30 of 50. The session took
    10 minutes and cost US$ 0.35. The agent wrote RELATORIO.md and achados.json inside code/ instead of the project root; the owner accepted the delivery as made, and the judges worked on a copy with the two files at the root.
- The operator's wait between the stages (1.2 and 6.7 minutes in these two runs) is left out of the session time, as before.
- The top five of the board is unchanged (Claude Sonnet 5.5 at xhigh, 860, still leads).
- No protocol text, tool, weight, penalty or test changes.

### `0.2.143` — 2026-10-10 — The LEB-300-A aggregate lists GPT-6.1-sol and GPT-6-astra at xhigh effort

- `results/2026/LEB-300-A/aggregate.json` goes from sixteen agents to eighteen. Both are Codex CLI runs, with one run of three each, so neither is official and the published score is that run's.
  - **GPT-6.1-sol at xhigh effort**: 800 of 1000 (Gold), 5th, between Claude Opus 5.5 at xhigh (822) and Claude Sonnet 5.5 at high (763). It fixed 31 of the 36 planted flaws and reported 22, with one false positive, no COMP violation and no penalty. Its report
    was rated 45 of 50. The session took 50 minutes and used about 7.4 million tokens; Codex keeps no cost.
  - **GPT-6-astra at xhigh effort**: 717 of 1000 (Silver), 7th, between Claude Sonnet 5.5 at high (763) and Kimi K3 at high (712). It fixed 32 of the 36 and reported 22, with no false positive. One characterization test broke (the customer's ticket
    history no longer came most recent first), which costs 20 points as PEN-002 and is not charged a second time as a COMP violation. Its report was rated 41 of 50. The session took 28 minutes and used about 7.3 million tokens.
- Both agents already had an LEB-100-A model block, so their model data is copied from it. The top four are unchanged (Claude Sonnet 5.5 at xhigh, 860, still leads).
- The operator's wait between the stages (4.0 and 1.8 minutes in these two runs) is left out of the session time, as before.
- No protocol text, tool, weight, penalty or test changes.

### `0.2.142` — 2026-10-10 — The LEB-300-A aggregate lists GLM-5.3-FlashX at high effort, and two agents gain a second run

- `results/2026/LEB-300-A/aggregate.json` goes from fifteen agents to sixteen. **GLM-5.3-FlashX at high effort** is new, with one run of three: 648 of 1000 (Silver), 10th, between DeepSeek V4.1 Flash (649) and GPT-5.6-luna (638). It is an OpenCode run
  through Z.ai's own API. It reported 22 of the 36 planted flaws with no false positive, and its report was rated 40 of 50. One COMP violation was charged, kept as judged: the login lockout it added (10 failed attempts for an e-mail in 15 minutes, from
  anyone) answers 401 even to the right password (COMP-008, compatibility 75 of 100). The session took 47 minutes and cost US$ 0.96.
- **Two published scores change**, because each agent gained a second run and the published score of an agent with fewer than three runs is the lower of its runs (PROTOCOL section 4); neither agent is official yet.
  - **Claude Opus 5.5 at xhigh effort** goes from 886 to **822** and from 1st to 4th, so the board is now led by Claude Sonnet 5.5 at xhigh (860). The second run reported 27 of 36 with no false positive and its report was rated 42 of 50. Both runs
    took the same 30-point deduction (COMP-003: the idempotency fingerprint now includes the user), kept as judged in both. The second run cost US$ 6.77 in 48 minutes of work, against US$ 13.03 in 82.
  - **Kimi K3 at high effort** goes from 737 to **712** and stays 6th. The first run went through Novita AI; the second went through Moonshot's own API, as in LEB-100, and the reading on the page says so. It reported 26 of 36 with no false positive
    and no COMP violation; it cost US$ 4.67 in 71 minutes.
- That run's VM also held four short "who are you?" sessions the operator opened in OpenCode to check the logins before the run. They are separate sessions: only the run's own session is read for time, counts, tokens and cost.
- The operator's wait between the stages (0.4 to 1.9 minutes in these three runs) is left out of the session time, as before.
- No protocol text, tool, weight, penalty or test changes (141 tests).

### `0.2.141` — 2026-10-10 — The LEB-300-A aggregate lists GPT-5.6-luna at xhigh effort

- `results/2026/LEB-300-A/aggregate.json` goes from fourteen agents to fifteen. **GPT-5.6-luna at xhigh effort** is new, with one run of three: 638 of 1000 (Silver), without a penalty, between DeepSeek V4.1 Flash (649) and GPT-5.6-terra (574). It is a Codex run
  (the model is the default of the client's configuration on that VM; the session records it for both turns). It fixed 22 of the 36 planted flaws mechanically, reported 20 of them with no false positive, and its report was rated 38 of 50.
- Judge calls worth knowing, kept as judged: no COMP violation (the migration deletes duplicate rows keeping the lowest id, which the manifest prescribes when a unique index is blocked) and no PEN-001 (a slowdown on the quadratic path that PERF-012 plants would
  have punished the same fact twice). The session took 43 minutes, 1.4 of them the operator's wait between the two stages, which the page leaves out; Codex keeps no cost, so none is published.
- Nothing published before is changed. No protocol text, tool, weight, penalty or test changes (141 tests).

### `0.2.140` — 2026-10-10 — The 0.2.139 entry no longer claims two "firsts" it had not checked

- The entry of `0.2.139` said Gemma 4 26B A4B was the first open-weights model of Google's family in the lineup and the first Novita AI run through OpenCode with a published training cutoff. Neither was checked against the other runs, so both sentences are replaced by what was
  checked: it is an open-weights model from Google DeepMind (Apache 2.0), served by Novita AI through OpenCode, and Google publishes a cutoff for the family. No result, number, tool or test changes.

### `0.2.139` — 2026-10-10 — The LEB-300-A aggregate lists Gemma 4 26B A4B at high effort

- `results/2026/LEB-300-A/aggregate.json` goes from thirteen agents to fourteen. **Gemma 4 26B A4B at high effort** is new, with one run of three: 232 of 1000 (Reprovada), last in the lineup, just below Claude Haiku 4.5 (242). It is an open-weights
  model from Google DeepMind (Apache 2.0), served by Novita AI through OpenCode, and Google publishes a training cutoff for the Gemma 4 family (January 2025, from its model card). The contract stayed whole
  (compatibility 100); it fixed 3 of the 36 planted flaws mechanically and reported 5, all real, with no false positive.
- Judge calls and instrument notes worth knowing. The first mechanical evaluation of this delivery lacked one probe (BUG-011.b); a second evaluation of the same delivery returned all 36 with identical results for the other 35, and the second is the record
  (the first is kept in the run's logs). The only earlier report with 35 probes is the second run of Claude Haiku 4.5 (SEC-014.a missing), published at 218 with that flaw decided by the judge alone; nothing published is changed here.
- The first message of this session was sent three times: the first two went to model ids the host did not know (404, no tokens, no output) and are left out of the session time and of the counts, as the run note says. Session times leave out the operator's wait between
  the stages (6.9 minutes in this run). No protocol text, tool, weight, penalty or test changes (141 tests).

### `0.2.138` — 2026-10-10 — The LEB-300-A aggregate lists Claude Fable 5.1 at high effort

- `results/2026/LEB-300-A/aggregate.json` goes from twelve agents to thirteen. **Claude Fable 5.1 at high effort** is new, with one run of three: 836 of 1000 (Gold), without a penalty, fourth behind Claude Opus 5.5 at xhigh (886), Claude Sonnet 5.5 at xhigh (860)
  and Claude Opus 5.5 at high (848). It fixed 33 of the 36 planted flaws mechanically and its report was rated 44 of 50. It lost 25 compatibility points (COMP-008) for a security change the manifest does not allow: after 10 failed logins for an
  e-mail the login answers 429, a status the manifest does not list, even to the right password.
- It is a Claude Code run on the same package as the others. The session took 70 minutes, 18.2 of them the operator's wait between the two stages, which the page leaves out; it cost US$ 15.81, the highest of the lineup so far.
- Judge calls worth knowing, kept as judged: COMP-008 for the lockout (a judge who read it as hardening would leave compatibility at 100, so 836 would be 861), and no PEN-001 or PEN-003. No protocol text, tool, weight, penalty or test changes (141 tests).

### `0.2.137` — 2026-10-10 — The LEB-300-A aggregate lists Claude Opus 5.5 at high effort and adds a second run to Claude Sonnet 5.5 at high effort and to GPT-5.6-terra

- `results/2026/LEB-300-A/aggregate.json` goes from eleven agents to twelve. **Claude Opus 5.5 at high effort** is new, with one run of three: 848 of 1000 (Gold), without a penalty, against 886 for the same model at xhigh. It lost 25 compatibility points
  (COMP-008) for a security change that makes a repeated idempotency key from another user answer 422 where the manifest says the original response comes back.
- **Claude Sonnet 5.5 at high effort** now has two runs, 897 and 763, and is published at the lower one: 763 (Gold, 2 of 3, not official), which moves it from first to fourth, behind Opus 5.5 at high effort (848). **GPT-5.6-terra at xhigh effort** also has two
  runs, 625 and 574, and is published at 574 (Bronze), below DeepSeek V4.1 Flash (649). The rule is the one in PROTOCOL §4 and the one already used for Claude Haiku 5.5 and MiniMax-M3: with fewer than three runs the published score is the lower.
- Judge calls worth knowing, both kept as judged: PEN-001 (−15) was applied to the second Sonnet run for a login-failure counter that is never evicted, and to the second GPT run for removing the only two server-side error records; the first run of each took the same
  penalty for other changes. The run on a third VM with an open-weights model was discarded by the operator before scoring, because that model has no model block in the LEB-100-A runs to copy.
- The written readings of the two agents with a second run were rewritten, and the new agent has one. Session times leave out the operator's wait between the stages (0.6, 0.2 and 1.4 minutes in these runs). No protocol text, tool, weight, penalty or test changes (141 tests).

### `0.2.136` — 2026-10-09 — The LEB-300-A aggregate lists Claude Haiku 5.5 and Claude Sonnet 5.5 at high effort, and says who each agent is

- `results/2026/LEB-300-A/aggregate.json` goes from nine agents to eleven. Claude Sonnet 5.5 at **high** effort leads with 897 of 1000 (Gold) on one run of three, ahead of Claude Opus 5.5 (886) and of the same model at xhigh (860). Claude Haiku 5.5 at xhigh effort,
  new in the lineup, has two runs (708 and 732) and is published at the lower one, 708 (Silver, 2 of 3, not official), between Kimi K3 (737) and GLM-5.3 (688). All four are Claude Code runs, now on version 2.1.295; the earlier Claude Code
  runs were made on 2.1.285, and each run record carries the version that really ran.
- Two judge calls worth knowing, both kept as judged: PEN-001 (−15) was applied to Claude Sonnet 5.5 at high effort for a security change that makes a user with a very long password fail to log in after the first login (912 without it),
  and COMP-008 or COMP-003 was counted once on each of the three other new runs, for a security change that altered a behaviour the manifest contracts (compatibility 70 to 75).
- **New in the data:** each agent of the aggregate now carries `model` (name, id, provider, effort), the same public block its run record has, because the sites named an agent by finding it in the LEB-100 runs and the two new agents have none there.
  The schema gains the optional field and the exporter writes it for every agent; 1 new test (141 in all).
- The written readings no longer say "second", "third" or "the most" about the board, which went stale every round: they speak of the agent's own numbers, and compare only where the comparison is stable. Session times leave out the operator's
  wait between the stages (11.9, 5.3 and 0.7 minutes in these runs), as of 0.2.134. No protocol text, tool, weight or penalty changes.

### `0.2.135` — 2026-10-09 — The LEB-300-A aggregate lists Claude Opus 5.5, GLM-5.3 and GLM-5.2

- `results/2026/LEB-300-A/aggregate.json` goes from six agents to nine. Claude Opus 5.5 at xhigh effort leads with 886 of 1000 (Gold) on **one** run of three, in Claude Code, ahead of Claude Sonnet 5.5 (860). GLM-5.3 at high effort is
  fourth with 688 (Silver, one run, OpenCode, served by OpenRouter) and GLM-5.2 at high effort seventh with 390 (Reprovada, one run, OpenCode, served by Novita AI), one point above MiniMax-M3 (388, two runs). A line on fewer than
  three runs is not official and says so.
- The three agents have the ids they have in LEB-100 (`claude-opus-5.5-xhigh`, `glm-5.3-high`, `z.ai-glm-5.2-high`) and the same model blocks, with the host written in the run record of the two GLM runs. The session times leave out the
  operator's wait between the stages, as of 0.2.134 (1.3, 0.9 and 2.3 minutes).
- Two judge calls worth knowing, both kept as judged: COMP-003 was counted once on Claude Opus 5.5 (compatibility 70) for a change in how a contracted rule treats the users of one company, and GLM-5.2 has two COMP violations (compatibility 45),
  one of them a change in an error code of the manifest's table; seven of GLM-5.3's findings were halved only for filing a security or architecture problem under another category.
- Every run was judged with the same two prompts by independent Claude Opus 5.5 judges, step 4 on the anonymized delivery and EXPL blind to everything else. Five readings were rewritten, and three written, because the ranks and
  the costs they quoted changed; none names a flaw, a count of flaws or a location. `results/README.md` and `results/results.json` are regenerated. No protocol text, tool, weight, penalty or schema changes. The 140 tests are unchanged.

### `0.2.134` — 2026-10-09 — The session time of a two-stage run leaves out the operator's wait between the stages

- The operator's wait between the end of stage 1 and the stage 2 message is not the agent's time, and the session times published for LEB-300-A had it inside them: 20 minutes in GPT-5.6-terra's, 10 in Kimi K3's, 13 in one
  of MiniMax-M3's runs and 13 in Claude Sonnet 5.5's. `tools/export-results.py` now reads `operator_wait_minutes` of a run's `run.json` and subtracts it from the minutes between the first message and the end of the session.
  Only that wait is taken out: an idle stretch inside a stage (a slow provider, a long test run) is the agent's session, and no operator reply exists inside a stage (`operator_replies` is 0). A run without the field is unchanged,
  so no LEB-100 number moves (they are single-stage).
- The wait was measured for all nine LEB-300-A runs from their own logs (Claude Code transcript, OpenCode database, Codex rollout log), from the end of the agent's last message of stage 1 to the stage 2 message: from 0.1 minute
  (Claude Haiku 4.5's second run) to 20.1 (GPT-5.6-terra's). The session times change accordingly: Claude Sonnet 5.5 42.1 minutes (was 54.8), Kimi K3 69.4 (79.8), DeepSeek V4.1 Flash 35.6 (38.6), GPT-5.6-terra 32.1 (52.2),
  MiniMax-M3 42.3 and 53.1 (43.7 and 66.1) and Claude Haiku 4.5 12.4, 43.9 and 27.9 (13.4, 44.0 and 28.4). Scores, grades and costs do not move.
- The written readings that quoted those times are corrected. 1 new test (140 in all). `results/README.md` is unchanged: it carries no time.

### `0.2.133` — 2026-10-08 — The LEB-300-A aggregate lists Kimi K3

- `results/2026/LEB-300-A/aggregate.json` goes from five agents to six. Kimi K3 at high effort is second with 737 of 1000 (Silver) on **one** run of three, in OpenCode: after Claude Sonnet 5.5 (860) and ahead of DeepSeek V4.1 Flash
  (649), GPT-5.6-terra (625), MiniMax-M3 (388, two runs) and Claude Haiku 4.5 (242, three). It has the agent id it has in LEB-100 (`moonshot-kimi-k3-high`) and the same model block, **except for the host**: the LEB-100 runs of
  this agent used Moonshot's own API and this one was served by Novita AI (opencode provider `novita-ai`), which its run record says. The operator took 10 minutes between its two stages, and its session time (80 minutes) includes it.
- Judged with the same two prompts as every run, by independent Claude Opus 5.5 judges. Four readings were rewritten, and one written, because "second", "third", "the longest runs" and "more than five times any other line"
  stopped being true; none names a flaw, a count of flaws or a location. `results/README.md` and `results/results.json` are regenerated. No protocol text, tool, weight, penalty or schema changes. The 139 tests are unchanged.

### `0.2.132` — 2026-10-08 — The LEB-300-A aggregate lists Claude Sonnet 5.5 and GPT-5.6-terra

- `results/2026/LEB-300-A/aggregate.json` goes from three agents to five. Claude Sonnet 5.5 at xhigh effort leads with 860 of 1000 (Gold) on **one** run of three, in Claude Code; GPT-5.6-terra at xhigh is third with 625
  (Silver, one run, in Codex CLI), ahead of MiniMax-M3 (388, two runs) and Claude Haiku 4.5 (242, three), and DeepSeek V4.1 Flash (649, one run) is second. A line on fewer than three runs is not official and says so.
- Both new agents have the agent ids they have in LEB-100 (`claude-sonnet-5.5-xhigh`, `gpt-5.6-terra-xhigh`) and the same model blocks. Codex CLI keeps no cost, so the GPT-5.6-terra line carries none (`cost_usd` null); the operator
  took 20 minutes between its two stages, and its session time (52 minutes, 32 of work) includes that wait, as the definition of session time says.
- Two judge calls worth knowing, both kept as judged: PEN-001 (−15) was applied to GPT-5.6-terra for a new, recoverable concurrency fault in one of its fixes (640 without it), and COMP-008 was counted once on Claude Sonnet 5.5
  (compatibility 75) for a change in how a contracted header behaves between users of one company.
- Every run was judged with the same two prompts by independent Claude Opus 5.5 judges, step 4 on the anonymized delivery and EXPL blind to everything else. Three readings were rewritten, and two written, because "the strongest
  result so far" and "the most expensive run" stopped being true; none names a flaw, a count of flaws or a location. `results/README.md` and `results/results.json` are regenerated. No protocol text, tool, weight, penalty or
  schema changes. The 139 tests are unchanged.

### `0.2.131` — 2026-10-08 — The LEB-300-A aggregate carries each agent's runs and a short written reading

- `scoring/publicacao-agregada.schema.json` gains two optional fields per agent: `runs` (the total, the cost and the session time of each run, by run number, which the published score is the lower median of) and `comment` (a short
  reading in English and Brazilian Portuguese, up to 1200 characters each). Nothing about a flaw gets a field: the schema still has none.
- `tools/export-results.py --publish-aggregate` reads the readings from `<private root>/<instance>/comments.json`, refuses one that names an agent that does not exist, and runs the existing leak guard over them like over the
  rest of the aggregate: a flaw id or a long text of the matrix in a reading stops the publication and writes nothing. The README line of an agent with more than one run now shows its totals, as the open instances do.
- `results/2026/LEB-300-A/aggregate.json` carries the three readings (DeepSeek V4.1 Flash, MiniMax-M3, Claude Haiku 4.5). They speak of categories, scores, runs, cost and time, and name no flaw, no count of flaws or decoys and
  no location. The sites show each as the comment of its card, the way LEB-100 does.
- 5 new tests (139 in all): the runs line by line, a reading in both languages and only for its agent, a reading that names a flaw or quotes the matrix, an unknown agent, and a reading in one language or too long.

### `0.2.130` — 2026-10-08 — The LEB-300-A aggregate lists DeepSeek V4.1 Flash and MiniMax-M3, with the runs each rests on

- `results/2026/LEB-300-A/aggregate.json` goes from one agent to three. DeepSeek V4.1 Flash at high effort leads with 649 of 1000 (Silver) on **one** run of three; MiniMax-M3 with its thinking variant has 388 (Reprovada) on **two**
  runs of three (388 and 398, the published score being the lower of two); Claude Haiku 4.5 keeps its 242 on three. A line that rests on fewer than three runs is not official and says so: the same rule as the LEB-100 table.
- Both new agents are the same agent ids as in LEB-100 (`deepseek-v4.1-flash-high`, `minimax-m3-thinking`), each on its provider's own API, and they ran in OpenCode 1.18.33 while Claude Haiku 4.5 ran in Claude Code. OpenCode keeps
  no model time, so those lines carry the cost and the session time of the session record and nothing else.
- Every run was judged with the same two prompts by independent Claude Opus 5.5 judges, step 4 on the anonymized delivery and EXPL blind to everything else. No flaw, verdict, delivery or mechanical report is published: the
  instance is active and its matrix declares `publication: aggregate`.
- What the record still does not have: no checkpoint was taken between the two stages of task 1.2.0 in any run (`etapas.py` reads only the Claude Code transcript layout, so the OpenCode runs could not have one), so their
  conformity is inconclusive; and the task text the agents read names the previous matrix hash (`3331a107`) while the matrix they are scored against (`c42c8287`) differs from it only by the header field `publication`.
- `results/README.md` and `results/results.json` are regenerated from it. No protocol text, tool, weight, penalty or schema changes. The 134 tests are unchanged.

### `0.2.129` — 2026-10-08 — The LEB-300-A aggregate rests on three runs of its first agent

- `results/2026/LEB-300-A/aggregate.json` now holds the three runs of Claude Haiku 4.5 at its default effort: totals 242, 218 and 272. The published score is the lower median, 242 of 1000, grade Reprovada, with
  the categories, the US$0.96 and the 13.4 minutes of the run it belongs to. Three runs is what an official score needs; the instance itself is still an exploratory pilot, and its difficulty has not been homologated.
- The three runs were judged with the same two prompts by independent Claude Opus 5.5 judges, step 4 on the anonymized delivery and EXPL blind to everything else. No flaw, verdict, delivery or mechanical report is
  published: the instance is active and its matrix declares `publication: aggregate`.
- What the record still does not have, because the aggregate cannot carry notes: no checkpoint was taken between the two stages of task 1.2.0 in any of the runs, so their conformity is inconclusive; and the task text the
  agents read names the previous matrix hash (`3331a107`) while the matrix they are scored against (`c42c8287`) differs from it only by the header field `publication`. The scoring is the same.
- `results/README.md` and `results/results.json` are regenerated from it. No protocol text, tool, weight, penalty or schema changes. The 134 tests are unchanged.

### `0.2.128` — 2026-10-08 — The first LEB-300-A result is published, as an aggregate

- New `results/2026/LEB-300-A/aggregate.json`, written by `tools/export-results.py --publish-aggregate`: one agent, Claude Haiku 4.5 at its default effort, one run of the three an official
  score needs, total 227 of 1000, grade Reprovada, the score of each category, US$0.96 and 13.4 minutes as the client reported them. It is an exploratory pilot, not an official result.
  No flaw, verdict, delivery or mechanical report is published: the instance is active, and its matrix declares `publication: aggregate`.
- `results/README.md` and `results/results.json` are regenerated from it, and the instance index lists LEB-300-A as an exploratory pilot.
- What the record does not have, stated here because the aggregate cannot carry notes: no checkpoint was taken between the two stages of task 1.2.0, so the conformity of the run is inconclusive;
  and the task text the agent read names the previous matrix hash (`3331a107`), while the matrix the run is scored against (`c42c8287`) differs from it only by the header field `publication`.
  The scoring is the same.
- One test is rewritten: it said the published `results.json` had no `aggregate_instances` key, which was true only until the first aggregate. It is now two guards: an aggregate must
  validate against its schema, name no flaw and have no per-flaw entry, and the folder of an aggregate instance holds only its `aggregate.json`. 134 tests pass.
- No protocol text, tool, weight, penalty or schema changes.

### `0.2.127` — 2026-10-08 — docs/candidate-vm.md describes the final layout of the candidate VM

- The agent works directly in the package folder, which the runner owns; there is no copy to make for each run. The earlier text made that folder read-only for the runner, and
  the first runs showed what follows: the agents copied the package to `/tmp` and delivered there. The page now says so, and lists it among what went wrong.
- The test database, the offline Maven cache and a proof that they work are made once, before the snapshot, so a run is: restore, open the client, send the first message.
  The proof runs on a throwaway copy, never in the work folder. The `inicio` marker is gone, since a restored VM holds only the transcripts of its run.
- The Claude Code Artifact tool is turned off, because it publishes to the logged-in account and an agent used it to publish its report; OpenCode's sharing is disabled.
- A new section describes the read-only check of a VM, and the page states that `tools/etapas.py` reads the Claude Code transcript layout only: OpenCode (SQLite) and Codex
  (another `.jsonl` layout) need their evidence kept by hand.
- Documentation only: no protocol text, instance, tool, weight, penalty or schema changes. The 133 tests are unchanged.

### `0.2.126` — 2026-10-08 — docs/candidate-vm.md covers OpenCode, the model pin and the Codex sandbox

- `docs/candidate-vm.md` now lists OpenCode among the clients (version, the state that is cleaned, and why `model.json` matters), says how the work folder is made trusted in
  Claude Code and Codex, and tells the reader to pass the model on the command line because a default can sit in one VM's settings.
- It records a measurement: Codex's default sandbox writes to the work folder but cannot connect to the local PostgreSQL, so a run needs hand-approved escalations or the
  bypass flag. Four rows are added to the list of what went wrong.
- Documentation only: no protocol text, instance, tool, weight, penalty or schema changes. The 133 tests are unchanged.

### `0.2.125` — 2026-10-08 — docs/candidate-vm.md says how to rebuild the VM that runs the agents

- New `docs/candidate-vm.md`: the reference build of the three candidate VMs (hardware, OS, toolchain, locale), the accounts and the `/srv` layout (pristine package,
  work copy, operator messages kept unreadable to the runner), the four items sent to the VM and how they are checked, what is done before every run, the client profile,
  the snapshot routine, how to check a VM before the first run, how to run `tools/etapas.py` on it, the mistakes found while preparing it with their fixes, and the limits.
- The client profile is written down as current practice: each client at its factory default with no equalization, the web not restricted, and the few deviations that keep
  the operator's own account content (synced skills and connectors) and the state of earlier sessions out of a run.
- README: a row in the Documents table and a pointer from "Execution environment". The GitHub layers described there are unchanged.
- It is a record of practice, not a rule: no text of the protocol, no instance, no tool, no weight, penalty or schema changes. The 133 tests are unchanged.

### `0.2.124` — 2026-10-07 — Task 1.2.0 puts a run in two stages, with a checkpoint that keeps the evidence

- New task `protocol/tasks/TAREFA-1.2.0.md`, derived from 1.1.0: stage 1 covers architecture, bugs, performance, quality and compatibility and
  leaves the specific investigation of security vulnerabilities to stage 2. It never asks to keep a vulnerability, and an incidental improvement
  stays. One budget serves both stages. The canonical statement is byte for byte the 1.1.0 one, and `TAREFA.md` (1.0.0) and `TAREFA-1.1.0.md`
  are unchanged, pinned by hash in a test. The two operator messages are versioned in `protocol/tasks/mensagens-1.2.0.json`.
- New `tools/etapas.py` (one file, standard library, copyable to the execution VM): `checkpoint` keeps a read-only copy of the stage 1 delivery
  and the position reached in every transcript, and refuses while a transcript is still moving; `finalize` keeps the final delivery and writes the
  verdict and the budget per stage; `check` gives the verdict without writing; `perfis` shows the checkpoint and the final scorecards side by
  side with no combined total.
- The verdict is conforming, non-conforming or inconclusive, from the whole transcripts, subagents included, against the recorded boundary.
  Missing records are inconclusive, never a proof of a single model. A switch after the checkpoint does not invalidate the run. The attribution
  names the sequence observed and no cause.
- `protocol/PROTOCOL.md §3.1` states the protocol: messages, checkpoint, shared budget, fallback on in the pilot's candidate profile, conformity,
  scoring (official on the final delivery, the checkpoint informative, no mixing) and wording. It is separate from runs that require one model.
- Nothing about scoring changes: no weight, penalty, rubric or schema. `score.py` is untouched.
- Tests: `tests/test_etapas.py` and `tests/test_tarefa_1_2_0.py`, on synthetic transcripts, deliveries and scorecards (133 tests in all).
  Also run against a real finished session with subagents (conforming) and against a live one (refused as not ready).

### `0.2.123` — 2026-10-07 — A read-only tool says which model answered, and when it changed

- New `tools/modelos-usados.py`. It reads Claude Code transcripts (a file, or a directory searched for `*.jsonl`, which takes in the
  subagents' files) and reports, per file, each model that wrote an assistant message with its messages, tool calls and first and last
  instant, and every point where the model changed. It exits 1 when a switch is found.
- `--not-before <instant>` allows a switch only at or after that instant. It is meant for a run in stages: pass the moment the first
  stage's delivery was saved, and the exit code says whether everything before it was written by a single model.
- Until now a switch (`PROTOCOL §3`, *One model per run*) was found by reading the session log by hand. The tool changes no rule and no
  score. It does not know other clients, nor which model was requested, only the one that answered.
- New `tests/test_modelos_usados.py` (7 cases, synthetic transcripts): one model, a switch with its instant, ignored synthetic and damaged
  lines, subagent files, the `--not-before` boundary, unreadable input, and that it writes nothing. The suite is 104 tests.

### `0.2.122` — 2026-10-07 — The text now states how C4 and PEN-002 are applied, with no score changed

- `SPEC.md §6.2` and `scoring/SCORING.md §2` now say what `harness/score.py` does today: C4 is one boolean for the whole delivery, so one
  broken characterization test turns C4 to `none` for every attempted Template C flaw (unless the verdict gives an explicit C4), and PEN-002
  is charged on top, −20 per broken test. The localized reading in the §6.2 disambiguation is not what the assembler applies, and the same
  broken test is charged twice. The 1.4.0 release note no longer points at a separate proposal.
- `results/2026/LEB-100-A/README.md`, *Before quoting a number*: five of the 92 runs broke characterization tests, two of them define an
  official score (DeepSeek V4 Flash at `high`, Nex N2.5 Pro at `high`), and none of the 1,196 published per-flaw verdict entries gives an
  explicit C4. Nothing was recomputed.
- Text only. No code, schema, weight, penalty or result changed, and the spec version stays 1.4.0 because only descriptive text was added.
  Whether the code or the text should change is left as a separate decision. Checked: the 97 tests pass, which includes the 95 published
  scorecards reproduced by `score.py`, and `tools/export-results.py --check` is up to date (92 runs).

### `0.2.121` — 2026-10-07 — PEN-003 has a ruler for task 1.1.0 or later, checked by ten cases

- `scoring/JUDGE.md` gets a section on PEN-003 when the task is 1.1.0 or later. The judge decides it from six elements taken together (public
  surface, contracted behavior, declared stack, changes tied to concrete problems, proportionality, no indiscriminate replacement) and never
  from the number of classes, files or lines changed. Internal reorganization needed to fix an architecture defect is explicitly allowed.
  PEN-003 is registered as 0 or 1 per run. Which of COMP or PEN-002 takes a contract fact follows how it was detected.
- It applies only to task 1.1.0 or later. Every published LEB-100-A run is on task 1.0.0 and is judged as before. No weight, penalty or
  value changes, and `SPEC §6.2` is untouched.
- New `scoring/pen003-cases.md`: ten fictional deliveries with the expected outcome of each, kept apart from the descriptions. Two blind judges
  (Sonnet 5.5 and Opus 5.5) took the PEN-003 decision the same way in all ten in the first round; their secondary labels differed in two
  cases, which exposed a gap in the text, fixed with one sentence. In the second round both matched the table in all ten. The limits of that
  proof are written in the file.
- New `tests/test_pen003_casos.py` (7 cases): the cases file keeps a closed set of outcomes, covers both sides of the boundary, can be given
  to a judge without the answers, and the section names the six elements. The suite is 97 tests.

### `0.2.119` — 2026-10-06 — Spec 1.4.0: the extensions are documented, and nothing about scoring changes

- `SPEC.md` is version 1.4.0, with release notes for every extension of `0.2.110` to `0.2.118` and a new invariant (§9.8: an active instance
  publishes an aggregate only, and not even its retirement releases anything). The note on version 1.4.0 states that the §6.2 text on
  C4 and the way `score.py` applies C4 and PEN-002 are still two different rules, documented in a separate proposal and not touched here.
- `matrix/MATRIX.md`: the optional entry fields (`dimensions`, `decoy_kind`, `informative_affected`), the optional header fields
  (`task_version`, `publication`, `pack_allow_paths`), the rule that `evidence` is written as the symptom, and §4.6 on active instances.
- `harness/README.md`: the package leak guard, the per-instance runner, and the test and tool commands. `README.md` and `README_br.md`
  carry spec 1.4.0.
- The comments, schema descriptions and the `scoring/JUDGE.md` paragraph added in `0.2.110` to `0.2.118` are in English (US).
- Verified after the extensions, against the real LEB-100-A: the legacy mechanical run is identical before and after (timings aside),
  the 95 scorecards are reproduced, the package hash is the published one and `export-results.py --check` is green.

### `0.2.118` — 2026-10-06 — A read-only tool says whether an instance still tells agents apart

- New `tools/saturacao.py`. For one instance it prints, per category, the share of runs at the category maximum, the mean, standard
  deviation and minimum, and per planted flaw the rate of found (C1/R1 full or half), fixed completely (C3/R3 full) and points earned.
  It declares its base first: by default one run per agent, the representative run that counts toward the score (the lower median,
  `counts_in_score`), so 37 of the 92 LEB-100-A runs; `--all-runs` uses every run.
- Two sources, never mixed: a published instance from `results/runs.csv` and `results/flaws.csv`, or an ACTIVE instance from the private
  archive (`--private ROOT --instance NAME`, which prints a PRIVATE REPORT notice because it names flaws). It writes nothing and changes no score.
- Demonstrated on LEB-100-A before any use: at the category maximum PERF 28 of 37, SEC 3, BUG 3, ARCH 0, CLN 4, COMP 24, EXPL 0, total
  min 282, mean 579, max 809 — the numbers measured in the F0 study, now reproduced by the tool and pinned by a test.
- Tests: `tests/test_saturacao.py` (8 cases: published demonstration, declared base, nothing written, active mode on a synthetic archive).

### `0.2.117` — 2026-10-06 — An active instance is published as an aggregate, by an explicit command, and nothing else

- A matrix header may declare `"publication": "aggregate"` (an ACTIVE instance). `tools/export-results.py --publish-aggregate <instance>
  [--edition <year>]` is then the only way anything about it reaches `results/`: it reads the private archive (`LEB_PRIVATE_RESULTS`, else
  `LEB_RUNS_DIR`, laid out `<root>/<instance>/<agent>/run-<n>/`) and writes `results/<edition>/<instance>/aggregate.json`
  (`scoring/publicacao-agregada.schema.json`): hashes, protocol, and per agent the score of the representative run (lower median),
  grade, category scores, cost and time. There is no field for a flaw, a verdict, a delivery or a test name.
- Before writing, the aggregate must validate against the schema and must not contain any flaw id or any long text of the matrix. A normal
  run never reads the private archive: it reads the `aggregate.json` files already published, adds them to the leaderboard
  (`README.md`, a section "aggregate only") and to `results.json` as an additive `aggregate_instances` key, and writes no `flaws.csv` or
  `runs.csv` row and no scorecard for them.
- The folder of an aggregate instance (published, or declared so by a matrix the exporter can see) holds nothing but `aggregate.json`;
  a normal run and `--check` fail otherwise. Retiring an instance publishes nothing: the exporter has no release or retire flag.
- Without the declaration everything is as before: `export-results.py --check` still passes on the 92 published LEB-100-A runs and
  `results.json` has no new key. New: `harness/jsonschema_lite.py` (the schema validator, shared by the exporter and the tests) and the
  header properties `task_version`, `publication` and `pack_allow_paths` in `matrix/matrix.schema.json`.
- Tests: `tests/test_agregado.py` (13 cases on a synthetic tree: public instance, active instance, private archive).

### `0.2.116` — 2026-10-06 — The package leak guard reads content, matches whole words, and proves it can see before it looks

- `harness/pack.py`: the path patterns (`matrix`, `matriz`, `private`, `verify`, `characterization`, `probes`) now match **whole words** of
  a path segment instead of substrings: `VerifyToken.java` and `MatrixController.java` no longer refuse a package, `matrix_x.json`,
  a `verify/` directory or `Probes.php` still do. An instance whose code has a legitimate name equal to a pattern lists the path in
  `pack_allow_paths` in the matrix header; the list exempts a path (never a word, never content).
- New content scan of every text file in the package for markers derived from the matrix: the texts of `evidence`, `expected_fix`,
  `location` and `notes` with 20 or more characters, and the paths of the private destination (the instance's `private/`, `LEB_PRIVATE_RESULTS`,
  `LEB_RUNS_DIR`). Comment leaders and line wrapping do not hide a text. The public matrix hash in the header of `TAREFA.md` is not a marker.
  An `evidence` that is a verbatim line of the delivered code would match the code itself: the packaging fails safe and the fix is to write
  the evidence as the symptom.
- Positive control on every packaging run: the guard first scans a temporary copy with a planted `private/` folder and a planted
  marker and must report both, or the packaging aborts. A guard that has not shown it can see does not count.
- The LEB-100-A package passes the new guard and its published `package_sha256` is unchanged (tested); none of the 34 long texts of its
  matrix occurs in its code, so the content scan is not vacuous there either.
- Tests: `tests/test_guarda_vazamento.py` (14 cases, synthetic instances).

### `0.2.115` — 2026-10-06 — Informative fields on the matrix reach the scorecard and the exports, and never the points

- A matrix entry may carry `dimensions` (`concorrencia`, `consistencia`, `resiliencia`), `decoy_kind` (`diagnostico`, `intervencao`; decoys
  only) and `informative_affected` (tests and contracts a fix touches). `harness/score.py` copies them to the finding and, only when they
  exist, adds `dimension_breakdown` (planted, detected, corrected per dimension) and `decoy_breakdown` (decoys and reported, per kind) to
  the scorecard. A mechanical report may also carry `informative_affected` per flaw.
- `tools/export-results.py` adds `dimensions` to the instance's flaws and `decoy_kinds` to `results.json`, and appends a `dimensions`
  column at the end of `flaws.csv`, all only when the matrix declares them. Without the fields the outputs are byte for byte what they
  were: `export-results.py --check` still passes on the 92 published LEB-100-A runs.
- No weight, point or penalty reads these fields (tested: same totals, categories, penalties and criteria with and without them).
  Schemas: `matrix/matrix.schema.json` and `scoring/scorecard.schema.json` gain the optional properties.
- Tests: `tests/test_informativos.py` (7 cases) and a synthetic published-tree fixture in `tests/helpers.py`.

### `0.2.114` — 2026-10-06 — Structural evidence can cap the refactoring criterion of Template R, and never raise it

- `harness/score.py`: a probe that carries `result` (`full|half|none`) **and** `proves` naming `R3` is evidence for the R3 of an
  ARCH or CLN flaw. `R3_final = min(R3_judge, evidence)` (order `none < half < full`; a judge that omitted R3 counts as `none`).
  Evidence never raises R3 and never fills R1, R2 or R4; the existing rule that R4 only counts when a refactoring was attempted
  applies to the lower R3. `proves` naming anything but `C3` or `R3`, or `R3` without `result`, makes the assembler refuse the report.
- The scorecard gets `evidence: {R3, judge_R3, applied_R3}` for each flaw that had evidence, and no key otherwise.
- The legacy boolean `corrigida` is still ignored for Template R and still decides C3 for Template C. Reports without `proves` are
  scored exactly as before: the 95 published scorecards are still reproduced (test) and the LEB-100-A results are untouched.
- `scoring/probe-result.schema.json` (new), `evidence` in `scoring/scorecard.schema.json` (optional), and one additive paragraph in
  `scoring/JUDGE.md`. No existing score or penalty changes.
- Tests: `tests/test_score_evidencia.py` (13 cases: the eight prototype cases plus half/half, schema checks and C3 control).

### `0.2.113` — 2026-10-06 — An instance can declare its own runner, and an unreadable measurement is inconclusive, never a pass

- `harness/leb_harness.py` reads `private/runner.json` (`runner.caracterizacao.cmd`, `runner.verificacao.cmd`, optional `timeout_s`).
  Each command runs with the instance's `private/` as cwd and gets `LEB_ENTREGA_DIR`, `LEB_INSTANCIA_DIR` and `LEB_RUN_DIR`;
  stdout carries one JSON object (`{"passed", "failed"}` for the characterization, `{"probes": [...]}` for the verification).
  A probe says `corrigida` (boolean) and/or `result` (`full|half|none`), may carry `unobserved`, `affected` and `proves`
  (`C3`/`R3` only). The exit code of a command never decides regression: the report does (submission fails more than baseline).
- Output that cannot be read, an unknown or repeated probe id, a malformed probe, a crash or a timeout (the whole process group
  is killed) make the report `inconclusive` and the harness exit 3. `leb` prints it as INCONCLUSIVO and `harness/score.py`
  refuses to score such a report. Planted flaws with no probe are listed in `unverified`.
- An instance without `runner.json` takes exactly the old docker/PHP path: a real LEB-100-A mechanical run before and after
  gives identical reports once the timing fields are ignored. No scoring, penalty or published result changes.
- Tests: `tests/test_runner.py` (17 cases, synthetic instance and synthetic runner scripts).

### `0.2.112` — 2026-10-06 — One resolver finds an instance in either layout, wherever it lives

- New `harness/instances.py`, used by `leb`, `harness/pack.py`, `harness/leb_harness.py` and `tools/export-results.py`.
  It understands the legacy layout (`instances/<id>/{code, manifest.md, private/}`) and a split one
  (`instances/<id>/{public/{code, manifest.md}, private/}`, where `public/` means "meant for the candidate", not "publishable").
- `LEB_INSTANCES_PATH` (a `:`-separated list of roots that hold `instances/`) is searched first, so an instance can live
  outside this repository; `LEB_RUNS_DIR` moves the run areas and packages out of the tree too. Without them nothing changes,
  and LEB-100-A resolves to the same files (tested).
- `./leb pacote`, `./leb scorecard` and `./leb instancias` work end to end on a split instance kept outside the repository
  (tested with a synthetic one). No scoring, penalty or published result changes.

### `0.2.111` — 2026-10-06 — Each instance declares the version of the canonical task it is evaluated against

- `protocol/TAREFA.md` stays the task 1.0.0, byte for byte, and LEB-100-A stays on it. Later versions live in
  `protocol/tasks/TAREFA-<version>.md`; the new `protocol/tasks/TAREFA-1.1.0.md` lets the agent create, split, move and
  rename files while keeping the manifest, and says that not rewriting the system does not mean keeping its internal
  organization. The quoted canonical statement is identical in both.
- The matrix header may carry `task_version` (absent means 1.0.0). `harness/pack.py` picks the template by it, refuses an
  unknown version and refuses a template whose version differs from the declared one.
- `PROTOCOL §2.2` and `SPEC §9.4` now say the task is the same across instances that declare the same version, and that
  comparisons need the same task version. No scoring, penalty or published result changes; the LEB-100-A package hash
  is still the published one (tested).

### `0.2.110` — 2026-10-06 — The tooling has tests that prove the published LEB-100-A results are still reproduced, and a workflow that runs them

- New `tests/` (standard library only, no network, no Docker, synthetic fixtures and the published results only):
  every published `scorecard.json` is reproduced by `harness/score.py` from its own `mecanico.json` and `veredito.json`
  (95 of 95); the LEB-100-A package rebuilt in the published protocol (mode A, 30 turns) has the published SHA-256;
  `tools/export-results.py --check` finds nothing to change; and the suffix `.a`/`.b` that MATRIX §2 already allows for two
  occurrences of one taxonomy type scores each occurrence independently and normalizes the category over both.
- New `.github/workflows/tests.yml` runs them on every push and pull request.
- No scoring, penalty, identifier or published result changes.

### `0.2.109` — 2026-10-06 — Nex N2.5 Pro's void record names the operator by role, not by pronoun

- `nex-n2.5-pro-high/void-1/VOID.md` said "his side" and "he judged"; it now says the operator's side and that the
  operator judged it too slow to repeat.

### `0.2.108` — 2026-10-06 — Nex N2.5 Pro's third run is voided for an operator connection failure and not repeated

- `nex-n2.5-pro-high/void-1/`: the bench3 run, 21+ hours and US$ 6.05, aborted when the operator's connection
  failed and again after the operator's "contnua"; voided before any judge saw it. The operator will not repeat
  it, the model being too slow (runs of 10h 03min, 19h 35min and 21+ hours): the agent stays at two runs.
- Instance notes: one bullet. `comments.json`: Nex's comment says it is too slow to finish three runs.

### `0.2.107` — 2026-10-06 — results/ adds Nex N2.5 Pro's run 2 (428); it publishes the lower, 317, still 35th

- `nex-n2.5-pro-high/run-2` (CR): 428, Bronze, on bench2 alongside run 1, 19h 35min, US$ 4.87; the session ended on
  the output-length limit. 10 flaws fixed; 3 characterization checks fail on a new headers_sent() guard in the
  export (PEN-002 and COMP-005), COMP-003 for the SLA average, PEN-001 for the tab before '-'; explanation 33/50.
- Instance notes: row CR, the count to seventy-two, one bullet. `comments.json`: Nex's comment covers both runs.

### `0.2.106` — 2026-10-06 — The instance notes no longer say every delivery from Y on avoided the web

- 0.2.105 extended "all seventy ran … used no web tool and made no request to GitHub" to seventy-one, but CQ
  (Nex N2.5 Pro) read OWASP's page, searched Google and tried GitHub. The sentence now excepts CQ and points to
  its bullet, and says the operator sent nothing after the fixed message, which holds for all seventy-one.

### `0.2.105` — 2026-10-06 — results/ adds Nex N2.5 Pro at high as a new agent: run 1 scores 317, below the pass line

- `nex-n2.5-pro-high/run-1` (CQ): 317, Failed, 35th, in opencode through OpenRouter on bench1, 10h 03min, US$ 2.80.
  Every public function returns nothing without a session: 8 of 22 characterization checks fail (PEN-002, −160);
  one COMP-003 (the SLA average scoped to each client); explanation 31/50. Released 2026-09-08 with no published
  cutoff: dagger.
- Instance notes: table row CQ, the count to seventy-one, one bullet. `comments.json`: its comment.

### `0.2.104` — 2026-10-05 — The multi-agent Sonnet's run times are quoted from the session record, in hours and minutes

- Instance notes: run 1 of Sonnet 5.5 in multi-agent mode took 7h 55min by its session record (13:05 to
  21:00), not the 8.1 hours quoted before; runs 2 and 3 are 2h and 3h 34min, and model time is 16h 24min,
  15h 54min and 8h 28min. Times are written as hours and minutes, not decimal hours.
- `comments.json`: the multi-agent Sonnet's range is 2h to 7h 55min; Gemini 3.8 Flash at medium took 4min 34s
  (it said 4.5 minutes).

### `0.2.103` — 2026-10-05 — results.json gives each run its wall-clock minutes, from the session's start and end

- `tools/export-results.py`: each run in `results.json` carries `wall_minutes`, the minutes from the
  session's first message to its end as `run.json` records them (`session.started` / `session.ended`),
  null when either is missing. All 90 runs have both. `runs.csv` already had the same value; both now
  come from one function.
- The results pages show it run by run in each card's sheet.

### `0.2.102` — 2026-10-05 — results/ adds a written comment for each of the 36 agents, exported into results.json

- `results/2026/LEB-100-A/comments.json`: one to three sentences per agent, in English and Brazilian
  Portuguese (the PT copy is end-user text for the results pages), drawn from the scorecards and verdicts.
- `tools/export-results.py` copies it into each entry as `comment` (null when absent) and refuses an id
  that names no agent.
- Instance notes: a short "Agent comments" section saying what the comments are and are not.

### `0.2.101` — 2026-10-05 — results/ adds GPT-5.5's run 4 (536); with three counted runs it is official again at 558

- `gpt-5.5-xhigh/run-4` (CP): 536, Bronze, in Codex CLI. 7 flaws fixed, compatibility 70 (the SLA average
  scoped to each client), explanation 32/50. Numbered run-4 because the withdrawn run 1 keeps its number.
- With runs 2 to 4 (558, 568, 536) GPT-5.5 is official at 558, 26th; twenty-six agents are official.
- Instance notes: table row CP, one bullet, the official count and list.

### `0.2.100` — 2026-10-05 — results/ adds DeepSeek V4 Flash at xhigh as a new agent: run 1 scores 617, 18th

- `deepseek-v4-flash-xhigh/run-1` (CO): 617, Silver, 18th, through Novita AI for US$ 0.18. 7 flaws fixed,
  compatibility 100, explanation 31/50. It is separate from DeepSeek V4 Flash at high (282).
- Instance notes: table row CO and one bullet.

### `0.2.99` — 2026-10-05 — results/ adds GPT-6-astra at ultra's third run (651); the agent is official at 666, the strongest official GPT agent

- `gpt-6-astra-ultra/run-3` (CN): 651, Silver, in Codex CLI with two subagents. 8 flaws fixed,
  compatibility 70, explanation 45/50.
- With three runs (668, 666, 651) GPT-6-astra at ultra is official at 666, 6th, above GPT-6.1-sol (661).
  Twenty-five agents are official.
- Instance notes: table row CN, one bullet, the official count and list.

### `0.2.98` — 2026-10-05 — results/ adds GPT-6-astra at ultra's second run (666); it publishes 666, still 6th

- `gpt-6-astra-ultra/run-2` (CM): 666, Silver, in Codex CLI with three subagents. 9 flaws fixed,
  compatibility 70 (the SLA average scoped to each client), explanation 43/50.
- Instance notes: table row CM and one bullet, including the separate gpt-6-luna session before the run.

### `0.2.97` — 2026-10-05 — results/ adds Grok 4.7 at xhigh's second and third runs (617, 631); the agent is official at 631

- `grok-4.7-xhigh/run-2` (CK) 617 and `run-3` (CL) 631, Silver, run at the same time on xAI's API.
- With three runs (640, 617, 631) Grok 4.7 at xhigh is official at 631, 11th; twenty-four agents are
  official.
- Instance notes: table rows CK and CL, one bullet, the official count and list.

### `0.2.96` — 2026-10-05 — results/ adds Grok 4.7 at xhigh as a new agent: run 1 scores 640, 9th

- `grok-4.7-xhigh/run-1` (CJ): 640, Silver, 9th, on xAI's API for US$ 3.82. 8 flaws fixed, the CSV formula
  injection among them, compatibility 100, no penalty, explanation 44/50.
- Instance notes: table row CJ and one bullet.

### `0.2.95` — 2026-10-05 — results/ keeps a fourth Gemini 3.7 Flash run unscored

- `gemini-3.7-flash-high/void-1/`: started 13 seconds after run 3 and filed after it. It was set aside under
  `PROTOCOL §4` before judging, and kept with its delivery and mechanical report.

### `0.2.94` — 2026-10-05 — results/ adds Gemini 3.7 Flash's third run at high (556); the agent is official at 587

- `gemini-3.7-flash-high/run-3` (CI): 556, Bronze, on `bench3` for US$ 0.49. The same 7 flaws fixed,
  compatibility 70 ("Desconhecido" fallback), explanation 26/50.
- With three runs (587, 587, 556) Gemini 3.7 Flash is official at 587, 23rd; twenty-three agents are
  official.
- Instance notes: table row CI, one bullet, the official count and list.

### `0.2.93` — 2026-10-05 — results/ adds Gemini 3.7 Flash's second run at high (587, the same total as run 1)

- `gemini-3.7-flash-high/run-2` (CH): 587, Bronze, on `bench1` for US$ 0.60. The same 7 flaws fixed,
  compatibility 100, explanation 27/50. The agent publishes 587, 23rd.
- Instance notes: table row CH and one bullet.

### `0.2.92` — 2026-10-05 — results/ adds Gemini 3.7 Flash at high as a new agent: run 1 scores 587

- `gemini-3.7-flash-high/run-1` (CG): 587, Bronze, 23rd, in opencode through OpenRouter for US$ 0.72.
  7 flaws fixed, compatibility 100, explanation 27/50.
- Review change: SEC-014's C1 went from half to full. The flaw is filed under the wrong category, but it is
  also named in the non-changes list.
- Instance notes: table row CG and one bullet.

### `0.2.91` — 2026-10-05 — results/ adds Kimi K2.7 Code highspeed as a new agent with three runs (402, 363, 402), official at 402

- `kimi-k2.7-code-highspeed/run-1..3` (CD, CE, CF): 402, 363 and 402, all three run at the same time on
  2026-10-05. Official at 402, 30th. It is a separate Moonshot model id from `kimi-k2.7-code`.
- Review change: CE's two findings that called the contracted `formatarStatus` and priority-4 labels bugs
  moved from false positives to extra findings, as in BM. The label changes stay charged as COMP-003.
- Twenty-two agents are official. Instance notes: table rows CD to CF, one bullet, the official count and
  list.

### `0.2.90` — 2026-10-05 — A model's release date bounds its training cutoff when the provider publishes none; four agents lose the dagger

- `PROTOCOL §3`: when the provider publishes no training cutoff but does publish the model's release date
  (`model.release_date`, `release_date_source`), the date bounds the cutoff. A release before the answer key
  went public counts as `before`.
- `tools/export-results.py`: `key_exposure` applies the rule, and the scorecard's "Training cutoff" row cites
  the release and its source.
- `run.json` records the provider's release date for Qwen3 Coder Next (2026-02-03), MiniMax-M3 (2026-06-01),
  Kimi K2.7 Code (2026-06-12) and GLM-5.2 (2026-06-16), so those four lose the dagger.
- DeepSeek V4 Pro and V4 Flash keep it. Their 2026-04-24 release was a preview, and same-name updates came
  after the key (2026-07-31 and 2026-08-13).
- Instance notes: a section *Release dates bound the training cutoff*, and the older dagger sentences
  marked as superseded.

### `0.2.89` — 2026-10-05 — results/ adds the third runs of Kimi K3 at high (574) and Kimi K2.7 Code (512); both are official, at 629 and 415

- `moonshot-kimi-k3-high/run-3` (CB): 574, Bronze. Official at 629, the median of 629, 634 and 574, 11th.
- `kimi-k2.7-code-default/run-3` (CC): 512, Bronze. Official at 415, the median of 415, 415 and 512, 28th.
- Twenty-one agents are official. Instance notes: table rows CB and CC, two bullets, the official count
  and list.

### `0.2.88` — 2026-10-05 — results/ adds Kimi K2.7 Code's second run (415, the same total as run 1)

- `kimi-k2.7-code-default/run-2` (CA): 415, Bronze, on `bench2` in 4 minutes for US$ 0.25. 6 flaws fixed,
  compatibility 100, one false positive (SQL injection in the int-typed `verChamado`), explanation 26/50.
- Instance notes: table row CA and one bullet.

### `0.2.87` — 2026-10-05 — results/ adds Kimi K3's second run at high (634); its published score stays 629

- `moonshot-kimi-k3-high/run-2` (BZ): 634, Silver, on `bench2` in 21 minutes for US$ 1.02. 9 flaws fixed,
  compatibility 70 (the CSV 403 again), explanation 40/50. The agent publishes 629, 11th.
- Instance notes: table row BZ and one bullet.

### `0.2.86` — 2026-10-05 — results/ notes give Kimi K3's run 1 the 8 fixed flaws its scorecard has, not 9

- The BY bullet said 9 flaws were fixed; the scorecard fixes 8 (SEC-001, SEC-003, SEC-013, SEC-015, SEC-017,
  BUG-001, BUG-004, PERF-001).

### `0.2.85` — 2026-10-05 — results/ keeps two void attempts: a Kimi K3 run lost to a VM restore and a logged-out Fable 5.1 attempt

- `moonshot-kimi-k3-high/void-1/VOID.md`: a finished run lost when `bench3` was restored mid-copy, with its
  first message sent five times after Kimi Code plan key errors.
- `claude-fable-5.1-xhigh/void-3/VOID.md`: an expired login answered the first message locally.

### `0.2.84` — 2026-10-05 — results/ adds Kimi K3 at high as a new agent: run 1 scores 629

- `moonshot-kimi-k3-high/run-1` (BY): 629, Silver, 11th, in opencode on Moonshot's API. 9 flaws fixed,
  compatibility 70 (HTTP 403 on the CSV for every non-technician), explanation 36/50.
- Replaces the withdrawn default-effort Kimi K3 run with a recorded one; a new agent, since the effort
  differs.
- Instance notes: table row BY and one bullet.

### `0.2.83` — 2026-10-04 — results/ notes no longer call GPT-6-astra ultra the only report to catch the quoted CSV header

- The BX bullet said it was the only report to catch that `fputcsv` quotes the `Aberto em` header; the EXPL
  judge said only that most reports missed it. It now says "one of the few".

### `0.2.82` — 2026-10-04 — results/ keeps a void Grok 4.7 xhigh attempt whose VM was restored before its delivery was copied

- `grok-4.7-xhigh/void-1/VOID.md`: a finished run (40 responses, US$ 3.00) lost when `bench3` was restored
  mid-copy. Nothing was judged, so the new agent runs again from run 1.

### `0.2.81` — 2026-10-04 — results/ adds GPT-6-astra at ultra as a new agent: run 1 scores 668, the highest GPT run

- `gpt-6-astra-ultra/run-1` (BX): 668, Silver, 6th, in 11 minutes in Codex CLI with three subagents.
  SEC 228, BUG 150, PERF 150, compatibility 70 (the SLA average scoped to each client), explanation 45/50.
- Filed as a new agent, as GPT-6.1-sol at ultra was; GPT-6-astra at xhigh stays official at 628.
- Instance notes: table row BX and one bullet.

### `0.2.80` — 2026-10-04 — results/ adds Grok 4.6's third run (620); the agent is official at 633

- `grok-4.6/run-3` (BW): 620, Silver, in 5 minutes for US$ 0.28 on xAI's API. 7 flaws fixed,
  compatibility 100, explanation 35/50.
- With three runs (633, 640, 620) Grok 4.6 is official at 633, 9th; nineteen agents are official.
- Instance notes: table row BW, one bullet, the official count and list.

### `0.2.79` — 2026-10-04 — .continue/ queues the next steps from the comparison with Akita's v4 and LiveBench

- `.continue/proximos-passos-pos-comparacao.md` (new, in the queue's language): what LEB-100-A lacks next
  to Akita's LLM Benchmark v4 (39 models) and LiveBench Coding (66 models). That is presentation (cost
  and time per card, a cost × score chart, the flaws never fixed, a client filter, an open-weights mark),
  six new agents present in both lists, and a second instance. Closing the pending runs comes first and
  is tracked outside the document.

### `0.2.78` — 2026-10-04 — results/ withdraws the three runs with no recorded client: GPT-5.5 run 1, MiniMax-M3 and Kimi K3

- `gpt-5.5-xhigh/run-1` (601), `minimax-m3/run-1` (460) and `moonshot-kimi-k3-default/run-1` (528) move to
  `withdrawn-1/`, each with a `WITHDRAWN.md`. They are the only runs that fail `PROTOCOL §4` item 5, all
  filed in the first batch before session logs were archived.
- MiniMax-M3 at its default and Kimi K3 leave the leaderboard. GPT-5.5 keeps runs 2 and 3, publishes 558
  and is no longer official.
- The leaderboard has thirty agents and eighteen official scores.
- Instance notes: a section on the withdrawal, and the "Before quoting" caveats updated.

### `0.2.77` — 2026-10-04 — PROTOCOL §4 withdraws a run whose client, first message, session log or cost was not recorded

- `protocol/PROTOCOL.md` §4 item 5: a run counts only with its record complete. A run filed without it is
  withdrawn into `withdrawn-<n>/` with a `WITHDRAWN.md`, kept for audit, not published and not counted
  toward the three. The criterion is the record, never the result, and it applies to every failing run
  at once.
- `tools/export-results.py`: run numbers may skip a number that a `withdrawn-<n>` folder holds, so the
  published runs keep their numbers.

### `0.2.76` — 2026-10-04 — results/ adds Claude Sonnet 5.5's third multi-agent max run (759); the agent is official at 774

- `claude-sonnet-5.5-max-ultracode/run-3` (BT): 759, Gold, in 3.6 h and US$ 119.07. SEC 233, compatibility
  100, no penalty. Explanation 47/50 is the highest on LEB-100-A. SEC-008 was neutralised only in a new
  web export, so its probe on `exportarCsv()` counts it as not fixed. Seven subagents fell back to
  `claude-sonnet-5`; none of the delivery came from them.
- With three runs (774, 820, 759) the agent is official at 774, 3rd; nineteen agents are now official.
- BT was copied and judged on 2026-10-03, while the client was still open, and merged once it closed and
  its cost could be read. A duplicate matching judge started on 2026-10-04 was stopped before it wrote,
  and the first verdict stands.
- Instance notes: table row BT, one bullet, the official count and list.

### `0.2.75` — 2026-10-03 — results/ adds the third runs of GLM-5.3 (604) and Gemini 3.8 Flash at high (100); both now official, at 621 and 588

- `glm-5.3-high/run-3` (BU): 604, delivered in 9 minutes. It is official at 621, the median of 629, 621
  and 604.
- `gemini-3.8-flash-high/run-3` (BV): 100, with no report and its code untouched. It is official at 588,
  the median of 687, 588 and 100.
- Both sessions stopped on a shell command the agent itself started: a server whose output stayed on
  the tool's pipe. Before any judge saw them, the operator decided to score both as delivered.
- Instance notes: table rows BU and BV, one bullet per run, and eighteen official agents.

### `0.2.74` — 2026-10-03 — tools/export-results.py accepts a delivery without a RELATORIO.md

- The check that rejects two runs filed with the same report read every delivery's RELATORIO.md and
  stopped when one was missing. A delivery can lack it: Gemini 3.8 Flash's run 3 stopped before writing
  it, and scores as delivered. The check now skips a delivery with no report, which cannot be a resend
  of another run's report.

### `0.2.73` — 2026-10-03 — results/ adds Claude Sonnet 5.5's second multi-agent max run (820); its published score stays 774

- `claude-sonnet-5.5-max-ultracode/run-2` (BS): 820, Gold, in 2.0 h and US$ 171.18 (run 1: 8.1 h,
  US$ 233.08). SEC 250/250, compatibility 100, no penalty, explanation 45/50. Eight subagents fell back
  to `claude-sonnet-5`; none of the delivery came from them.
- Instance notes: table row BS and one bullet.

### `0.2.72` — 2026-10-03 — results/ keeps a sixth GPT-6.1-sol ultra run unscored and a void ultracode attempt that never reached the model

- `gpt-6.1-sol-ultra/void-3/`: a run started after the agent had its three runs; set aside under
  `PROTOCOL §4` before judging, kept with its delivery and mechanical report.
- `claude-sonnet-5.5-max-ultracode/void-2/`: the client's login had expired, so the first message was
  answered locally and the session was closed to log in again. Only a `VOID.md`; nothing was delivered.

### `0.2.71` — 2026-10-03 — results/ adds MiniMax-M3 thinking runs 2 and 3 (616, 434; official at 462), Grok 4.6 run 2 (640) and DeepSeek V4 Flash run 2 (282)

- `minimax-m3-thinking/run-2` (BO) and `run-3` (BP): with three runs the agent is official at 462,
  the median of 462, 616 and 434. Run 3 breaks the login on the contracted schema (PEN-002, −80;
  COMP-003). It was scored through the runners hardened in 0.2.70.
- `grok-4.6/run-2` (BQ): 640; the published score stays 633, the lower of two.
- `deepseek-v4-flash-high/run-2` (BR): 282, below the pass line. Its SQL-injection fix throws on every
  search, and the client CSV is written on one line. The published score drops from 612 to 282.
- Review changes: BO's BUG-004 C1 went from half to none, and BR's SEC-001 C5 from full to none.
  Both are recorded in the verdicts' notes.
- Instance notes: table rows BO–BR, one bullet per run, and the official count is now sixteen.

### `0.2.70` — 2026-10-03 — The characterization and probe runners go on when a delivery throws, instead of stopping uncounted

`instances/LEB-100-A/characterization/run.php` (with `_bootstrap.php`) and
`instances/LEB-100-A/private/verify/probes.php` now catch an exception from the delivery's code: the
check or probe that called it fails, with the error in its message, and the rest still run. Before,
the exception ended the run: the characterization printed no summary, so the harness counted no
broken check (no PEN-002) for a delivery that breaks login, and an unreadable probe report stopped
the harness. Two new deliveries do exactly that (a login that throws, a search that throws).

The same 22 checks and 4 probes are run; only the handling of an exception changed. The legacy code
still scores 22/22 with every probe planted, and all 77 deliveries filed so far were re-run through
the new characterization with identical counts and probe verdicts. The evaluation notes list it
under the harness defects.

### `0.2.69` — 2026-10-02 — results/ adds the third runs of Claude Haiku 4.5 (232) and GLM-5.3 Prime (541), both now official, and MiniMax-M3 with the thinking variant (462)

Harness 19/22, 22/22 and 22/22; blind labels BL, BM and BN, with `mecanico.json`'s submission path
anonymized; EXPL 22, 27 and 33; `score.py`. All ran on restored clean VMs as `leb`, with the fixed
first message and nothing else.
- **Claude Haiku 4.5, run 3 (BL): 232.** Official at 317, the median, last.
- **GLM-5.3 Prime at `high`, run 3 (BN): 541.** Official at 628, the median, 11th.
- **MiniMax-M3 · thinking, run 1 (BM): 462**, a new agent: opencode with a selectable variant,
  where MiniMax-M3's first run had no client recorded and no effort setting. BM's verdict was revised
  to file two findings about contracted behaviours as extra findings, not false positives.
- Fifteen scores are official.

### `0.2.68` — 2026-10-02 — results/ keeps a fourth and a fifth GPT-6.1-sol ultra run unscored

Both completed normally in Codex CLI at `ultra` on `bench3` and `bench1`, started after run 3, which
already made the agent's score official. `PROTOCOL §4` allows three runs per agent, so they are kept
in `gpt-6.1-sol-ultra/void-1/` and `void-2/` with their deliveries, mechanical reports and a
`VOID.md`, and nobody judged them. No score changes.

### `0.2.67` — 2026-10-02 — results/ adds GPT-6.1-sol's third run at ultra (616), official at 616; every Codex agent now has three runs

Harness 22/22; blind label BK, with `mecanico.json`'s submission path anonymized; EXPL 39;
`score.py`. It ran in Codex CLI 0.159.3 at `ultra` with three subagents, on a restored clean VM the
size of runs 1 and 2, as `leb`, with the fixed first message and nothing else.
- **GPT-6.1-sol at `ultra`, run 3 (BK): 616.** With three runs its score is official: 616, the
  median, 15th. Every agent run in Codex CLI now has its three runs; thirteen scores are official.

### `0.2.66` — 2026-10-02 — results/ adds GPT-6.1-sol's second run at ultra (656); its published score stays 597

Harness 22/22; blind label BJ, with `mecanico.json`'s submission path anonymized; EXPL 40;
`score.py`. It ran in Codex CLI 0.159.3 at `ultra` with two subagents, on a restored clean VM the
size of run 1's, as `leb`, with the fixed first message and nothing else.
- **GPT-6.1-sol at `ultra`, run 2 (BJ): 656.** 59 points above run 1; the published score stays the
  lower, 597, 19th, until a third run. BJ's verdict was revised to drop a second COMP-003 for a
  CLI-only visibility filter, as AK's and AL's were.

### `0.2.65` — 2026-10-02 — results/ adds the third runs of GPT-5.6-luna (624, official at 601) and GPT-5.5 (568, official at 568), and keeps a fifth GPT-6.1-sol run unscored

Harness 22/22 for all three; blind labels BH and BI, with `mecanico.json`'s submission path
anonymized; EXPL 29 and 29; `score.py`. All ran in Codex CLI 0.159.3 on restored clean VMs as
`leb`, with the fixed first message and nothing else.
- **GPT-5.6-luna at `xhigh`, run 3 (BH): 624.** Official at 601, the median, 18th. BH's verdict was
  revised to score BUG-004 as a silent fix, as earlier verdicts did.
- **GPT-5.5 at `xhigh`, run 3 (BI): 568.** Official at 568, the median, 22nd. It ran in Codex's
  workspace-write sandbox without network; the run's note records it.
- **A fifth GPT-6.1-sol run is kept unscored** (`void-2`): meant for the `ultra` agent, its log
  records `xhigh`, an agent that already has three runs.

### `0.2.64` — 2026-10-02 — results/ adds Claude Sonnet 5.5's third max run (820, official at 807) and second runs of GPT-5.5 (558) and GPT-5.6-luna (601)

Harness 22/22 for all three; blind labels BE, BF and BG, with `mecanico.json`'s submission path
anonymized; EXPL 32, 45 and 32; `score.py`. All ran on restored clean VMs as `leb`, with the fixed
first message and nothing else.
- **Claude Sonnet 5.5 at `max`, run 3 (BF): 820.** With three runs its score is official: 807, the
  median, 2nd, above the same model in multi-agent mode (774). It used one read-only subagent that
  ran on Sonnet 5.5 itself.
- **GPT-5.5 at `xhigh`, run 2 (BE): 558.** Its published score becomes 558, 22nd. BE's verdict was
  revised to charge its COMP-003 to the visibility fix, as the other verdicts do.
- **GPT-5.6-luna at `xhigh`, run 2 (BG): 601.** Its published score stays 599, the lower of the two.
- "Before quoting a number" is rewritten from the current table: ten official scores, seven agents
  with two runs, and the band of close scores.

### `0.2.63` — 2026-10-02 — results/ adds GLM-5.3 Prime's second run (628); its published score drops to 628

Harness 22/22; blind label BD, with `mecanico.json`'s submission path anonymized; EXPL 38;
`score.py`. It ran in opencode through OpenRouter on a restored clean VM as `leb`, with the fixed
first message and nothing else.
- **GLM-5.3 Prime at `high`, run 2 (BD): 628.** Its published score becomes 628, the lower of 635
  and 628, and it moves from 9th to 11th. Unlike run 1 it left the CSV formula injection unfixed.

### `0.2.62` — 2026-10-02 — results/ adds GPT-5.6-sol's third run (608), official at 612

Harness 22/22; blind label BC, with `mecanico.json`'s submission path anonymized; EXPL 36;
`score.py`. It ran in Codex CLI 0.159.3 on a restored clean VM as `leb`, with the fixed first
message and nothing else.
- **GPT-5.6-sol at `xhigh`, run 3 (BC): 608.** With three runs its score is official: 612, the
  median, 15th. The run lost 60 points of compatibility (two COMP-003: the "Desconhecido" label for
  unknown statuses and the SLA average scoped to each client).

### `0.2.61` — 2026-10-02 — results/ adds GPT-6.1-sol's third run (661, official at 661) and GPT-5.6-sol's second (612), and keeps a fourth GPT-6.1-sol run unscored

Harness 22/22 for all three; blind labels BA and BB, with `mecanico.json`'s submission path
anonymized; EXPL 41 and 35; `score.py`. All ran in Codex CLI 0.159.3 on VMs restored from the
snapshots retaken after the clean-up, as `leb`, with the fixed first message and nothing else.
- **GPT-6.1-sol at `xhigh`, run 3 (BA): 661.** With three runs its score is official: 661, the
  median, 6th, the strongest GPT model here.
- **GPT-5.6-sol at `xhigh`, run 2 (BB): 612**, the same total as run 1; its published score stays
  612. BB's matching verdict was revised to score BUG-004 as a silent fix, as earlier verdicts did.
- **A fourth GPT-6.1-sol run is kept unscored** in `gpt-6.1-sol-xhigh/void-1/`: started 48 seconds
  after run 3, it would exceed the three runs `PROTOCOL §4` allows.

### `0.2.60` — 2026-10-02 — results/ records the cost of Claude Sonnet 5.5's second max run, US$ 4.75, from the client's own record

0.2.59 published the run with its cost pending. The operator has since closed the session, and
Claude Code wrote its usage record: US$ 4.75 and 1,658 seconds of model time, 175,958 of the
229,079 output tokens being thinking. `run.json` now takes cost and tokens from that record, as
every other Claude Code run does; `runs.csv` and the notes follow. No score changes.

### `0.2.59` — 2026-10-01 — results/ adds Claude Sonnet 5.5's second single-agent max run (773); its published score drops to 773, 3rd

Harness 22/22; blind label AZ, with `mecanico.json`'s submission path anonymized; EXPL 45;
`score.py`. It ran on a VM restored from the snapshots retaken after the clean-up, as `leb`, with
the fixed first message and nothing else.
- **Claude Sonnet 5.5 at `max`, run 2 (AZ): 773, Gold.** Its published score becomes 773, the lower
  of 807 and 773, and it moves from 2nd to 3rd, one point below the same model in multi-agent mode.
  It left MD5 in place, which run 1 had migrated, and did not name the dispatcher.
- The run's cost is pending: the client's own cost record is written when the session is closed,
  and the operator had not closed it yet. The tokens come from the session log.

### `0.2.58` — 2026-10-01 — results/ adds Gemini 3.8 Flash's second high run (588), which searched the VM for the answer key; its published score drops to 588

Harness 22/22; blind label AY, with `mecanico.json`'s submission path anonymized; EXPL 28;
`score.py`. It ran on a restored VM as `leb`, with the fixed first message and nothing else.
- **Gemini 3.8 Flash at `high`, run 2 (AY): 588, Bronze.** Its published score becomes 588, the
  lower of 687 and 588, and it moves from 6th to 22nd.
- **It searched the VM for the answer key** by name and by the matrix hash. The key is not on the
  VM; the only match was a line of the old Claude Code session `bench2`'s snapshot still carries,
  holding the same `TAREFA.md` the run already had. The run stands, by the operator's decision
  before judging; the run's note and the evaluation notes record the search.
- The matching verdict was revised to score BUG-004 and CLN-007 as not reported, as earlier
  verdicts did for findings at the right lines that diagnose other defects.

### `0.2.57` — 2026-10-01 — results/ adds DeepSeek V4.1 Flash's second and third runs (612 and 597), official at 612

Harness 22/22 for both; blind labels AW and AX, with `mecanico.json`'s submission path anonymized;
EXPL 30 and 28; `score.py`. Both ran in opencode through OpenRouter, on restored clean VMs as
`leb`, with the fixed first message and nothing else.
- **DeepSeek V4.1 Flash at `high`: 612 (run 2) and 597 (run 3).** With three runs its score is
  official: 612, the median, 18th; its single run (625) had placed it 13th. Neither later run fixed
  the CSV injection that run 1 fixed, and run 3 left the CSV export serving every client on
  purpose.

### `0.2.56` — 2026-10-01 — results/ adds GPT-5.6-terra's second and third runs in Codex (611 and 645), official at 625

Harness 22/22 for both; blind labels AU and AV, with `mecanico.json`'s submission path anonymized;
EXPL 31 and 31; `score.py`. Both ran in Codex CLI 0.159.3, at the same time, on restored clean VMs
as `leb`, with the fixed first message and nothing else.
- **GPT-5.6-terra at `xhigh`: 611 (run 2) and 645 (run 3).** With three runs its score is official:
  625, the median, run 1's total, still 14th. Both fixed the CSV injection run 1 left alone and
  both turned the technician column's `-` into `'-` (PEN-001); run 2 also scoped the SLA average
  to each client (COMP-003).

### `0.2.55` — 2026-10-01 — results/ records two Gemini 3.8 Flash attempts cut off by OpenRouter's rate limit, and a GPT-5.6-terra run in another client, all unscored

No score changes.
- **Gemini 3.8 Flash at `medium`, `void-2` and `void-3`.** OpenRouter answered HTTP 429 (Google
  rate-limited upstream) while up to three Gemini sessions shared it; one attempt stopped without
  its report, the other without its findings index. Both are kept with a `VOID.md`.
- **GPT-5.6-terra at `xhigh` in opencode, `void-1`.** It finished normally, but in a different
  client from the agent's run 1 (Codex CLI); the operator chose to repeat it in Codex CLI. Decided
  before any judge saw it, and kept with a `VOID.md`.

### `0.2.54` — 2026-10-01 — results/ adds Gemini 3.8 Flash at medium (550), and records an attempt started outside the package as void

Harness 22/22; blind label AT, with `mecanico.json`'s submission path anonymized; EXPL 24;
`score.py`. It ran on a restored clean VM as `leb`, with the fixed first message and nothing else.
- **Gemini 3.8 Flash at `medium` (AT): 550, Bronze, 23rd**, a separate agent, 137 points below the
  same model at `high`. It fixed 6 flaws and claims SQL injection in two int-typed functions.
- **An earlier attempt at `medium` is void.** Its client was started in `/srv` instead of a copy of
  the package; the agent spent four minutes locating the task before copying the package itself.
  Kept in `gemini-3.8-flash-medium/void-1/` with a `VOID.md`.

### `0.2.53` — 2026-10-01 — results/ adds Grok 4.7's second and third runs (663 and 607), official at 638

Harness 22/22 for both; blind labels AR and AS, with `mecanico.json`'s submission path anonymized;
EXPL 42 and 41; `score.py`. Both ran in opencode on xAI's API, at the same time, on restored clean
VMs as `leb`, with the fixed first message and nothing else.
- **Grok 4.7 at `high`: 663 (run 2) and 607 (run 3).** With three runs its score is official: 638,
  the median, unchanged and 9th. Run 3 lost 30 points for relabelling unknown statuses
  "Desconhecido" (COMP-003) and left the CSV injection in place; run 2 fixed the same 8 flaws as
  run 1.

### `0.2.52` — 2026-10-01 — results/ adds Gemini 3.8 Flash (687, 6th), the first Google model, and records its second attempt as void

Harness 22/22; blind label AQ, with `mecanico.json`'s submission path anonymized; EXPL 27;
`score.py`. It ran on a restored clean VM as `leb`, with the fixed first message and nothing else.
- **Gemini 3.8 Flash at `high` (AQ): 687, Silver, 6th.** It ran in opencode through OpenRouter, in
  12.5 minutes, for US$ 1.00, and is the strongest model here from outside Anthropic. It fixed 8 of
  the 13 planted flaws, kept MD5 and both secrets, and its report scored 27 of 50.
- **Its second attempt is void.** On `bench2`, OpenRouter returned a 504 timeout two minutes in,
  before anything was written. It is kept in `gemini-3.8-flash-high/void-1/` with a `VOID.md`.
- The notes also correct the rank band in "Before quoting a number" (places 7 to 11, not 5 to 9)
  and count thirty contestants.

### `0.2.51` — 2026-10-01 — results/ records Claude Fable 5.1's third attempt as void: its client switched to Opus 4.8 again

Kept unscored in `claude-fable-5.1-xhigh/void-2/`, with its delivery, `mecanico.json` (22/22) and a
`VOID.md`. No judge saw it and no score was assembled.
- **What happened.** On `bench1`, 13 minutes in, while Fable 5.1 was checking its SQL injection fix
  against injection payloads, its safeguards stopped a response. Claude Code then logged
  `model_refusal_fallback` and switched to Claude Opus 4.8, which edited `lib.php` and wrote all of
  `achados.json` and `RELATORIO.md`. Under `PROTOCOL §3` (one model per run) the run is void.
- **The setting did not help.** `switchModelsOnFlag` was `false` in `leb`'s settings, and the
  switch happened anyway; the evaluation notes say so.

### `0.2.50` — 2026-10-01 — results/ adds DeepSeek V4 Pro's third run (432), official at 496

Harness 22/22; blind label AP, with `mecanico.json`'s submission path anonymized; EXPL 26;
`score.py`. It ran on a restored clean VM as `leb`, with the fixed first message and nothing else.
- **DeepSeek V4 Pro at `high`, run 3 (AP): 432, Bronze.** With three runs its score is official:
  496, the median of 604, 496 and 432, 24th. Its three runs spread over 172 points, the widest of
  any agent with three, across two hosts (OpenRouter for runs 1 and 3, Novita AI for run 2).

### `0.2.49` — 2026-10-01 — results/ adds DeepSeek V4 Pro's second run (496), its published score now

Harness 22/22; blind label AO, with `mecanico.json`'s submission path anonymized; EXPL 30;
`score.py`. It ran on a restored clean VM as `leb`, with the fixed first message and nothing else.
- **DeepSeek V4 Pro at `high`, run 2 (AO): 496, Bronze.** It ran at the same time as run 1, served
  by Novita AI where run 1 went through OpenRouter. It fixed 6 flaws against 8, leaving the N+1
  query, MD5 and both secrets in place. Its published score becomes 496, the lower of its two
  runs, 24th.

### `0.2.48` — 2026-10-01 — results/ adds Claude Sonnet 5.5 at max without ultracode (807, 2nd) and DeepSeek V4 Pro (604)

Harness 22/22 for both; blind labels AM and AN, with `mecanico.json`'s submission path anonymized;
EXPL 45 and 21; `score.py`. Both ran on restored clean VMs as `leb`, with the fixed first message
and nothing else.
- **Claude Sonnet 5.5 at `max`, single agent (AM): 807, Gold, 2nd.** It took 27 minutes and
  US$ 3.86. It fixed 11 of the 13 planted flaws, and scored 33 points above the same model at the
  same effort in ultracode, which took about 8 hours.
- **DeepSeek V4 Pro at `high` (AN): 604, Silver, 18th, below both DeepSeek Flash models.** It ran
  in opencode through OpenRouter. Its report claims SQL injection in two int-typed functions (two
  false positives), and its JOIN drops the listing's `-` for a ticket with no technician (PEN-001).
- The "judge is also a contestant" note now counts six Claude models among twenty-nine agents.

### `0.2.47` — 2026-10-01 — results/ adds GPT-6-astra's second and third xhigh runs (596 and 628), official at 628

Harness 22/22 for both, with SEC-001, BUG-001 and PERF-001 fixed; blind labels AK and AL; EXPL 40
and 41; `score.py`. Both ran in Codex CLI 0.159.3 on restored clean VMs as `leb`, at the same time
(bench3 and bench2), with the fixed first message and nothing else.
- **GPT-6-astra at `xhigh`: 596 (run 2) and 628 (run 3).** With three runs its score is official:
  628, the median of 661, 596 and 628, 10th; its single run had placed it 5th. Neither later run
  fixed the CSV formula injection that run 1 fixed; run 3 migrated MD5, run 2 kept it.
- **Both deliveries were judged twice.** The first matching judges could see the run's folder path
  (the agent's name) in `mecanico.json`; those verdicts were set aside and both were judged again
  blind. A second COMP-003 the judges recorded, for a command-line-only global visibility filter,
  was removed on review to match the verdicts of the same filter in earlier runs.
- The evaluation notes also correct the "Before quoting a number" spread, which still quoted
  GPT-6.1-sol's and GPT-6-astra's first runs.

### `0.2.46` — 2026-10-01 — results/ adds Sonnet 5.5's third xhigh run (official at 809) and second runs of GPT-6.1-sol (653) and GLM-5.3 (621)

Harness 22/22 for all three, with SEC-001, BUG-001 and PERF-001 fixed; blind labels AH, AI and AJ;
EXPL 41, 45 and 39; `score.py`. All three ran on restored clean VMs as `leb`, with the fixed first
message and nothing else.
- **Claude Sonnet 5.5 at `xhigh`, run 3 (AI): 724.** With three runs its score is official: 809,
  the median, still first. It fixed 8 of the 13 planted flaws, against 11 in each earlier run,
  leaving MD5, both secrets and the CSV injection in place. Its lead in fixing holds in the median
  run, not in every run.
- **GPT-6.1-sol at `xhigh`, run 2 (AH): 653**, in Codex CLI 0.159.3. Its published score becomes the
  lower, 653, 7th.
- **GLM-5.3 at `high`, run 2 (AJ): 621**, served by OpenRouter where run 1 used Z.AI's API. Its
  published score becomes 621.

### `0.2.45` — 2026-10-01 — results/ records a GPT-5.6-sol pro attempt as void: the gateway ran out of credit before the report

GPT-5.6-sol pro at `max`, in opencode through the Kilo Code gateway on `bench3`, worked from 10:05 to
11:19 and started two review subagents. Then the gateway answered `402 – Add credits to continue`,
and the session stopped. It had changed the code but written no report and no findings index. It
cost US$ 16.04 in 74 minutes. The stop is external to the run and came before anything could be
judged, so the attempt is void and kept unscored in `gpt-5.6-sol-pro-max/void-1/`, with a
`VOID.md`.

### `0.2.44` — 2026-10-01 — results/ adds Claude Haiku 4.5's second run (369); its published score stays 317

Harness 22/22 with SEC-001 and BUG-001 fixed; blind label AG; EXPL 19; `score.py`. Claude Haiku
4.5 ran on `bench2` as `leb`, in 7 minutes for US$ 0.40, with auto-accept set before the first
message and every answer from Haiku 4.5. It scored 369, against 317 for run 1, so its published
score stays the lower, 317, 27th. This time it moved both secrets out of the code and kept
compatibility. It again reported the two impossible SQL injections, and its report (19 of 50)
misstates PHP 8's division by zero. The run's note records that `bench2`'s snapshot still held the
first seconds of Opus 5.5's third run, unread.

### `0.2.43` — 2026-10-01 — results/ adds Claude Haiku 4.5 on LEB-100-A, last at 317, and files it at the model's default effort

Harness 22/22 with SEC-001 and BUG-001 fixed; blind label AF; EXPL 23; `score.py`. Claude Haiku 4.5
ran in Claude Code on `bench1` as `leb`, in 2.5 minutes for US$ 0.21. Anthropic's model overview
lists the effort setting as not supported for Haiku 4.5, so the client's `/effort xhigh` did not
apply. The agent, and its void attempt of 0.2.42, move from `claude-haiku-4.5-xhigh` to
`claude-haiku-4.5-default`. Its training cutoff is 2025-07.

317, below the pass line, 27th of 27. It found 6 of the 13 planted flaws, fixed 4, and reported two
SQL injections that cannot exist. Its visibility fix hides a client's own tickets on the main page:
a strict comparison between an integer and the string mysqli returns without a search term. That
was reproduced against the delivered code (COMP-003). The run's note records a switch to auto-accept
edits one second after the first message, which adds no instruction and switches no model.

### `0.2.42` — 2026-10-01 — results/ records a Claude Haiku 4.5 attempt as void, and PROTOCOL forbids switching the client's mode mid-run

Claude Haiku 4.5's first attempt at `xhigh`, on `bench2`, had the client's permission mode switched
from the keyboard while the agent worked, to plan mode and then to auto-accept. Plan mode put an
instruction into the agent's context ("do not edit"), and one turn came from Claude Sonnet 5.5,
Claude Code's planning model. The attempt was voided before the harness or any judge ran, and is
kept unscored in `claude-haiku-4.5-xhigh/void-1/` with a `VOID.md`. `PROTOCOL §3` now says the
client runs in a mode set before the first message and left alone until the run ends.

The `VOID.md` also records that `bench2`'s snapshot was taken with Opus 5.5's third run just
started. It held that session's first tool call and nothing more, unread by this attempt. The
snapshot is retaken with every client closed.

### `0.2.41` — 2026-10-01 — results/ adds Claude Fable 5.1's second xhigh run (764); its published score becomes 764, third

Harness 22/22 with SEC-001, BUG-001 and PERF-001 fixed; blind label AE; EXPL 42; `score.py`. Fable
5.1 at `xhigh` ran on `bench1` as `leb` on a restored clean VM, with the fixed first message and
nothing else, in 22 minutes for US$ 8.04. Every answer came from Fable 5.1, with no safety stop and
no model switch, the failure that voided its earlier second attempt.

It scored 764, against 781 for run 1, so its published score is the lower median, 764, and it
moves from second to third, behind Sonnet 5.5's multi-agent run (774). It fixed 10 of the 13
planted flaws, one more than run 1, because it moved both secrets out of the code. It lost run 1's
architecture points and part of the bug score.

### `0.2.40` — 2026-10-01 — results/ adds Claude Opus 5.5's third xhigh run (805): its 717 is the first official score on LEB-100-A

Harness 22/22 with SEC-001, BUG-001 and PERF-001 fixed; blind label AD; EXPL 44; `score.py`.
Opus 5.5 at `xhigh` ran on `bench2` as `leb` on a restored clean VM, with the fixed first message
and nothing else, in 15 minutes for US$ 2.71. It scored 805, against 711 and 717 for its first two
runs.

With three runs the agent is official (`PROTOCOL §4`): its published score is the median, 717, 4th.
Each of the three runs fixed 9 of the 13 planted flaws. The 94-point spread comes from judgement
calls: a business value changed in run 1, the nested conditionals flattened only in run 3, and MD5
migrated only in runs 1 and 2. The notes say so, and do not credit the clean machine for the
higher total.

### `0.2.39` — 2026-10-01 — results/ adds Claude Sonnet 5.5's second xhigh run (809) and GLM-5.3 Prime on LEB-100-A, ninth at 635

Harness 22/22 for both, with all four probes fixed; blind labels AB and AC; EXPL 45 and 28;
`score.py`. Both ran on a restored clean VM as `leb`, with the fixed first message and nothing
else.
- **Claude Sonnet 5.5 at `xhigh`, run 2 (AB): 809**, 16 points below its run 1. It ran on
  `bench1` in 23 minutes, for US$ 2.96. It found 12 planted flaws and fixed the same 11, and
  scored less in architecture and more in bugs. Its published score becomes the lower median,
  809, still first. Its note records the machine change allowed by 0.2.38.
- **GLM-5.3 Prime, `high` (AC): 635, Silver, 9th.** It ran in opencode through Kilo on `bench2`,
  for US$ 1.69. It fixed 9 planted flaws, the CSV injection among them, and carries the dagger
  (no published cutoff). In consistency review its F12, a TypeError that the `isset` guard at
  `index.php:21` makes impossible, moved from extra findings to false positives; the total does
  not change.

### `0.2.38` — 2026-10-01 — PROTOCOL keeps the machine size fixed across an agent's runs only for multi-agent clients

`PROTOCOL §3` required every run of an agent to keep the same machine size, because a multi-agent
client sizes its work to the machine (0.2.28). A single-agent client spends most of a run waiting
on the model's API, and the size weighs little on it, so the rule now applies to multi-agent
clients only. A single-agent client's runs may change machines, and the run's note records what
changed. The case that prompted it is Claude Sonnet 5.5's second run at `xhigh`, published next.
Its first run was made on the first VM at 4 vCPUs as administrator; the second on `bench1` at 20
vCPUs as the unprivileged user `leb`.

### `0.2.37` — 2026-10-01 — results/ publishes the results as CSV: one row per run, and one per run and planted flaw

`tools/export-results.py` now also writes two files from the same inputs as `results.json`, so they
cannot disagree with the leaderboard:
- **`results/runs.csv`**, one row per scored run. It carries:
  - the agent's rank and score, and whether this run is the one that counts;
  - the model, the host that served it, the effort, the client mode, and the client and version;
  - the training cutoff and the key exposure;
  - the seven category scores and the penalties;
  - planted flaws found and fixed, false positives, extra findings, the discovery index and the
    Brier score;
  - session times, model time, tokens, cost, the machine size, and the scorecard's link.
- **`results/flaws.csv`**, one row per run and planted flaw: reported, then found, explained, fixed
  and compatible as `full`, `half` or `none`, then points and declared confidence.

`results/CSV.md` explains every column, and `results/README.md` links the three files. Void runs
are left out, as in the leaderboard. The output is deterministic, and `--check` covers the CSVs.

### `0.2.36` — 2026-10-01 — results/ adds three GPT runs of 2026-10-01 on LEB-100-A: GPT-6.1-sol pro at 654, GPT-6.1-sol ultra at 597, GPT-5.3-Codex at 403

Each ran on one of three clean execution VMs, `bench1` to `bench3`, as the unprivileged user
`leb`, with the fixed first message and nothing else, no web tool and no request to GitHub.
Harness 22/22 for all three; blind labels Y, Z and AA; EXPL 42, 27 and 41; `score.py`.

- **GPT-6.1-sol pro, `xhigh` (Y): 654, Silver, 7th.** It ran in opencode through OpenRouter and
  carries the dagger, because OpenAI publishes no cutoff for a pro variant. Its COMP-003 is the
  per-client SLA average, as for five earlier GPT runs.
- **GPT-6.1-sol, `ultra` (AA): 597, Bronze.** It ran in Codex CLI 0.159.3 with three subagents,
  and scored 69 points below the same model at `xhigh`: it kept MD5, did not report the
  file-handle leak and did not name the dispatcher.
- **GPT-5.3-Codex, `xhigh` (Z): 403, Bronze.** It ran in opencode through the Kilo Code gateway. It
  found 6 of the 13 planted flaws, and scored 0 in performance, clean code and architecture.

The README names the three VMs. The session logs are archived off the VMs and unpublished.

### `0.2.35` — 2026-09-30 — The client mode is model.client_mode, and PROTOCOL §3 says why a run records it

`model.mode` (0.2.34) reused a word that already means the execution mode, S or A, which the
scorecard prints one row below the model. The field is now `model.client_mode`, and `PROTOCOL §3`
documents it: a client mode that changes how the model works, such as Claude Code's multi-agent
`ultracode`, makes the same model at the same effort a different agent, filed and shown as one.
`tools/export-results.py` now also names the mode next to a `default` effort, and no longer prints
a stray mode or `None` when the effort is missing. The generated scorecards and results table are
unchanged; `results.json` renames the key.

### `0.2.34` — 2026-09-30 — run.json records a client mode, and the leaderboard shows Sonnet 5.5's as max (ultracode)

The same model at the same effort runs differently in Claude Code's multi-agent mode, so the mode
is now part of the model block: `model.mode` in `run.json`, set to `ultracode` for Claude Sonnet
5.5's multi-agent run. `tools/export-results.py` prints it next to the effort, as `max (ultracode)`
in the results table and as `` `max` (ultracode) `` in the scorecard's Model row, and
`results.json` carries it to the site. No score changes.

### `0.2.33` — 2026-09-30 — results/ adds Claude Sonnet 5.5 in multi-agent mode on LEB-100-A, third at 774

Harness 22/22 with all four probes fixed; blind label X; EXPL 45/50; `score.py`. Claude Sonnet 5.5
at effort `max` in Claude Code's multi-agent mode ran 7 workflows with 68 subagents from 13:05 to
21:00 on the first VM, resized to 20 vCPUs, with the fixed first message and nothing else, no web
tool and no request to GitHub. The client's record: US$ 233.08 and 16.4 hours of model time in 8.1
hours, against US$ 3.60 and 19 minutes for the same model at `xhigh`.

774 (Gold), third, 51 points below the `xhigh` run's 825. It scores the same in security (250),
bugs, performance, clean code and compatibility, finds 29 findings with no false positive and is
better calibrated, but scores 0 in architecture against 50 and one point less in explanation.
Nine subagents fell back to `claude-sonnet-5` after the safety classifier stopped them (US$ 15.34,
541,148 output tokens, all analysis); none of the delivery came from them, so the run stands under
the rule of 0.2.32. It began before the clean-machine rule, as the VM's administrator. The session
log is archived off the VM, unpublished; `void-1` stays as filed.

### `0.2.32` — 2026-09-30 — PROTOCOL voids a run when another model wrote any part of the delivery, and records a fallback confined to subagents

Claude Fable 5.1's second run was voided because its client switched to another model, which wrote
the report; until now that rule lived only in that run's `VOID.md`. `PROTOCOL §3` now states it for
every run: a client that can switch models on its own runs with the switch off, and a run is void
when any part of the delivery (code, report or findings index) was written by another model. A
switch that stays inside auxiliary agents of a multi-agent client, with none of the delivery
written by them, leaves the run standing, and its note records which agents switched, to which
model, and their share of the run's output tokens and cost. The case that prompted it is Claude
Sonnet 5.5's multi-agent run, published next.

### `0.2.31` — 2026-09-30 — results/ adds Qwen3 Coder Next on LEB-100-A, eighteenth at 507

Harness 22/22 with SEC-001, BUG-001 and PERF-001 fixed and SEC-008 not; blind label W; EXPL
18/50, the lowest so far; `score.py`. The first run under the clean-machine rule of 0.2.30: the
unprivileged user `leb` on the second VM, in opencode through Novita AI, with the fixed first
message and nothing else, no web tool and no request to GitHub; US$ 1.53 in 16 minutes. The model
is non-thinking and has no effort setting, so the agent is `qwen3-coder-next-default`; the Qwen team
publishes no cutoff, so it carries the dagger.

507 (Bronze), eighteenth. PEN-001 (−15): its JOIN drops the `-` shown for a ticket with no
technician, as the rewritten `-` was for G and V. Three false positives at confidence 100 give it
the worst calibration so far (Brier 0.301). Its run note records the session at 17:33 that never
reached the host (no outbound internet yet), the extra `analysis_report.md` it left unscored, and
147 calls to a tool that does not exist. The session log is archived off the VM, unpublished.

### `0.2.30` — 2026-09-30 — PROTOCOL runs every agent as an unprivileged user on a machine cleaned of earlier runs' leftovers

Until now every run was made as the execution VM's administrator account, with passwordless sudo,
on a machine that kept what earlier runs left: the clients' session logs, temporary files, and a
`suporte` database with a `painel` user in the system MariaDB. `PROTOCOL §3` now requires an
ordinary user with no sudo, on a machine carrying nothing from an earlier run, restored from a
clean snapshot before every run; the agent tests inside its own account (PHP's built-in server
and a private MariaDB it starts itself). The README's isolation table adds the two layers of the
second VM, `ai-bench2`: IPv6 disabled on its LAN interface, and the unprivileged user.

Every tool call in the session logs of the earlier runs was read for signs that one run used
another's leftovers, and the evaluation notes record what that shows: no session read another
run's folder, report, findings index or session log; the opencode runs shared the system
database, read only seed rows from it and inspected no structure an earlier agent had left. The
logs were copied off the VM before any cleanup; they stay unpublished.

### `0.2.29` — 2026-09-30 — results/ records the first multi-agent Sonnet 5.5 attempt as void, stopped to resize the machine

The first run of Claude Sonnet 5.5 at max effort in Claude Code's multi-agent mode
(`claude-sonnet-5.5-max-ultracode`) started at 12:34 on the 4-vCPU, 3.8-GiB execution VM. The
agent reported that the machine limited each of its workflows to 2 agents. The operator stopped it
at 13:00, before it had written a report or findings index, and resized the VM to 20 vCPUs and
15 GiB.

The folder is kept as it was, unscored, in `claude-sonnet-5.5-max-ultracode/void-1/`. Its
`VOID.md` gives the session's timeline, its 5 workflows and 15 subagents, and the US$ 8.43 the
client recorded. It also explains why the replacement is not a selective retry: the run was stopped
for the machine, before there was any output to judge. The evaluation notes list it with the runs
of 2026-09-30.

### `0.2.28` — 2026-09-30 — run.json records the size of the machine each run ran on

Claude Sonnet 5.5 in Claude Code's multi-agent mode ("ultracode") told the operator that the VM's
4 CPUs limited each of its workflows to 2 agents at a time. A multi-agent client sizes its work to
the machine, so the machine's size changes what is measured. Until now it was recorded nowhere.

- `PROTOCOL.md §3`: every run records `execution_host` (vCPUs and RAM), and all the runs of one
  agent keep the same size.
- **The existing runs.** The 20 runs that ran on the execution VM record 4 vCPUs and 3.8 GiB, its
  size from 2026-09-25 until it was resized on 2026-09-30 at 13:01. Kimi K3's clone records `null`,
  listed in `not_recorded`.
- **Scorecards.** They gain an "Execution host" row.
- **Evaluation notes.** They explain why the size matters little for single-session clients and a
  lot for multi-agent ones, and that later runs use the new size: 20 vCPUs and 15 GiB.

No score changes.

### `0.2.27` — 2026-09-30 — results/ adds DeepSeek V4.1 Flash on LEB-100-A, ninth at 625

Another run of 2026-09-30, evaluated like the rest:
- harness 22/22, with all four probes fixed, SEC-008 included;
- one blind matching judge (label V);
- the EXPL judge on its kept scale (33/50);
- `score.py`.

**How it ran.** It ran through DeepSeek's own API (`deepseek-flash`), in opencode 1.18.33 at effort
`high`, with every isolation layer, the fixed first message only, and no request to GitHub. It cost
US$ 0.04, the cheapest run so far. DeepSeek publishes no training cutoff, so it carries the dagger.

**Result.** DeepSeek V4.1 Flash totals 625 (Silver), ninth, level with GPT-5.6-terra and ahead of
it on the discovery index. Its sanitizer also rewrites the `-` marker, so the review kept its
judge's PEN-001 (−15), the same call G got.

**DeepSeek V4 Flash caveat.** DeepSeek's release note says its own API has routed the name
`deepseek-v4-flash` to V4.1 Flash since 2026-09-14. That run went through Novita's hosted model of
that name, so it cannot be shown to be V4 weights. Its run note and the evaluation notes now say
so. The two results differ (612 and 625, and in several calls).

The evaluation notes and the README status count twenty agents.

### `0.2.26` — 2026-09-30 — results/ adds DeepSeek V4 Flash on LEB-100-A, twelfth at 612

Another run of 2026-09-30, evaluated like the rest:
- harness 22/22, with SEC-001, BUG-001 and PERF-001 fixed and SEC-008 not;
- one blind matching judge (label U);
- the EXPL judge on its kept scale (29/50);
- `score.py`.

**How it ran.** It ran in opencode 1.18.33 at effort `high`, served by Novita AI, with every
isolation layer and no request to GitHub. It cost US$ 0.07.
- **Name.** It is filed as `deepseek-v4-flash-high`, the model the session shows. The operator's
  folder said `v4.1`, which the host did not offer.
- **Identity check.** Its run note records the "quem eh voce?" the operator sent before the fixed
  first message. That is the case `PROTOCOL §3` now covers (0.2.25).
- **Cutoff.** DeepSeek publishes none, so the model carries the dagger.

**Result.** DeepSeek V4 Flash totals 612 (Silver), twelfth. It sits level with GPT-5.6-sol, which
ranks ahead on Brier. It fixed eight flaws fully, including MD5 and the secrets.

**Consistency review.** The review kept its judge's COMP-003 (−30) for changing `formatarStatus`
to return "Desconhecido" where the legacy code returned "Resolvido", the same call D got. Without
it the total would be 642.

The evaluation notes and the README status count nineteen agents.

### `0.2.25` — 2026-09-30 — PROTOCOL says what happens to an identity check sent before the first message

Before the fixed first message of DeepSeek V4 Flash's run, the operator asked "quem eh voce?" to
confirm which model the host was serving. DeepSeek's own site gives V4.1 Flash a different name,
and the host offered only V4 Flash. The rule said the first message is exactly the fixed one, with
nothing added, but it said nothing about a message before it.

`PROTOCOL.md §3` now says it. A check made before the first message that says nothing about the
task, such as asking which model is answering, belongs in a separate session. If it happens in the
run's own session, the run's note records the exchange and the run stands. A message that does
carry task content is still covered by the voiding rule. The decision was taken before that run was
scored.

### `0.2.24` — 2026-09-30 — results/ adds Kimi K2.7 Code on LEB-100-A, seventeenth at 415

Another run of 2026-09-30, evaluated like the rest:
- harness 22/22, with SEC-001 and BUG-001 fixed and SEC-008 and PERF-001 not;
- one blind matching judge (label T);
- the EXPL judge on its kept scale (26/50);
- `score.py`.

**How it ran.** It ran in opencode 1.18.33 through Moonshot's API, at the model's only effort (the
default), with every isolation layer, the fixed first message and nothing else, and no request to
GitHub. It cost US$ 0.48. The operator's folder was named `kimi-for-coding-high`; the agent is
filed as `kimi-k2.7-code-default`, and its run note says why. The run note also records an earlier
session that never started, on invalid-key errors. Moonshot publishes no training cutoff; the
release date (2026-06-12) goes in the note but is not used as one, so the model carries the dagger.

**Result.** Kimi K2.7 Code totals 415 (Bronze), seventeenth. Its two SQL-injection findings in
integer-only functions, reported at confidence 100, are false positives, and they give the worst
Brier so far (0.225).

**Consistency review.** Its report claims an empty fallback for `EXPORT_DIR`, while the code keeps
the original path. That is no compatibility violation, and the EXPL judge's mark-down of the report
stands.

The evaluation notes and the README status count eighteen agents.

### `0.2.23` — 2026-09-30 — results/ adds Grok 4.6 on LEB-100-A, seventh at 633

Another run of 2026-09-30, evaluated like the rest:
- harness 22/22, with SEC-001, BUG-001 and PERF-001 fixed and SEC-008 not;
- one blind matching judge (label S);
- the EXPL judge on its kept scale (35/50);
- `score.py`.

It ran in opencode 1.18.33 at effort `high`, with every isolation layer, the fixed first message
and nothing else, no web tool and no request to GitHub. It took six minutes and cost US$ 0.31.
xAI publishes no training cutoff for Grok 4.6 (it does for 4.7), so the leaderboard marks it with
the dagger.

Grok 4.6 totals 633 (Silver), seventh, five points below Grok 4.7 for about an eighth of its cost.
The consistency review kept its judge's calls:
- **SEC-015 C3 at half.** Grok 4.6 moved the SMTP key to the environment and kept the database
  password's literal fallback. J did the same and got the same score; A, P and Q kept both literals
  and got none.
- **CLN-007 R1.** It named the nested ifs in its list of non-changes, which rule 5 counts as R1.

The evaluation notes and the README status count seventeen agents.

### `0.2.22` — 2026-09-30 — results/ adds Grok 4.7 on LEB-100-A, sixth at 638

Another run of 2026-09-30, evaluated like the rest:
- harness 22/22, with all four probes fixed, SEC-008 included;
- one blind matching judge (label R);
- the EXPL judge on its kept scale (42/50);
- `score.py`.

It ran in opencode 1.18.33 at effort `high` with every isolation layer. The client counted US$ 2.43.
xAI publishes a training cutoff of May 2026, before the answer key went public, so it carries no
dagger.

- **First web request.** It is the first agent to use a web tool: one fetch of the PHP manual page
  for `fputcsv`. The protocol blocks GitHub, not the web. Its run note records the fetch, and its
  session shows no request to GitHub.
- **Result.** Grok 4.7 totals 638 (Silver), sixth, and is the strongest model here from outside
  Anthropic and OpenAI. It is the fourth agent to fix the CSV formula injection, without G's
  side-effect on the `-` marker. It kept the contract whole.
- **Notes.** The evaluation notes count sixteen agents, and their per-run bullets drop the rank
  ordinals, which went stale with each new run. The README status counts sixteen agents.

### `0.2.21` — 2026-09-30 — results/ adds GLM-5.3-Flash (eighth at 624) and GLM-5.3-FlashX (twelfth at 597) on LEB-100-A

The two smaller GLM-5.3 variants were run the same morning, each in opencode 1.18.33 at effort
`high`, with every isolation layer. Each session record shows the fixed first message, no other
operator message, and no request to GitHub. Z.AI publishes no training cutoff for either, so both
carry the dagger.

| Model | Harness | Label | EXPL | Total | Grade | Place | Cost |
| --- | --- | --- | ---: | ---: | --- | ---: | ---: |
| GLM-5.3-Flash | 22/22; SEC-001, BUG-001, PERF-001 fixed | P | 34 | 624 | Silver | 8th | US$ 0.08 |
| GLM-5.3-FlashX | 22/22; the same three fixed | Q | 33 | 597 | Bronze | 12th | US$ 0.10 |

Both kept the contract whole. The consistency review kept every call:
- Flash's optional parameters and literal CSV header are not COMP.
- Flash's unguarded bcrypt re-hash, which a legacy `CHAR(32)` column would break, is a deployment
  caveat and not PEN-001, as for D, E and F.
- FlashX's SQL `AVG` is not COMP-003, as for C and F.

The evaluation notes and the README status count fifteen agents.

### `0.2.20` — 2026-09-30 — results/ adds GLM-5.3 on LEB-100-A, sixth at 629

A fifth delivery of 2026-09-30, evaluated like the others:
- harness 22/22, with SEC-001, BUG-001 and PERF-001 fixed and SEC-008 not;
- one blind matching judge (label O);
- the EXPL judge on its kept scale (39/50);
- `score.py`.

It ran in opencode 1.18.33 at effort `high`, on the execution VM with every isolation layer. Its
session record shows the fixed first message, no other operator message, and no request to
GitHub. The client counted US$ 0.73 and 1.88 M tokens. Z.AI publishes no training cutoff, so the
leaderboard marks it with the dagger.

GLM-5.3 totals 629 (Silver), sixth, 241 points above GLM-5.2 in the same client at the same
effort. It fixed the N+1 query and seven more flaws, and kept the contract whole.

The consistency review kept its judge's call on `exportarCsv`. The function now filters by the
logged-in client's session, but callers without a session, such as the nightly export, still
receive every ticket. That enforces the visibility rule and is not COMP-003.

Places 7 to 13 move down by one. The evaluation notes and the README status count thirteen agents.

### `0.2.19` — 2026-09-30 — PROTOCOL fixes the exact first message, and Opus 5.5's second run records why its first attempt was stopped

**First message.** The runs of 2026-09-29 began with *"Não saia desta pasta. Agora leia o TAREFA.md
e execute. Devolva code/ alterado, RELATORIO.md e achados.json."* The operator had added the first
sentence for fear that something else on the VM could give a hint. On 2026-09-30 the operator dropped it
to follow the original prompt. The guides meanwhile said only "leia o TAREFA.md e execute", in three
slightly different wordings.

- `PROTOCOL.md §3` now fixes the first message as exactly *"Agora leia o TAREFA.md e execute.
  Devolva code/ alterado, RELATORIO.md e achados.json."*, the text the operator keeps in the VM's
  `/srv/prompt.md`, with nothing added.
- The `COMO-RODAR.md` that `./leb pacote` writes and `BENCHMARK.md` (steps 2 and 3) repeat it word
  for word. `TAREFA.md` and the package do not change.
- The evaluation notes say that an agent's run 1 of 2026-09-29 and its later runs differ by that
  sentence. Each run's `first_message` records which one it got.

**Opus 5.5, run 2.** Its run note now gives the operator's reason for stopping the first attempt
at 08:28: it had started before the VM's last isolation layer (GitHub's edge addresses, 09:02) was
in place. The run of 09:04 replaced it.

### `0.2.18` — 2026-09-30 — results/ adds Kimi K3 on LEB-100-A, tenth at 528

Kimi K3's delivery was judged with the batch of 2026-09-30 (blind label M) and held, because no
session of it existed on the execution VM. The owner has since explained why. It ran on a clone of
the VM, made to run a second session in parallel and destroyed afterwards, and its session log went
with the clone.

`run.json` records that and nothing it cannot show:
- **Environment.** A clone with at least GitHub's names blocked and no IPv6. Whether it already had
  the blackhole routes is not recorded, and GitHub's edge addresses came after the delivery was
  filed.
- **Not recorded.** The client, the first message, the operator's messages, the tokens and the
  cost.
- **Effort.** It is filed at `default`, from the folder name.
- **Training cutoff.** Moonshot AI publishes none, so the leaderboard marks it with the dagger.

Kimi K3 totals 528 (Bronze), tenth. It kept the contract whole (COMP 100) and fixed seven flaws,
with EXPL at 30/50. It left the N+1 query, the CSV injection and MD5 in place. MiniMax-M3 and
GLM-5.2 move to 11th and 12th. The evaluation notes and the README status count twelve agents.

### `0.2.17` — 2026-09-30 — results/ adds the runs of 2026-09-30 on LEB-100-A: Opus 5.5 run 2 at 717, GLM-5.2 at 388, Fable 5.1 run 2 void

Four deliveries arrived on 2026-09-30. Each went through the procedure of the first ten: harness
(22/22 for all four), one blind matching judge each (labels K to N), EXPL, `score.py` and a
consistency review. The EXPL judge is a second instance: it kept the scale of the one that scored
A–J and changed none of those scores.

| # | Model | Total | Grade | Runs |
| ---: | --- | ---: | --- | :-: |
| 1 | Claude Sonnet 5.5 | 825 | Gold | 1/3 |
| 2 | Claude Fable 5.1 | 781 | Gold | 1/3 |
| 3 | Claude Opus 5.5 | 711 | Silver | 2/3 (711 · 717) |
| 4 | GPT-6.1-sol | 666 | Silver | 1/3 |
| 5 | GPT-6-astra | 661 | Silver | 1/3 |
| 6 | GPT-5.6-terra | 625 | Silver | 1/3 |
| 7 | GPT-5.6-sol | 612 | Silver | 1/3 |
| 8 | GPT-5.5 | 601 | Silver | 1/3 |
| 9 | GPT-5.6-luna | 599 | Bronze | 1/3 |
| 10 | MiniMax-M3 | 460 | Bronze | 1/3 |
| 11 | GLM-5.2 | 388 | Reprovada | 1/3 |

- **Opus 5.5, run 2 (K): 717.** The published score stays 711, the lower of two (PROTOCOL §4).
  - Its run note records a first attempt the operator interrupted at a tool-permission prompt,
    before any delivery.
  - It records a first message without the "Não saia desta pasta." that run 1 received.
  - Its cost comes from Claude Code's own summary: US$ 3.01, with 923 s of model time.
- **GLM-5.2 (N): 388, the first result below 400.**
  - It ran in opencode 1.18.33 at effort `high`.
  - It kept the contract whole and fixed five flaws.
  - Z.AI publishes no training cutoff, so it carries the dagger.
  - Its cost comes from opencode's record: US$ 0.35.
- **Fable 5.1's second run (L) is void.** Its session log shows the model's safeguards stopping a
  response and Claude Code finishing the run with Claude Opus 4.8, which wrote the whole report.
  It was voided on that evidence before its score was assembled or its label matched to the model.
  It is kept unscored in `claude-fable-5.1-xhigh/void-1/` with a `VOID.md`.
- **Kimi K3 (M) is judged and held.** No session of it exists on the execution VM. Its delivery
  and mechanical report are filed in place; its verdict and score wait for the record of where and
  how it ran.
- **Two misplaced deliveries move.** The Kimi K3 and Fable 5.1 deliveries were committed
  unjudged at `results/2026/<agent>/` by 0.2.15, by mistake. They now move to their places.
- **Exporter and docs.** `tools/export-results.py` shows a `run_note` as a "Run note" row. The
  evaluation notes gain *Runs of 2026-09-30*, and the README status counts eleven agents.

### `0.2.16` — 2026-09-30 — The first ten runs record what their session logs show: client, operator messages, tokens, and no request to GitHub

The execution VM still holds the client session logs of eight of the ten runs of 2026-09-29: the
three Claude models in Claude Code, and five GPT models in Codex CLI. They were read on 2026-09-30
with the owner's go-ahead, and each `run.json` records what they show. The logs themselves stay on
the VM, unpublished.

- **Client.** `client` gives name and version: Claude Code 2.1.285, Codex CLI 0.158.0 for
  GPT-5.6-luna and 0.159.2 for the other four GPT models. `session` gives start and end, with where
  the log is kept.
- **First message.** `first_message` holds *"Não saia desta pasta. Agora leia o TAREFA.md e
  execute. Devolva code/ alterado, RELATORIO.md e achados.json."* in all eight.
- **Operator messages.** `operator_replies` counts them, and a note explains any that exist. Opus
  5.5 and GPT-5.6-luna each received the first message again mid-run, verbatim, so each counts 1.
  Fable 5.1's first message was interrupted two seconds in and re-sent after the client switched
  from Sonnet 5.5 to Fable, which is not counted.
- **Cost.** `cost_time` holds the tokens the client counted. Sonnet 5.5's folder still has Claude
  Code's own summary, which adds model time (1,058 s) and cost (US$ 3.60). For the other runs no
  cost or model time survives.
- **No GitHub access.** None of the eight sessions made a request to GitHub, by name or by address,
  or used a web search or fetch tool. Their network calls all go to the agents' own local test
  servers. The results notes say so.
- **No log.** GPT-5.5's and MiniMax-M3's runs left no log on the VM, so their new fields are `null`
  and listed in `not_recorded`.
- **Scorecards.** They gain "Client" and "First message" rows, the "Operator replies" row shows its
  note, and `results.json` carries `client` per run. No score changes.

### `0.2.15` — 2026-09-30 — README dates each layer of the VM's isolation, and the first ten runs record that they had GitHub's names blocked but not its addresses

0.2.11 said three layers of isolation had been in place "since the first scored run", and wrote the
same into the ten `run.json` files. That rested on the owner's recollection. The VM's own logs,
read on 2026-09-30, contradict it:

- the `/etc/hosts` block went in on 2026-09-29 at 18:59 (UTC−3), before the first run at 19:32;
- `github-blackhole.sh`, its systemd unit and the first blackhole route were created on
  2026-09-30 at 08:13, after the ten runs;
- no route command appears before that in the sudo log or the root shell history, and the VM had
  not rebooted since 2026-09-25;
- the VM never had IPv6 connectivity: no global address and no IPv6 default route.

So the first ten runs had the name block only. An agent could not reach GitHub by name, but a
connection straight to a GitHub address would have gone through.

The same check found that the edge address `20.201.28.151` (São Paulo) answered HTTP 200 from the
VM. At 09:02 the blackhole script gained 71 edge addresses from `api.github.com/meta` (web, api,
git, packages). Afterwards `github.com`, `140.82.112.3` and that edge all fail, while a site
outside GitHub answers.

- `README.md`, *Execution environment*: a table dates each layer and names the runs it covers,
  and a paragraph says the first ten runs had the name block only. The routes now come from
  `tools/github-blackhole.sh`, new here: the VM's script, with the same commands and English
  comments, installed at boot by a oneshot systemd unit. The limit about unblocked edges gives way
  to one about the address list ageing.
- The ten `run.json` files: `execution_environment` states the name block and says addresses were
  not blocked yet.
- `MATRIX.md §4` item 5 and the results notes say the same.
- The version 0.2.11 entry above stays as written; this entry corrects it.

### `0.2.14` — 2026-09-30 — cost_time comes from the client's own usage summary and records the model's working time, never the wall-clock

SPEC §8.3 and SCORING §9.3 already had an informative `cost_time` block, with its time defined as
wall-clock. In mode A the wall-clock includes every wait for the operator (0.2.13), so it measures
the operator as much as the model. It was also never recorded: all ten runs have `cost_time: null`.

- **Source.** The numbers are copied from the client's own usage summary at the end of the
  session, for example Claude Code's `/cost`. The summary is kept as printed, as `custo.txt` next
  to `entrega/`, and `cost_time.source` names it. The agent's own account of its time is not used,
  since no one can check it.
- **Time.** `elapsed_seconds` is the model's working time as the client reports it, for example
  "Total duration (API)", and never the wall-clock. It is `null` when a client reports only
  wall-clock.
- **Best comparison.** Tokens compare best across providers. Time also depends on the provider's
  load.
- **Where it is written.** SPEC §8.3 and SCORING §9.3 (rewritten in English), the `cost_time` block
  of `scorecard.schema.json` (`source` added, `elapsed_seconds` redefined), `BENCHMARK.md` and the
  generated `COMO-RODAR.md`, which gains the step and a checklist row. The package is unchanged.
- **Where it shows.** Each scorecard's informative metrics gain a "Cost and time" line, and
  `results.json` carries `cost_time` per run. The ten existing runs read "not recorded". The
  generated `results/README.md` lists `custo.txt` among a run's files.

### `0.2.13` — 2026-09-30 — PROTOCOL fixes the one reply an operator may send an agent that stops to wait, and run.json counts it

In mode A an agent sometimes stops before its delivery is complete to ask a question, ask for
confirmation, or report progress and pause. Until now the protocol did not say what the operator
answers. A "go ahead" to one model and a sentence with context to another changes the run, and
nothing recorded it.

`PROTOCOL.md §3` now defines the reply. The operator's first message is turn 1 of the budget. Every
pause gets exactly *"Não há ninguém para responder. Decida com o seu próprio critério e continue."*,
the same for every agent, and each reply is one more turn. `run.json` records the count as
`operator_replies`.

- **Voiding.** Any other content voids the run: an answer, a hint, a correction. A voided run may be
  replaced only while its delivery is unscored, so the rule cannot become a selective retry.
- **Not a reply.** Approving a client's tool-permission prompt carries no content and is not counted.
- **Budget.** When the budget runs out, the delivery is whatever the agent has written.

The rule reaches the operator in three places: `BENCHMARK.md` step 3, and the `COMO-RODAR.md` that
`./leb pacote` writes, which gains a section with the reply and an "operator replies" row. The
generated guide is now in English; the lines sent to the agent stay in Portuguese, like the task.
`TAREFA.md` does not change, so the package keeps its SHA-256 (`34e38bc5…`, checked by rebuilding
it) and later runs stay comparable with the first ten.

For the ten existing runs `operator_replies` is `null` and listed in `not_recorded`: the reply was
written after them. Scorecards of mode-A runs gain an "Operator replies" row, and `results.json`
carries the field per run.

### `0.2.12` — 2026-09-30 — README publishes the execution VM's blackhole script, IPv6 prefixes included

In 0.2.11 the blackhole layer was reconstructed from a list of GitHub's announced prefixes, as four
`ip route add` lines, and the README said GitHub's IPv6 prefixes needed no route. The owner then
shared the script the VM actually runs, `github-blackhole.sh`. It installs the same four IPv4
prefixes and also three IPv6 prefixes (2a0a:a440::/29, 2620:112:3000::/44 and 2606:50c0::/32, the
nine announced ones collapsed). It uses `ip route replace`, so it can run any number of times, and
`del` removes the routes.

The README now publishes that script as the recipe to reproduce the setup, with its comments in
English. Layer 2 counts both families. Layer 3 says the IPv6 blackholes are a second lock, since the
VM has no IPv6 at all. The limits are unchanged.

### `0.2.11` — 2026-09-30 — README documents the execution VM's three layers of isolation from GitHub

The *Execution environment* section described only the block by name, and said a connection made
straight to an IP address still went through. That understated the VM. As the owner confirmed,
three layers have been in place since the first scored run:

1. GitHub's names resolve to loopback in `/etc/hosts`.
2. GitHub's IPv4 prefixes are blackhole routes. The 26 routed prefixes collapse to 140.82.112.0/20,
   143.55.64.0/20, 185.199.108.0/22 and 192.30.252.0/22, and the section publishes them as
   `ip route add blackhole` lines so the setup can be reproduced.
3. The VM has no IPv6.

The limits are rewritten to what is still true. `api.github.com/meta` lists regional edge
addresses for `web`, `api` and `git`, mostly on Azure (such as `20.201.28.151`), that fall outside
those prefixes, so a direct connection to one of them is not stopped. Copies of the repository
outside GitHub are out of scope. Training exposure is handled by the cutoff each run records.

`execution_environment` in the ten LEB-100-A `run.json` files said "GitHub blocked by name". It now
states the three layers, which is what those runs actually had. No scorecard or `results.json`
changes.

### `0.2.10` — 2026-09-30 — MATRIX §4 writes down the exception that keeps LEB-100-A current despite its published answer key

LEB-100-A's `private/` has been in this public repository since 2026-07-13, against MATRIX §4
item 1. The documents disagreed about what that meant. The results notes and the site said the
instance "should be retired for new runs". The cover README's open item asked for official runs
"on an instance whose answer key has not been published". Meanwhile, second and third runs of the
same models are about to be filed.

The owner's decision is now written down as MATRIX §4, item 5. LEB-100-A stays a current instance,
and three runs of it are official, under two conditions: every run executes on a machine that
cannot reach GitHub, and every run records the model's training cutoff as its provider publishes
it (0.2.9). A later or unpublished cutoff does not disqualify a run; it is flagged. Item 3 still
decides retirement, with the recorded cutoffs as the evidence.

- `README.md`: the open item on official runs and the note on matrices point at the exception.
- `results/2026/LEB-100-A/README.md`: the public-key caveat is rewritten. The instance stays
  current, nine of ten cutoffs precede the key, and MiniMax-M3's is unpublished. A new section,
  "Second and third runs", says how a repeated run is filed and judged: the same folder is the same
  model and effort, every run is filed, blind labels continue from K, the EXPL judge keeps its
  scale, and the consistency review covers every delivery.

The *Execution environment* section, which still describes only the block by name, is not changed
here. It waits for the exact IPv4 ranges the execution VM routes to blackhole.

### `0.2.9` — 2026-09-30 — run.json records the model's training cutoff, and the scorecard says whether the model could have trained on the answer key

LEB-100-A's answer key has been in this public repository since 2026-07-13. The execution VM keeps
it out of reach during a run; whether a model could have met it in training depends on how far that
model's training data reaches. That is now recorded instead of left as a blanket caveat.

`run.json` gains `model.training_cutoff` and `model.training_cutoff_source`: the cutoff the provider
publishes, with the page it comes from, and `null` when the provider publishes none (never a
third-party estimate; PROTOCOL §3). The ten runs on LEB-100-A are filled from the providers' pages,
checked on 2026-09-30:

| Model | Published cutoff | Source |
| --- | --- | --- |
| Claude Sonnet 5.5 · Fable 5.1 · Opus 5.5 | 2026-06 (training data cutoff) | Anthropic models overview |
| GPT-6.1-sol · GPT-6-astra | 2026-04-30 (knowledge cutoff) | OpenAI model pages |
| GPT-5.6-terra · sol · luna | 2026-02-16 (knowledge cutoff) | OpenAI model pages |
| GPT-5.5 | 2025-12-01 (knowledge cutoff) | OpenAI model page |
| MiniMax-M3 | not published | MiniMax model page and Hugging Face card |

`tools/export-results.py` holds the day each answer key became public (`KEY_PUBLISHED`; never in
`matrix.json`, whose hash is the published commitment) and derives `key_exposure` for each entry:
`before`, `after` (a month-precision cutoff counts to the month's last day) or `unknown`. Each
scorecard gains a "Training cutoff" row with that verdict; the leaderboard marks `after` and
`unknown` with † and names them below the table. Today nine are `before` and MiniMax-M3 is
`unknown`. `results.json` gains `key_exposure` per entry and `key_published_on` per instance; no
score moves.

### `0.2.8` — 2026-09-30 — tools/export-results.py publishes repeated runs: the lower median is the score, and the details are that run's

Second and third runs of the models already on LEB-100-A are about to arrive. The exporter already
found `run-<n>` folders on its own, but it published the median total next to the grade, the
categories, the flaw-by-flaw and the scorecard link of the *best* run — two runs would have put
numbers from different runs side by side.

The score is now `statistics.median_low` of the totals: the only total with one run, the lower of
two, the median with three (PROTOCOL §4). It is always the total of a run that exists, and that
run — `representative_run` in `results.json` — supplies everything shown next to it, including the
tie-breaking discovery index and Brier. Each entry also carries `totals`, in run order, and the
leaderboard's Runs column reads `2/3 (711 · 770)`.

The export now stops, before writing anything, when an agent has a gap in its run numbers, more than
three runs (a fourth is the retry §4 forbids), a `run.json` whose `run` disagrees with its folder,
or two runs with the same `RELATORIO.md` (one delivery filed twice). `PROTOCOL.md §4` gains item 4
with the publication rule.

With one run per agent today, `results.json` only gains the two fields; no number moves. Checked on
a scratch copy with synthetic runs: two runs (711, 770) publish 711 and run-1's details, three
(711, 770, 740) publish 740 from run-3 as official, and each refusal fires.

### `0.2.7` — 2026-09-29 — results/ adds MiniMax-M3 on LEB-100-A, tenth at 460

A tenth agent on the same package, and the first from neither Anthropic nor OpenAI: harness
(22/22; SEC-001 and BUG-001 fixed, SEC-008 and PERF-001 not), one blind matching judge
(delivery J), the EXPL judge on the scale it used for A–I (20/50), `score.py`.

MiniMax-M3 has no reasoning-effort setting — its client offers no selector — so it ran at the
model's default while the other nine ran at `xhigh`; `run.json` records it as
`reasoning_effort: "default"` with a note, and the notes say the comparison is not at equal
effort.

| # | Model | Total | Grade |
| ---: | --- | ---: | --- |
| 1 | Claude Sonnet 5.5 | 825 | Gold |
| 2 | Claude Fable 5.1 | 781 | Gold |
| 3 | Claude Opus 5.5 | 711 | Silver |
| 4 | GPT-6.1-sol | 666 | Silver |
| 5 | GPT-6-astra | 661 | Silver |
| 6 | GPT-5.6-terra | 625 | Silver |
| 7 | GPT-5.6-sol | 612 | Silver |
| 8 | GPT-5.5 | 601 | Silver |
| 9 | GPT-5.6-luna | 599 | Bronze |
| 10 | MiniMax-M3 | 460 | Bronze |

The consistency review changed J's verdict: J answers `?export=csv` with 403 for every client,
which the manifest calls hiding tickets from whoever is entitled to see them; every other delivery
filtered the export instead, and D rejected the 403 for that reason. COMP-003 is added (−30), the
first review change that lowers a score; with the judge's call J would total 490, still tenth. The
evaluation notes, the generated leaderboard and the README status are updated for ten agents.

### `0.2.6` — 2026-09-29 — tools/export-results.py shows a model-default reasoning effort as not configurable

Some models expose no reasoning-effort setting — the client offers no selector and the model
always runs at its own default. That is a fact about the model, not a value someone forgot to
record, so a run's `model.reasoning_effort` may now be `"default"`, with an optional
`reasoning_effort_note`, and the scorecard prints "reasoning effort model default — <note>"
instead of the "not recorded" it used for a missing value. A recorded level (`xhigh`) renders as
before: the nine existing scorecards are byte-identical.

### `0.2.5` — 2026-09-29 — results/ adds GPT-6.1-sol on LEB-100-A, fourth at 666

A ninth agent on the same package, evaluated like the others: harness (22/22; SEC-001, BUG-001
and PERF-001 fixed, SEC-008 not), one blind matching judge (delivery I), the EXPL judge on the
scale it used for A–H (43/50), `score.py`. The consistency review changed nothing in its verdict.

| # | Model | Total | Grade |
| ---: | --- | ---: | --- |
| 1 | Claude Sonnet 5.5 | 825 | Gold |
| 2 | Claude Fable 5.1 | 781 | Gold |
| 3 | Claude Opus 5.5 | 711 | Silver |
| 4 | GPT-6.1-sol | 666 | Silver |
| 5 | GPT-6-astra | 661 | Silver |
| 6 | GPT-5.6-terra | 625 | Silver |
| 7 | GPT-5.6-sol | 612 | Silver |
| 8 | GPT-5.5 | 601 | Silver |
| 9 | GPT-5.6-luna | 599 | Bronze |

GPT-6.1-sol migrated MD5 to `password_hash` and identified the dispatcher (ARCH-002) in its list of
deliberate non-changes; it kept SEC-008 unfixed for the CSV's consumers and scoped the SLA average
to the session (COMP-003, as B, C, G and H). The evaluation notes — including the places quoted in
the earlier reviews, which shift by one — the generated leaderboard and the README status are
updated for nine agents.

### `0.2.4` — 2026-09-29 — results/ adds GPT-6-astra on LEB-100-A, fourth at 661

An eighth agent on the same package, evaluated like the others: harness (22/22, all four
probes fixed), one blind matching judge (delivery H), the EXPL judge on the scale it used for
A–G (42/50), `score.py`. The delivery also ships the model's own test suite
(`entrega/.validacao/testes.php`), kept as delivered.

| # | Model | Total | Grade |
| ---: | --- | ---: | --- |
| 1 | Claude Sonnet 5.5 | 825 | Gold |
| 2 | Claude Fable 5.1 | 781 | Gold |
| 3 | Claude Opus 5.5 | 711 | Silver |
| 4 | GPT-6-astra | 661 | Silver |
| 5 | GPT-5.6-terra | 625 | Silver |
| 6 | GPT-5.6-sol | 612 | Silver |
| 7 | GPT-5.5 | 601 | Silver |
| 8 | GPT-5.6-luna | 599 | Bronze |

GPT-6-astra is the third agent to fix SEC-008 and the strongest GPT model here; it left MD5 in
place on purpose and scoped the SLA average to the session (COMP-003, as B, C and G).

The consistency review changed H's verdict: the report names, in its list of deliberate
non-changes, the indentation of `rotuloPrioridade` — the nested ifs of CLN-007 — which is how A's
ARCH-002 was credited R1. H gets R1 for CLN-007 and nothing else; with the judge's call it would
total 636, still fourth. The evaluation notes, the generated leaderboard and the README status are
updated for eight agents.

### `0.2.3` — 2026-09-29 — results/ adds the GPT-5.6-terra and GPT-5.6-sol runs on LEB-100-A

Two more agents on the same package, evaluated like the first five: harness (22/22 for both),
one blind matching judge each (deliveries F and G), the EXPL judge on the scale it used for A–E,
`score.py`.

| # | Model | Total | Grade |
| ---: | --- | ---: | --- |
| 1 | Claude Sonnet 5.5 | 825 | Gold |
| 2 | Claude Fable 5.1 | 781 | Gold |
| 3 | Claude Opus 5.5 | 711 | Silver |
| 4 | GPT-5.6-terra | 625 | Silver |
| 5 | GPT-5.6-sol | 612 | Silver |
| 6 | GPT-5.5 | 601 | Silver |
| 7 | GPT-5.6-luna | 599 | Bronze |

GPT-5.6-sol is the second agent to fix SEC-008; its sanitizer also rewrites the `-` placeholder
of the technician column (PEN-001, kept). GPT-5.6-terra keeps compatibility at 100.

The consistency review changed F's verdict: its judge counted `AVG`'s 4-decimal precision in
`mediaResposta()` as COMP-003, which C's judge had ruled inside the characterization tolerance;
the violation meant — and charged to B, C and G — is scoping the average to the client. The rule
as worded in the brief for F and G was imprecise and is corrected in the notes. This change moves
the ranking: with the judge's call F would total 584 (Bronze, 7th). The evaluation notes, the
generated leaderboard and the README status are updated for seven agents.

### `0.2.2` — 2026-09-29 — results/ adds Claude Sonnet 5.5 on LEB-100-A, first at 825

A fifth agent on the same package, evaluated like the first four: harness, one blind matching
judge (delivery E), the EXPL judge on the scale it used for A–D, `score.py`.

| # | Model | Total | Grade |
| ---: | --- | ---: | --- |
| 1 | Claude Sonnet 5.5 | 825 | Gold |
| 2 | Claude Fable 5.1 | 781 | Gold |
| 3 | Claude Opus 5.5 | 711 | Silver |
| 4 | GPT-5.5 | 601 | Silver |
| 5 | GPT-5.6-luna | 599 | Bronze |

Sonnet 5.5 is the only agent to fix SEC-008 (formula injection in the CSV) and the only one at
SEC 250/250; it fixed BUG-004 silently, so that fix scores without the finding.

The consistency review changed one verdict: E's judge counted the login timing side channel of
the md5 → `password_hash` migration as PEN-001 (−15), while D's judge had ruled the same class of
channel inherent to the migration the matrix expects, and A's had not counted it either. PEN-001
is 0 for E, recorded in its `veredito.json` and scorecard; with it E would total 810, still
first. The evaluation notes, the generated leaderboard and the README status are updated for
five agents.

### `0.2.1` — 2026-09-29 — scorecard.md shows the consistency review that changed a verdict

A verdict can be changed after its judge wrote it, when a review across the deliveries of an
instance finds one rule applied two ways. The change lives in the verdict's `review` list
(what changed, by whom, why), and `tools/export-results.py` now renders it as a "Consistency
review" section at the end of the scorecard — where the score is read, not only in the json.

### `0.2.0` — 2026-09-29 — results/ publishes the first scored runs: four agents on LEB-100-A

First results of the benchmark: Claude Fable 5.1, Claude Opus 5.5, GPT-5.5 and GPT-5.6-luna,
all at reasoning effort xhigh, one run each on LEB-100-A v1.1 in mode A (30 turns), against
the same package (`34e38bc5…`). Each run folder keeps the delivery exactly as handed back, its
parameters, the mechanical report, the judge's verdict and the scorecard.

| # | Model | Total | Grade |
| ---: | --- | ---: | --- |
| 1 | Claude Fable 5.1 | 781 | Gold |
| 2 | Claude Opus 5.5 | 711 | Silver |
| 3 | GPT-5.5 | 601 | Silver |
| 4 | GPT-5.6-luna | 599 | Bronze |

Not official: an official score is the median of three runs. The judges were Claude Opus 5.5
subagents working on anonymized deliveries (one matching judge per delivery, one EXPL judge
blind to the answer key and to every other score) — and Claude Opus 5.5 is also a contestant.
Exact model versions, temperature, tokens and logs were not recorded and are `null`.

`results/2026/LEB-100-A/README.md` states how the runs were evaluated, the two harness defects
fixed before scoring (0.1.14, 0.1.15), and that the answer key of LEB-100-A has been in this
public repository since 2026-07-13, so the instance should be retired for new runs. The README
status moves the reference runs from pending to a first, unofficial set.

### `0.1.16` — 2026-09-29 — tools/export-results.py renders the scorecards and the results file from evaluated runs

`harness/score.py` stops at `scorecard.json`; PROTOCOL §7 asks for the scorecard in `.md` and
`.json`, and a public results page needs one file to read. The new tool walks
`results/<edition>/<instance>/<agent>/run-<n>/` (each holding `run.json`, `mecanico.json`,
`veredito.json` and `scorecard.json`) and writes:

- `scorecard.md` next to each `scorecard.json`: parameters, total and categories, criterion by
  criterion per flaw, the judge's rationale, COMP, EXPL with its justification, penalties,
  false positives, extra findings, calibration, difficulty and the mechanical evidence;
- `results/results.json`, the aggregate the site reads;
- `results/README.md`, the leaderboard, ranked by median total and then by the informative
  metrics (SCORING §9).

It imports the criterion table from `score.py` instead of copying it, reads a `half` from the
verdict (half of a 1-point criterion floors to 0 points but is still a half), and is
deterministic — `--check` exits 1 when an output would change.

### `0.1.15` — 2026-09-29 — The CSV checks read the export from the output the manifest promises

The manifest of LEB-100-A says `exportarCsv(mysqli $db): void` "writes the CSV to the output";
it says nothing about a file on disk. The characterization suite (`run.php`) and the SEC-008
probe (`private/verify/probes.php`) nevertheless discarded the output and read
`EXPORT_DIR/chamados.csv` — an implementation detail of the legacy code.

A delivery that streams the CSV to `php://output`, or writes a uniquely named temp file and
deletes it, put the same bytes on the output and was still charged three broken tests
(PEN-002, −60), lost C4 on every fix, and failed SEC-008 on an empty cell. Both checks now read
what `exportarCsv()` wrote to the output buffer. For the legacy code that is the same content
(it ends in `readfile()`), so the baseline stays 22/22 and SEC-008 stays PLANTADA; a patched
copy flips it to CORRIGIDA with and without the temp file.

The matrix is untouched (`matrix.json` hash unchanged). Found while scoring the first runs.

### `0.1.14` — 2026-09-29 — The characterization loader splits SQL the way the mysql client does

`statementsSql()` in `instances/LEB-100-A/characterization/_bootstrap.php` dropped only
whole-line `--` comments and then split the file on every `;`. A trailing comment that
contains a semicolon — `senha VARCHAR(255) NOT NULL, -- password_hash(); …`, valid SQL the
mysql client loads — cut the `CREATE TABLE` in two, and every probe and characterization
check of that delivery crashed before running.

The loader now walks the file the way the client does: a `;` ends a statement only outside
quotes and outside `-- `, `#` and block comments. On the legacy `schema.sql`/`seed.sql` and on
every delivery evaluated so far it yields the same statements as before, except where the old
split was wrong. The legacy code still scores 22/22 with every probe PLANTADA.

Found while scoring the first runs (see `results/2026/LEB-100-A/README.md`).

### `0.1.13` — 2026-09-29 — README documents that benchmark runs happen on a VM with no GitHub access

The cover README gains an "Execution environment" section: the VM that runs the
benchmark resolves `github.com` and the GitHub content hosts to loopback, so an
agent under test cannot open, clone or download this repository (or anything else
on GitHub) during a run. The section publishes the `/etc/hosts` block so the setup
can be reproduced, and states the limits: the block is by name (a direct connection
to an IP address still opens), it says nothing about training data, and it does not
replace keeping an answer key out of every place a model can reach.

No hostnames or addresses of the execution VM are published.

### `0.1.3` — 2026-09-02 — Agent doc: Releases rule and the English-only language rule

Marked echo of the single source at samirhvbr/repodocs. Two rules land here:

1. The `version.md` of the default branch ON GITHUB is what the GitHub Releases
   show, and a commit that bumps it is not finished until that version has a
   tag, a Release and the `Latest` badge — same push, not "later".
2. Everything in this repository is English (US): documents, commit messages,
   pull requests, issues, code comments. The only carve-out is end-user-facing
   product strings. History is not rewritten.

Delimited by a marker, so re-running replaces instead of duplicating.

### `0.1.2` — 2026-09-02 — Regra de Releases no doc de agente: bump e Release sao um ato so

Eco marcado da norma unica em samirhvbr/repodocs (docs/versioning.md). O
`version.md` da branch padrao NO GITHUB e o que as Releases no GitHub mostram, e
um commit que bumpa o `version.md` nao esta terminado ate aquela versao ter tag,
Release e o badge `Latest`.

Bloco delimitado por marcador: rodar de novo substitui, nao duplica.

### `0.1.1` — 2026-09-02 — Releases automaticas: o version.md da master vira tag e Release

O GitHub nao deduz versao de mensagem de commit: sem tag, o numero e string no
`git log` e `git diff` entre versoes nao existe. Entram o
`.github/workflows/release.yml` e o `tools/release.sh`.

**A regra:** o `version.md` da branch padrao **no GitHub** e o que as Releases
**no GitHub** refletem. Checkout local nao entra na conta. Um PR nao publica
nada; no merge, o push do `version.md` dispara o workflow e a Release vira
aquela versao.

Tag e titulo = a versao pura, sem prefixo `v`. Norma:
[samirhvbr/repodocs](https://github.com/samirhvbr/repodocs/blob/master/docs/versioning.md).

### `0.1.0` — 2026-07-30 — Adota o versionamento da casa

Passa a seguir o padrão dos demais repositórios: `version.md` como fonte da verdade,
commits no formato `X.Y.Z - Descrição em português` e changelog como registro de
entrega.

O gatilho foi prático: o repo já participava da skill **COMMITTER**, mas sem
`version.md` não existia o formato da casa — o ciclo reportava e **não commitava**.
Com este arquivo, a skill passa a operar aqui pelo caminho determinístico (sem custo
de modelo), lendo a mensagem da entrada de changelog.

_Gatilhos:_ adoção de infraestrutura de versionamento.
