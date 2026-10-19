<?php
declare(strict_types=1);
namespace OmaThemeCtl;

function home(): string { return rtrim(getenv('HOME') ?: throw new \RuntimeException('HOME is unset.'), '/'); }
function stateRoot(): string { return rtrim(getenv('XDG_STATE_HOME') ?: home().'/.local/state', '/').'/omarchy/omathemectl'; }
function ensureDirectory(string $path): void {
    if (!is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path)) throw new \RuntimeException('Could not create private runtime storage.');
}
function readState(string $name = 'settings.json'): array {
    $path = stateRoot().'/'.$name;
    if (!is_file($path) || filesize($path) > 2 * 1024 * 1024) return [];
    try { $value = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR); }
    catch (\Throwable) { return []; }
    return is_array($value) ? $value : [];
}
function writeState(array $value, string $name = 'settings.json'): void {
    ensureDirectory(stateRoot());
    $temporary = stateRoot().'/.write-'.bin2hex(random_bytes(8));
    try {
        if (file_put_contents($temporary, json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) === false
            || !rename($temporary, stateRoot().'/'.$name)) throw new \RuntimeException('Could not save theme settings.');
    } finally { if (is_file($temporary)) @unlink($temporary); }
}
function withLock(callable $work, string $name = 'settings.lock'): mixed {
    ensureDirectory(stateRoot());
    $lock = fopen(stateRoot().'/'.$name, 'c');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
        if (is_resource($lock)) fclose($lock);
        throw new \RuntimeException('OmaThemeCtl is already working. Wait for that action to finish.');
    }
    try { return $work(); } finally { flock($lock, LOCK_UN); fclose($lock); }
}
/** Run argv directly, drain both pipes, bound output and enforce a deadline. */
function run(array $argv, int $timeout = 25, string $input = '', int $limit = 8 * 1024 * 1024, ?array $environment = null): string {
    $temporary = null;
    if ($input !== '') {
        ensureDirectory(stateRoot());
        $temporary = stateRoot().'/.input-'.bin2hex(random_bytes(8));
        if (file_put_contents($temporary, $input) === false) throw new \RuntimeException('Could not stage command input.');
    }
    $pipes = [];
    $process = proc_open($argv, [0 => ['file', $temporary ?? '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
    if (!is_resource($process)) {
        if ($temporary !== null) @unlink($temporary);
        throw new \RuntimeException('Could not start the requested command.');
    }
    stream_set_blocking($pipes[1], false); stream_set_blocking($pipes[2], false);
    $out = ''; $err = ''; $deadline = hrtime(true) + $timeout * 1_000_000_000; $exit = -1;
    try {
        while (true) {
            $read = array_values(array_filter([$pipes[1], $pipes[2]], fn($pipe) => !feof($pipe)));
            if ($read) {
                $write = null; $except = null;
                if (@stream_select($read, $write, $except, 0, 20000) !== false) {
                    foreach ($read as $pipe) {
                        $chunk = fread($pipe, 65536);
                        if ($chunk === false) throw new \RuntimeException('Could not read command output.');
                        if ($pipe === $pipes[1]) $out .= $chunk; else $err .= $chunk;
                    }
                }
            }
            if (strlen($out) + strlen($err) > $limit) throw new \RuntimeException('Command output exceeds the supported limit.');
            $status = proc_get_status($process);
            if (!$status['running']) {
                $exit = $status['exitcode'];
                $out .= stream_get_contents($pipes[1]); $err .= stream_get_contents($pipes[2]);
                if (strlen($out) + strlen($err) > $limit) throw new \RuntimeException('Command output exceeds the supported limit.');
                break;
            }
            if (hrtime(true) > $deadline) throw new \RuntimeException('The command timed out. Refresh to check its actual state.');
        }
    } catch (\Throwable $error) {
        proc_terminate($process);
        throw $error;
    } finally {
        fclose($pipes[1]); fclose($pipes[2]); proc_close($process);
        if ($temporary !== null) @unlink($temporary);
    }
    if ($exit !== 0) throw new \RuntimeException(substr(trim($err) ?: trim($out) ?: 'The command failed.', -1500));
    return $out;
}
function command(array $argv, int $timeout = 25): string { return trim(run($argv, $timeout)); }
function validSlug(mixed $value): bool { return is_string($value) && preg_match('/\A[a-z0-9][a-z0-9_-]{0,119}\z/D', $value) === 1; }
function slug(string $name): string {
    $value = str_replace(' ', '-', strtolower($name));
    if (!validSlug($value)) throw new \InvalidArgumentException('This theme name is not supported.');
    return $value;
}
function settings(): array {
    $stored = readState();
    $favorites = is_array($stored['favorites'] ?? null) ? array_values(array_unique(array_filter(array_slice($stored['favorites'], 0, 1000), fn($v) => validSlug($v)))) : [];
    $recent = [];
    foreach (array_slice(is_array($stored['recent'] ?? null) ? $stored['recent'] : [], -1000, null, true) as $id => $date) {
        if (validSlug($id) && is_string($date)) $recent[$id] = substr($date, 0, 40);
    }
    $names = [];
    foreach (array_slice(is_array($stored['names'] ?? null) ? $stored['names'] : [], -1000, null, true) as $id => $name) {
        if (validSlug($id) && validDisplayName($name)) $names[$id] = $name;
    }
    return ['favorites' => $favorites, 'sort' => in_array($stored['sort'] ?? '', ['name','favorites','recent','updates'], true) ? $stored['sort'] : 'name',
            'scan' => ($stored['scan'] ?? true) !== false, 'recent' => $recent, 'names' => $names,
            'previous' => validSlug($stored['previous'] ?? null) ? $stored['previous'] : '',
            'lastObserved' => validSlug($stored['lastObserved'] ?? null) ? $stored['lastObserved'] : ''];
}
function validDisplayName(mixed $name): bool {
    return is_string($name) && strlen($name)<=320 && trim($name)===$name
        && preg_match('/\A[^\p{C}]{1,80}\z/uD',$name)===1;
}
function persist(array &$saved): void {
    writeState($saved);
    $actual = settings();
    if ($actual !== $saved) throw new \RuntimeException('Saved settings were not confirmed. Refresh and try again.');
    $saved = $actual;
}
