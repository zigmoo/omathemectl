<?php
declare(strict_types=1);
$file=__DIR__.'/catalog-fixture-state.json';
$saved=is_file($file)?json_decode(file_get_contents($file),true):['installed'=>false,'active'=>false];
$action=$argv[1]??'catalog';usleep(150000);
if($action==='catalog-install')$saved['installed']=true;
if($action==='catalog-apply')$saved['active']=true;
if($action==='install-url')$saved['urlInstalled']=true;
if($action==='url-apply')$saved['urlActive']=true;
file_put_contents($file,json_encode($saved));
if(in_array($action,['install-url','url-apply'],true)){
 echo json_encode(['ok'=>true,'installedTheme'=>['id'=>'direct-theme','name'=>'Direct Theme','active'=>!empty($saved['urlActive'])],'message'=>'Confirmed']);exit;
}
if($action==='catalog-source'){echo json_encode(['ok'=>true,'message'=>'Opened']);exit;}
echo json_encode(['ok'=>true,'fetchedAt'=>'2026-10-19T12:00:00Z','entries'=>[
 ['id'=>str_repeat('a',64),'themeId'=>'amber','name'=>'Amber Console','author'=>'Élodie','repo'=>'https://github.com/example/amber','installed'=>$saved['installed'],'active'=>$saved['active']],
 ['id'=>str_repeat('b',64),'themeId'=>'markup','name'=>'<b>Literal theme</b>','author'=>'Jane','repo'=>'https://github.com/example/literal','installed'=>true,'active'=>false]
]]);
