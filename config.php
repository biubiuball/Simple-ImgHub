<?php
// 域名配置 - 请替换为你的实际域名（末尾不要加斜杠）
define('DOMAIN', 'https://your-domain.com');

// 上传目录配置（绝对路径存储 + 相对路径访问）
define('UPLOAD_STORE_DIR', __DIR__ . '/uploads/');
define('UPLOAD_WEB_DIR', '/uploads/');
define('ALLOW_TYPE', ['jpg', 'jpeg', 'png', 'gif', 'webp']);
define('MAX_SIZE', 5 * 1024 * 1024);

// 图片索引缓存文件
define('INDEX_FILE', __DIR__ . '/upload_index.json');
// 图片元数据文件（存储是否加入随机图池等扩展信息）
define('META_FILE', __DIR__ . '/upload_meta.json');

// 管理后台密码 - 请务必修改为强密码！
define('ADMIN_PASSWORD', 'your_secure_password_here');

// 上传模式：'admin' 需要密码；'user' 完全开放（保留兼容，实际使用弹窗验证）
define('UPLOAD_MODE', 'admin');

// 上传权限 Session 键名
define('UPLOAD_AUTH_KEY', 'upload_auth');

// 自动创建上传目录
if (!is_dir(UPLOAD_STORE_DIR)) {
    @mkdir(UPLOAD_STORE_DIR, 0755, true);
}

/**
 * 获取单张图片的元数据
 * @param string $filename
 * @return array
 */
function getImageMeta($filename) {
    $meta = [];
    if (file_exists(META_FILE)) {
        $meta = json_decode(file_get_contents(META_FILE), true);
        if (!is_array($meta)) $meta = [];
    }
    return isset($meta[$filename]) ? $meta[$filename] : ['include_random' => true];
}

/**
 * 设置单张图片的元数据
 * @param string $filename
 * @param array $data
 * @return bool
 */
function setImageMeta($filename, $data) {
    $meta = [];
    if (file_exists(META_FILE)) {
        $meta = json_decode(file_get_contents(META_FILE), true);
        if (!is_array($meta)) $meta = [];
    }
    $meta[$filename] = array_merge(getImageMeta($filename), $data);
    return file_put_contents(META_FILE, json_encode($meta, JSON_PRETTY_PRINT));
}

/**
 * 删除单张图片的元数据
 * @param string $filename
 * @return bool
 */
function deleteImageMeta($filename) {
    if (!file_exists(META_FILE)) return true;
    $meta = json_decode(file_get_contents(META_FILE), true);
    if (!is_array($meta)) return true;
    unset($meta[$filename]);
    return file_put_contents(META_FILE, json_encode($meta, JSON_PRETTY_PRINT));
}

/**
 * 重建图片索引（将图片方向信息与元数据合并）
 * @return bool
 */
function rebuildImageIndex() {
    if (!is_dir(UPLOAD_STORE_DIR)) return false;

    $images = [];
    $handle = opendir(UPLOAD_STORE_DIR);
    
    while (($file = readdir($handle)) !== false) {
        $filename = basename($file);
        $filePath = UPLOAD_STORE_DIR . $filename;
        
        if (!is_file($filePath)) continue;
        
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!in_array($ext, ALLOW_TYPE)) continue;
        
        $imgInfo = @getimagesize($filePath);
        if (!$imgInfo) continue;

        $width = $imgInfo[0];
        $height = $imgInfo[1];
        if ($width > $height) {
            $orientation = 'landscape';
        } elseif ($height > $width) {
            $orientation = 'portrait';
        } else {
            $orientation = 'square';
        }

        // 获取是否加入随机图池的元数据（默认 true）
        $meta = getImageMeta($filename);
        $includeRandom = isset($meta['include_random']) ? (bool)$meta['include_random'] : true;

        $images[] = [
            'filename' => $filename,
            'path' => $filePath,
            'width' => $width,
            'height' => $height,
            'orientation' => $orientation,
            'include_random' => $includeRandom
        ];
    }
    closedir($handle);

    $data = [
        'last_updated' => time(),
        'total' => count($images),
        'images' => $images
    ];
    file_put_contents(INDEX_FILE, json_encode($data, JSON_PRETTY_PRINT));
    return true;
}
?>