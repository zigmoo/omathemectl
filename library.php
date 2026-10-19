<?php
declare(strict_types=1);
namespace OmaThemeCtl;

function themeIdentity(string $directory,string $id): array {
    $file=$directory.'/theme.json';
    if(!is_file($file)||filesize($file)>65536)return [];
    try{$value=json_decode(file_get_contents($file),true,32,JSON_THROW_ON_ERROR);}
    catch(\Throwable){return [];}
    return is_array($value)&&($value['schema']??'')==='moo.omathemectl.theme/v1'&&($value['id']??'')===$id&&validDisplayName($value['name']??null)?$value:[];
}
function themeSourceUrl(string $directory, ?array $source): string {
    // Authorship belongs to the theme, not to the application that made it.
    return $source!==null ? publicUrl($source['remote']??'') : '';
}
function canRename(array $theme): bool {
    return !$theme['stock'] && ($theme['source']===null || ($theme['source']['remote']??'')==='');
}
function renameTheme(string $id, string $name, array &$saved): string {
    $theme=findTheme($id,$saved);
    if (!canRename($theme)) throw new \RuntimeException('Rename is available for custom local-only themes.');
    $name=trim($name);
    if ($name!=='' && !validDisplayName($name)) throw new \InvalidArgumentException('Use a name of 1 to 80 characters without control characters.');
    if ($name==='' || $name===$theme['defaultName']) unset($saved['names'][$id]);
    else $saved['names'][$id]=$name;
    persist($saved);
    return $name===''?'Restored the original display name.':'Saved theme display name.';
}
/** Merge additional, user/overlay and stock backgrounds in native precedence. */
function themeBackgrounds(array $theme): array {
    $paths=[[home().'/.config/omarchy/backgrounds/'.$theme['id'],'additional'],[$theme['directory'].'/backgrounds','theme']];
    if ($theme['overlay']) {
        [, $fallback]=themeDirectories($theme['id']);
        if ($fallback!==null) $paths[]=[$fallback.'/backgrounds','inherited'];
    }
    $items=[]; $names=[]; $resolved=[]; $truncated=false; $visited=0;
    foreach ($paths as [$path,$origin]) {
        if (!is_dir($path) || !is_readable($path)) continue;
        $files=[];
        foreach (new \DirectoryIterator($path) as $file) {
            if ($file->isDot()) continue;
            if (++$visited>3000) { $truncated=true;break; }
            if ($file->isFile() && in_array(strtolower($file->getExtension()),['png','jpg','jpeg','webp'],true) && rasterImage($file->getPathname())) $files[]=$file->getPathname();
        }
        sort($files,SORT_STRING);
        foreach ($files as $file) {
            $name=basename($file); $real=realpath($file);
            // Additional backgrounds coexist with the theme's same-named
            // image. Only the overlay replaces a stock image by filename.
            $nameKey=($origin==='additional'?'additional/':'theme/').$name;
            if ($real===false || isset($names[$nameKey]) || isset($resolved[$real])) continue;
            if (count($items)>=256) { $truncated=true;break; }
            $names[$nameKey]=true;$resolved[$real]=true;
            $items[]=['key'=>hash('sha256',$real),'name'=>substr($name,0,240),'url'=>fileUrl($real),'origin'=>$origin];
        }
        if ($truncated) break;
    }
    return ['themeId'=>$theme['id'],'items'=>$items,'truncated'=>$truncated];
}
function openBackground(array $theme, ?string $key): string {
    foreach (themeBackgrounds($theme)['items'] as $image) if ($image['key']===$key) {
        command(['xdg-open',$image['url']]);
        return 'Opened background image.';
    }
    throw new \InvalidArgumentException('Choose an available background image. Refresh if it was removed.');
}
