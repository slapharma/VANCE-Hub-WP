# VANCE HealthHub WP: where files go

This folder is the project home for the VANCE Health Hub WordPress site.
It holds the theme, the tests, the tools and the project notes.
Read this file before you add, move or delete a file.

The GitHub repository is public. Anyone can read what is in git.
Never commit secrets, health data or private notes.

## Places

| Place | Path | Use |
|---|---|---|
| Project home | C:\Brian-HQ\Projects - VANCE\VANCE-HealthHub-WP | Do all work here. Git clone of https://github.com/slapharma/VANCE-Hub-WP |
| Backup | H:\My Drive\.CLAUDE-Projects\Claude-VANCE\VANCE-HealthHub-WP | One-way copy from C:. Do not do new work here. |
| Task worktrees | Folders that start with C:\Brian-HQ\Projects - VANCE\VANCE-HealthHub-WP-task | Outside the project. One folder per task. |

## Where each kind of file goes

| Kind of file | Folder | In git? |
|---|---|---|
| Theme and plugin code | wp-content/ | Yes. Do not move. Theme paths are load-bearing. |
| Tests | tests/ | Yes |
| Tools (PHP and JSON used by one-off or build scripts) | tools/ | Yes |
| Daily Calm game | games/ | Yes |
| GitHub Actions workflows | .github/ | Yes |
| Email HTML templates | email-templates/ | Yes |
| Reference guides that stay true | docs/reference/ | Yes |
| Handover notes that may be public | docs/handovers/ | Yes |
| Audits that may be public | docs/audits/ | Yes |
| Plans and specifications that may be public | docs/plans/ | Yes |
| Older notes that theme comments name | docs/ (top level) | Yes. Do not move. |
| Handovers, audits or plans that must stay private | LOCAL/docs/handovers/, LOCAL/docs/audits/, LOCAL/docs/plans/ | No |
| Secrets, keys, deploy key | LOCAL/secrets/ | No |
| Rollback data for live article edits | LOCAL/backups/ | No |
| One-shot helper scripts | LOCAL/ (top level) | No |
| Marketing: decks, user guides, social kit, explainer video | marketing/ | No |
| Logos and design source | design/ | No |
| Recipes, takeaways, article corrections, clinician sheets | content/ | No |
| Recipe app source (apps/recipes-app is its own git repository) | apps/ | No |
| Files waiting for a delete decision | _to-delete/ | No |
| Task notes and todo list | tasks/ (tasks/todo.md) | No |
| Live-server pulls and forensics | LOCAL/backups/ | No |
| Agent settings and skills | AGENTS.md, .agents/, .claude/ | No |

The root holds only CLAUDE.md, README.md, .gitignore, .git and the folders above.

## Rules

1. No loose files in the root. Test: list the root. Any other file is a loose file. Move it to a folder in the table.
2. Keep one current version of each file. Delete the older versions. Do not add -v2, -final or -copy to a name. Git keeps the history.
3. Name a dated note NAME-YYYY-MM-DD.md. Test: a note that records one day has a date in its name.
4. When a replacement image, video or audio file is approved, move the old file to _to-delete/. Delete it there only after the project owner says delete.
5. Put each worktree outside the project folder. Remove a worktree with `git worktree remove` after its branch is merged. Never run `git worktree prune`.
6. Do not keep build output. Remove node_modules, out and __pycache__ folders after a build. Note that .gitignore does not list out/, so git status shows it. Check it by hand.
7. Put secrets only in LOCAL/secrets/. The one exception is LOCAL/openrouter.key, because tests/gen-heroes.py reads it there.
8. Never commit a file from an ignored folder. Test: the ls-files check in the checklist prints nothing.
9. Backups go one way, from C: to H:. Queue each backup for the 03:00 Israel time batch (Asia/Jerusalem). Use robocopy with /E and /XO only. Never use /MIR or /PURGE.

Backup command. Run it only in the 03:00 batch:

robocopy "C:\Brian-HQ\Projects - VANCE\VANCE-HealthHub-WP" "H:\My Drive\.CLAUDE-Projects\Claude-VANCE\VANCE-HealthHub-WP" /E /XO /XD node_modules .next dist build .venv __pycache__ /R:2 /W:2

## Monthly tidy checklist

- [ ] Fetch first: `git -C "C:\Brian-HQ\Projects - VANCE\VANCE-HealthHub-WP" fetch`. Then check status: `git -C "C:\Brian-HQ\Projects - VANCE\VANCE-HealthHub-WP" status --porcelain`.
- [ ] List the root. Move any loose file to its folder (rule 1).
- [ ] Find old copies. Run this one command. Review each match and delete the older one (rule 2):
      Get-ChildItem -LiteralPath "C:\Brian-HQ\Projects - VANCE\VANCE-HealthHub-WP" -Recurse -File | Where-Object { $_.Name -match '-final|-v[0-9]|-copy| [(]1[)]' } | Select-Object FullName
- [ ] List worktrees: `git -C "C:\Brian-HQ\Projects - VANCE\VANCE-HealthHub-WP" worktree list`. Remove each merged worktree with `git -C "C:\Brian-HQ\Projects - VANCE\VANCE-HealthHub-WP" worktree remove "<worktree path>"`.
- [ ] Check that no ignored folder is in git. This command must print nothing: `git -C "C:\Brian-HQ\Projects - VANCE\VANCE-HealthHub-WP" ls-files -- LOCAL marketing design content apps _to-delete tasks LIVE-PULL .claude .agents AGENTS.md`
- [ ] Check for secrets outside LOCAL/secrets/ (rule 7). Check which tool reads a file before you move it.
- [ ] Remove build output (rule 6).
- [ ] Review _to-delete/. List what waits. Do not delete anything until the project owner says so.
- [ ] Keep the article-edit rollback files in LOCAL/backups/ until the project owner says they are no longer needed.
- [ ] Queue the H: backup for the 03:00 batch (rule 9).
- [ ] If you added a folder or a kind of file, update the table in this file.
