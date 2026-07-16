# Changelog

All notable changes to this project are documented in this file.

## [Unreleased]

### Added
- Initial release: `patch:apply`, `patch:revert`, `patch:status` commands.
- JSON manifest format (`id`, `name`, `description`, `type`, `sortOrder`, `dependencies`, `file`, `target`, `strip`).
- Dependency-ordered apply/revert via a validated DAG (cycle and missing-dependency detection).
- Live status via `git apply --check` / `--reverse --check` — no persisted state file.
- Transactional `patch:apply`: any failure rolls back everything applied earlier in the same run.
- Cascading `patch:revert` for applied dependents, with `--no-cascade` opt-out on both commands.
- Composer plugin auto-applying pending patches on `install`/`update`, configurable via
  `VENDOR_PATCHES_AUTO_APPLY`/`VENDOR_PATCHES_MANIFEST`/`VENDOR_PATCHES_STRICT` env vars or
  the `extra.vendor-patches` block in the consumer's `composer.json`.
