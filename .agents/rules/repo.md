---
description: Package managers, check commands and test policy for this repo
alwaysApply: true
---

- pnpm workspace plus Composer. Run frontend commands from the repo root: `pnpm --filter arrcal-frontend <cmd>`.
- `pnpm install` also runs `composer install`, so it needs PHP 8.5 and Composer on the machine.
- After PHP changes run `composer lint` (Pint, parallel-lint, PHPStan). Fix style with `composer format`.
- After frontend changes run `pnpm --filter arrcal-frontend check`. Also run `pnpm build:frontend` when build config or dependencies change.
- There is no test runner. Do not add one or write tests unless asked.
