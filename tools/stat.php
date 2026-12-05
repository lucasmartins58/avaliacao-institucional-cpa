<?php require __DIR__.'/xlsx.php';
foreach (glob($argv[1].'/*.xlsx') as $f) { $t=[];$s=[];
 foreach (xlsx_read($f) as $rows) foreach ($rows as $n=>$r) if($n>2){ $t[$r[3]??'']=($t[$r[3]??'']??0)+1; $s[$r[4]??'']=($s[$r[4]??'']??0)+1; }
 echo basename($f),": "; ksort($t); foreach($t as $k=>$v) echo "$k=$v ";  echo " | sit: "; foreach($s as $k=>$v) echo "$k=$v "; echo "\n"; }
