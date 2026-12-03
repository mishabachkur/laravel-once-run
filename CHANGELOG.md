# Changelog

## Unreleased

### Changed

- `once:run --release-lock` asks for confirmation in a terminal. With `--force`, `--no-interaction` or without a terminal it releases the lock as before.

### Added

- `once:run --wait[=seconds]` waits for a held lock, then determines the pending commands again. A timeout is a failure.
- `once:mark {class?} --all` marks commands as finished without running them.
- `once:status` lists every command as `pending`, `finished` or `unfinished`, with its timestamps.
- README notes on locks left after SIGKILL or OOM, and on implicit commits caused by DDL in MySQL.
