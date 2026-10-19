<?php
declare(strict_types=1);
$root=getenv('OMATHEME_TEST_ROOT')?:throw new RuntimeException('Fixture root required');
$args=array_slice($argv,1);
file_put_contents($root.'/calls.jsonl',json_encode($args)."\n",FILE_APPEND);
$file=$root.'/fixture.json'; $saved=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
if(!empty($saved['discoverHome']))foreach(glob(getenv('HOME').'/.config/omarchy/themes/*')?:[]as$directory)if(is_dir($directory)){
    $id=basename($directory);$saved['names'][$id]=ucwords(str_replace('-',' ',$id));$saved['directories'][$id]=$directory;
}
if (($args[0]??'')==='open') { echo 'opened'; exit; }
$action=$args[1]??'';
if ($action==='colors-from-alacritty') {
    $directory=$args[2]??'';
    if (str_contains(file_get_contents($directory.'/alacritty.toml'),'LEGACY-FIXTURE')) file_put_contents($directory.'/colors.toml',"background = '#112233'\nforeground = '#ffffff'\naccent = '#abcdef'\n");
    exit;
}
if ($action==='list') { echo implode("\n",array_values($saved['names'])),"\n"; exit; }
if ($action==='current') { echo $saved['names'][$saved['active']],"\n"; exit; }
if ($action==='dir') { echo $saved['directories'][$args[2]]??'',"\n"; exit; }
if ($action==='set') {
    $id=$args[2]??'';
    if (!isset($saved['names'][$id])) exit(2);
    if (($saved['mode']??'')!=='wrong-readback') $saved['active']=$id;
    file_put_contents($file,json_encode($saved));
    if (($saved['mode']??'')==='fail-after-change') { fwrite(STDERR,'Deliberate fixture failure'); exit(1); }
    exit;
}
fwrite(STDERR,'Unsupported fixture command'); exit(2);
