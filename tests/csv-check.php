<?php
// Test helper: reads CSV on stdin, prints "bom=1 rows=N cols=N multiline=1 formula=1" for tests/phase6-http.sh.
$c = stream_get_contents(STDIN);
$bom = str_starts_with($c, "\xEF\xBB\xBF");
$f = fopen('php://memory', 'r+');
fwrite($f, $bom ? substr($c, 3) : $c);
rewind($f);
$rows = [];
while (($r = fgetcsv($f, 0, ',', '"', '')) !== false) { $rows[] = $r; }
$flat = implode("\x1f", array_merge(...$rows));
printf("bom=%d rows=%d cols=%d multiline=%d formula=%d\n", $bom, count($rows), count($rows[0]),
    str_contains($flat, "Quote \"Q\", Comma\nLine2"), str_contains($flat, "'=HYPERLINK"));
