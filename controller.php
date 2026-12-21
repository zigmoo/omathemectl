<?php
declare(strict_types=1);
namespace OmaThemeCtl;
ini_set('display_errors','stderr');
require_once __DIR__.'/themes.php';

try {
    $action=$argv[1]??'list'; $id=$argv[2]??null;
    $result=in_array($action,['check-url','install-url','url-apply'],true)?themeUrlAction($action,$id):(str_starts_with($action,'catalog')?themeCatalogAction($action,$id,in_array('--refresh',$argv,true)):($action==='current'?['active'=>currentTheme()]:execute($action,$id,$argv[3]??null)));
    echo json_encode(['ok'=>true,...publicState($result)],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_UNICODE),PHP_EOL;
    exit(0);
} catch (\Throwable $error) {
    try { $result=withLock(function() { $saved=settings(); return publicState(inventory($saved)); }); }
    catch (\Throwable) { $result=[]; }
    echo json_encode(['ok'=>false,...$result,'message'=>substr($error->getMessage(),0,1600)],JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_UNICODE),PHP_EOL;
    exit(1);
}
