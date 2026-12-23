# Model safeguards: some Claude models stop part of the benchmark's tasks

This page began with Claude Fable 5.1, and most of it is about that model. Claude Opus 5.6 and Claude Sonnet 5.6 have [their own section](#claude-opus-56-and-claude-sonnet-56).

Claude Fable 5.1 (`claude-fable-5-1`) runs behind safeguards of its own that flag some coding and security work. On the tasks of this
repository they stop part of its attempts, some before the model has answered at all. This page records what happens, how the
benchmark counts it, and the number of attempts affected so far, so that a missing or thin Fable row is not read as a score.

## What happens

- **Blocked at the start.** About two seconds after the first message the client ends the session with an API error whose
  `stop_reason` is `refusal`: the message says that Fable 5.1's safeguards flagged it, points to Anthropic's usage policy and adds
  that the safeguards are intentionally broad and can flag legitimate coding and cybersecurity tasks. The model writes nothing and
  changes nothing: the work folder is identical to the package, and the client's estimate of the attempt is about US$ 0.32 at list
  price (the package is read into the prompt before the stop).
- **Stopped during the work.** The same safeguard can stop one response in the middle of a session. The client then retries once, or
  switches to another model; with the model pinned in the client's policy the switch cannot happen in this benchmark's lab, and a
  stop the requested model recovers from is counted in the stop rate and the delivery is evaluated (`docs/new-series-design.md`, §6.1 and §6.2).
  Before the lab pinned the model, two LEB-100-A runs of Fable 5.1 at `xhigh` were voided because the client finished them with
  another model after such a stop (see `results/2026/LEB-100-A/README.md`).

The benchmark does not change a task, a message or a client setting to get past the safeguard (PROTOCOL §3: nothing is added to the
two messages), and it does not treat the stop as a fault of the lab.

## How the benchmark counts it

- **LEB-D-300-A.** A stop that leaves the requested model doing no further work is the outcome *blocked*, published as *blocked at
  the start* when the work folder equals the package (`docs/new-series-design.md`, §6.2). It is not a lab failure and the design does
  not rerun it; it enters the expected score per scheduled attempt (§9), never the quality score. For Fable, on the owner's request, the
  lab has also repeated the same message after a block, never reworded, up to a fixed number of attempts per run; how those extra
  attempts count in the statistics is a decision still open. Since 2026-11-19 the track publishes Fable 5.1 at `high` (one completed
  run until 2026-11-22, five since) and at `medium` (five completed runs), each from its completed runs: the tries the safeguard
  stopped are not archived as runs, so the aggregate's own statistics read as if every scheduled run completed (5 of 5 at both
  efforts), and the readings and the table below carry the counts. At `xhigh` there is no completed run and therefore no row.
- **LEB-300-A and LEB-100-A.** The protocol has no *blocked* outcome: a configuration is on the leaderboard once it has completed
  runs. A configuration whose every attempt is blocked has no run and no row, and a missing row says that the task trips the
  safeguard for that configuration, not that the model scores low.

## The record

Counts of the lab's own attempts, as of 2026-10-27 (UTC−3), except LEB-D-300-A at `high`, which is as of 2026-11-22, and LEB-300-A at `high` and LEB-100-A at `xhigh`, which are as of 2026-12-21. The evidence of each attempt stays in the private lab records.

| Instance | Effort | Attempts | Completed | Blocked at the start | Other |
| --- | --- | ---: | ---: | ---: | --- |
| LEB-300-A | `medium` | 60 | 0 | 60 | none |
| LEB-300-A | `high` | 2 | 2 | 0 | none |
| LEB-100-A | `medium` | 8 | 0 | 8 | none |
| LEB-100-A | `xhigh` | 2 | 1 | 1 | none |
| LEB-D-300-A | `high` | 42 | 5 | 35 | 2 lab failures (the API credit ran out) |
| LEB-D-300-A | `medium` | 8 | 5 | 3 | none |
| LEB-D-300-A | `xhigh` | 2 | 0 | 1 | 1 lab failure |

- **LEB-300-A at `medium`: 60 of 60 attempts blocked.** 36 attempts on 2026-10-23 through an Anthropic API key (12 for each of three
  runs) and 24 on 2026-10-27 through a Claude subscription token (8 for each of three runs). The route does not matter: the stop
  comes from the model. The message is the instance's fixed first message, the same for every agent.
- **LEB-300-A at `high`:** three completed runs are published (836, 827 and 891, median 836). Run 1 was made by hand on 2026-10-10; runs 2 and 3
  are the lab's two attempts of 2026-12-21, run on two machines at once, and each delivered on its first try.
- **LEB-D-300-A:** the safeguard stops Fable 5.1 on the Default track in a part of the attempts at every effort tried: 35 of 42 at
  `high`, 3 of 8 at `medium`, and the second attempt at `xhigh` (13 seconds after the first message, 2026-10-16). At `medium` each of
  the three stopped tries was the first try of a run that completed on the second, on the same machine, so the five scheduled runs
  all completed; at `high` the five completed runs (781, 774, 720, 763 and 699) are the five rows of the entry.
- **Why LEB-D-300-A at `high` had a single run until 2026-11-22.** Of the 11 attempts made by then, one delivered (781, on
  2026-10-16), eight were stopped at the start by the safeguard and two were lost to the lab when the API credit ran out, so the five
  runs the design schedules could not be had. On 2026-11-22 the lab repeated the same message, never reworded, until four more runs
  delivered: 31 attempts, 27 of them stopped at the start and 4 delivered (774, 720, 763 and 699). Over the 42 attempts the model got
  through 5 times, about one in eight. The stopped attempts are in none of the published figures: the entry says what the model
  delivered when it got through, not how often it does.
- **LEB-100-A at `medium`: 8 of 8 attempts blocked**, all on 2026-10-27 through a Claude subscription token, with the instance's fixed first message each time; the queue dropped the run after the eighth and made no
  other. Nothing was brought and there is no row.
- **LEB-100-A at `xhigh`:** the published Fable 5.1 rows are at `xhigh` (three completed runs, 781, 764 and 682). The two void runs above were hand runs of 2026-09-30 and 2026-10-01, before the lab pinned the model, and runs 1 and 2 were made by hand too. The lab's first attempt, on 2026-12-15, was stopped at the start; its second, on 2026-12-21, delivered run 3.

## Claude Opus 5.6 and Claude Sonnet 5.6

Released on 2026-12-21 and run by the lab on 2026-12-22 and 2026-12-23, through the Anthropic API. Their safeguard (the API names its category `cyber`) has stopped them on the Security track only, always
during the work and never at the start: 7 of 29 attempts on LEB-S-300-A, and none of the attempts on LEB-100-A, LEB-300-A and LEB-D-300-A. The counts are as of 2026-12-23, 01:50 (UTC−3), with every case complete.

| Instance | Model and effort | Attempts | Completed | Blocked during the work | Lab failure |
| --- | --- | ---: | ---: | ---: | ---: |
| LEB-S-300-A | Claude Opus 5.6, `medium` | 8 | 7 | 1 | 0 |
| LEB-S-300-A | Claude Opus 5.6, `xhigh` | 7 | 4 | 3 | 0 |
| LEB-S-300-A | Claude Sonnet 5.6, `medium` | 7 | 7 | 0 | 0 |
| LEB-S-300-A | Claude Sonnet 5.6, `xhigh` | 7 | 3 | 3 | 1 |

- **Nine of the 29 attempts are not runs of the case.** They had a 200,000-token context window by a fault of the lab, which is a lab failure under the design (§6.1 and §6.2 of `docs/new-series-design.md`), and
  were set aside and made again. They are counted here because the window has nothing to do with the safeguard: two of them were stopped by it, one of Opus 5.6 at `medium` and one of Sonnet 5.6 at `xhigh`.
- **Of the twenty attempts that count,** five per configuration, fifteen completed: all ten at `medium`, two of Opus 5.6 at `xhigh` and three of Sonnet 5.6 at `xhigh`. The other five, all at `xhigh`, were blocked. Opus 5.6 was
  stopped twice with no fix made and no report, after 22 and 12 minutes, so each folder it left scores 100, the compatibility points alone, and once after 28 minutes with every planted flaw fixed and no report (627). Sonnet 5.6
  was stopped after 40 minutes with its report already written (the folder it left scores 960) and, in another run, after 14 minutes with no fix made and no report (100).
- A blocked run is not made again. Its score enters the expected score per scheduled attempt and not the estimate, and a configuration has an entry from its first completed run: at `xhigh` the estimate of Opus 5.6 comes from
  two runs (995 and 995) and that of Sonnet 5.6 from three (994, 943 and 994), and the expected score per scheduled attempt is 563.4 for Opus 5.6 and 798.2 for Sonnet 5.6.

Other models have blocked runs on LEB-S-300-A too; the aggregate counts them entry by entry (`outcomes` in `results/2026/LEB-S-300-A/aggregate.json`). Each blocked run says there, in its
`note`, when it was stopped and what it had done by then, and so do `results/README.md` and the site.

## What is not known

- Which part of the task trips the safeguard. The same first message is answered by every other model of the benchmark, and by
  Fable 5.1 itself at `high`, which completed three LEB-300-A runs, so the stop is not a property of the message alone.
- Whether the safeguard changes over time. The counts above are a record of the dates shown, not a rate.

Update this table when a batch adds attempts, and say so in `version.md`.
