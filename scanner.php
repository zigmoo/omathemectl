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
    // Stream blobs directly to disk so plain php -n stays well under its
    // 128 MiB memory budget even for 6K wallpaper themes up to 256 MiB.
    if (!$entries || count($entries)>10000 || $total>256*1024*1024) throw new \RuntimeException('Theme exceeds complete-scan limits (10000 files / 256 MiB); '.$stopped);
    $directory=stateRoot().'/scans/'.bin2hex(random_bytes(8)); ensureDirectory($directory);
    $oidsFile=stateRoot().'/scans/'.bin2hex(random_bytes(8)).'.oids';
    try {
        if (file_put_contents($oidsFile,implode("\n",array_column($entries,'oid'))."\n")===false) throw new \RuntimeException('Could not stage the complete scan.');
        $process=proc_open(['git','-C',$root,'cat-file','--batch'],[0=>['file',$oidsFile,'r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if (!is_resource($process)) throw new \RuntimeException('Could not read Git snapshot; '.$stopped);
        stream_set_timeout($pipes[1],120);
        try {
            foreach ($entries as $index=>$entry) {
                $header=fgets($pipes[1],4096);
                if ($header===false || $header!==$entry['oid'].' blob '.$entry['size']."\n") throw new \RuntimeException('Incomplete Git snapshot; '.$stopped);
                // Store blobs as ordinary files, including a symlink's text and
                // export-ignored files; never follow paths supplied by a theme.
                $name=$index.'-'.substr(preg_replace('/[^A-Za-z0-9_.-]/','_',basename($entry['path'])),0,100);
                $out=fopen($directory.'/'.$name,'wb');
                if (!$out) throw new \RuntimeException('Could not stage the complete scan.');
                $remaining=$entry['size']; $prefix='';
                try {
                    while ($remaining>0) {
                        $chunk=fread($pipes[1],min(65536,$remaining));
                        if ($chunk===false || $chunk==='') throw new \RuntimeException('Theme payload cannot be completely scanned; '.$stopped);
                        if (strlen($prefix)<64) $prefix.=substr($chunk,0,64-strlen($prefix));
                        if (fwrite($out,$chunk)!==strlen($chunk)) throw new \RuntimeException('Could not stage the complete scan.');
                        $remaining-=strlen($chunk);
                    }
                } finally { fclose($out); }
                if (fread($pipes[1],1)!=="\n" || str_starts_with($prefix,"version https://git-lfs.github.com/spec/v1\n")) throw new \RuntimeException('Theme payload cannot be completely scanned; '.$stopped);
            }
        } finally {
            fclose($pipes[1]);
            $err=stream_get_contents($pipes[2]); fclose($pipes[2]);
            $code=proc_close($process);
        }
        if ($code!==0) throw new \RuntimeException(trim($err)?:('Could not read Git snapshot; '.$stopped));
        try {
            run([$scanner['binary'],'--database',$scanner['database'],'--recursive=yes','--scan-archive=yes','--alert-exceeds-max=yes','--alert-encrypted=yes',
                 '--max-files=20000','--max-scansize=512M','--max-filesize=256M','--infected','--no-summary',$directory],300,'',8*1024*1024,$scanner['environment']);
        } catch (\Throwable $error) { throw new \RuntimeException('ClamAV detected a threat or could not complete the scan; '.$stopped,0,$error); }
    } finally {
        @unlink($oidsFile);
        foreach (glob($directory.'/*')?:[] as $file) @unlink($file);
        @rmdir($directory);
    }
}
