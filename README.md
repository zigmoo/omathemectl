# OmaThemeCtl

Browse, preview, favorite, apply and update installed Omarchy themes from one persistent bar menu.

OmaThemeCtl uses QML for its Quickshell interface and plain PHP CLI for theme and Git operations. Run the helper with `php -n`: no Composer packages, optional PHP extensions, generated models or build step are required.

## Using the menu

Click the palette icon beside OmaPlugCtl.

- Type a theme name or author to filter installed themes immediately.
- Select a name to preview its local image and color palette. Selection leaves the desktop unchanged.
- Click Apply to switch through `omarchy theme set`. Active state changes only after native readback confirms it.
- Click Previous to return to the last installed theme. Theme changes made elsewhere are observed while the menu is open.
- Star favorites, filter to favorites, or cycle sorting between name, favorites, recently used and pending updates.
- Read author, exact checkout revision and original palette commit information in the selected theme details. Shallow history is identified as the earliest available commit.
- Open Source or Folder for the selected theme.

Opening, searching and refreshing the menu use local data. Check updates explicitly fetches independent theme repositories; it does not change their working files. Update acts on one theme.

Stock themes are updated with Omarchy. Symlinked themes and themes inside another working tree are displayed with their source metadata and remain managed in that repository. Local overlays inherit missing palette entries and preview images from their stock theme.

## Local display names and backgrounds

Select a custom local-only theme, such as Aether, and click Rename. Save name persists its display name in OmaThemeCtl; Reset name restores the original. Names may contain up to 80 Unicode characters. The native theme ID, managed symlink and files retain their existing names, so favorites, history, Apply/Previous and external theme tools continue to work. Stock themes and themes with an upstream repository do not offer Rename. Search accepts both the original and custom names.

Select any theme and click Backgrounds to browse thumbnails. Select an image to preview it above the gallery, or Open full size to launch its normal image viewer. Browsing does not change the active theme or desktop background. Back to themes returns to the installed-theme list; Refresh reloads an open gallery.

The gallery includes the theme's own backgrounds, additional user images from `~/.config/omarchy/backgrounds/<theme-id>/`, and inherited stock images for an overlay. Additional images coexist with same-named theme images. Overlay files replace same-named stock files. Symlinks to the same image are deduplicated. Images must have a PNG, JPEG or WebP signature and be at most 16 MiB. Up to 256 images from 3,000 directory entries are listed; a notice identifies truncation. Galleries load on demand, keeping initial discovery local and bounded.

## Updating themes

An independently cloned theme needs a branch tracking origin, with an HTTPS remote or GitHub SSH remote. The updater checks for local edits and commits, fetches the branch, and permits only a fast forward to the exact fetched revision. It checks the repository again before changing files. Untracked changes, diverged history, symlinked working copies and collisions with ignored local files stop the update. It does not stash, reset, rebase or force changes.

Updating the active theme reapplies it through Omarchy after confirming the source revision.

ClamAV scanning is enabled by default. Install `clamscan` and current signatures, or switch scanning off in Config. The scanner stages every Git blob at the fetched commit, including export-ignored files and symlink text, without following repository paths. Incomplete scans and detections stop the update. Git submodules, LFS pointers and snapshots exceeding 10,000 files or 32 MiB of tracked file content cannot pass the complete scan. Source checks do not require ClamAV.

## Install a local checkout

Requires an Omarchy release with the Quickshell plugin API, PHP 8.1 or newer, Git and xdg-open. From this checkout:

```bash
omarchy plugin validate "$PWD"
ln -s "$PWD" "$HOME/.config/omarchy/plugins/moo.omathemectl"
omarchy-shell shell rescanPlugins
omarchy plugin enable moo.omathemectl --section right --after moo.omaplugctl
```

The symlink command expects the destination to be absent. The after option places the icon beside an installed OmaPlugCtl; omit it for standalone use.

```bash
omarchy-shell moo.omathemectl show
omarchy-shell moo.omathemectl status
omarchy-shell moo.omathemectl hide
```

Custom display names, favorites, previous-theme history and sort/scan preferences are runtime JSON under `$XDG_STATE_HOME/omarchy/omathemectl` (default `~/.local/state/omarchy/omathemectl`). Author and source-check metadata are stored there as well. These are application data; no generated runtime or build cache is required. English strings use Omarchy's live translation API and fall back to English in other locales.

## PHP and Python measurements

Measured on framemoowork with 36 installed themes, Python 3.14.8 (`-B`) and PHP 8.5.11 (`-n`). Samples were interleaved; these are warm local medians.

| Work | Python | PHP | PHP latency reduction |
| --- | ---: | ---: | ---: |
| Startup and small JSON output, 25 runs | 18.44 ms | 9.62 ms | 48% |
| Identical discovery commands, 9 runs | 361.07 ms | 324.33 ms | 10% |
| Identical discovery and Git commands, 9 runs | 590.07 ms | 550.28 ms | 7% |
| Complete helper implementations, 9 runs | 722.70 ms | 517.30 ms | 28% |

The identical-command comparison replays the same 38 Omarchy and 181 Git commands and verifies equivalent command results. The complete-helper comparison verifies matching core state for all 36 themes, but includes implementation differences. These results support the PHP choice for this plugin on this machine; they do not establish a general language ranking or predict network/update latency.

## Development checks

```bash
php -n -l controller.php
php -n tests/run.php /path/to/task-scratch
```

The standalone PHP suite creates isolated repositories and native-command fixtures. It covers confirmed apply/previous state, persisted favorites, malformed inputs, metadata, fast forwards, local changes and commits, ignored-file preservation, scan coverage and failure, and command limits. Its ClamAV adapter is a fixture, not a real engine test.

`tests/ThemePanelTest.qml` runs in a Quickshell/QtTest harness with the current Omarchy Commons and Ui modules, this checkout's ThemePanel, BackgroundBrowser and i18n directory. It exercises pointer actions, Unicode search, confirmed state, literal untrusted text, confirmed local renaming/reset, background preview/open actions and layout. Run Qt 6 qmllint with those modules on the import path.

Copyright 2026 Jason Benjamin Ziegler Sr. Licensed under Apache-2.0.
