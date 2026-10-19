<?php
declare(strict_types=1);
$database=array_search('--database',$argv,true);
if ($database===false||!is_dir($argv[$database+1]??'')) exit(2);
file_put_contents(getenv('OMATHEME_TEST_ROOT').'/scan-call.json',json_encode([
    'database'=>$argv[$database+1],'libraryPath'=>getenv('LD_LIBRARY_PATH')?:'', 'certificates'=>getenv('CVD_CERTS_DIR')?:''
]));
$directory=end($argv); $contents=[];
foreach (glob($directory.'/*')?:[] as $file) $contents[]=file_get_contents($file);
file_put_contents(getenv('OMATHEME_TEST_ROOT').'/scan-result.json',json_encode($contents));
foreach ($contents as $body) if (str_contains($body,'EICAR-FIXTURE')) exit(1);
exit(0);
