<?php
declare(strict_types=1);
namespace OmaThemeCtl;
require_once __DIR__.'/runtime.php';

function git(string $directory, array $arguments, int $timeout = 20): string {
    try {
        return trim(run(['git','-C',$directory,'-c','core.hooksPath=/dev/null','-c','protocol.ext.allow=never', ...$arguments], $timeout));
    } catch (\Throwable $error) { throw new \RuntimeException('Could not read or contact this theme repository.', 0, $error); }
}
function publicUrl(string $remote): string {
    if (str_starts_with($remote, 'git@github.com:')) $remote = 'https://github.com/'.substr($remote, 15);
    $parsed = parse_url($remote);
    if (!is_array($parsed) || ($parsed['scheme'] ?? '') !== 'https' || empty($parsed['host'])
        || isset($parsed['user']) || isset($parsed['pass']) || isset($parsed['query']) || isset($parsed['fragment'])) return '';
    return str_ends_with($remote, '.git') ? substr($remote, 0, -4) : $remote;
}
function sourceInfo(string $directory, bool $stock = false): ?array {
    try {
        $root = realpath(git($directory, ['rev-parse','--show-toplevel']));
        $resolved = realpath($directory);
        if ($root === false || $resolved === false) return null;
        $independent = !$stock && !is_link($directory) && $root === $resolved;
        $head = git($root, ['rev-parse','HEAD']);
        $branch = git($root, ['branch','--show-current']);
        try { $remote = git($root, ['remote','get-url','origin']); } catch (\Throwable) { $remote = ''; }
        $target = '';
        if ($independent && $branch !== '') {
            try {
                $merge = git($root, ['config','--get','branch.'.$branch.'.merge']);
                if (git($root, ['config','--get','branch.'.$branch.'.remote']) === 'origin' && str_starts_with($merge, 'refs/heads/')) $target = $merge;
            } catch (\Throwable) {}
        }
        $dirty = $independent && git($root, ['status','--porcelain','--untracked-files=normal']) !== '';
        $url = publicUrl($remote);
        if ($stock && $url !== '' && $root !== $resolved) $url .= '/tree/'.$head.'/'.str_replace('%2F','/',rawurlencode(substr($resolved, strlen($root)+1)));
        $author = ''; $created = ''; $colors = realpath($directory.'/colors.toml');
        if ($colors !== false && str_starts_with($colors, $root.'/')) {
            $relative = substr($colors, strlen($root)+1);
            $cache = readState('authors.json'); $key = hash('sha256', $root."\n".$head."\n".$relative);
            $record = $cache[$key] ?? null;
            if (!is_array($record)) {
                $rows = explode("\n", git($root, ['log','--follow','--diff-filter=A','--format=%H%x1f%an','--',$relative]));
                $parts = explode("\x1f", end($rows), 2);
                $record = ['author' => isset($parts[1]) ? substr(preg_replace('/\s+/', ' ', $parts[1]),0,160) : '', 'createdCommit' => isset($parts[1]) ? $parts[0] : ''];
                $cache[$key] = $record; writeState(array_slice($cache,-600,null,true), 'authors.json');
            }
            $author = $record['author'] ?? ''; $created = $record['createdCommit'] ?? '';
        }
        return ['root'=>$root,'head'=>$head,'branch'=>$branch,'target'=>$target,'remote'=>$remote,'sourceUrl'=>$url,
                'independent'=>$independent,'dirty'=>$dirty,'author'=>$author,'createdCommit'=>$created,
                'shallow'=>git($root,['rev-parse','--is-shallow-repository'])==='true',
                'identity'=>hash('sha256',$root."\n".$remote."\n".$branch."\n".$target)];
    } catch (\Throwable) { return null; }
}
function cachedUpdate(array $theme, array $cache): array {
    $source = $theme['source'];
    if ($source === null) return ['status'=>'local','canUpdate'=>false];
    if (!$source['independent']) return ['status'=>$theme['stock']?'system':'working-copy','canUpdate'=>false];
    $value = $cache[$theme['id']] ?? [];
    if (!is_array($value) || ($value['identity']??'')!==$source['identity'] || ($value['head']??'')!==$source['head']) return ['status'=>'unchecked','dirty'=>$source['dirty'],'canUpdate'=>false];
    $value['dirty']=$source['dirty'];
    $value['canUpdate']=($value['status']??'')==='available' && !$source['dirty'] && $source['target']!=='';
    return $value;
}
function fetchSource(array $source): string {
    if (!$source['independent'] || $source['target']==='') throw new \RuntimeException('This theme needs its own branch tracking origin before checking updates.');
    if (publicUrl($source['remote'])==='') throw new \RuntimeException('This theme has no supported HTTPS or GitHub SSH source.');
    git($source['root'],['fetch','--no-tags','--no-recurse-submodules','origin',$source['target']],45);
    return git($source['root'],['rev-parse','FETCH_HEAD']);
}
function compareSource(array $source, string $remote): array {
    [$ahead,$behind]=array_map('intval',preg_split('/\s+/',git($source['root'],['rev-list','--left-right','--count',$source['head'].'...'.$remote])));
    $status=$ahead&&$behind?'diverged':($ahead?'ahead':($behind?'available':'current'));
    $notes=[]; $date='';
    if ($behind) foreach (explode("\n",git($source['root'],['log','--max-count=3','--format=%cs%x1f%s',$source['head'].'..'.$remote])) as $row) {
        $parts=explode("\x1f",$row,2);
        if (count($parts)===2) { $date=$date?:$parts[0]; $notes[]=substr($parts[1],0,240); }
    }
    return ['identity'=>$source['identity'],'head'=>$source['head'],'remoteHead'=>$remote,'status'=>$status,
            'notes'=>$notes,'latestDate'=>$date,'checkedAt'=>gmdate('c')];
}
function checkSources(array $themes): void {
    $cache=readState('updates.json');
    foreach ($themes as $theme) {
        $source=$theme['source'];
        if (!$source || !$source['independent']) continue;
        try { $cache[$theme['id']]=compareSource($source,fetchSource($source)); }
        catch (\Throwable $error) { $cache[$theme['id']]=['identity'=>$source['identity'],'head'=>$source['head'],'status'=>'error','message'=>substr($error->getMessage(),0,500)]; }
    }
    writeState($cache,'updates.json');
}
function unchangedSource(?array $current, array $before): bool {
    return $current!==null && $current['identity']===$before['identity'] && $current['head']===$before['head'] && !$current['dirty'];
}
function updateTheme(array $theme, bool $scan): string {
    $before=$theme['source'];
    if (!$before || !$before['independent']) throw new \RuntimeException('Stock themes and linked working copies are managed outside this updater.');
    return withLock(function() use ($theme,$before,$scan) {
        if ($before['dirty']) throw new \RuntimeException('Local changes block this update. Your files were preserved.');
        $remote=fetchSource($before);
        if (!unchangedSource(sourceInfo($theme['directory']),$before)) throw new \RuntimeException('The theme changed during checking; no update applied.');
        $status=compareSource($before,$remote);
        if (!in_array($status['status'],['available','current'],true)) throw new \RuntimeException('Local commits or diverged history block this update. No files were changed.');
        if ($status['status']==='current') return 'Already up to date.';
        if ($scan) { require_once __DIR__.'/scanner.php'; scanCommit($before['root'],$remote); }
        if (!unchangedSource(sourceInfo($theme['directory']),$before)) throw new \RuntimeException('The theme changed during verification; no update applied.');
        git($before['root'],['merge','--ff-only','--no-edit','--no-overwrite-ignore',$remote],30);
        $after=sourceInfo($theme['directory']);
        if (!$after || $after['head']!==$remote || $after['dirty'] || $after['identity']!==$before['identity']) throw new \RuntimeException('Could not confirm the updated theme. Refresh its state.');
        $cache=readState('updates.json'); $cache[$theme['id']]=compareSource($after,$remote); writeState($cache,'updates.json');
        return 'Updated to '.substr($remote,0,12).($scan?'. ClamAV: no threats detected.':'. Local scan disabled.');
    },'update-'.hash('sha256',$before['root']).'.lock');
}
