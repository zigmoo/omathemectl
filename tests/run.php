<?php
declare(strict_types=1);
require __DIR__.'/../themes.php';
use function OmaThemeCtl\{command,run,settings,persist,withLock,stateRoot,readState,writeState,execute,inventory,currentTheme,sourceInfo,compareSource,cachedUpdate,updateTheme,git,palette,preview,publicUrl,scanCommit};

$base=$argv[1]??throw new RuntimeException('Pass a writable task scratch directory.');
if (!is_dir($base) && !mkdir($base,0700,true)) throw new RuntimeException('Cannot create scratch');
$base=realpath($base).'/php-check-'.bin2hex(random_bytes(5));mkdir($base,0700,true);mkdir($base.'/bin');
putenv('OMATHEME_TEST_ROOT='.$base);putenv('XDG_STATE_HOME='.$base.'/state');putenv('OMARCHY_PATH='.$base.'/omarchy');
putenv('PATH='.$base.'/bin:'.getenv('PATH'));putenv('GIT_TERMINAL_PROMPT=0');
foreach (['omarchy'=>'native-fixture.php','xdg-open'=>'native-fixture.php','git'=>'git-fixture.php','clamscan'=>'clam-fixture.php'] as $name=>$file) {
    $extra=$name==='xdg-open'?' open':'';
    file_put_contents($base.'/bin/'.$name,"#!/bin/bash\nexec ".escapeshellarg(PHP_BINARY).' -n '.escapeshellarg(__DIR__.'/'.$file).$extra.' "$@"' ."\n");chmod($base.'/bin/'.$name,0700);
}
foreach (['alpha','beta'] as $id) {
    $path=$base.'/omarchy/themes/'.$id;mkdir($path,0700,true);
    file_put_contents($path.'/colors.toml',"background = \"#112233\"\nforeground = '#ffffff'\naccent = \"#abcdef\"\n");
}
function fixture(array $extra=[]): array {
    global $base;
    $saved=['names'=>['alpha'=>'Alpha','beta'=>'Beta'],'directories'=>['alpha'=>$base.'/omarchy/themes/alpha','beta'=>$base.'/omarchy/themes/beta'],'active'=>'alpha',...$extra];
    file_put_contents($base.'/fixture.json',json_encode($saved));return $saved;
}
function resetState(): void { global $base;putenv('XDG_STATE_HOME='.$base.'/state-'.bin2hex(random_bytes(4)));fixture(); }
function check(bool $ok,string $message='Check failed'): void { if (!$ok) throw new RuntimeException($message); }
function eq(mixed $actual,mixed $expected): void { check($actual===$expected,'Expected '.json_encode($expected).', got '.json_encode($actual)); }
function rejects(callable $operation,string $contains): void {
    try { $operation(); } catch (Throwable $error) { check(str_contains($error->getMessage(),$contains),'Unexpected error: '.$error->getMessage());return; }
    throw new RuntimeException('Expected rejection: '.$contains);
}
function repo(string $name): string {
    global $base;
    $path=$base.'/'.$name;command(['git','init','--initial-branch=master',$path]);
    git($path,['config','user.name','Fixture Author']);git($path,['config','user.email','fixture@example.invalid']);
    file_put_contents($path.'/colors.toml',"accent = \"#112233\"\n");
    git($path,['add','.']);git($path,['commit','-m','DIL-3001: Fixture base']);
    git($path,['remote','add','origin','https://example.invalid/theme.git']);
    git($path,['config','branch.master.remote','origin']);git($path,['config','branch.master.merge','refs/heads/master']);
    return $path;
}
function updateFixture(string $name): array {
    global $base;
    $path=repo($name);$initial=git($path,['rev-parse','HEAD']);
    $remote=$base.'/'.$name.'-remote';command(['git','clone','--bare',$path,$remote]);
    git($path,['checkout','-b','proposal']);file_put_contents($path.'/colors.toml',"accent = \"#abcdef\"\n");
    git($path,['add','.']);git($path,['commit','-m','DIL-3001: Fixture update']);$tip=git($path,['rev-parse','HEAD']);
    command(['/usr/bin/git','-C',$path,'push',$remote,'proposal:master']);git($path,['checkout','master']);
    putenv('OMATHEME_TEST_GIT_REMOTE='.$remote);
    return [$path,$initial,$tip];
}
$tests=[];
$tests['native discovery is local and preserves current theme']=function() {
    $result=execute('list');eq(count($result['themes']),2);eq($result['active'],'alpha');eq(currentTheme(),'alpha');
    foreach ($result['themes'] as $theme) eq($theme['update']['status'],'local');
};
$tests['apply confirms native state and previous toggles back']=function() {
    $result=execute('apply','beta');eq($result['active'],'beta');eq($result['previous'],'alpha');
    eq(readState()['lastObserved'],'beta');eq(execute('previous')['active'],'alpha');eq(execute('previous')['active'],'beta');
};
$tests['already active does not create previous theme']=function() { $result=execute('apply','alpha');eq($result['previous'],''); };
$tests['failed native readback preserves saved previous state']=function() {
    execute('list');fixture(['mode'=>'wrong-readback']);rejects(fn()=>execute('apply','beta'),'did not confirm');eq(readState()['previous'],'');eq(currentTheme(),'alpha');
};
$tests['external theme change becomes previous on refresh']=function() {
    execute('list');fixture(['active'=>'beta']);eq(execute('list')['previous'],'alpha');
};
$tests['favorites persist and sorting reads saved state']=function() {
    eq(execute('favorite','beta')['themes'][1]['favorite'],true);execute('sort','favorites');eq(execute('list')['themes'][0]['id'],'beta');
    execute('favorite','beta');eq(readState()['favorites'],[]);
};
$tests['scan setting is a typed confirmed boolean']=function() { eq(execute('scan','false')['scan'],false);eq(readState()['scan'],false);eq(execute('scan','true')['scan'],true); };
$tests['unknown and injected inputs never become native set arguments']=function() {
    foreach (['../bad','--help','alpha;touch nope','missing'] as $id) rejects(fn()=>execute('apply',$id),'Choose an installed');
    rejects(fn()=>execute('scan','off'),'Choose whether');rejects(fn()=>execute('sort','bad'),'Unknown theme sort');
};
$tests['settings normalize malformed local data']=function() {
    writeState(['favorites'=>[false,'../bad','alpha','alpha'],'scan'=>'false','sort'=>[],'lastObserved'=>[],'recent'=>false]);
    $saved=settings();eq($saved['favorites'],['alpha']);eq($saved['scan'],true);eq($saved['sort'],'name');eq($saved['lastObserved'],'');
};
$tests['operation locks reject concurrent mutation']=function() { withLock(fn()=>rejects(fn()=>execute('list'),'already working')); };
$tests['bounded palette respects overlays and ignores markup']=function() {
    global $base;
    $path=$base.'/overlay';mkdir($path);file_put_contents($path.'/colors.toml',"accent = \"#000000\"\nforeground = \"<img src=x>\"\n");
    $colors=palette([$path,$base.'/omarchy/themes/alpha']);eq(array_column($colors,'color','name'),['background'=>'#112233','foreground'=>'#ffffff','accent'=>'#000000']);
};
$tests['previews are bounded local raster files']=function() {
    global $base;
    $path=$base.'/preview';mkdir($path);file_put_contents($path.'/preview.svg','<svg/>');eq(preview([$path]),'');
    file_put_contents($path.'/preview.png','<svg><image href="https://example.invalid/tracker"/></svg>');eq(preview([$path]),'');
    file_put_contents($path.'/preview.png',"\x89PNG\r\n\x1a\nfixture");check(str_starts_with(preview([$path]),'file:///'));unlink($path.'/preview.png');
    mkdir($path.'/backgrounds');file_put_contents($path.'/backgrounds/bg.jpg',"\xff\xd8\xfffixture");check(str_ends_with(preview([$path]),'/backgrounds/bg.jpg'));
};
$tests['source attribution uses original color commit and protects links']=function() {
    global $base;
    $path=repo('attribution');$source=sourceInfo($path);eq($source['author'],'Fixture Author');eq($source['createdCommit'],$source['head']);check($source['independent']);
    symlink($path,$base.'/working-link');check(!sourceInfo($base.'/working-link')['independent']);
    eq(publicUrl('git@github.com:example/theme.git'),'https://github.com/example/theme');eq(publicUrl('https://token:secret@example.invalid/repo'),'');eq(publicUrl('ext::touch nope'),'');
};
$tests['per-theme fast forward updates exact fetched revision']=function() {
    [$path,$before,$tip]=updateFixture('fast-forward');$theme=['id'=>'fixture','directory'=>$path,'stock'=>false,'source'=>sourceInfo($path)];
    $message=updateTheme($theme,false);eq(git($path,['rev-parse','HEAD']),$tip);check(str_contains($message,substr($tip,0,12)));eq(readState('updates.json')['fixture']['status'],'current');
};
$tests['dirty source stops before fetch or checkout']=function() {
    [$path,$before,$tip]=updateFixture('dirty');file_put_contents($path.'/local.txt','preserve');$theme=['id'=>'fixture','directory'=>$path,'stock'=>false,'source'=>sourceInfo($path)];
    rejects(fn()=>updateTheme($theme,false),'Local changes');eq(git($path,['rev-parse','HEAD']),$before);eq(file_get_contents($path.'/local.txt'),'preserve');
};
$tests['diverged history is preserved']=function() {
    [$path,$before,$tip]=updateFixture('diverged');file_put_contents($path.'/mine.txt','local commit');git($path,['add','.']);git($path,['commit','-m','DIL-3001: Local fixture commit']);
    $local=git($path,['rev-parse','HEAD']);$theme=['id'=>'fixture','directory'=>$path,'stock'=>false,'source'=>sourceInfo($path)];
    rejects(fn()=>updateTheme($theme,false),'Local commits or diverged');eq(git($path,['rev-parse','HEAD']),$local);
};
$tests['incoming files cannot overwrite ignored local files']=function() {
    [$path,$before,$tip]=updateFixture('ignored');
    git($path,['checkout','proposal']);file_put_contents($path.'/private.txt','incoming');git($path,['add','.']);git($path,['commit','-m','DIL-3001: Incoming collision fixture']);
    command(['/usr/bin/git','-C',$path,'push',getenv('OMATHEME_TEST_GIT_REMOTE'),'proposal:master']);git($path,['checkout','master']);
    file_put_contents($path.'/.git/info/exclude',"private.txt\n");file_put_contents($path.'/private.txt','local ignored data');
    $theme=['id'=>'fixture','directory'=>$path,'stock'=>false,'source'=>sourceInfo($path)];check(!$theme['source']['dirty']);
    rejects(fn()=>updateTheme($theme,false),'Could not read or contact');eq(git($path,['rev-parse','HEAD']),$before);eq(file_get_contents($path.'/private.txt'),'local ignored data');
};
$tests['stock and linked working copies cannot be updated']=function() {
    $path=repo('protected');$source=sourceInfo($path,true);rejects(fn()=>updateTheme(['source'=>$source],false),'Stock themes');
};
$tests['scanner sees export-ignored blobs and does not follow symlinks']=function() {
    global $base;
    $path=repo('scan');file_put_contents($path.'/.gitattributes',"hidden.txt export-ignore\n");file_put_contents($path.'/hidden.txt','hidden scan payload');
    file_put_contents($base.'/external-secret','must not follow');symlink($base.'/external-secret',$path.'/link.txt');
    git($path,['add','.']);git($path,['commit','-m','DIL-3001: Complete scan fixture']);scanCommit($path,git($path,['rev-parse','HEAD']));
    $bodies=json_decode(file_get_contents($base.'/scan-result.json'),true);check(in_array('hidden scan payload',$bodies,true));check(!in_array('must not follow',$bodies,true));
};
$tests['scanner failure leaves Git source untouched']=function() {
    [$path,$before,$tip]=updateFixture('scan-failure');
    // Point the simulated remote at a third commit the fixture scanner rejects.
    git($path,['checkout','proposal']);file_put_contents($path.'/detected.txt','EICAR-FIXTURE');git($path,['add','.']);git($path,['commit','-m','DIL-3001: Rejected scan fixture']);
    command(['/usr/bin/git','-C',$path,'push',getenv('OMATHEME_TEST_GIT_REMOTE'),'proposal:master']);git($path,['checkout','master']);
    $theme=['id'=>'fixture','directory'=>$path,'stock'=>false,'source'=>sourceInfo($path)];rejects(fn()=>updateTheme($theme,true),'ClamAV detected');eq(git($path,['rev-parse','HEAD']),$before);
};
$tests['oversized scan payload is rejected before extraction']=function() {
    $path=repo('oversized');$handle=fopen($path.'/large.bin','wb');ftruncate($handle,32*1024*1024+1);fclose($handle);
    git($path,['add','.']);git($path,['commit','-m','DIL-3001: Oversized scan fixture']);
    rejects(fn()=>scanCommit($path,git($path,['rev-parse','HEAD'])),'32 MiB');
};
$tests['runner bounds output and applies timeouts']=function() {
    rejects(fn()=>run([PHP_BINARY,'-n','-r','echo str_repeat("x",1000);'],5,'',100),'exceeds');
    rejects(fn()=>run([PHP_BINARY,'-n','-r','usleep(500000);'],0),'timed out');
};
$passed=0;$failed=0;
foreach ($tests as $name=>$test) {
    resetState();
    try { $test();echo 'PASS ',$name,PHP_EOL;$passed++; }
    catch (Throwable $error) { fwrite(STDERR,'FAIL '.$name.': '.$error->getMessage()."\n".$error->getTraceAsString()."\n");$failed++; }
}
echo $passed,' passed; ',$failed,' failed',PHP_EOL;exit($failed?1:0);
