<?php
declare(strict_types=1);
namespace OmaThemeCtl;

const THEME_CATALOG_URL='https://omarchy.org/themes/';
const PRISTINE_URL='https://bjarneo.github.io/pristine/';
function themeFromUrl(?string $url): array {
    if(!is_string($url)||strlen($url)>2048||preg_match('/[\x00-\x20\x7f]/',$url))throw new \InvalidArgumentException('Enter an HTTPS theme repository URL.');
    $parts=parse_url($url);
    if(!$parts||($parts['scheme']??'')!=='https'||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment']))throw new \InvalidArgumentException('Use an HTTPS repository URL without credentials, query parameters or fragments.');
    $repo=rtrim($url,'/');$name=preg_replace('/\.git\z/','',basename($parts['path']??''));
    $id=strtolower(preg_replace('/-theme\z/','',preg_replace('/\Aomarchy-/','',$name)));
    if(!validSlug($id))throw new \InvalidArgumentException('The repository URL must give a valid lowercase theme folder name.');
    return ['themeId'=>$id,'name'=>ucwords(str_replace(['-','_'],' ',$id)),'repo'=>$repo];
}
function pristineThemeFromHtml(string $html, string $fragment): array {
    if(strlen($html)>2*1024*1024)throw new \RuntimeException('The Pristine theme page exceeds the supported size.');
    $needle=strtolower(trim($fragment));
    if($needle===''||preg_match('/\A[a-z0-9_-]{1,120}\z/D',$needle)!==1)throw new \InvalidArgumentException('Choose a theme or wallpaper on Pristine so the URL includes #name (for example, https://bjarneo.github.io/pristine/#omarchy).');
    preg_match_all('~<section\b[^>]*>(.*?)</section>~si',$html,$sections);
    $bySlug=null;
    foreach($sections[1] as $section){
        if(!preg_match('~\bhref=([\'"])(https://github\.com/[A-Za-z0-9_-]+/[A-Za-z0-9_.-]+/?)(?:\1)~i',$section,$link))continue;
        $repo=rtrim(preg_replace('/\.git\z/','',$link[2]),'/');
        $displayName='';
        if(preg_match('~<h3\b[^>]*>(.*?)</h3>~si',$section,$heading)){
            $displayName=trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($heading[1]),ENT_QUOTES|ENT_HTML5,'UTF-8')));
        }
        $swatches=[];
        if(preg_match_all('~background:\s*(#[0-9A-Fa-f]{6})\b~',$section,$colors)){
            foreach(array_slice(array_values(array_unique($colors[1])),0,8) as $idx=>$hex) $swatches[]=['name'=>'color'.($idx+1),'color'=>$hex];
        }
        $matchedTile=false; $matchedPreview=''; $firstPreview=''; $tilePreviews=[]; $matchedIndex=-1;
        if(preg_match_all('~<button\b[^>]*\bdata-id=([\'"])([A-Za-z0-9_-]+)\1[^>]*>(.*?)</button>~si',$section,$buttons,PREG_SET_ORDER)){
            foreach($buttons as $btn){
                $img='';
                if(preg_match('~\bsrc=([\'"])(\./previews/[A-Za-z0-9_.-]+\.(?:webp|png|jpe?g))\1~i',$btn[3],$imgMatch)) $img=PRISTINE_URL.ltrim($imgMatch[2],'./');
                $label=trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($btn[3]),ENT_QUOTES|ENT_HTML5,'UTF-8')));
                if($label==='')$label=$btn[2];
                if($firstPreview===''&&$img!=='') $firstPreview=$img;
                if($img!==''&&count($tilePreviews)<12) $tilePreviews[]=['id'=>strtolower($btn[2]),'label'=>substr($label,0,120),'url'=>$img];
                if(strtolower($btn[2])===$needle){$matchedTile=true;$matchedPreview=$img;$matchedIndex=count($tilePreviews)-1;}
            }
        }
        if($matchedIndex>0&&isset($tilePreviews[$matchedIndex])){
            $picked=$tilePreviews[$matchedIndex];
            array_splice($tilePreviews,$matchedIndex,1);
            array_unshift($tilePreviews,$picked);
        }
        $entry=themeFromUrl($repo);
        if($displayName!=='')$entry['name']=substr($displayName,0,240);
        if($swatches)$entry['palette']=$swatches;
        if($matchedPreview!==''||$firstPreview!=='')$entry['previewUrl']=$matchedPreview!==''?$matchedPreview:$firstPreview;
        if($tilePreviews)$entry['previewUrls']=$tilePreviews;
        if($matchedTile)return $entry;
        $schemeSlug=strtolower(trim((string)preg_replace('/[^a-z0-9]+/i','-',$displayName),'-'));
        if($bySlug===null&&($needle===$entry['themeId']||($schemeSlug!==''&&$needle===$schemeSlug)))$bySlug=$entry;
    }
    if($bySlug!==null)return $bySlug;
    throw new \InvalidArgumentException('Could not find a matching Omarchy theme for #'.$fragment.' on Pristine.');
}
function cacheUrlPreviewImage(string $url): string {
    if(!preg_match('~\Ahttps://bjarneo\.github\.io/pristine/previews/[A-Za-z0-9_.-]+\.(webp|png|jpe?g)\z~i',$url,$match))return '';
    $dir=stateRoot().'/url-previews';ensureDirectory($dir);
    $dest=$dir.'/'.hash('sha256',$url).'.'.strtolower($match[1]);
    if(is_file($dest)&&rasterImage($dest))return fileUrl($dest);
    $tmp=$dest.'.'.bin2hex(random_bytes(4)).'.tmp';
    try{
        run(['curl','--fail','--silent','--show-error','--proto','=https','--max-time','10','--max-filesize','2097152','-o',$tmp,$url],15);
        if(!rasterImage($tmp)){@unlink($tmp);return '';}
        if(!@rename($tmp,$dest)){@unlink($tmp);return '';}
        return fileUrl($dest);
    }catch(\Throwable){@unlink($tmp);return '';}
}
function fetchGithubPreviewPalette(string $repo): array {
    if(!preg_match('~\Ahttps://github\.com/([A-Za-z0-9_-]+)/([A-Za-z0-9_.-]+)\z~D',$repo,$m))return [];
    $rawUrl='https://raw.githubusercontent.com/'.$m[1].'/'.$m[2].'/HEAD/colors.toml';
    $dir=stateRoot().'/url-previews';ensureDirectory($dir);
    $scratch=$dir.'/pal-'.bin2hex(random_bytes(6));ensureDirectory($scratch);
    try{
        $body=run(['curl','--fail','--silent','--show-error','--proto','=https','--max-time','8','--max-filesize','65536',$rawUrl],12,'',65536);
        file_put_contents($scratch.'/colors.toml',$body);
        return palette([$scratch]);
    }catch(\Throwable){return [];}
    finally{removeStagingTree($scratch);}
}
function fetchPristineHtml(): string {
    $raw=run(['curl','--fail','--silent','--show-error','--proto','=https','--max-time','25','--max-filesize','2097152','--write-out',"\n%{http_code}",PRISTINE_URL],30,'',2*1024*1024+128);
    $end=strrpos($raw,"\n");if($end===false||substr($raw,$end+1)!=='200')throw new \RuntimeException('Could not load Pristine to resolve the theme repository.');
    return substr($raw,0,$end);
}
function resolveThemeUrl(?string $url, ?callable $fetchPristine=null): array {
    if(!is_string($url)||strlen($url)>2048||preg_match('/[\x00-\x20\x7f]/',$url))throw new \InvalidArgumentException('Enter an HTTPS theme repository URL.');
    $parts=parse_url($url);
    $host=strtolower($parts['host']??'');
    $path=rtrim($parts['path']??'','/');
    if($parts&&($parts['scheme']??'')==='https'&&$host==='bjarneo.github.io'&&$path==='/pristine'&&!isset($parts['user'])&&!isset($parts['pass'])&&!isset($parts['query'])){
        $fragment=$parts['fragment']??'';
        if($fragment==='')throw new \InvalidArgumentException('Choose a theme or wallpaper on Pristine so the URL includes #name (for example, https://bjarneo.github.io/pristine/#omarchy).');
        $html=$fetchPristine?$fetchPristine():fetchPristineHtml();
        return pristineThemeFromHtml($html,$fragment);
    }
    return themeFromUrl($url);
}
function probeThemeRepository(string $repo): void {
    command(['omarchy-git-url-check',$repo]);
    $out=command(['git','-c','core.hooksPath=/dev/null','-c','protocol.ext.allow=never','ls-remote','--heads','--',$repo],20);
    if(trim($out)==='')throw new \RuntimeException('No theme repository was found at that URL.');
}
function themeUrlAction(string $action,?string $value,?callable $fetchPristine=null): array {
    return withLock(function()use($action,$value,$fetchPristine){
        if($action==='check-url'){
            $entry=resolveThemeUrl($value,$fetchPristine);
            probeThemeRepository($entry['repo']);
            $installed=isset(themeNames()[$entry['themeId']]);
            $active=$installed&&currentTheme()===$entry['themeId'];
            $name=$entry['name'];
            $preview='';
            $previews=[];
            $colors=$entry['palette']??[];
            if($installed){
                try{
                    $saved=settings();$found=findTheme($entry['themeId'],$saved);
                    $name=$found['name'];$preview=$found['preview'];if($found['palette'])$colors=$found['palette'];
                    foreach(array_slice(themeBackgrounds($found)['items']??[],0,12) as $bg){
                        $previews[]=['label'=>$bg['name'],'url'=>$bg['url']];
                    }
                    if($previews&&$preview==='')$preview=$previews[0]['url'];
                }catch(\Throwable){}
            }
            if(!$previews&&$fetchPristine===null){
                foreach(array_slice($entry['previewUrls']??[],0,12) as $item){
                    $cached=cacheUrlPreviewImage($item['url']);
                    if($cached!=='')$previews[]=['label'=>$item['label'],'url'=>$cached];
                }
                if($previews)$preview=$previews[0]['url'];
                elseif(!empty($entry['previewUrl'])){
                    $preview=cacheUrlPreviewImage($entry['previewUrl']);
                    if($preview!=='')$previews[]=['label'=>$name,'url'=>$preview];
                }
            }
            if(!$installed&&$fetchPristine===null){
                $remotePalette=fetchGithubPreviewPalette($entry['repo']);
                if($remotePalette)$colors=$remotePalette;
            }
            $message=$active?$name.' is already active.':($installed?$name.' is already installed. Click Apply when ready.':'Found '.$name.'. Click Install to add it.');
            return ['urlCandidate'=>['id'=>$entry['themeId'],'name'=>$name,'repo'=>$entry['repo'],'preview'=>$preview,'previews'=>$previews,'palette'=>$colors,'installed'=>$installed,'active'=>$active],'message'=>$message];
        }
        if($action==='install-url'){$entry=resolveThemeUrl($value,$fetchPristine);$message=installCatalogTheme($entry);$id=$entry['themeId'];}
        elseif($action==='url-apply'){$saved=settings();$theme=findTheme($value??'',$saved);$id=$theme['id'];$message=applyTheme($id,$saved);}
        else throw new \InvalidArgumentException('Unknown URL install action.');
        $saved=settings();$theme=findTheme($id,$saved);
        return ['installedTheme'=>['id'=>$id,'name'=>$theme['name'],'active'=>currentTheme()===$id],'message'=>$message];
    });
}
function themeCatalogRows(string $html): array {
    if(strlen($html)>2*1024*1024)throw new \RuntimeException('The theme catalog exceeds the supported size.');
    $main=strpos($html,'<main');$start=strpos($html,'Community themes',$main===false?0:$main);
    if($start===false)throw new \RuntimeException('The community theme list was not found.');
    $end=strpos($html,'</main>',$start);$html=substr($html,$start,$end===false?null:$end-$start);
    preg_match_all('~<li\b[^>]*>\s*<a\b[^>]*\bhref=([\'"])(https://github\.com/[A-Za-z0-9_-]+/[A-Za-z0-9_.-]+/?)(?:\1)[^>]*>(.*?)</a>\s*</li>~si',$html,$matches,PREG_SET_ORDER);
    $rows=[];$seen=[];
    foreach($matches as$match){
        $repo=rtrim(preg_replace('/\.git\z/','',$match[2]),'/');if(isset($seen[$repo]))continue;$seen[$repo]=true;
        $path=explode('/',parse_url($repo,PHP_URL_PATH));$repository=end($path);$owner=$path[1]??'';
        $id=strtolower(preg_replace('/-theme\z/','',preg_replace('/\Aomarchy-/','',$repository)));
        if(!validSlug($id))continue;
        preg_match_all('~<span\b[^>]*>(.*?)</span>~si',$match[3],$captions);$caption=$captions[1]?end($captions[1]):$repository;
        $name=trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($caption),ENT_QUOTES|ENT_HTML5,'UTF-8')));
        $rows[]=['id'=>hash('sha256',$repo),'themeId'=>$id,'name'=>substr($name,0,240),'author'=>$owner,'repo'=>$repo,'searchText'=>strtolower($name.' '.$id.' '.$owner)];
        if(count($rows)>2000)throw new \RuntimeException('The theme catalog exceeds the supported entry count.');
    }
    if(!$rows)throw new \RuntimeException('The community theme list is empty or changed format.');
    usort($rows,fn($a,$b)=>strcasecmp($a['name'],$b['name']));return $rows;
}
function loadThemeCatalog(bool $refresh=false): array {
    $cached=readState('catalog.json');$valid=($cached['schema']??null)===1&&is_array($cached['entries']??null)&&count($cached['entries'])<=2000&&is_string($cached['fetchedAt']??null);$warning='';
    if($valid)foreach($cached['entries']as$row)if(!is_array($row)||!is_string($row['id']??null)||!validSlug($row['themeId']??null)||!is_string($row['name']??null)||!is_string($row['searchText']??null)||!is_string($row['repo']??null)||!preg_match('~\Ahttps://github\.com/[A-Za-z0-9_-]+/[A-Za-z0-9_.-]+\z~D',$row['repo'])||hash('sha256',$row['repo'])!==$row['id']){$valid=false;break;}
    if(!$valid||$refresh)try{
        $raw=run(['curl','--fail','--silent','--show-error','--proto','=https','--max-time','25','--max-filesize','2097152','--write-out',"\n%{http_code}",THEME_CATALOG_URL],30,'',2*1024*1024+128);
        $end=strrpos($raw,"\n");if($end===false||substr($raw,$end+1)!=='200')throw new \RuntimeException('The theme catalog redirected or failed.');
        $cached=['schema'=>1,'entries'=>themeCatalogRows(substr($raw,0,$end)),'fetchedAt'=>gmdate('c')];writeState($cached,'catalog.json');
    }catch(\Throwable $error){if(!$valid)throw new \RuntimeException('Could not load the theme catalog. Check your connection and try Refresh.',0,$error);$warning='Refresh failed; showing the saved theme list.';}
    return [$cached,$warning];
}
function themeCatalogState(bool $refresh=false): array {
    [$catalog,$warning]=loadThemeCatalog($refresh);$installed=themeNames();$active=currentTheme();
    $rows=[];foreach($catalog['entries']as$row)$rows[]=[...$row,'installed'=>isset($installed[$row['themeId']]),'active'=>$active===$row['themeId']];
    return ['entries'=>$rows,'fetchedAt'=>$catalog['fetchedAt'],'message'=>$warning];
}
function themeCatalogEntry(?string $key): array {
    if(!is_string($key)||preg_match('/\A[0-9a-f]{64}\z/D',$key)!==1)throw new \InvalidArgumentException('Choose a theme from the catalog.');
    [$catalog]=loadThemeCatalog();foreach($catalog['entries']as$row)if($row['id']===$key)return $row;
    throw new \InvalidArgumentException('This theme is no longer in the catalog. Refresh and try again.');
}
/** Let Omarchy validate legacy palettes in private scratch, leaving Git clean. */
function installPaletteSupported(string $directory): bool {
    if (is_link($directory.'/colors.toml')) return false;
    if (is_file($directory.'/colors.toml')) return (bool)palette([$directory]);
    $legacy=$directory.'/alacritty.toml';
    if (!is_file($legacy)||is_link($legacy)||filesize($legacy)>65536) return false;
    $scratch=stateRoot().'/palette-'.bin2hex(random_bytes(10));ensureDirectory($scratch);
    try {
        if (!copy($legacy,$scratch.'/alacritty.toml')) throw new \RuntimeException('Could not validate the theme palette.');
        command(['omarchy','theme','colors-from-alacritty',$scratch]);
        return (bool)palette([$scratch]);
    } finally { removeStagingTree($scratch); }
}
function installCatalogTheme(array $entry): string {
    $id=$entry['themeId'];if(isset(themeNames()[$id]))throw new \RuntimeException('A theme with that identifier is already installed. Your files were preserved.');
    $parent=home().'/.config/omarchy';ensureDirectory($parent.'/themes');$destination=$parent.'/themes/'.$id;
    if(file_exists($destination)||is_link($destination))throw new \RuntimeException('The theme folder already exists. Your files were preserved.');
    $saved=settings();if($saved['scan'])scannerConfig();
    $stage=$parent.'/.omathemectl-install-'.bin2hex(random_bytes(10));
    try{
        command(['omarchy-git-url-check',$entry['repo']]);
        command(['git','-c','core.hooksPath=/dev/null','-c','protocol.ext.allow=never','clone','--',$entry['repo'],$stage],180);
        if(!installPaletteSupported($stage))throw new \RuntimeException('The repository does not contain a supported theme palette (colors.toml or a legacy Alacritty palette).');
        $head=git($stage,['rev-parse','HEAD']);
        if($saved['scan'])scanCommit($stage,$head,'install');
        command(['mv','--no-clobber','--no-copy','-T','--',$stage,$destination]);
        if(is_dir($stage)||!is_dir($destination)||git($destination,['rev-parse','HEAD'])!==$head)throw new \RuntimeException('Could not confirm installation. Existing themes were preserved.');
        if(!isset(themeNames()[$id]))throw new \RuntimeException('The theme was saved but native discovery did not confirm it. Refresh before applying.');
        return 'Installed '.$entry['name'].'. Click Apply when ready.';
    }finally{removeStagingTree($stage);}
}
function themeCatalogAction(string $action,?string $key,bool $refresh=false): array {
    return withLock(function()use($action,$key,$refresh){
        $message='';
        if($action!=='catalog'){
            $entry=themeCatalogEntry($key);
            if($action==='catalog-install')$message=installCatalogTheme($entry);
            elseif($action==='catalog-apply'){$saved=settings();$message=applyTheme($entry['themeId'],$saved);}
            elseif($action==='catalog-source'){command(['xdg-open',$entry['repo']]);return ['message'=>'Opened theme project page.'];}
            else throw new \InvalidArgumentException('Unknown catalog action.');
        }
        $state=themeCatalogState($refresh);if($message!=='')$state['message']=$message;return $state;
    });
}
