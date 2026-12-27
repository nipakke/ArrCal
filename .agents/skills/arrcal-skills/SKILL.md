---
name: arrcal-skills
description: Use when creating, editing, splitting, merging or deleting a project skill under .agents/skills, or when a change makes a documented rule false. Defines skill format, limits and upkeep.
---

# arrcal skills

## Shape

- `SKILL.md` holds the rules that always apply in the area and the steps for recurring tasks.
- Details go in `references/<kebab-case-name>.md`, one file per subject listed in `SKILL.md` (sections inside a file are fine), each at most 12288 bytes.
- `SKILL.md` is at most 6144 bytes.
- `description` is one line (no `>` or `|` folded YAML), at most 400 characters. It names the area, its paths and tasks, and says when to use the skill.
- Folder name equals `name`, with the prefix `arrcal-`.

## Third-party skills

Skills listed in `skills-lock.json` come from outside (`npx skills add`). Never edit them: `npx skills update` overwrites edits. They are exempt from the prefix and size rules above. A repo-specific rule about such a library goes in the owning `arrcal-*` skill, which points to the third-party skill for the rest.

## Keeping skills current

- An agent that changes code, tests or a convention updates the owning skill in the same change.
- To find the owner, read the `arrcal-*` descriptions. If none owns the concern, create a skill.
- Edit the existing sentence instead of appending a contradicting one.
- Delete statements that are no longer true.

## Create, split, merge, delete

- Create when a concern has no owner and will be needed in more than one task.
- Split when `SKILL.md` would exceed 6144 bytes after moving detail to `references/`, or when two halves are rarely needed in the same task.
- Merge when two skills are almost always loaded together, or one is under 1KB.
- Delete when the code it describes is gone. Never leave a stub.
- Agents do all four without asking the owner and list them in the final report.

## One copy

A rule lives in one skill. Other skills name the owner (`see arrcal-<area>`) instead of restating it.

## Current state only

No history, dates of change or migration notes, unless live compatibility code needs them.

- A decision or rejected alternative goes to an ADR in `docs/adr/` (link it from the skill only if the rule needs the why).
- A settled design not built yet lives in `.scratch/<slug>/spec.md` and enters the owning skill in the change that builds it.

## What belongs

- Rules: what to do or never do in the area.
- Traps: a non-obvious fact and why it matters.
- Ownership: which package or folder owns what, and what may import what.
- Steps for recurring tasks.
- Pointers to the file, test or skill that shows the rest.

## What does not belong

- What a function, component or module does, or how it works inside: point to the file. The code is the record; a retelling goes stale.
- Lists of exports, props, files or symbols, and counts or sizes.
- The owner's personal tooling habits (task tracking, git worktrees, subagent routing): they stay in the owner's global setup, not in skills.

## Check

After touching `.agents/skills`, run the repo's skill-format check if one exists, as recorded in `.agents/rules/repo.md`.
