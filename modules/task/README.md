# Task

> Everything that runs outside a request: scheduled tasks, maintenance actions an admin starts by hand, the message
> workers that pick up work a request hands off, the run log, and the heartbeat that tells whether the workers are
> alive. Every module and plugin registers its periodic and its on-demand work here. Built and guarded as described
> in [modules/README.md](../README.md).

## Two kinds of process run beside the web server

```mermaid
flowchart LR
    subgraph sch["Scheduler - one active, a second waits on the lock"]
        s[messenger:consume scheduler_default] --> due{task due}
        due -->|inline| run[Runner]
        due -->|offloaded| redispatch[redispatch to async]
    end
    subgraph wrk["Workers - any number, retryable"]
        w[messenger:consume async] --> run2[Runner or another handler]
        run2 -->|retries exhausted| failed[(mod_task_message)]
    end
    redispatch -.->|Valkey stream| w
    run --> log[(mod_task_run)]
    run2 --> log
```

- **The scheduler** consumes the `scheduler_default` transport. Its schedule is locked through the Valkey lock store
  and stateful in its own pool, `cache.task_schedule`, so a second scheduler stands by without doubling a run, and a
  restart neither skips nor repeats one. The pool stays out of `cache.app` because every deploy clears that, and a lost
  checkpoint skips the slot that is due.
- **The workers** consume `async`, a Valkey stream. Each consumer is named after its host, a message whose consumer
  died is taken over after the transport's `redeliver_timeout`, and the consumers of gone hosts are removed so the
  group does not grow with every deploy.
- **A failed message** is retried per the `async` transport's `retry_strategy`
  (`modules/task/config/packages/messenger.yaml`), then lands in the Doctrine failure transport (`mod_task_message`),
  where it stays until someone retries or deletes it.

## A task declares its own cadence

A class implementing `TaskInterface` is a task: a stable identifier, a `Cadence`, a one-paragraph English
description shown on its detail page, and a `run()` that returns a `Result`. It needs no wiring: `Registry` collects
every implementation, and `ScheduleProvider` turns each one into a recurring message.

- `Cadence::$cron` is a cron expression in the server's timezone. A time window such as "only during the day" belongs
  in the expression, not in an `if` inside the task.
- `Cadence::$jitterSeconds` spreads daily tasks so they do not all start at the same second; the delay is derived
  from the identifier and the slot, so a restart does not lose it and the Tasks page shows the real next run.
- `Cadence::$offloaded` sends the run to a worker instead of running it in the scheduler process. Use it for anything
  that takes more than a few seconds, so the scheduler stays on time.

`RunRetention` is the reference task; it keeps `mod_task_run` to `RunRetention::KEEP_DAYS`.

## A task that knows its next work is woken for it

A task whose work falls due at a known moment implements `WakeableInterface`: `nextDue()` answers from its own rows
when a run next finds something to do, and null when nothing is ahead. Its cadence then is only the safety check, set
as wide as a lost wake-up may cost.

```mermaid
flowchart LR
    subgraph req["Request time - somebody is waiting"]
        row[row written] --> wake["wakeAt(task, moment)"]
    end
    subgraph wrk["Workers - any number, retryable"]
        look{an alarm is due} -->|taken by one worker| run[Runner]
        run --> next["nextDue()"]
    end
    wake -.-> alarms[("task:alarms in Valkey<br/>the earliest moment per task")]
    alarms -.-> look
    next -.-> alarms
    cadence[safety check on the cadence] -.-> run
```

- **Whoever writes the row passes the moment** to `TriggerInterface::wakeAt()`; an earlier alarm that is already set
  stays. After every run the runner sets the next alarm from `nextDue()`, so one run repairs a lost one.
- **`nextDue()` answers strictly after the given moment, a run works everything due up to it.** A row the run could
  not finish is therefore left to the safety check instead of ringing again at once.
- **`Pace` asks less and less often.** For a wait on an outside service it turns the start of the wait into a list of
  steps, computed from the row's age, without an attempt counter.
- **One run of a task at a time.** The runner holds a lock per task; a start that finds it taken is postponed by a few
  seconds, not lost.

`Action\Drain` is the reference task.

## The row is the record, the message is a doorbell

Work a request hands off is written to its own table first: a mail queue row, a push queue row, an invoice. The
message dispatched after the flush only says "there is work", and its handler claims rows with a lease. A lost
message therefore loses nothing, and every doorbell has a slow task beside it that drains whatever is left, such as
`email-queue`. A message carries an identifier at most, never the data it stands for.

`TriggerInterface::runSoon()` is the doorbell for a task: it sends one run of that task to a worker now - for example
`recurring-events` after an event series is edited - so nobody waits for the next scheduled run.

## Every run is recorded, whichever process ran it

`Runner` executes a task, times it, catches anything it throws (logged, recorded as `exception`) and writes one
`mod_task_run` row with the host. The scheduler, the workers and `app:task:run` all go through it, so the run log is
the same whatever started the run.

## A maintenance action runs once, when an admin asks

A class implementing `ActionInterface` is work that has no cadence: importing reference data, recalculating a derived
value, restoring defaults, a diagnostic. It declares a section (`ActionSection`), a label, a description, the
parameters its form asks for (`ActionParameter`) and a few facts about the current state to show beside the form.

```mermaid
sequenceDiagram
    actor Admin
    participant Page as Maintenance page
    participant Row as mod_task_action_request
    participant Worker
    participant Drain as task action-drain
    Admin->>Page: submit the form, or play on the row
    Page->>Row: pending row with the values
    Page-->>Worker: RunAction(id) on async
    loop while the action returns a cursor
        Worker->>Row: lock per action, lease, running
        Worker->>Row: pending again with the cursor and the progress
        Worker-->>Worker: RunAction(id)
    end
    Worker->>Row: done or failed, plus one mod_task_run row
    Drain->>Row: lease expired - failed, never rerun
    Drain->>Worker: still pending after the grace period - run it
```

- **The request row is the record** and `RunAction` is its doorbell, as for every other hand-off. The row keeps who
  asked, the values, the state and the result; the run also lands in the run log, so the Tasks page lists actions
  beside tasks.
- **A long action splits itself.** `run()` receives the cursor its previous step returned; a `Result` with
  `continueFrom` puts the request back to `pending` with that cursor and its message as the progress, and rings the
  doorbell again. A result without one finishes the request, and the run log gets one row for the whole request,
  timed from its first step. The lease (`Runner::LEASE_SECONDS`) covers one step, so an action that may run longer
  returns a cursor. The geo module's `ImportAction` is the reference.
- **One request per action at a time.** A request does not start while another of the same action is part-way
  through its steps; it stays pending and the drain picks it up later.
- **An interrupted action is not rerun.** Not every action is safe twice, so a request whose lease expired is marked
  failed and the admin queues it again. A request still pending after `Drain::GRACE_SECONDS` lost its message and is
  run by the drain.
- **Remembered values.** A parameter built with `remembered: true` gets a settings form on the action's page; its
  saved value pre-fills the run form and is readable through `ActionSettingsInterface`, so a scheduled task can reuse
  what the admin chose.

The Maintenance page holds what an admin starts deliberately and expects to finish; the Tasks page holds what runs on
its own, and its "run now" only runs a task early. Work that must happen on a schedule is a task even if an admin
sometimes triggers it.

## The heartbeat lives in Valkey

Every worker and scheduler process writes `task:heartbeat:<host>:<pid>` with a `Heartbeat::TTL_SECONDS` expiry while
it runs, and deletes it when it stops. A missing key means the process is gone; `Heartbeat::alive()` lists what is
running.

## The contract

| Chain shape         | Seam                | Answers                                        |
|---------------------|---------------------|------------------------------------------------|
| union, every task   | `TaskInterface`     | one unit of periodic work and its cadence      |
| on such a task      | `WakeableInterface` | when its next work is due                      |
| union, every action | `ActionInterface`   | one unit of on-demand work, its form and facts |

`TriggerInterface` sends one run of a task to a worker now, or at a given moment. `ActionQueueInterface` queues an action from a page of
its own and reads its newest request - optionally the newest whose values match, so a page that queues one action per
record shows only its own - so a page can show progress without the Maintenance page; core's Import / Export tab is
the reference. `RunLogInterface` and `HealthInterface` expose the run log and the worker health to other consumers,
such as an API or a status page, and both queues can forget their requesters and failed messages for anonymizing a
copied instance.

## Surfaces

- **Tasks page** - every task with its mode, cadence, next and last run and "run now"; the run log; the queue with the live
  workers and the failed messages to retry or delete.
- **Maintenance page** - every action grouped by section, with its facts, run form, remembered-values form and recent
  requests.
- **Commands** - `app:task:list`, `app:task:run <identifier>` (one recorded run, non-zero exit on failure) and
  `messenger:stop-workers` (`just workerRestart`).

## Becoming a consumer

1. **Periodic work:** implement `TaskInterface`. While its plugin is switched off, the task drops out of the schedule
   and the Tasks page, like every other member of a core chain. Implement `WakeableInterface` instead when the rows
   say when the work is due.
2. **On-demand work an admin starts:** implement `ActionInterface`. Its `run()` executes on a worker and returns a
   `Result` like a task; work longer than one lease returns a cursor and continues from it. The geo module's
   `ImportAction` is the reference.
3. **Work handed off by a request:** a message class routed to `async`, and a handler marked `#[AsMessageHandler]`.
   Follow the doorbell rule and add a backstop task.
4. **State between messages:** a worker handles many messages in one process, and Messenger resets only services that
   implement `ResetInterface`. A service that memoizes rows, entities, the current user or anything else that can
   differ between two messages implements it and clears that state in `reset()`. The entity manager is cleared after
   every message, so a kept entity would be detached anyway.

Switching a plugin on or off asks every worker and scheduler to restart (Messenger's restart signal), so the schedule
and the chains are rebuilt within seconds.
