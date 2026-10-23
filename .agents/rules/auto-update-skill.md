# Auto-Update Project Context Skill

After completing any task that involves **major changes** to the codebase, automatically update the project context skill file at `.agents/skills/ntcsc-project-context/SKILL.md` to reflect those changes.

## What counts as a "major change"

- New or altered **database migrations** (new tables, new columns, schema changes)
- New or renamed **models**, **services**, or **controllers**
- New or changed **routes** (web, API, or auth)
- New **Livewire/Volt components** or pages
- New **PDF templates** or export features
- Changes to **authentication**, **middleware**, or **config** files
- New **third-party package** integrations
- Architectural changes (new patterns, new directories, new conventions)

## What does NOT require an update

- Bug fixes that don't change structure
- CSS/styling changes
- Copy/text changes in Blade views
- Minor refactors within existing methods (no signature or behavior change)

## How to update

1. Read the current skill file first to understand its structure.
2. Update **only the affected sections** — do not rewrite the entire file.
3. Update the `Last Updated` date at the bottom of the file.
4. Keep the same formatting conventions already used in the file.
