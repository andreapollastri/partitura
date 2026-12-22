# Partitura Runtime — Ops & Lifecycle

The lifecycle policies behind **`mate-partitura-feature`**, **`mate-partitura-bug`**, **`mate-partitura-prd`**, **`mate-partitura-ship`**, **`mate-partitura-usage`**, **`mate-partitura-schedule`**, **`mate-partitura-backstage`**, and **`mate-partitura-tracker`**. Each part has one audience: no skill reads them all. Logging a session to Lucille needs none of them — the command is in the `context` envelope.

This file is an index for people, and for a session that cannot run `php bin/console partitura:context`. A skill reads the parts that command lists for it — never every part by default. Without the command: find the heading the skill cites in the table below and read that part, whole, with the editor file-read tool (**Read protocol**, `.partitura/shared-runtime.md`).

| Part | Headings |
| --- | --- |
| `.partitura/runtime-ops-1.md` | PRD Living Document (when to update the PRD, per-skill PRD rules, PRD Revision History) |
| `.partitura/runtime-ops-2.md` | Maintenance & Support, Red Team & Penetration Testing |
| `.partitura/runtime-ops-3.md` | PRD Revision — kinds, identifier stability, impact on the backlog, procedure |
| `.partitura/runtime-ops-4.md` | Usage Ledger & Schedule |
| `.partitura/runtime-ops-5.md` | Developer Portal — Backstage |
| `.partitura/runtime-ops-6.md` | Project Trackers — Linear, Asana, Jira, Trello, ClickUp, Monday |
