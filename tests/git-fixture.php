<?php
declare(strict_types=1);
$args=array_slice($argv,1);
if ((in_array('clone',$args,true) || in_array('ls-remote',$args,true)) && getenv('OMATHEME_TEST_CLONE_REMOTE')) {
    foreach($args as &$argument) if(str_starts_with($argument,'https://github.com/')) $argument=getenv('OMATHEME_TEST_CLONE_REMOTE');
    unset($argument);
}
if (in_array('fetch',$args,true)) {
    $key=array_search('origin',$args,true);
    if ($key!==false) $args[$key]=getenv('OMATHEME_TEST_GIT_REMOTE')?:throw new RuntimeException('Fixture remote required');
}
$process=proc_open(['/usr/bin/git',...$args],[0=>STDIN,1=>STDOUT,2=>STDERR],$pipes);
exit(proc_close($process));
