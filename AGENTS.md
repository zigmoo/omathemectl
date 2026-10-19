# OmaThemeCtl

Read `$HOME/READ_THIS_DIL_FIRST.md` and the Omarchy skill before working here.

- This is an independent Omarchy shell plugin. Keep executable code and UI inside this repository; never modify packaged or development Omarchy sources.
- The service owns the persistent menu, in-flight controller and widget anchors, as in OmaPlugCtl.
- Theme apply uses `omarchy theme set`; state is reported only after native readback. Preserve existing workspaces, settings and the operator's current theme when testing.
- Network access happens only on explicit source checks, updates or Install activation, refresh and installation. Opening the installed-theme menu, hovering and searching remain local.
- Render repository and theme text as plain text. Preview images are bounded local raster files only.
- Updates are per-theme, fast-forward only, and must preserve local edits, commits, symlinked working copies and ignored files. Never stash, reset, rebase or force an update.
- Runtime state and scanner data belong under XDG state/data directories, outside the repository. DIL test scratch resolves through `config_tool`.
- The runtime helper is plain PHP CLI (`php -n`): no Composer, optional PHP extensions, generated models or build/cache pipeline. Keep this property.
- Run the PHP checks, Qt 6 QML lint and relevant Quickshell/QtTest pointer checks. Commit through `scm_tool`, with a task ID, composition reference and validation evidence.

- Save As creates an independent repository with one initial commit on master, no inherited remote/history and a clean working tree. Preserve originals, authoring-tool credits and existing destinations. Install supports both the public directory and direct HTTPS URLs, never overwrites an existing theme, and keeps Apply separate with native readback. Catalog access is explicit; typeahead remains local. Missing PHP uses a QML/Bash prerequisite check and an explicit terminal installer.
