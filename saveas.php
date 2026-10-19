<?php
declare(strict_types=1);
namespace OmaThemeCtl;

function rewriteThemeText(string $body,string $from,string $oldId,string $newId,string $oldName,string $newName,string $destination): string {
    foreach([$from,realpath($from),home().'/.config/omarchy/themes/'.$oldId,'~/.config/omarchy/themes/'.$oldId,'$HOME/.config/omarchy/themes/'.$oldId]as$path) {
        if(is_string($path)&&$path!=='')$body=preg_replace('~'.preg_quote($path,'~').'(?=/|[\s\'"\x29]|$)~',str_replace(['\\','$'],['\\\\','\\$'],$destination),$body);
    }
    $body=preg_replace_callback('/^(#\s+)'.preg_quote($oldName,'/').'[ \t]*$/m',fn($m)=>$m[1].$newName,$body);
    $body=preg_replace_callback('/^# Theme: '.preg_quote($oldName,'/').'[ \t]*$/m',fn()=> '# Theme: '.$newName,$body);
    $pattern='/^([ \t]*)(name|theme[_-]?name|theme[_-]?id)([ \t]*[=:][ \t]*)([\'"])('.preg_quote($oldName,'/').'|'.preg_quote($oldId,'/').')\4([ \t]*(?:[#;].*)?)$/mi';
    $body=preg_replace_callback($pattern,function($match)use($newName,$newId){
        $value=str_ends_with(strtolower($match[2]),'id')?$newId:$newName;
        return $match[1].$match[2].$match[3].json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).$match[6];
    },$body);
    return preg_replace('/(omarchy(?:-theme-set|\s+theme\s+set)\s+[\'"]?)'.preg_quote($oldId,'/').'(?=[\'"\s]|$)/','$1'.$newId,$body);
}
function removeStagingTree(string $path): void {
    if(!is_dir($path)||is_link($path))return;
    $iterator=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as$file){if($file->isDir()&&!$file->isLink())@rmdir($file->getPathname());else @unlink($file->getPathname());}
    @rmdir($path);
}
function saveThemeAs(string $id,string $request,array &$saved): string {
    $theme=findTheme($id,$saved);
    if(!canRename($theme))throw new \RuntimeException('Save As is available for custom local-only themes.');
    try{$value=json_decode($request,true,32,JSON_THROW_ON_ERROR);}catch(\Throwable){throw new \InvalidArgumentException('Enter a theme name and a new theme identifier.');}
    $name=is_array($value)?($value['name']??null):null;$newId=is_array($value)?($value['id']??null):null;
    if(!validDisplayName($name)||!validSlug($newId))throw new \InvalidArgumentException('Use a name of 1 to 80 characters and a lowercase theme identifier using letters, digits, hyphens or underscores.');
    if(isset(themeNames()[$newId]))throw new \RuntimeException('That theme identifier is already installed. Choose a different one.');
    $parent=home().'/.config/omarchy';ensureDirectory($parent.'/themes');$destination=$parent.'/themes/'.$newId;
    if(file_exists($destination)||is_link($destination))throw new \RuntimeException('That theme folder already exists. Choose a different identifier.');
    $stage=$parent.'/.omathemectl-save-'.bin2hex(random_bytes(10));ensureDirectory($stage);$files=0;$bytes=0;
    try{
        $copy=function(string $source,string $target,array $ancestors=[],int $depth=0)use(&$copy,&$files,&$bytes,$theme,$newId,$name,$destination){
            $real=realpath($source);
            if($real===false||$depth>20||in_array($real,$ancestors,true))throw new \RuntimeException('A theme link is unavailable or recursive. No copy saved.');
            if(is_dir($source)){
                ensureDirectory($target);$ancestors[]=$real;
                foreach(new \DirectoryIterator($source)as$entry){if($entry->isDot()||$entry->getFilename()==='.git')continue;$copy($entry->getPathname(),$target.'/'.$entry->getFilename(),$ancestors,$depth+1);}
                return;
            }
            if(!is_file($source)||++$files>10000)throw new \RuntimeException('The theme contains unsupported files or exceeds 10000 files.');
            $size=filesize($source);$bytes+=$size;if($bytes>256*1024*1024)throw new \RuntimeException('The theme exceeds the 256 MiB Save As limit.');
            $input=fopen($source,'rb');$output=fopen($target,'wb');if(!$input||!$output)throw new \RuntimeException('Could not copy theme files.');
            try{if(stream_copy_to_stream($input,$output,$size)!==$size||fread($input,1)!=='')throw new \RuntimeException('A theme file changed while saving. Retry Save As.');}finally{fclose($input);fclose($output);}
            chmod($target,(fileperms($source)&0111)?0755:0644);
            // Only rewrite bounded text and explicit theme identities/paths.
            if($size<=2*1024*1024){$body=file_get_contents($target);if(!str_contains($body,"\0")&&preg_match('//u',$body)===1){
                foreach(array_unique([$theme['name'],$theme['nativeName'],$theme['defaultName']])as$oldName)$body=rewriteThemeText($body,$theme['directory'],$theme['id'],$newId,$oldName,$name,$destination);
                if(str_ends_with(strtolower($target),'.json')){
                    try{$document=json_decode($body,true,512,JSON_THROW_ON_ERROR);$rewrite=function(&$node)use(&$rewrite,$theme,$name,$newId){if(!is_array($node))return;foreach($node as$key=>&$item){if(is_array($item))$rewrite($item);elseif(in_array($key,['name','themeName','theme_name','theme-name','themeId','theme_id','theme-id','id'],true)&&in_array($item,[$theme['id'],$theme['name'],$theme['nativeName']],true))$item=in_array($key,['id','themeId','theme_id','theme-id'],true)?$newId:$name;}};$rewrite($document);$body=json_encode($document,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";}catch(\JsonException){}
                }
                if(file_put_contents($target,$body)===false)throw new \RuntimeException('Could not save renamed theme references.');
            }}
        };
        if($theme['overlay']){[, $fallback]=themeDirectories($id);if($fallback!==null)$copy($fallback,$stage);}
        $copy($theme['directory'],$stage);
        if(!is_file($stage.'/colors.toml'))throw new \RuntimeException('The saved theme has no colors.toml palette.');
        $colors=file_get_contents($stage.'/colors.toml');
        if(!preg_match('/^# Theme:/m',$colors))file_put_contents($stage.'/colors.toml','# Theme: '.$name."\n".$colors);
        command(['git','-C',$stage,'init','--initial-branch=master']);
        $author=command(['git','-C',$stage,'var','GIT_AUTHOR_IDENT']);$author=preg_replace('/\s+<.*$/','',$author);
        $metadata=['schema'=>'moo.omathemectl.theme/v1','id'=>$newId,'name'=>$name,'author'=>$author];
        if(file_put_contents($stage.'/theme.json',json_encode($metadata,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n")===false)throw new \RuntimeException('Could not save theme identity.');
        if(!is_file($stage.'/README.md'))file_put_contents($stage.'/README.md','# '.$name."\n\nA custom Omarchy theme by ".$author.".\n\nInstall this theme as `".$newId.'`, then apply it with `omarchy theme set '.$newId."`.\n");
        command(['git','-C',$stage,'add','--force','--all']);
        command(['git','-C',$stage,'-c','core.hooksPath=/dev/null','-c','commit.gpgSign=false','commit','-m','Initial theme: '.$name]);
        if(command(['git','-C',$stage,'branch','--show-current'])!=='master'||command(['git','-C',$stage,'status','--porcelain','--untracked-files=all'])!==''||command(['git','-C',$stage,'rev-list','--count','HEAD'])!=='1'||command(['git','-C',$stage,'remote'])!=='')throw new \RuntimeException('Could not confirm a fresh clean master repository.');
        command(['mv','--no-clobber','--no-copy','-T','--',$stage,$destination]);
        if(is_dir($stage)||!is_dir($destination))throw new \RuntimeException('The destination changed while saving. No existing theme was replaced.');
        return 'Saved '.$name.' as '.$newId.' in its own clean master repository. Select it and Apply when ready.';
    }finally{removeStagingTree($stage);}
}
