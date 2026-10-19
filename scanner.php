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
/** Discover installed engines and on-disk data without importing another plugin. */
function scannerConfig(): array {
    $binary=executable('clamscan');$environment=null;
    $data=rtrim(getenv('XDG_DATA_HOME')?:home().'/.local/share','/');
    foreach (['omathemectl','omaplugctl'] as $owner) {
        if ($binary!==null) break;
        $root=$data.'/'.$owner.'/scanner';$candidate=$root.'/usr/bin/clamscan';
        if (is_file($candidate)&&is_executable($candidate)) {
            $binary=$candidate;
            $environment=[...getenv(),'LD_LIBRARY_PATH'=>$root.'/usr/lib','CVD_CERTS_DIR'=>$root.'/etc/clamav/certs'];
        }
    }
    if ($binary===null) throw new \RuntimeException('Install ClamAV to scan themes. No theme was installed or updated.');
    $state=rtrim(getenv('XDG_STATE_HOME')?:home().'/.local/state','/');
    foreach ([$state.'/omarchy/omathemectl/clamav',$state.'/omarchy/omaplugctl/clamav','/var/lib/clamav','/usr/share/clamav'] as $database) {
        foreach (['daily.cvd','daily.cld'] as $name) {
            $file=$database.'/'.$name;
            if (is_file($file)&&is_readable($file)&&filesize($file)>0) return ['binary'=>$binary,'environment'=>$environment,'database'=>$database];
        }
    }
    throw new \RuntimeException('ClamAV signatures are missing. Download current signatures before installing or updating themes.');
}
function scannerStatus(): string {
    try { scannerConfig(); return 'ClamAV ready'; }
    catch (\Throwable $error) { return $error->getMessage(); }
}
function scanCommit(string $root,string $commit,string $operation='update'): void {
    $scanner=scannerConfig();$stopped=$operation==='install'?'installation stopped.':'update stopped.';
    $listing=run(['git','-C',$root,'ls-tree','-rlz','--full-tree',$commit],30);
    $entries=[]; $total=0;
    foreach (explode("\0",$listing) as $row) {
        if ($row==='') continue;
        $parts=explode("\t",$row,2); $header=preg_split('/\s+/',trim($parts[0]));
        if (count($parts)!==2 || count($header)!==4 || $header[1]!=='blob' || !is_numeric($header[3])) throw new \RuntimeException('Theme contains unscannable content; '.$stopped);
        $size=(int)$header[3]; $total+=$size;
        $entries[]=['oid'=>$header[2],'size'=>$size,'path'=>$parts[1]];
    }
    // Stay within plain php -n's default 128 MiB memory budget while holding
    // the Git payload and one extracted blob. Larger trees fail closed.
    if (!$entries || count($entries)>10000 || $total>32*1024*1024) throw new \RuntimeException('Theme exceeds complete-scan limits (10000 files / 32 MiB); '.$stopped);
    $payload=run(['git','-C',$root,'cat-file','--batch'],60,implode("\n",array_column($entries,'oid'))."\n",40*1024*1024);
    $directory=stateRoot().'/scans/'.bin2hex(random_bytes(8)); ensureDirectory($directory);
    try {
        $cursor=0;
        foreach ($entries as $index=>$entry) {
            $end=strpos($payload,"\n",$cursor);
            if ($end===false || substr($payload,$cursor,$end-$cursor)!==$entry['oid'].' blob '.$entry['size']) throw new \RuntimeException('Incomplete Git snapshot; '.$stopped);
            $cursor=$end+1; $body=substr($payload,$cursor,$entry['size']); $cursor+=$entry['size'];
            if (strlen($body)!==$entry['size'] || substr($payload,$cursor++,1)!=="\n" || str_starts_with($body,"version https://git-lfs.github.com/spec/v1\n")) throw new \RuntimeException('Theme payload cannot be completely scanned; '.$stopped);
            // Store blobs as ordinary files, including a symlink's text and
            // export-ignored files; never follow paths supplied by a theme.
            $name=$index.'-'.substr(preg_replace('/[^A-Za-z0-9_.-]/','_',basename($entry['path'])),0,100);
            if (file_put_contents($directory.'/'.$name,$body)===false) throw new \RuntimeException('Could not stage the complete scan.');
        }
        try {
            run([$scanner['binary'],'--database',$scanner['database'],'--recursive=yes','--scan-archive=yes','--alert-exceeds-max=yes','--alert-encrypted=yes',
                 '--max-files=20000','--max-scansize=256M','--max-filesize=192M','--infected','--no-summary',$directory],300,'',8*1024*1024,$scanner['environment']);
        } catch (\Throwable $error) { throw new \RuntimeException('ClamAV detected a threat or could not complete the scan; '.$stopped,0,$error); }
    } finally {
        foreach (glob($directory.'/*')?:[] as $file) @unlink($file);
        @rmdir($directory);
    }
}
