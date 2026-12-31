---
name: lwtv-release
description: Cut a LezWatch.TV theme release PR — runs rad-shipshape-pr's prepare phase, then `npm run buildquick` so the version in package.json is stamped into style.css, style.min.css, functions.php and scss/_dynamic.scss, then ships with the build output in the release commit and merges the release branch into development. Use when the user says lwtv-release, "cut the release", "ship 7.x.y", or wants a release PR for this theme.
---

# LWTV Release

A thin wrapper around `rad-shipshape-pr`. ShipShape bumps `package.json` (the only real
version source here) and writes the changelog; this wrapper runs the asset build in between so
the generated version strings match before the commit.

Invocation: `lwtv-release [<version>] [shipshape flags]`. Pass the version and any ShipShape
flags (`--no-bump`, `--no-changelog`, `--no-testing`, `--draft`, …) straight through. Don't
pass `--phase` or `--include`; this skill sets those. `--no-develop` is this skill's own flag
(skip step 5); don't pass it to ShipShape.

## Steps

### 1. Prepare

Invoke `rad-shipshape-pr` with the user's arguments plus `--phase prepare`. Follow it fully,
including its discovery confirmation (the config in `.claude/shipshape.json` usually answers
it). If prepare stops for any reason, stop here too.

### 2. Build

```bash
cd "$(git rev-parse --show-toplevel)"
source ~/.nvm/nvm.sh && nvm use
npm run buildquick
npm run buildquick
```

Run it **twice**. The mover stamps the new version into `scss/_dynamic.scss` only after the
SCSS has compiled, so the first pass leaves `style.css` / `style.min.css` on the old version
(for example the sprite `?v=` URL). The second pass compiles with the stamped version. Check
with `grep -o 'sprite.css.svg?v=[0-9.]*' style.css style.min.css | sort -u`: every match
should show the new version.

Use `buildquick`, **not** `npm run build`: the full build runs `composer update`, which would
pull PHP dependency upgrades into the release commit.

If the build fails, stop and report the error. Don't ship, and don't try to fix the build.

### 3. Collect build output

```bash
cd "$(git rev-parse --show-toplevel)"
source "$(git rev-parse --absolute-git-dir)/shipshape/env"
{ git -c core.quotePath=false diff --name-only HEAD; git -c core.quotePath=false ls-files --others --exclude-standard; } \
  | sort -u | comm -23 - <(sort -u "$STATE/files")
```

These are the files the build changed. Expect a subset of:

- `functions.php`
- `scss/_dynamic.scss`
- `style.css`
- `style.min.css`

Anything outside that list (for example `inc/js/*.min.js`, or a file the build shouldn't
touch) → show it to the human and ask whether it belongs in the release commit before going
on. Never revert, stash or delete it yourself.

If nothing changed (the files were already current), there's nothing to include.

### 4. Ship

Invoke `rad-shipshape-pr --phase ship` with one `--include <path>` per file from step 3 that
the human didn't exclude. Mention in the PR body's Notes that the build output is included.

### 5. Merge into development

Once the release PR is open, merge the release branch into `development` so staging gets the
same build. Running this skill is the human's request for this merge; skip it only with
`--no-develop` (or "don't merge to development").

If ship stopped (commit or push failed, no PR), skip this step too.

Don't use `npm run merge-to-develop`: it runs `git checkout development`, which fails when
`development` is checked out in another worktree, and it leaves you on the wrong branch if the
merge stops halfway. Merge without touching any checkout instead:

```bash
cd "$(git rev-parse --show-toplevel)"
REL=$(git branch --show-current)
git fetch origin development "${REL}"
git rev-parse --verify -q "origin/${REL}" >/dev/null || { echo "RELEASE NOT PUSHED"; exit 1; }
if git merge-base --is-ancestor "origin/${REL}" origin/development; then
  echo "ALREADY IN DEVELOPMENT"
elif git merge-base --is-ancestor origin/development "origin/${REL}"; then
  git push origin "origin/${REL}:refs/heads/development" && echo "FAST-FORWARDED"
else
  echo "NEEDS MERGE COMMIT"
fi
```

Keep `${REL}` braced. In zsh, `:r` (and `:h`, `:t`, `:e`) right after a bare `$REL` is a
modifier, so `"origin/$REL:refs/heads/development"` turns `release/8.4.1` into `release/8.4`
plus `efs/heads/development`, and the push fails.

On `NEEDS MERGE COMMIT`, use a throwaway worktree detached at `origin/development`:

```bash
cd "$(git rev-parse --show-toplevel)"
REL=$(git branch --show-current)
TMP="$(git rev-parse --git-common-dir)/../.claude/worktrees/lwtv-release-develop"
git worktree add --detach "$TMP" origin/development \
  && git -C "$TMP" merge --no-ff --no-edit "origin/${REL}" \
  && git -C "$TMP" push origin HEAD:development \
  && echo "MERGED" || echo "MERGE OR PUSH FAILED"
```

- `MERGED` or `FAST-FORWARDED` → remove the worktree (`git worktree remove "$TMP"`) and carry on.
- `MERGE OR PUSH FAILED` with conflicts → `git -C "$TMP" merge --abort`, remove the worktree,
  list the conflicting files, and tell the human. Don't resolve release-versus-development
  conflicts yourself: `development` can hold work the release doesn't.
- A rejected push (someone pushed to `development` meanwhile) → remove the worktree and run the
  step again once. Never force-push `development`.
- The pre-commit hook may run on the merge commit. If it fails, stop and report; never
  `--no-verify`.

### 6. Report

ShipShape's report, the list of build files included, and the `development` result:
already there, fast-forwarded, merged (with the merge commit SHA), or skipped/stopped, and why.
