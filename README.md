# OmaThemeCtl

Find, install, preview, favorite, save, apply and update Omarchy themes from one persistent bar menu.

OmaThemeCtl uses QML for its Quickshell interface and plain PHP CLI for theme and Git operations. Run the helper with `php -n`: no Composer packages, optional PHP extensions, generated models or build step are required.

<img src="docs/assets/themes.png" alt="OmaThemeCtl with Amber Console selected, showing its background preview, orange palette, author, Git revision and theme list" width="420">

[Amber Console](https://github.com/zigmoo/omarchy-amber-console-theme) selected for preview. Selection leaves the active desktop unchanged.

## Install

Requires Omarchy’s Quickshell shell with `Commons.Translations` and plugin commands, Git, curl, xdg-open and PHP 8.1 or newer. Install the runtime and ClamAV, download its signatures, then add OmaThemeCtl:

```bash
omarchy pkg add php clamav
sudo freshclam
omarchy plugin add https://github.com/zigmoo/omathemectl.git --enable
```

The shell must provide `Commons.Translations`, available in the current Omarchy development shell. Packaged Omarchy 4.0.5 does not include that API.

The palette icon opens the menu. If PHP is missing, the menu offers an explicit Install PHP action. Theme installations and updates are scanned by default; existing compatible ClamAV engines and signatures, including OmaPlugCtl’s portable installation, are discovered automatically. Config shows scanner readiness.

OmaThemeCtl works independently of OmaPlugCtl. The local-checkout instructions below are for development.

## Remove

```bash
omarchy plugin remove moo.omathemectl
```

Removal deletes the OmaThemeCtl checkout. It leaves installed themes, the active desktop theme, and saved theme files in place.

## Using the menu

Click the palette icon in the bar.

- Type a theme name or author to filter installed themes immediately. The × inside a nonempty search field clears it and keeps keyboard focus there; Install search uses the same control.
- Select a name to preview its local image and color palette. Selection leaves the desktop unchanged.
- Click Apply to switch through `omarchy theme set`. Active state changes only after native readback confirms it.
- Click Previous to return to the last installed theme. Theme changes made elsewhere are observed while the menu is open.
- Star favorites, filter to favorites, or cycle sorting between name, favorites, recently used and pending updates. A star click made during refresh is queued once and shows progress; its final state appears after storage confirmation. The fixed-size target stays stable, and confirmed changes remain visible after sorting.
- Read author, exact checkout revision and original palette commit information in the selected theme details. Shallow history is identified as the earliest available commit.
- Hover the small information icon for **About <theme name>**; click it to open that theme’s original repository in your browser. Themes without a repository have no information link. Hovering Apply highlights its whole row and name.

Opening, searching and refreshing the menu use local data. Check updates explicitly fetches independent theme repositories; it does not change their working files. Update acts on one theme.

Stock themes are updated with Omarchy. Symlinked themes and themes inside another working tree are displayed with their source metadata and remain managed in that repository. Local overlays inherit missing palette entries and preview images from their stock theme.

## Local display names and backgrounds

Select a custom local-only theme, such as one you made with Aether, and click Rename. Save name persists its display name in OmaThemeCtl; Reset name restores the original. Names may contain up to 80 Unicode characters. The native theme ID, managed symlink and files retain their existing names, so favorites, history, Apply/Previous and external theme tools continue to work. Stock themes and themes with an upstream repository do not offer Rename. Search accepts both the original and custom names.

Select any theme and click Backgrounds to browse thumbnails. Select an image to preview it above the gallery, or Open full size to launch its normal image viewer. Browsing does not change the active theme or desktop background. Back to themes returns to the installed-theme list; Refresh reloads an open gallery.

The gallery includes the theme's own backgrounds, additional user images from `~/.config/omarchy/backgrounds/<theme-id>/`, and inherited stock images for an overlay. Additional images coexist with same-named theme images. Overlay files replace same-named stock files. Symlinks to the same image are deduplicated. Images must have a PNG, JPEG or WebP signature and be at most 16 MiB. Up to 256 images from 3,000 directory entries are listed; a notice identifies truncation. Galleries load on demand, keeping initial discovery local and bounded.

## Save an independent theme

For a custom local-only theme, enter a **New theme name** in **Save As…** to suggest a folder name. You can edit **Theme folder** and preview the final path before saving. **Save copy** creates `~/.config/omarchy/themes/<identifier>` as an independent Git repository with a fresh `master` branch, one initial commit, no inherited remote or history and a clean working tree. Git needs your normal author identity configured. Existing themes and the active desktop are preserved; the saved copy is selected and can be applied separately.

Theme identity metadata, explicit name assignments, README titles, native Apply command examples and known theme paths are updated in bounded text files. Binary images are copied unchanged. Credits to authoring tools such as Aether are retained: a theme made by you using Aether belongs to you, not to the tool’s repository. Managed links are copied into regular files, never renamed in place. The copy includes overlay defaults, rejects recursive or special files, and is limited to 10,000 files and 256 MiB; text rewriting is bounded to 2 MiB per file. Existing destination folders are never replaced.

## Install themes

The third tab, **Install**, loads the community directory at [omarchy.org/themes](https://omarchy.org/themes/). Search names and authors immediately using the saved catalog. The first visit and explicit Refresh may download the list; typing never contacts a server. Failed refreshes retain the previous list with a warning. These are community-listed themes, not a claim of snapshot verification.

**Install from URL…** accepts an HTTPS Git repository URL even when the theme has no community listing. Paste the repository root, then click Install. The folder name comes from the repository name, with `omarchy-` and `-theme` removed. Credentials, query parameters, transport helpers, invalid identifiers and existing destinations are rejected. Direct installation remains available when the catalog cannot load.

Install stages a Git clone with hooks disabled, confirms a palette and commit, applies the Config scan preference, and moves it into place without overwriting any theme. Both `colors.toml` and older Alacritty palettes are supported. Legacy palettes are validated with Omarchy’s converter in private scratch storage; the clone remains unchanged and clean. Symlinked palette files and legacy inputs larger than 64 KiB are rejected. It confirms native discovery and leaves the current desktop unchanged. **Apply** is a separate action, confirmed through native theme readback. This preserves existing files and keeps installation separate from applying a theme.

Omarchy also documents a newer [theme registry](https://github.com/omacom/omarchy-theme-registry) and marketplace. Taha confirmed in the Omarchy Discord on October 18, 2026 that the extra themes page is deprecated and the new marketplace is being prepared for launch. The new marketplace hostname was not resolvable from the development machine on October 19; this version uses the reachable old directory alongside direct URL installation. The registry’s separate committed snapshot is not silently treated as a current live catalog.

## Updating themes

An independently cloned theme needs a branch tracking origin, with an HTTPS remote or GitHub SSH remote. The updater checks for local edits and commits, fetches the branch, and permits only a fast forward to the exact fetched revision. It checks the repository again before changing files. Untracked changes, diverged history, symlinked working copies and collisions with ignored local files stop the update. It does not stash, reset, rebase or force changes.

Updating the active theme reapplies it through Omarchy after confirming the source revision.

ClamAV scanning of new installs and updates is enabled by default. OmaThemeCtl discovers system ClamAV or a portable engine under `$XDG_DATA_HOME/omathemectl/scanner` or `$XDG_DATA_HOME/omaplugctl/scanner`. It checks for readable signatures in its own state directory, the existing OmaPlugCtl state directory, `/var/lib/clamav` and `/usr/share/clamav`, in that order, and passes the selected database explicitly to the scanner. Portable engines receive their matching library and certificate paths. Neither plugin needs the other plugin’s source code. Missing prerequisites stop installation before cloning and report whether the engine or signatures are missing. Config reports readiness for both prerequisites. Signatures are reused as installed; OmaThemeCtl does not download or refresh them. The scanner stages every Git blob at the fetched commit, including export-ignored files and symlink text, without following repository paths. Incomplete scans and detections stop the installation or update. Git submodules, LFS pointers and snapshots exceeding 10,000 files or 256 MiB of tracked file content cannot pass the complete scan. Source checks do not require ClamAV.

## Install a local checkout

Requires an Omarchy release with the Quickshell plugin API, PHP 8.1 or newer, Git, curl and xdg-open. If PHP is missing, the menu shows Install PHP before trying any helper. That explicit action opens a terminal for `omarchy pkg add php`, then probes the CLI and retries; it requests no silent package installation. You can also install PHP before adding the plugin with `omarchy pkg add php`. From this checkout:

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

## PHP CVE exposure review (December 2026)

Reviewed against the October 2026 ("PHP2Shell", fixed in PHP 8.5.12) and December 17, 2026 (15 CVEs, fixed in PHP 8.5.14) advisories. OmaThemeCtl runs short-lived local CLI processes via `php -n` (no `php.ini`, `opcache.enable_cli=Off`, `opcache.jit=disable`, no web SAPI, no database, and argv-array `proc_open` without shell interpolation), leaving it unexposed to these advisories:

| CVE | Severity | Component / Trigger | OmaThemeCtl Exposure |
| --- | --- | --- | --- |
| **CVE-2026-109618** & **CVE-2026-109619** | Critical (9.2) | PHP2Shell OOM `longjmp()` / stale worker state (fixed in 8.5.12) | **None** — single-shot CLI only; patched in 8.5.12+ |
| **CVE-2026-151070** | Critical (9.3) | `mysqlnd` / `PDO_MySQL` escaping bypass on `gb18030` | **None** — no MySQL/PDO usage |
| **CVE-2026-128988** | Critical (9.2) | `escapeshellcmd()`, `escapeshellarg()`, `mail()` with legacy multibyte locales | **None** — never calls `escapeshell*`, `mail()`, or a shell; all subprocesses use argv-array `proc_open($argv, ...)` |
| **CVE-2026-151113** & **CVE-2026-150630** | Critical (9.2) | Apache `mod_php` internal redirects / `virtual()` SSI | **None** — CLI only (`php -n`), no Apache |
| **CVE-2026-150691** | Critical (9.2) | OPcache JIT shared-memory corruption | **None** — `php -n` runs with `opcache.enable_cli=Off`, `opcache.jit=disable`, no shared worker pool |
| **CVE-2026-150739** | High | `DateTimeZone::getTransitions()` unbounded loop | **None** — only calls `gmdate('c')`, no `DateTimeZone` |
| **CVE-2024-8928** & **CVE-2026-150387** | High / Mod | CGI/FPM/LiteSpeed aborted multipart uploads & FPM status page | **None** — CLI only |
| **CVE-2026-150728** | Moderate | Session file handler (`session.use_strict_mode`) | **None** — no PHP sessions |
| **CVE-2026-151055** & **CVE-2026-151056** | Moderate | SOAP WSDL parsing | **None** — SOAP not loaded or used |
| **Streams / mbstring / DOM fixes** | Low–Mod | `compress.bzip2://`, `mb_check_encoding`/`mb_convert_encoding`, DOM | **None** — local file I/O only; external HTTPS uses `curl --proto =https`; no `mb_*` or `DOMDocument` calls |

Upgrading the system `php` package to 8.5.14+ remains recommended for general host hygiene.

## Description for Agents

Find your next Omarchy look. Preview theme colors and backgrounds, star the ones you love, and switch with Apply; Previous brings you back. Browse community themes or install directly from a repository URL. Give your own local theme a new display name, or use Save As to create an independent copy with fresh Git history. Follow About to the original project and update independent themes with local ClamAV scanning and protection for your edits. One bar menu takes you from discovery to a desktop that feels like yours.

## Development checks

```bash
php -n -l controller.php
php -n tests/run.php /path/to/task-scratch
```

The standalone PHP suite creates isolated repositories and native-command fixtures. It covers confirmed apply/previous state, persisted favorites, malformed inputs, metadata, fast forwards, local changes and commits, ignored-file preservation, scan coverage and failure, and command limits. It also covers fresh independent Save As repositories, identity/path rewrites, collisions, managed links, catalog parsing, install-versus-apply and direct URL installation without catalog membership. The standalone suite uses a ClamAV fixture and covers native and portable discovery, explicit databases, portable library/certificate paths, prerequisite failures before cloning, installation error wording, and legacy palette validation. DIL-3018 additionally verified a real scanned catalog installation of All Hallow’s Eve using ClamAV 1.5.4 and existing signatures, with the active theme preserved.

`tests/ThemePanelTest.qml` runs in a Quickshell/QtTest harness with the current Omarchy Commons and Ui modules, this checkout's ThemePanel, BackgroundBrowser and i18n directory. It exercises pointer actions, Unicode search, confirmed state, literal untrusted text, confirmed local renaming/reset, background preview/open actions and layout. The ThemeInstallPanel QtTest checks catalog filtering, separate confirmed Install/Apply, About, refresh and direct URL installation without a loaded catalog. RuntimeCheck tests the missing-PHP installation action through a fixture, without installing packages. Run Qt 6 qmllint with those modules on the import path.

Copyright 2026 Jason Benjamin Ziegler Sr. Licensed under Apache-2.0.
