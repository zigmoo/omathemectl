<?php
declare(strict_types=1);
namespace OmaThemeCtl;
require_once __DIR__.'/runtime.php';
require_once __DIR__.'/sources.php';
require_once __DIR__.'/scanner.php';
require_once __DIR__.'/library.php';
require_once __DIR__.'/saveas.php';
require_once __DIR__.'/theme_marketplace.php';

function currentTheme(): string { return slug(command(['omarchy','theme','current'])); }
function themeNames(): array {
    $output=command(['omarchy','theme','list']); $lines=explode("\n",$output);
    if (strlen($output)>128*1024 || count($lines)>1000) throw new \RuntimeException('The installed theme list exceeds the supported limit.');
    $names=[];
    foreach ($lines as $name) { try { $names[slug($name)]=substr($name,0,160); } catch (\InvalidArgumentException) {} }
    return $names;
}
function themeDirectories(string $id): array {
    if (!validSlug($id)) throw new \InvalidArgumentException('Invalid theme id.');
    $directory=command(['omarchy','theme','dir',$id]);
    if (!str_starts_with($directory,'/') || !is_dir($directory)) throw new \RuntimeException('The theme directory could not be confirmed.');
    $stock=rtrim(getenv('OMARCHY_PATH')?:home().'/.local/share/omarchy','/').'/themes/'.$id;
    return [$directory,is_dir($stock)&&realpath($stock)!==realpath($directory)?$stock:null,$directory===$stock];
}
function fileUrl(string $path): string { return 'file://'.str_replace('%2F','/',rawurlencode(realpath($path)?:$path)); }
function palette(array $paths): array {
    $keys=['background','foreground','accent','red','yellow','green','cyan','blue','magenta']; $values=[];
    foreach (array_reverse($paths) as $path) {
        $file=$path.'/colors.toml';
        if (!is_file($file) || filesize($file)>65536) continue;
        $body=file_get_contents($file);
        if ($body===false) continue;
        // Omarchy's palette is a flat TOML string table. Accept only its
        // documented color keys and six-digit hex strings, without extensions.
        $body=preg_split('/^\s*\[/m',$body,2)[0];
        preg_match_all('/^\s*([a-z_]+)\s*=\s*([\'"])(#[0-9A-Fa-f]{6})\2\s*(?:#.*)?$/m',$body,$matches,PREG_SET_ORDER);
        foreach ($matches as $match) if (in_array($match[1],$keys,true)) $values[$match[1]]=$match[3];
    }
    $result=[]; foreach ($keys as $key) if (isset($values[$key])) $result[]=['name'=>$key,'color'=>$values[$key]];
    return $result;
}
function rasterImage(string $path): bool {
    if (!is_file($path) || filesize($path)>16*1024*1024) return false;
    $header=@file_get_contents($path,false,null,0,12);
    return is_string($header) && (str_starts_with($header,"\x89PNG\r\n\x1a\n")
        || str_starts_with($header,"\xff\xd8\xff")
        || (substr($header,0,4)==='RIFF' && substr($header,8,4)==='WEBP'));
}
function preview(array $paths): string {
    foreach ($paths as $path) foreach (['preview.png','preview.webp','preview.jpg','preview.jpeg'] as $name) {
        $image=$path.'/'.$name;
        if (rasterImage($image)) return fileUrl($image);
    }
    foreach ($paths as $path) {
        $backgrounds=is_dir($path.'/backgrounds')?new \DirectoryIterator($path.'/backgrounds'):null;
        if ($backgrounds===null) continue;
        $count=0; $images=[];
        foreach ($backgrounds as $file) {
            if (++$count>1000) break;
            if ($file->isFile() && in_array(strtolower($file->getExtension()),['png','jpg','jpeg','webp'],true) && rasterImage($file->getPathname())) $images[]=$file->getPathname();
        }
        sort($images,SORT_STRING);
        if ($images) return fileUrl($images[0]);
    }
    return '';
}
function inventory(array &$saved): array {
    $active=currentTheme(); $names=themeNames(); $last=$saved['lastObserved'];
    if ($active!==$last) {
        if (isset($names[$last])) $saved['previous']=$last;
        $saved['lastObserved']=$active; persist($saved);
    }
    $cache=readState('updates.json'); $themes=[];
    foreach ($names as $id=>$name) {
        try { [$directory,$fallback,$stock]=themeDirectories($id); } catch (\Throwable) { continue; }
        $paths=[$directory]; if ($fallback!==null) $paths[]=$fallback;
        $source=sourceInfo($directory,$stock);
        $userThemesRoot=home().'/.config/omarchy/themes';
        $canRemove=!$stock && dirname($directory)===$userThemesRoot;
        $theme=['id'=>$id,'name'=>$name,'directory'=>$directory,'stock'=>$stock,'overlay'=>$fallback!==null,
                'canRemove'=>$canRemove,'isSymlink'=>is_link($directory),
                'active'=>$id===$active,'favorite'=>in_array($id,$saved['favorites'],true),'preview'=>preview($paths),'palette'=>palette($paths),
                'source'=>$source,'sourceUrl'=>themeSourceUrl($directory,$source),'author'=>$source['author']??'','head'=>$source['head']??'',
                'recent'=>$saved['recent'][$id]??''];
        $theme['nativeName']=$name;
        $identity=themeIdentity($directory,$id);
        $theme['defaultName']=$identity['name']??$name;
        $theme['name']=$theme['defaultName'];
        $theme['canRename']=canRename($theme);
        $theme['renamed']=$theme['canRename'] && isset($saved['names'][$id]);
        if ($theme['renamed']) $theme['name']=$saved['names'][$id];
        $theme['update']=cachedUpdate($theme,$cache);
        $theme['searchText']=strtolower(implode(' ',[$id,$name,$theme['name'],$theme['author'],$stock?'stock':'local']));
        $themes[]=$theme;
    }
    usort($themes,function($a,$b) use ($saved) {
        $primary=match($saved['sort']) {
            'favorites'=>(int)$b['favorite']<=>(int)$a['favorite'],
            'recent'=>strcmp($b['recent'],$a['recent']),
            'updates'=>(int)($b['update']['canUpdate']??false)<=>(int)($a['update']['canUpdate']??false),
            default=>0,
        };
        return $primary?:strcasecmp($a['name'],$b['name']);
    });
    $previous=$saved['previous']; if (!isset($names[$previous]) || $previous===$active) $previous='';
    foreach ($themes as $theme) $names[$theme['id']]=$theme['name'];
    return ['themes'=>$themes,'active'=>$active,'previous'=>$previous,'previousName'=>$names[$previous]??'',
            'sort'=>$saved['sort'],'scan'=>$saved['scan'],'scannerStatus'=>scannerStatus()];
}
function findTheme(?string $id,array &$saved): array {
    if (!validSlug($id) || !isset(themeNames()[$id])) throw new \InvalidArgumentException('Choose an installed theme. Refresh if it was removed.');
    foreach (inventory($saved)['themes'] as $theme) if ($theme['id']===$id) return $theme;
    throw new \RuntimeException('The installed theme directory is unavailable.');
}
function applyTheme(string $id,array &$saved): string {
    $theme=findTheme($id,$saved); $before=currentTheme();
    if ($before===$id) return 'This theme is already active.';
    command(['omarchy','theme','set',$id],90);
    if (currentTheme()!==$id) throw new \RuntimeException('Omarchy did not confirm the new theme. Refresh to see the actual active theme.');
    $saved['previous']=$before; $saved['lastObserved']=$id; $saved['recent'][$id]=gmdate('c'); persist($saved);
    return 'Applied '.$theme['name'].'.';
}
function disableTheme(string $id,array &$saved): string {
    $theme=findTheme($id,$saved);
    if (currentTheme()!==$id) return $theme['name'].' is not active.';
    $observed=inventory($saved);
    $fallback=$observed['previous'];
    if ($fallback==='' || $fallback===$id) {
        foreach ($observed['themes'] as $candidate) if ($candidate['id']!==$id && $candidate['stock']) { $fallback=$candidate['id']; break; }
    }
    if ($fallback==='' || $fallback===$id) {
        foreach ($observed['themes'] as $candidate) if ($candidate['id']!==$id) { $fallback=$candidate['id']; break; }
    }
    if ($fallback==='' || $fallback===$id) throw new \RuntimeException('No other installed theme is available to switch to.');
    $fallbackTheme=findTheme($fallback,$saved);
    applyTheme($fallback,$saved);
    return 'Disabled '.$theme['name'].'; switched to '.$fallbackTheme['name'].'.';
}
function removeTheme(string $id,array &$saved): string {
    $theme=findTheme($id,$saved);
    if (!($theme['canRemove']??false)) throw new \InvalidArgumentException('Stock Omarchy themes cannot be uninstalled.');
    $target=home().'/.config/omarchy/themes/'.$id;
    if (!file_exists($target) && !is_link($target)) throw new \RuntimeException('The local theme folder could not be found.');
    $wasSymlink=is_link($target);
    if (currentTheme()===$id) disableTheme($id,$saved);
    if ($wasSymlink) {
        if (!@unlink($target)) throw new \RuntimeException('Could not unlink the theme.');
    } else {
        removeStagingTree($target);
        if (file_exists($target) || is_link($target)) throw new \RuntimeException('Could not remove the theme folder.');
    }
    $saved['favorites']=array_values(array_filter($saved['favorites'],fn($v)=>$v!==$id));
    unset($saved['names'][$id],$saved['recent'][$id]);
    if (($saved['previous']??'')===$id) $saved['previous']='';
    persist($saved);
    return ($wasSymlink?'Unlinked ':'Uninstalled ').$theme['name'].'.';
}
function execute(string $action,?string $id=null,?string $value=null): array {
    return withLock(function() use ($action,$id,$value) {
        $saved=settings(); $message=''; $extra=[];
        if ($action==='apply') $message=applyTheme($id??'',$saved);
        elseif ($action==='disable') $message=disableTheme($id??'',$saved);
        elseif ($action==='remove') $message=removeTheme($id??'',$saved);
        elseif ($action==='previous') {
            $observed=inventory($saved);
            if ($observed['previous']==='') throw new \RuntimeException('No previous installed theme is available yet.');
            $message=applyTheme($observed['previous'],$saved);
        } elseif ($action==='rename') {
            if ($value===null) throw new \InvalidArgumentException('Enter a theme display name.');
            $message=renameTheme($id??'',$value,$saved);
        } elseif ($action==='save-as') {
            if($value===null)throw new \InvalidArgumentException('Enter the new theme name and identifier.');
            $message=saveThemeAs($id??'',$value,$saved);
        } elseif ($action==='backgrounds') {
            $extra['gallery']=themeBackgrounds(findTheme($id,$saved));
        } elseif ($action==='background') {
            $message=openBackground(findTheme($id,$saved),$value);
        } elseif ($action==='favorite') {
            if(!validSlug($id)||!isset(themeNames()[$id]))throw new \InvalidArgumentException('Choose an installed theme. Refresh if it was removed.');
            if($value!==null&&!in_array($value,['true','false'],true))throw new \InvalidArgumentException('Choose whether to favorite this theme.');
            $wanted=$value!==null?$value==='true':!in_array($id,$saved['favorites'],true);
            $saved['favorites']=array_values(array_filter($saved['favorites'],fn($v)=>$v!==$id));
            if($wanted)$saved['favorites'][]=$id;
            persist($saved);
        } elseif ($action==='sort') {
            if (!in_array($id,['name','favorites','recent','updates'],true)) throw new \InvalidArgumentException('Unknown theme sort order.');
            $saved['sort']=$id; persist($saved);
        } elseif ($action==='scan') {
            if (!in_array($id,['true','false'],true)) throw new \InvalidArgumentException('Choose whether to scan updates.');
            $saved['scan']=$id==='true'; persist($saved);
        } elseif ($action==='check') {
            checkSources(inventory($saved)['themes']); $message='Source checks complete. Local changes are preserved.';
        } elseif ($action==='update') {
            $theme=findTheme($id,$saved); $message=updateTheme($theme,$saved['scan']);
            if ($theme['active']) {
                try { command(['omarchy','theme','set',$id],90); if (currentTheme()!==$id) throw new \RuntimeException('Active theme changed.'); }
                catch (\Throwable $error) { throw new \RuntimeException('Source updated, but reapplying the active theme was not confirmed. Refresh before continuing.',0,$error); }
            }
        } elseif (in_array($action,['source','folder'],true)) {
            $theme=findTheme($id,$saved); $destination=$action==='source'?$theme['sourceUrl']:fileUrl($theme['directory']);
            if ($destination==='') throw new \RuntimeException('This local theme has no source repository.');
            command(['xdg-open',$destination]); $message='Opened theme '.$action.'.';
        } elseif ($action!=='list') throw new \InvalidArgumentException('Unknown action.');
        return [...inventory($saved),...$extra,'message'=>$message];
    });
}
function publicState(array $result): array {
    foreach ($result['themes']??[] as $index=>$theme) if ($theme['source']!==null) {
        $result['themes'][$index]['source']=array_intersect_key($theme['source'],array_flip(['author','createdCommit','shallow','independent','dirty']));
    }
    return $result;
}
