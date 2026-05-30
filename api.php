<?php
require 'config.php';

header('Access-Control-Allow-Origin: *');
header('Cache-Control: public, max-age=60');

$ori = strtolower($_GET['orientation'] ?? 'all');
$allow = ['all', 'landscape', 'portrait'];
$ori = in_array($ori, $allow) ? $ori : 'all';

if (!file_exists(INDEX_FILE)) rebuildImageIndex();

$index = json_decode(file_get_contents(INDEX_FILE), true);
if (!$index || empty($index['images'])) exit('暂无图片');

$filter = [];
foreach ($index['images'] as $img) {
    $o = $img['orientation'];
    if ($ori === 'all') $filter[] = $img;
    elseif ($ori === 'landscape' && in_array($o, ['landscape', 'square'])) $filter[] = $img;
    elseif ($ori === 'portrait' && in_array($o, ['portrait', 'square'])) $filter[] = $img;
}

if (empty($filter)) exit('无匹配图片');

$img = $filter[array_rand($filter)];
if (!file_exists($img['path'])) {
    rebuildImageIndex();
    header('Refresh:0');
    exit;
}

header('Content-Type: ' . mime_content_type($img['path']));
readfile($img['path']);
?>