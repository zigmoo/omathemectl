<?php
declare(strict_types=1);
require __DIR__.'/../themes.php';
use function OmaThemeCtl\{command,run,settings,persist,withLock,stateRoot,readState,writeState,execute,inventory,currentTheme,sourceInfo,compareSource,cachedUpdate,updateTheme,git,palette,preview,publicUrl,scanCommit};

$base=$argv[1]??throw new RuntimeException('Pass a writable task scratch directory.');
$originalHome=getenv('HOME');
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
function resetState(): void {
    global $base,$originalHome;
    putenv('HOME='.$originalHome);putenv('XDG_STATE_HOME='.$base.'/state-'.bin2hex(random_bytes(4)));
    putenv('XDG_DATA_HOME='.$base.'/data-'.bin2hex(random_bytes(4)));
    $database=stateRoot().'/clamav';mkdir($database,0700,true);file_put_contents($database.'/daily.cvd','fixture signatures');
    fixture();
}
function localFixture(string $name): string {
    global $base;
    $path=$base.'/'.$name;mkdir($path);file_put_contents($path.'/colors.toml',"accent = \"#112233\"\n");
    $saved=fixture();$saved['names']['custom']='Custom';$saved['directories']['custom']=$path;fixture($saved);return $path;
}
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
$tests['local display names preserve native IDs favorites and previous history']=function() {
    localFixture('renamed-local');execute('favorite','custom');$result=execute('rename','custom','Jason’s Aether');
    $row=array_values(array_filter($result['themes'],fn($theme)=>$theme['id']==='custom'))[0];
    eq($row['name'],'Jason’s Aether');eq($row['nativeName'],'Custom');check($row['favorite']);check($row['canRename']);check($row['renamed']);
    check(str_contains($row['searchText'],'Custom') || str_contains($row['searchText'],'custom'));
    eq(readState()['names']['custom'],'Jason’s Aether');eq(currentTheme(),'alpha');
    eq(execute('apply','custom')['active'],'custom');$result=execute('apply','beta');eq($result['previousName'],'Jason’s Aether');
    eq(execute('previous')['active'],'custom');
    $result=execute('rename','custom','');eq(readState()['names'],[]);eq($result['active'],'custom');
};
$tests['local symlink theme can be named without moving the managed link']=function() {
    global $base;
    $target=localFixture('managed-target');$link=$base.'/managed-link';symlink($target,$link);$saved=fixture();
    $saved['names']['custom']='Custom';$saved['directories']['custom']=$link;fixture($saved);
    execute('rename','custom','My managed theme');eq(readlink($link),$target);eq(file_get_contents($link.'/colors.toml'),"accent = \"#112233\"\n");
};
$tests['rename rejects stock themes and themes with an upstream repository']=function() {
    rejects(fn()=>execute('rename','alpha','Renamed stock'),'local-only');
    $path=repo('remote-rename');$saved=fixture();$saved['names']['remote']='Remote';$saved['directories']['remote']=$path;fixture($saved);
    rejects(fn()=>execute('rename','remote','Renamed upstream'),'local-only');eq(readState()['names'],[]);
};
$tests['rename validates names and keeps untrusted text literal']=function() {
    localFixture('rename-inputs');
    foreach (["bad\nname",str_repeat('x',81),"bad\x00name","bad\xffname"] as $value) rejects(fn()=>execute('rename','custom',$value),'80 characters');
    $result=execute('rename','custom','<b>My theme</b>');eq(readState()['names']['custom'],'<b>My theme</b>');
    $saved=readState();$saved['names']['alpha']=['invalid'];$saved['names']['bad key']='bad';OmaThemeCtl\writeState($saved);eq(settings()['names'],['custom'=>'<b>My theme</b>']);
};
$tests['Save As creates a fresh clean master and updates theme identities']=function() {
    global $base;
    $path=localFixture('save-source');$original=file_get_contents($path.'/colors.toml');
    file_put_contents($path.'/theme-code.conf','theme_name = "Custom"'."\n".'theme_id = "custom"'."\n".'source = "'.$path.'/colors.toml"'."\n");
    file_put_contents($path.'/identity.json',json_encode(['name'=>'Custom','id'=>'custom','tool'=>'Aether']));
    mkdir($path.'/backgrounds');file_put_contents($path.'/backgrounds/image.png',"\x89PNG\r\n\x1a\nfixture");
    putenv('HOME='.$base.'/save-home');mkdir(getenv('HOME'),0700,true);
    file_put_contents(getenv('HOME').'/.gitconfig',"[user]\nname = Saved Theme Author\nemail = fixture@example.invalid\n");
    $saved=settings();$message=OmaThemeCtl\saveThemeAs('custom',json_encode(['name'=>'My Own Theme','id'=>'my-own-theme']),$saved);
    $copy=getenv('HOME').'/.config/omarchy/themes/my-own-theme';
    eq(git($copy,['branch','--show-current']),'master');eq(git($copy,['rev-list','--count','HEAD']),'1');eq(git($copy,['status','--porcelain','--untracked-files=all']),'');eq(git($copy,['remote']),'');
    $identity=json_decode(file_get_contents($copy.'/theme.json'),true);eq($identity['name'],'My Own Theme');eq($identity['id'],'my-own-theme');eq($identity['author'],'Saved Theme Author');
    $code=file_get_contents($copy.'/theme-code.conf');check(str_contains($code,'theme_name = "My Own Theme"'));check(str_contains($code,'theme_id = "my-own-theme"'));check(str_contains($code,$copy.'/colors.toml'));
    eq(json_decode(file_get_contents($copy.'/identity.json'),true),['name'=>'My Own Theme','id'=>'my-own-theme','tool'=>'Aether']);
    eq(file_get_contents($path.'/colors.toml'),$original);eq(currentTheme(),'alpha');check(str_contains($message,'clean master'));
    rejects(fn()=>OmaThemeCtl\saveThemeAs('custom',json_encode(['name'=>'Other','id'=>'my-own-theme']),$saved),'already exists');
};
$tests['Save As snapshots managed links and preserves the authoring-tool credit']=function() {
    global $base;
    $path=localFixture('save-linked-source');file_put_contents($path.'/colors.toml',"# Generated by Aether for Omarchy v4.\naccent = \"#112233\"\n");
    $link=$base.'/save-linked';symlink($path,$link);$fixture=fixture();$fixture['names']['custom']='Custom';$fixture['directories']['custom']=$link;fixture($fixture);
    putenv('HOME='.$base.'/save-link-home');mkdir(getenv('HOME'),0700,true);file_put_contents(getenv('HOME').'/.gitconfig',"[user]\nname = Local Author\nemail = fixture@example.invalid\n");
    $saved=settings();OmaThemeCtl\saveThemeAs('custom',json_encode(['name'=>'Independent','id'=>'independent']),$saved);
    $copy=getenv('HOME').'/.config/omarchy/themes/independent';check(!is_link($copy));eq(readlink($link),$path);
    check(str_contains(file_get_contents($copy.'/colors.toml'),'Generated by Aether'));eq(OmaThemeCtl\themeIdentity($copy,'independent')['name'],'Independent');
    check(OmaThemeCtl\themeSourceUrl($path,null)==='');
};
$tests['Save As rejects invalid and upstream targets before changing files']=function() {
    localFixture('save-validation');$saved=settings();
    foreach(['../bad','--help','a b','']as$id)rejects(fn()=>OmaThemeCtl\saveThemeAs('custom',json_encode(['name'=>'Name','id'=>$id]),$saved),'identifier');
    rejects(fn()=>OmaThemeCtl\saveThemeAs('alpha',json_encode(['name'=>'Name','id'=>'new-name']),$saved),'local-only');
    rejects(fn()=>OmaThemeCtl\saveThemeAs('custom',json_encode(['name'=>'Name','id'=>'beta']),$saved),'already installed');
};
$tests['background browser merges additional overlay and inherited raster images']=function() {
    global $base;
    $path=localFixture('background-overlay');mkdir($path.'/backgrounds');file_put_contents($path.'/backgrounds/shared.png',"\x89PNG\r\n\x1a\noverlay");
    file_put_contents($path.'/backgrounds/own.png',"\x89PNG\r\n\x1a\nown");file_put_contents($path.'/backgrounds/tracker.jpg','<svg/>');
    $stock=$base.'/omarchy/themes/custom';mkdir($stock.'/backgrounds',0700,true);file_put_contents($stock.'/backgrounds/shared.png',"\x89PNG\r\n\x1a\nstock");
    file_put_contents($stock.'/backgrounds/inherited.jpg',"\xff\xd8\xffstock");
    putenv('HOME='.$base.'/gallery-home');$additional=getenv('HOME').'/.config/omarchy/backgrounds/custom';mkdir($additional,0700,true);
    file_put_contents($additional.'/shared.png',"\x89PNG\r\n\x1a\nadditional");symlink($path.'/backgrounds/own.png',$additional.'/duplicate.png');
    $result=execute('backgrounds','custom');$gallery=$result['gallery'];eq($gallery['themeId'],'custom');check(!$gallery['truncated']);
    $images=array_column($gallery['items'],null,'name');eq(count($gallery['items']),4);eq($images['shared.png']['origin'],'theme');eq($images['inherited.jpg']['origin'],'inherited');
    check(!isset($images['tracker.jpg']));check(!isset($images['own.png']));eq(currentTheme(),'alpha');
    $additionalImage=array_values(array_filter($gallery['items'],fn($image)=>$image['name']==='shared.png' && $image['origin']==='additional'))[0];
    $key=$additionalImage['key'];execute('background','custom',$key);eq(currentTheme(),'alpha');
    unlink($additional.'/shared.png');rejects(fn()=>execute('background','custom',$key),'available background');
    rejects(fn()=>execute('background','custom','file:///etc/passwd'),'available background');
};
$tests['background browsing is bounded and does not execute image names']=function() {
    $path=localFixture('background-limit');mkdir($path.'/backgrounds');
    for ($i=0;$i<257;$i++) file_put_contents($path.'/backgrounds/'.sprintf('%03d.png',$i),"\x89PNG\r\n\x1a\nfixture");
    $result=execute('backgrounds','custom')['gallery'];eq(count($result['items']),256);check($result['truncated']);eq(currentTheme(),'alpha');
};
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
$tests['scanner selects native engine with an explicit theme signature database']=function() {
    global $base;
    $scanner=OmaThemeCtl\scannerConfig();eq($scanner['binary'],$base.'/bin/clamscan');
    eq($scanner['database'],stateRoot().'/clamav');eq($scanner['environment'],null);
    eq(OmaThemeCtl\scannerStatus(),'ClamAV ready');
    $path=repo('native-scanner');scanCommit($path,git($path,['rev-parse','HEAD']));
    $call=json_decode(file_get_contents($base.'/scan-call.json'),true);
    eq($call['database'],$scanner['database']);
};
$tests['scanner reuses portable OmaPlugCtl engine and signatures without plugin code']=function() {
    global $base;
    $path=repo('portable-scanner');$root=getenv('XDG_DATA_HOME').'/omaplugctl/scanner';mkdir($root.'/usr/bin',0700,true);
    copy($base.'/bin/clamscan',$root.'/usr/bin/clamscan');chmod($root.'/usr/bin/clamscan',0700);
    $database=dirname(stateRoot()).'/omaplugctl/clamav';mkdir($database,0700,true);file_put_contents($database.'/daily.cld','fixture signatures');
    unlink(stateRoot().'/clamav/daily.cvd');
    $originalPath=getenv('PATH');putenv('PATH='.$base.'/no-executables');
    try {
        $scanner=OmaThemeCtl\scannerConfig();eq($scanner['binary'],$root.'/usr/bin/clamscan');eq($scanner['database'],$database);
        // Scan still needs Git; expose it without exposing the native scanner.
        mkdir($base.'/no-executables',0700);symlink($base.'/bin/git',$base.'/no-executables/git');
        scanCommit($path,git($path,['rev-parse','HEAD']),'install');
        $call=json_decode(file_get_contents($base.'/scan-call.json'),true);
        eq($call['database'],$database);eq($call['libraryPath'],$root.'/usr/lib');eq($call['certificates'],$root.'/etc/clamav/certs');
    } finally { putenv('PATH='.$originalPath); }
};
$tests['missing scanner fails before cloning with scanning still enabled']=function() {
    global $base;
    putenv('HOME='.$base.'/missing-scanner-home');mkdir(getenv('HOME'),0700,true);
    mkdir($base.'/missing-bin',0700);symlink($base.'/bin/omarchy',$base.'/missing-bin/omarchy');
    $originalPath=getenv('PATH');putenv('PATH='.$base.'/missing-bin');
    try {
        rejects(fn()=>OmaThemeCtl\scannerConfig(),'Install ClamAV');
        rejects(fn()=>OmaThemeCtl\installCatalogTheme(['themeId'=>'missing-scanner','name'=>'Missing scanner','repo'=>'https://github.com/example/missing']),'Install ClamAV');
        check(settings()['scan']);check(str_contains(OmaThemeCtl\scannerStatus(),'Install ClamAV'));
        eq(glob(getenv('HOME').'/.config/omarchy/.omathemectl-install-*'),[]);
    } finally { putenv('PATH='.$originalPath); }
};
$tests['installation scanner errors name the installation and preserve its source']=function() {
    $path=repo('install-scan-error');file_put_contents($path.'/detected.txt','EICAR-FIXTURE');git($path,['add','.']);git($path,['commit','-m','DIL-3018: Rejected scan fixture']);
    $before=git($path,['rev-parse','HEAD']);rejects(fn()=>scanCommit($path,$before,'install'),'installation stopped');
    eq(git($path,['rev-parse','HEAD']),$before);
};
$tests['scanner failure leaves Git source untouched']=function() {
    [$path,$before,$tip]=updateFixture('scan-failure');
    // Point the simulated remote at a third commit the fixture scanner rejects.
    git($path,['checkout','proposal']);file_put_contents($path.'/detected.txt','EICAR-FIXTURE');git($path,['add','.']);git($path,['commit','-m','DIL-3001: Rejected scan fixture']);
    command(['/usr/bin/git','-C',$path,'push',getenv('OMATHEME_TEST_GIT_REMOTE'),'proposal:master']);git($path,['checkout','master']);
    $theme=['id'=>'fixture','directory'=>$path,'stock'=>false,'source'=>sourceInfo($path)];rejects(fn()=>updateTheme($theme,true),'ClamAV detected');eq(git($path,['rev-parse','HEAD']),$before);
};
$tests['oversized scan payload is rejected before extraction']=function() {
    $path=repo('oversized');$handle=fopen($path.'/large.bin','wb');ftruncate($handle,256*1024*1024+1);fclose($handle);
    git($path,['add','.']);git($path,['commit','-m','DIL-3001: Oversized scan fixture']);
    rejects(fn()=>scanCommit($path,git($path,['rev-parse','HEAD'])),'256 MiB');
};
$tests['runner bounds output and applies timeouts']=function() {
    rejects(fn()=>run([PHP_BINARY,'-n','-r','echo str_repeat("x",1000);'],5,'',100),'exceeds');
    rejects(fn()=>run([PHP_BINARY,'-n','-r','usleep(500000);'],0),'timed out');
};
$tests['Save As numeric names retain the README heading and stored identity']=function(){
    global $base;
    $path=localFixture('save-numeric');file_put_contents($path.'/README.md',"# Custom\n");file_put_contents($path.'/colors.toml',"# Theme: Custom\naccent = \"#112233\"\n");
    putenv('HOME='.$base.'/numeric-home');mkdir(getenv('HOME'),0700,true);file_put_contents(getenv('HOME').'/.gitconfig',"[user]\nname = Author\nemail = fixture@example.invalid\n");
    $native=json_decode(file_get_contents($base.'/fixture.json'),true);$native['discoverHome']=true;fixture($native);
    $result=execute('save-as','custom',json_encode(['name'=>'123 Theme','id'=>'numeric-theme']));
    $rows=array_column($result['themes'],null,'id');eq($rows['numeric-theme']['name'],'123 Theme');eq($rows['numeric-theme']['author'],'Author');
    $destination=getenv('HOME').'/.config/omarchy/themes/numeric-theme';eq(file_get_contents($destination.'/README.md'),"# 123 Theme\n");check(str_starts_with(file_get_contents($destination.'/colors.toml'),"# Theme: 123 Theme\n"));eq(currentTheme(),'alpha');
};
$tests['community catalog rejects unsupported links and deduplicates repositories']=function(){
    $html='<main>Community themes<ul><li><a href="https://github.com/jane/omarchy-sunset-theme"><span>Sunset &amp; Gold</span></a></li><li><a href="https://github.com/jane/omarchy-sunset-theme"><span>Duplicate</span></a></li><li><a href="https://evil.invalid/repo"><span>Bad</span></a></li></ul></main>';
    $rows=OmaThemeCtl\themeCatalogRows($html);eq(count($rows),1);eq($rows[0]['themeId'],'sunset');eq($rows[0]['name'],'Sunset & Gold');
    eq(OmaThemeCtl\themeCatalogRows(str_replace('jane/omarchy-sunset-theme','jane/omarchy-amber-theme/',$html))[0]['themeId'],'amber');
    rejects(fn()=>OmaThemeCtl\themeCatalogRows('<main>Changed</main>'),'not found');rejects(fn()=>OmaThemeCtl\themeCatalogEntry('../bad'),'Choose');
};
$tests['catalog installation preserves existing themes and requires separate confirmed Apply']=function(){
    global $base;
    $path=repo('catalog-upstream');putenv('OMATHEME_TEST_CLONE_REMOTE='.$path);
    putenv('HOME='.$base.'/catalog-home');mkdir(getenv('HOME'),0700,true);$native=fixture();$native['discoverHome']=true;fixture($native);
    $rows=OmaThemeCtl\themeCatalogRows('<main>Community themes<ul><li><a href="https://github.com/jane/omarchy-sunset-theme"><span>Sunset</span></a></li></ul></main>');
    writeState(['schema'=>1,'entries'=>$rows,'fetchedAt'=>gmdate('c')],'catalog.json');execute('scan','false');
    $result=OmaThemeCtl\themeCatalogAction('catalog-install',$rows[0]['id']);check($result['entries'][0]['installed']);check(!$result['entries'][0]['active']);eq(currentTheme(),'alpha');
    $installed=getenv('HOME').'/.config/omarchy/themes/sunset';eq(git($installed,['rev-parse','HEAD']),git($path,['rev-parse','HEAD']));
    file_put_contents($installed.'/my-local-edit','preserve');rejects(fn()=>OmaThemeCtl\themeCatalogAction('catalog-install',$rows[0]['id']),'already installed');eq(file_get_contents($installed.'/my-local-edit'),'preserve');
    $result=OmaThemeCtl\themeCatalogAction('catalog-apply',$rows[0]['id']);check($result['entries'][0]['active']);eq(currentTheme(),'sunset');eq(settings()['previous'],'alpha');
    $source=OmaThemeCtl\themeCatalogAction('catalog-source',$rows[0]['id']);check(str_contains($source['message'],'Opened'));eq(currentTheme(),'sunset');
};
$tests['catalog scans reject detections before a theme becomes installed']=function(){
    global $base;
    $path=repo('catalog-detected');file_put_contents($path.'/bad.txt','EICAR-FIXTURE');git($path,['add','.']);git($path,['commit','-m','DIL-3012: Scan rejection fixture']);putenv('OMATHEME_TEST_CLONE_REMOTE='.$path);
    putenv('HOME='.$base.'/catalog-detected-home');mkdir(getenv('HOME'),0700,true);
    $rows=OmaThemeCtl\themeCatalogRows('<main>Community themes<ul><li><a href="https://github.com/jane/omarchy-detected-theme"><span>Detected</span></a></li></ul></main>');
    writeState(['schema'=>1,'entries'=>$rows,'fetchedAt'=>gmdate('c')],'catalog.json');
    rejects(fn()=>OmaThemeCtl\themeCatalogAction('catalog-install',$rows[0]['id']),'ClamAV detected');check(!file_exists(getenv('HOME').'/.config/omarchy/themes/detected'));eq(currentTheme(),'alpha');
    eq(glob(getenv('HOME').'/.config/omarchy/.omathemectl-install-*'),[]);
};
$tests['direct URL installation bypasses catalog membership and preserves native active state']=function(){
    global $base;
    $path=repo('direct-upstream');putenv('OMATHEME_TEST_CLONE_REMOTE='.$path);
    putenv('HOME='.$base.'/direct-home');mkdir(getenv('HOME'),0700,true);$native=fixture();$native['discoverHome']=true;fixture($native);execute('scan','false');
    $result=OmaThemeCtl\themeUrlAction('install-url','https://github.com/example/omarchy-direct-theme.git');eq($result['installedTheme']['id'],'direct');check(!$result['installedTheme']['active']);eq(currentTheme(),'alpha');
    check(!is_file(stateRoot().'/catalog.json'));
    $result=OmaThemeCtl\themeUrlAction('url-apply','direct');check($result['installedTheme']['active']);eq(currentTheme(),'direct');eq(settings()['previous'],'alpha');
    rejects(fn()=>OmaThemeCtl\themeUrlAction('install-url','https://github.com/example/omarchy-direct-theme.git'),'already installed');
    foreach(['ext::touch nope','file:///tmp/nope','--help','https://user:secret@github.com/o/repo','https://github.com/o/repo?x=1','https://github.com/o/..','http://github.com/o/repo']as$url)rejects(fn()=>OmaThemeCtl\themeFromUrl($url),'URL');
};
$tests['explicit favorite requests are idempotent and storage confirmed']=function(){
    execute('favorite','beta','true');execute('favorite','beta','true');eq(settings()['favorites'],['beta']);
    execute('favorite','beta','false');execute('favorite','beta','false');eq(settings()['favorites'],[]);
    rejects(fn()=>execute('favorite','beta','maybe'),'whether to favorite');eq(settings()['favorites'],[]);
};
$tests['legacy theme installation uses native palette conversion without altering the clone']=function(){
    global $base;
    $path=repo('legacy-upstream');unlink($path.'/colors.toml');file_put_contents($path.'/alacritty.toml',"# LEGACY-FIXTURE\n[colors.normal]\nblack = '#112233'\n");
    git($path,['add','-A']);git($path,['commit','-m','DIL-3018: Legacy palette fixture']);
    putenv('OMATHEME_TEST_CLONE_REMOTE='.$path);putenv('HOME='.$base.'/legacy-home');mkdir(getenv('HOME'),0700,true);
    $native=fixture();$native['discoverHome']=true;fixture($native);
    $result=OmaThemeCtl\themeUrlAction('install-url','https://github.com/example/omarchy-legacy-theme');
    $installed=getenv('HOME').'/.config/omarchy/themes/legacy';
    eq($result['installedTheme']['id'],'legacy');check(settings()['scan']);eq(currentTheme(),'alpha');
    check(!file_exists($installed.'/colors.toml'));eq(git($installed,['status','--porcelain']),'');
    eq(glob(stateRoot().'/palette-*'),[]);
    $bodies=json_decode(file_get_contents($base.'/scan-result.json'),true);check(in_array(file_get_contents($path.'/alacritty.toml'),$bodies,true));
};
$tests['legacy palette validation rejects symlinks invalid and oversized input']=function(){
    global $base;
    $path=$base.'/invalid-legacy';mkdir($path);symlink($base.'/external-secret',$path.'/alacritty.toml');
    check(!OmaThemeCtl\installPaletteSupported($path));unlink($path.'/alacritty.toml');
    file_put_contents($path.'/alacritty.toml','not a palette');check(!OmaThemeCtl\installPaletteSupported($path));
    file_put_contents($path.'/alacritty.toml',str_repeat('x',65537));check(!OmaThemeCtl\installPaletteSupported($path));
    eq(glob(stateRoot().'/palette-*'),[]);
};
$tests['Pristine URLs resolve wallpaper fragments and scheme names to GitHub theme repositories']=function(){
    global $base;
    $html='<section><div class="scheme-row"><h3>Trollsk <span class="palette"><i style="background:#131918"></i><i style="background:#a3b385"></i></span></h3><a href="https://github.com/bjarneo/omarchy-trollsk-theme">Omarchy theme</a></div><div class="tiles"><button data-id="skogtroll"><img src="./previews/skogtroll-small.webp"></button><button data-id="omarchy"><img src="./previews/omarchy-small.webp"></button></div></section>'
        .'<section><div class="scheme-row"><h3>BadHost</h3><a href="https://evil.example/bjarneo/omarchy-bad-theme">Omarchy theme</a></div><div class="tiles"><button data-id="badtile">Bad</button></div></section>';
    $fetch=fn()=>$html;
    $entry=OmaThemeCtl\resolveThemeUrl('https://bjarneo.github.io/pristine/#omarchy',$fetch);
    eq($entry['themeId'],'trollsk');eq($entry['name'],'Trollsk');eq($entry['repo'],'https://github.com/bjarneo/omarchy-trollsk-theme');
    eq($entry['previewUrl'],'https://bjarneo.github.io/pristine/previews/omarchy-small.webp');
    eq(count($entry['previewUrls']),2);eq($entry['previewUrls'][0]['id'],'omarchy');eq($entry['previewUrls'][1]['id'],'skogtroll');
    eq(count($entry['palette']),2);eq($entry['palette'][0]['color'],'#131918');
    $byScheme=OmaThemeCtl\resolveThemeUrl('https://bjarneo.github.io/pristine/#trollsk',$fetch);
    eq($byScheme['themeId'],'trollsk');eq($byScheme['repo'],'https://github.com/bjarneo/omarchy-trollsk-theme');
    rejects(fn()=>OmaThemeCtl\resolveThemeUrl('https://bjarneo.github.io/pristine/',$fetch),'#name');
    rejects(fn()=>OmaThemeCtl\resolveThemeUrl('https://bjarneo.github.io/pristine/#missing',$fetch),'Could not find');
    rejects(fn()=>OmaThemeCtl\resolveThemeUrl('https://bjarneo.github.io/pristine/#badtile',$fetch),'Could not find');
    $path=repo('trollsk-upstream');putenv('OMATHEME_TEST_CLONE_REMOTE='.$path);
    putenv('HOME='.$base.'/pristine-home');mkdir(getenv('HOME'),0700,true);$native=fixture();$native['discoverHome']=true;fixture($native);execute('scan','false');
    $checked=OmaThemeCtl\themeUrlAction('check-url','https://bjarneo.github.io/pristine/#omarchy',$fetch);
    eq($checked['urlCandidate']['id'],'trollsk');eq($checked['urlCandidate']['name'],'Trollsk');eq($checked['urlCandidate']['repo'],'https://github.com/bjarneo/omarchy-trollsk-theme');check(!$checked['urlCandidate']['installed']);check(!$checked['urlCandidate']['active']);
    $result=OmaThemeCtl\themeUrlAction('install-url','https://bjarneo.github.io/pristine/#omarchy',$fetch);
    eq($result['installedTheme']['id'],'trollsk');check(!$result['installedTheme']['active']);eq(currentTheme(),'alpha');
    $rechecked=OmaThemeCtl\themeUrlAction('check-url','https://bjarneo.github.io/pristine/#omarchy',$fetch);
    check($rechecked['urlCandidate']['installed']);check(!$rechecked['urlCandidate']['active']);
};
$tests['disable switches active theme and remove uninstalls user themes and unlinks symlinks safely']=function(){
    global $base;
    putenv('HOME='.$base.'/remove-home');mkdir(getenv('HOME').'/.config/omarchy/themes',0700,true);
    $userDir=getenv('HOME').'/.config/omarchy/themes/custom';mkdir($userDir,0700,true);
    file_put_contents($userDir.'/colors.toml',"accent = '#112233'\n");
    $linkTarget=$base.'/remove-link-target';mkdir($linkTarget,0700,true);
    file_put_contents($linkTarget.'/colors.toml',"accent = '#445566'\n");
    symlink($linkTarget,getenv('HOME').'/.config/omarchy/themes/linked');
    $native=fixture();$native['discoverHome']=true;fixture($native);
    $listed=execute('list');
    $byId=array_column($listed['themes'],null,'id');
    check(!$byId['alpha']['canRemove']);check($byId['custom']['canRemove']);check(!$byId['custom']['isSymlink']);
    check($byId['linked']['canRemove']);check($byId['linked']['isSymlink']);
    rejects(fn()=>execute('remove','alpha'),'Stock');
    execute('apply','custom');eq(currentTheme(),'custom');
    $disabled=execute('disable','custom');eq($disabled['active'],'alpha');
    execute('apply','custom');eq(currentTheme(),'custom');
    $removed=execute('remove','custom');eq($removed['active'],'alpha');check(!file_exists($userDir));
    $unlinked=execute('remove','linked');check(!is_link(getenv('HOME').'/.config/omarchy/themes/linked'));check(is_dir($linkTarget));
    check(str_contains($unlinked['message'],'Uninstalled'));
};
$passed=0;$failed=0;
foreach ($tests as $name=>$test) {
    resetState();
    try { $test();echo 'PASS ',$name,PHP_EOL;$passed++; }
    catch (Throwable $error) { fwrite(STDERR,'FAIL '.$name.': '.$error->getMessage()."\n".$error->getTraceAsString()."\n");$failed++; }
}
echo $passed,' passed; ',$failed,' failed',PHP_EOL;exit($failed?1:0);
