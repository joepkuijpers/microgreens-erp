<?php
$f = __DIR__ . '/../brix_measurement_details.php';
$src = file_get_contents($f);

$repl = [
    'INNER JOIN grow_batches g' => 'INNER JOIN production_batches pb',
    'ON g.id = s.batch_id' => 'ON pb.id = s.batch_id',
    'g.crop' => 'pb.crop_type',
    'g.sow_date' => 'pb.planned_sow_date',
    'g.status AS batch_status' => 'pb.status AS batch_status',
];

foreach ($repl as $old => $new) {
    if (strpos($src, $old) !== false) {
        $src = str_replace($old, $new, $src);
        echo "Replaced: $old", PHP_EOL;
    } else {
        echo "NOT FOUND: $old", PHP_EOL;
    }
}

file_put_contents($f, $src);
echo "Done.", PHP_EOL;
