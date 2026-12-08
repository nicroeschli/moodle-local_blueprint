# Changes

## 1.0.0 (2026-12-08)

First public release.

- Blueprints, templates, shared modules and runs: link, review and pull by hand, lock from the course start.
- Course model API (`\local_blueprint\model`) and hooks for other plugins (`extensions`, `after_meta_saved`, `after_apply`, `after_run_pull`).
- State in own tables (`local_blueprint_course`, `local_blueprint_cm`), Privacy API, backup and restore of link and lock.
