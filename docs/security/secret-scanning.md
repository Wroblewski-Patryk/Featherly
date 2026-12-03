# Secret Scanning

Featherly uses Gitleaks to block credential-shaped values in both the current
working tree and the complete Git history. The scanner always uses full output
redaction and a version-and-digest-pinned container when a local Gitleaks binary
is unavailable.

## Local gate

Run both scans before committing or preparing a release:

```bash
composer security:secrets
```

Run the scanner contract test after changing `.gitleaks.toml` or the wrapper:

```bash
composer security:secrets:self-test
```

The wrapper supports `tree`, `history`, `all`, and `self-test` modes. It uses a
locally installed `gitleaks` binary first and otherwise requires a running
Docker engine. It fails closed when neither runtime is available.

## CI gate

`.github/workflows/security.yml` runs on pull requests, pushes to `main`, and
manual dispatches. CI checks the safe placeholder fixture, scans the checked-out
tree, and scans complete history (`fetch-depth: 0`).

## Configuration policy

- Detection rules and fixtures must never contain a real credential.
- Safe fixtures may contain only empty values or explicit non-secret values
  such as `null`.
- Allowlisting a credential value, commit, or broad source path is forbidden.
- Generated dependencies, runtime state, Git internals, and frontend build
  output are excluded from the tree scan; lockfiles and deployable source stay
  in scope.
- Findings must be handled without copying the value into logs, issues, docs,
  screenshots, or chat. Remove the value, rotate it through the protected owner
  path, and rerun both scans.

The scanner is preventive evidence. It does not prove that a previously exposed
credential was rotated at its provider or that a rewritten remote history was
deployed.
