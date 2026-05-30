<?php
require 'config.php';

// 批量删除
if (!empty($_POST['files'])) {
    foreach ($_POST['files'] as $file) {
        $filename = basename($file);
        $path = UPLOAD_STORE_DIR . $filename;
        if (file_exists($path)) @unlink($path);
    }
    rebuildImageIndex();
    header('Location: admin.php');
    exit;
}

// 单张删除
if (isset($_GET['file'])) {
    $filename = basename($_GET['file']);
    $path = UPLOAD_STORE_DIR . $filename;
    if (file_exists($path)) @unlink($path);
    rebuildImageIndex();
    header('Location: admin.php');
    exit;
}

header('Location: admin.php');
exit;
?>