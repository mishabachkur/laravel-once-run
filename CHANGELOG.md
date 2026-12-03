# Changelog

## 1.1.0 - 2026-12-03

### Changed

- **Behavior change:** `once:run --release-lock` now asks for confirmation. Non-interactive scripts must add `--force`, otherwise the lock is not released and the command fails.

### Fixed

- With a database lock store, SIGINT or SIGTERM during a transactional command left the lock held until it expired. The transaction is now rolled back before the lock is released.

### Added

- `once:run --wait[=seconds]` waits for a held lock, then determines the pending commands again. A timeout is a failure.
- `once:mark {class?} --all` marks commands as finished without running them.
- `once:status` lists every command as `pending`, `finished` or `unfinished`, with its timestamps.
- README notes on locks left after SIGKILL or OOM, and on implicit commits caused by DDL in MySQL.
