<?php
declare(strict_types=1);
namespace OmaThemeCtl;
require_once __DIR__.'/runtime.php';

function executable(string $name): ?string {
    foreach (explode(PATH_SEPARATOR,getenv('PATH')?:'') as $directory) {
        $path=$directory.'/'.$name;
        if (is_file($path) && is_executable($path)) return $path;
    }
    return null;
}
function scannerStatus(): string {
    return executable('clamscan') ? 'ClamAV available' : 'ClamAV not installed; scanned updates require clamav and current signatures.';
}
function scanCommit(string $root,string $commit): void {
    $binary=executable('clamscan');
    if (!$binary) throw new \RuntimeException('Install clamav and its signatures, or turn off scanning in Config before updating.');
    $listing=run(['git','-C',$root,'ls-tree','-rlz','--full-tree',$commit],30);
    $entries=[]; $total=0;
    foreach (explode("\0",$listing) as $row) {
        if ($row==='') continue;
        $parts=explode("\t",$row,2); $header=preg_split('/\s+/',trim($parts[0]));
        if (count($parts)!==2 || count($header)!==4 || $header[1]!=='blob' || !is_numeric($header[3])) throw new \RuntimeException('Theme contains unscannable content; update stopped.');
        $size=(int)$header[3]; $total+=$size;
        $entries[]=['oid'=>$header[2],'size'=>$size,'path'=>$parts[1]];
    }
    // Stay within plain php -n's default 128 MiB memory budget while holding
    // the Git payload and one extracted blob. Larger trees fail closed.
    if (!$entries || count($entries)>10000 || $total>32*1024*1024) throw new \RuntimeException('Theme exceeds complete-scan limits (10000 files / 32 MiB); update stopped.');
    $payload=run(['git','-C',$root,'cat-file','--batch'],60,implode("\n",array_column($entries,'oid'))."\n",40*1024*1024);
    $directory=stateRoot().'/scans/'.bin2hex(random_bytes(8)); ensureDirectory($directory);
    try {
        $cursor=0;
        foreach ($entries as $index=>$entry) {
            $end=strpos($payload,"\n",$cursor);
            if ($end===false || substr($payload,$cursor,$end-$cursor)!==$entry['oid'].' blob '.$entry['size']) throw new \RuntimeException('Incomplete Git snapshot; update stopped.');
            $cursor=$end+1; $body=substr($payload,$cursor,$entry['size']); $cursor+=$entry['size'];
            if (strlen($body)!==$entry['size'] || substr($payload,$cursor++,1)!=="\n" || str_starts_with($body,"version https://git-lfs.github.com/spec/v1\n")) throw new \RuntimeException('Theme payload cannot be completely scanned; update stopped.');
            // Store blobs as ordinary files, including a symlink's text and
            // export-ignored files; never follow paths supplied by a theme.
            $name=$index.'-'.substr(preg_replace('/[^A-Za-z0-9_.-]/','_',basename($entry['path'])),0,100);
            if (file_put_contents($directory.'/'.$name,$body)===false) throw new \RuntimeException('Could not stage the complete scan.');
        }
        try {
            run([$binary,'--recursive=yes','--scan-archive=yes','--alert-exceeds-max=yes','--alert-encrypted=yes',
                 '--max-files=20000','--max-scansize=256M','--max-filesize=192M','--infected','--no-summary',$directory],300);
        } catch (\Throwable $error) { throw new \RuntimeException('ClamAV detected a threat or could not complete the scan; update stopped.',0,$error); }
    } finally {
        foreach (glob($directory.'/*')?:[] as $file) @unlink($file);
        @rmdir($directory);
    }
}
