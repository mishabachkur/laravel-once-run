# Changelog

## Unreleased

### Changed

- **Behavior change:** `once:run --release-lock` now asks for confirmation. Non-interactive scripts must add `--force`, otherwise the lock is not released and the command fails.

### Added

- `once:run --wait[=seconds]` waits for a held lock, then determines the pending commands again. A timeout is a failure.
- `once:mark {class?} --all` marks commands as finished without running them.
- `once:status` lists every command as `pending`, `finished` or `unfinished`, with its timestamps.
- README notes on locks left after SIGKILL or OOM, and on implicit commits caused by DDL in MySQL.
