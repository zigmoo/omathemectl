<?php
declare(strict_types=1);
$directory=end($argv); $contents=[];
foreach (glob($directory.'/*')?:[] as $file) $contents[]=file_get_contents($file);
file_put_contents(getenv('OMATHEME_TEST_ROOT').'/scan-result.json',json_encode($contents));
foreach ($contents as $body) if (str_contains($body,'EICAR-FIXTURE')) exit(1);
exit(0);
