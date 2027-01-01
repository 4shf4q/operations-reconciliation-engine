# AI development log

This project was developed with OpenAI Codex and Claude Code. The project owner set the requirements. This log records, in order, what each tool did. The roles are summarized in [Development approach and attribution](FINAL_TECHNICAL_REPORT.md#development-approach-and-attribution), and the state of the owner's review in [Review status](FINAL_TECHNICAL_REPORT.md#review-status).

## Log

Codex performed environment inspection and began the project bootstrap.

Codex implemented T0-T6, generated synthetic fixtures, ran recorded tests and benchmark observations, and authored project documentation.

Claude Code performed the independent review, wrote the corrections and regression tests for F1-F10, ran the comparison benchmarks and wrote CODE_REVIEW.md, OPTIMIZATION_REPORT.md and FINAL_BENCHMARKS.md. These are AI-assisted changes.

Phase C: Codex independently inspected the baseline-to-optimized changes, reran recorded tests and an optimized benchmark, checked publishable paths and history for selected secret patterns, and authored FINAL_TECHNICAL_REPORT.md.

Claude Code designed and wrote the Phase D screens, sign-in, demo seed and tests/ui.php, and checked them in headless Chrome. This is AI-assisted work.

Phase E: Codex began independent UI and backend review.

Phase E: Codex implemented and tested CSV text neutralization and streaming failure handling.

Phase E: Codex implemented reconciliation review decisions, actor audit and tests, including a local two-process race.

Phase E: Codex added bounded jobs, asset actor audit and inventory controls with tests. Remaining Phase E work is tracked in UI_BACKEND_REVIEW.md.

Phase E: Codex reproduced case-colliding idempotency keys and implemented a migration and tests, plus a persistent sign-in throttle.

Phase E: Codex reproduced and fixed a stale synchronization worker overwrite and tested a controlled two-process interleaving.

Phase E: Codex added and ran a parallel duplicate-delivery API test using two local server processes.

Phase E: Codex implemented and tested job tracking, action actor audits, import-scoped matching, HTTP status recording and parallel snapshot checks; rotated the local demo secret without publishing it.

Phase E: Codex reproduced and fixed the lookup local-access gap and ran simulated-address and loopback HTTP tests.

Phase E: Codex completed the documented backend changes, tests and review evidence. Claude Code was the next independent visual-polish agent.

Phase F: Claude Code reviewed the screens in headless Chrome, polished them, took the screenshots and rewrote the README.

Phase G: Codex independently reviewed the Phase D–F changes and recorded regression, local HTTP, migration replay and current warm benchmark evidence. Prepared reset-free demo and owner interview guides. Browser interaction and clean installation remained unverified in this phase.

Phase H: Claude Code audited the project before publication, tested fresh installations, fixed the installation on MySQL, and corrected the README and reports. The owner asked for these corrections.

Privacy rewrite: Claude Code rewrote the Git history at the owner's request to remove a personal email address and a private note. AI attribution was kept.

Conditional joins: Claude Code investigated the optimizer difference, proposed the change and, after the owner's approval, implemented and tested it.

Documentation review, 2027-01-02: Claude Code reviewed the public documents at the owner's request. It moved the repeated notes about the owner's review into one section of the technical report, clarified the AI attribution and corrected outdated statements. No application code was changed.
