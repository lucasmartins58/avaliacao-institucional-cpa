<?php $z=new ZipArchive; $z->open($argv[1]); $x=$z->getFromName('word/document.xml');
$d=new DOMDocument; $d->loadXML($x); $xp=new DOMXPath($d); $xp->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');
foreach($xp->query('//w:body/*') as $el){
  if($el->localName==='p'){ $t=''; foreach($xp->query('.//w:t',$el) as $n)$t.=$n->nodeValue; if(trim($t)!=='') echo $t,"\n"; }
  elseif($el->localName==='tbl'){ foreach($xp->query('./w:tr',$el) as $tr){ $cells=[]; foreach($xp->query('./w:tc',$tr) as $tc){$t=[]; foreach($xp->query('.//w:p',$tc) as $p){$s='';foreach($xp->query('.//w:t',$p) as $n)$s.=$n->nodeValue; if(trim($s)!=='')$t[]=$s;} $cells[]=implode(' / ',$t);} echo "  | ",implode(' | ',$cells),"\n"; } }
}
