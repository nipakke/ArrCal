---
description: Package managers, check commands and test policy for this repo
alwaysApply: true
---

- pnpm workspace plus Composer. Run frontend commands from the repo root: `pnpm --filter arrcal-frontend <cmd>`.
- Tool versions live in `mise.toml`. `mise bootstrap` installs them, the PHP build packages and all dependencies; it needs sudo, so the user runs it.
- `pnpm install` also runs `composer install`, except when `node_modules` is already up to date; then run `composer install` yourself.
- `pnpm dev` runs the `dekit.yaml` tasks, which outlive the terminal. Stop them with `dekit down`.
- After PHP changes run `composer lint` (Pint, parallel-lint, PHPStan). Fix style with `composer format`.
- After frontend changes run `pnpm --filter arrcal-frontend check`. Also run `pnpm build:frontend` when build config or dependencies change.
- There is no test runner. Do not add one or write tests unless asked.
