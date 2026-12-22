# Partitura Runtime — Delivery

The rules of planning, building, and reviewing code. **`mate-partitura-plan`** and **`mate-partitura-implement`** read the build rules and the Git, documentation, and review part; **`mate-partitura-review`** reads the latter. The design-time, platform, and ecosystem parts are read when a spec or a task touches them. Task **body templates** live only in `.partitura/task-templates.md`.

This file is an index for people, and for a session that cannot run `php bin/console partitura:context`. A skill reads the parts that command lists for it — never every part by default. Without the command: find the heading the skill cites in the table below and read that part, whole, with the editor file-read tool (**Read protocol**, `.partitura/shared-runtime.md`).

| Part | Headings |
| --- | --- |
| `.partitura/runtime-delivery-1.md` | Architecture Standards, Symfony Scaffolding Defaults (security baseline), Test Data — Factories & Stories, Testing Standards, Code quality gate |
| `.partitura/runtime-delivery-2.md` | Git Workflow — Gitflow, Technical Documentation, Code Review Gate |
| `.partitura/runtime-delivery-3.md` | Multi-tenancy, Data Architecture, Vendor & Package Policy, Local development environment |
| `.partitura/runtime-delivery-4.md` | CLI, Git Pipelines & Linux, CI/CD Pipeline, Versioning & Changelog, Security Disclosure Files, Optional integrations |
| `.partitura/runtime-delivery-5.md` | Symfony Ecosystem Expertise, Integrations & APIs, Internationalization & Localization |
