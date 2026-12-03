# Workflow Guidance

Add real GitHub Actions workflows only after the project stack and validation
commands are known.

Recommended minimum:

- CI for lint, typecheck, tests, and build
- optional deploy workflow only after the deployment contract is documented

Keep workflow commands aligned with `docs/engineering/testing.md` and the
actual package scripts.

## Security gate

`security.yml` is the preventive secret gate for pull requests and pushes to
`main`. It checks value-free fixtures, the current tree, and complete Git
history through the same wrapper contributors run with
`composer security:secrets`. Scanner configuration and incident-handling rules
live in `docs/security/secret-scanning.md`.

`build-release-candidate.yml` is dispatched on an approved version tag to
build a PHP ZIP and metadata as a workflow artifact. It does not publish or
deploy. See `docs/operations/versioned-release-build.md`.
