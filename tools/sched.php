<?php require __DIR__.'/xlsx.php';
$all = xlsx_read($argv[1]);
foreach ($all as $sheet => $rows) {
  $hdr = []; $set = [];
  foreach ($rows as $n => $r) {
    $isHdr = false;
    foreach ($r as $i => $v) if (preg_match('/PER[IÍ]ODO/iu', $v) && mb_strlen($v) < 60) { $isHdr = true; }
    if ($isHdr) { $hdr = []; foreach ($r as $i => $v) if (preg_match('/PER[IÍ]ODO/iu', $v)) $hdr[$i] = trim(preg_replace('/\s+/', ' ', $v)); continue; }
    foreach ($hdr as $i => $h) { $v = trim(preg_replace('/\s+/', ' ', $r[$i] ?? '')); if ($v !== '') $set["$h || $v"] = 1; }
  }
  echo "### $sheet (" . count($set) . ")\n"; foreach (array_keys($set) as $k) echo "  $k\n";
}
