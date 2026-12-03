# Featherly Changelog

This file records project-level release notes only. Framework upstream release
notes belong in dependency upgrade evidence, not in the repository root
changelog.

## Unreleased

### 0.1.0-beta.4 candidate

- Add independent public light and dark palettes, system mode and reusable block appearance defaults.
- Design popups in the block editor, choose where and when they open, and cap automatic display.
- Add Google Maps, OpenStreetMap and directions-link blocks. External maps load only on request.

### 0.1.0-beta.3 candidate

- Allow new private page drafts to be saved before adding blocks.
- Run first-start database migrations before clearing database-backed caches in the Coolify post-deploy hook.

### 0.1.0-beta.2 candidate

- Refresh locked PHP and JavaScript dependencies to address release audit findings.
- Keep the original beta.1 artifact unchanged; this candidate requires independent validation.

### Stabilization

- Reconciled public routing, taxonomy, module ownership, and project category
  compatibility documentation with the current implementation.
- Confirmed localized public page, post, and project resolution through named
  `/{locale}` routes.
- Confirmed V1 public taxonomy archive URLs are posts-only.
- Confirmed project category presentation is taxonomy-first with a read-only
  legacy fallback for existing records.
- Confirmed forms and templates are settings-owned admin modules with dedicated
  FormRequests and `manage-settings` authorization.

### Operations

- Added the `0.1.0-beta.1` source version and a tag-checked PHP archive
  build with commit and SHA-256 metadata. This is a candidate build path,
  not a published release.

- Corrected deployment ownership so the active Featherly target is
  `test.wroblewskipatryk.pl`; apex and `www` remain outside Featherly control.
- System Update Manager v1 is locally verified for update discovery, safe driver
  gating, Coolify trigger/confirmation contracts, archive
  verify/stage/switch/rollback, and Docker/Git v1 deferral.
- Production readiness for Coolify-triggered updates remains blocked until
  staging/live rollout evidence is captured in a configured external
  environment.
