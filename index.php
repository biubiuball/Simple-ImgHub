<?php
require 'config.php';
session_start();

// 不再进行页面级拦截，直接展示上传界面

define('MAX_UPLOAD_COUNT', 10);
define('MAX_IMG_WIDTH', 1920);
define('MAX_IMG_HEIGHT', 1920);

$levelMap = [
    'small'   => 75,
    'balance' => 85,
    'high'    => 92,
    'origin'  => 99
];
$defaultLevel = 'balance';

// 处理上传请求（POST 且为 AJAX）
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    header('Content-Type: application/json');
    $response = ['success' => false, 'message' => '操作失败', 'urls' => []];

    // 检查上传权限（未登录则要求密码）
    if (!isset($_SESSION[UPLOAD_AUTH_KEY]) || $_SESSION[UPLOAD_AUTH_KEY] !== true) {
        $response['message'] = 'UNAUTHORIZED';
        echo json_encode($response);
        exit;
    }

    if (!isset($_FILES['images'])) {
        $response['message'] = '没有文件被上传';
        echo json_encode($response);
        exit;
    }

    $includeRandom = isset($_POST['include_random']) && $_POST['include_random'] == '1';
    $selectLevel = $_POST['quality_level'] ?? $defaultLevel;
    $quality = $levelMap[$selectLevel] ?? 85;
    $files = $_FILES['images'];
    $success = 0;
    $total = count($files['name']);
    $url_list = [];
    $error_details = [];
    $total_orig_size = 0;
    $total_new_size = 0;

    for ($i = 0; $i < $total; $i++) {
        $file = [
            'name' => $files['name'][$i],
            'tmp_name' => $files['tmp_name'][$i],
            'error' => $files['error'][$i],
            'size' => $files['size'][$i]
        ];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $error_details[] = "{$file['name']}: 上传错误码 {$file['error']}";
            continue;
        }
        if ($file['size'] > MAX_SIZE) {
            $error_details[] = "{$file['name']}: 超过最大限制 " . formatSize(MAX_SIZE);
            continue;
        }
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ALLOW_TYPE)) {
            $error_details[] = "{$file['name']}: 不支持的文件类型 (.$ext)";
            continue;
        }

        $filename = uniqid() . '.' . $ext;
        $save_path = UPLOAD_STORE_DIR . $filename;

        $compressResult = compressImage($file['tmp_name'], $save_path, $quality);
        $saveSuccess = false;
        if ($compressResult === true) {
            $saveSuccess = true;
        } else {
            $saveSuccess = move_uploaded_file($file['tmp_name'], $save_path);
        }

        if ($saveSuccess) {
            setImageMeta($filename, ['include_random' => $includeRandom]);
            
            $total_orig_size += $file['size'];
            if (file_exists($save_path)) {
                $total_new_size += filesize($save_path);
            }
            $url = DOMAIN . UPLOAD_WEB_DIR . $filename;
            $url_list[] = $url;
            $success++;
        } else {
            $error_details[] = "{$file['name']}: 保存失败";
        }
    }

    if ($success > 0) {
        rebuildImageIndex();
        $response['success'] = true;
        $response['message'] = "上传成功 {$success} 张图片";
        $response['urls'] = $url_list;

        $levelDisplaySimple = [
            'small'   => '⚡更少空间',
            'balance' => '⚖️平衡画质',
            'high'    => '✨更好画质',
            'origin'  => '📦原图保存'
        ];
        $levelDisplay = $levelDisplaySimple[$selectLevel] ?? '⚖️平衡画质';
        $randomDisplay = $includeRandom ? '✅ 加入图池' : '📁 仅存储';

        $compressInfoText = '';
        if ($total_orig_size > 0) {
            $savedBytes = $total_orig_size - $total_new_size;
            $savedPercent = ($savedBytes / $total_orig_size) * 100;
            if ($savedPercent > 0) {
                $compressInfoText = " | 压缩档位：{$levelDisplay} | 节省约".round($savedPercent)."% | {$randomDisplay}";
            } else {
                $compressInfoText = " | 压缩档位：{$levelDisplay} | 无明显压缩 | {$randomDisplay}";
            }
        } else {
            $compressInfoText = " | 压缩档位：{$levelDisplay} | {$randomDisplay}";
        }
        $response['compress_info'] = $compressInfoText;
    } else {
        $response['message'] = empty($error_details) ? '上传失败' : implode('; ', $error_details);
    }

    echo json_encode($response);
    exit;
}

// 处理密码验证请求
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'verify_upload_password') {
    header('Content-Type: application/json');
    $password = $_POST['password'] ?? '';
    if ($password === ADMIN_PASSWORD) {
        $_SESSION[UPLOAD_AUTH_KEY] = true;
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => '密码错误']);
    }
    exit;
}

// 退出上传授权
if (isset($_GET['reset_upload_auth'])) {
    unset($_SESSION[UPLOAD_AUTH_KEY]);
    header('Location: index.php');
    exit;
}

function formatSize($bytes) {
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024) return number_format($bytes / 1024, 2) . ' KB';
    return $bytes . ' B';
}

function compressImage($src, $dst, $quality) {
    $info = getimagesize($src);
    if (!$info) return false;
    $width = $info[0]; $height = $info[1]; $mime = $info['mime'];
    if ($width <= MAX_IMG_WIDTH && $height <= MAX_IMG_HEIGHT) return copy($src, $dst);
    $scale = min(MAX_IMG_WIDTH / $width, MAX_IMG_HEIGHT / $height);
    $newW = (int)($width * $scale); $newH = (int)($height * $scale);
    switch ($mime) {
        case 'image/jpeg': $source = imagecreatefromjpeg($src); break;
        case 'image/png': $source = imagecreatefrompng($src); break;
        case 'image/gif': $source = imagecreatefromgif($src); break;
        case 'image/webp': $source = imagecreatefromwebp($src); break;
        default: return false;
    }
    $newImg = imagecreatetruecolor($newW, $newH);
    if ($mime === 'image/png' || $mime === 'image/webp') {
        imagealphablending($newImg, false);
        imagesavealpha($newImg, true);
        $transparent = imagecolorallocatealpha($newImg, 255, 255, 255, 127);
        imagefill($newImg, 0, 0, $transparent);
    }
    imagecopyresampled($newImg, $source, 0,0,0,0, $newW,$newH,$width,$height);
    switch ($mime) {
        case 'image/jpeg': imagejpeg($newImg, $dst, $quality); break;
        case 'image/png': imagepng($newImg, $dst, 6); break;
        case 'image/gif': imagegif($newImg, $dst); break;
        case 'image/webp': imagewebp($newImg, $dst, $quality); break;
    }
    imagedestroy($source); imagedestroy($newImg);
    return true;
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <title>Simple ImgHub · 极简图床</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;700&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --bg: #f2ede4;
            --surface: #ffffff;
            --accent: #c0673a;
            --accent-light: #e28a5c;
            --accent-dark: #9e4e2a;
            --text: #2c241e;
            --text-soft: #5c534a;
            --border: #e0d6cc;
            --error: #cf6f6f;
            --success: #5b8c5a;
            --shadow-sm: 0 6px 14px rgba(0, 0, 0, 0.03), 0 2px 4px rgba(0, 0, 0, 0.05);
            --shadow-md: 0 12px 24px -8px rgba(0, 0, 0, 0.1);
            --transition-fast: 0.2s cubic-bezier(0.2, 0.9, 0.4, 1.1);
        }

        body {
            background: linear-gradient(135deg, #f8f3ec 0%, #ece3d8 100%);
            font-family: 'DM Mono', monospace;
            min-height: 100vh;
            padding: 1.2rem;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .dashboard {
            max-width: 1280px;
            width: 100%;
            margin: 0 auto;
            display: flex;
            gap: 1.5rem;
            align-items: stretch;
        }

        .upload-panel {
            flex: 1.2;
            min-width: 0;
        }

        .result-panel {
            flex: 0.9;
            background: rgba(255, 255, 255, 0.5);
            backdrop-filter: blur(4px);
            border-radius: 28px;
            box-shadow: var(--shadow-sm);
            border: 1px solid rgba(255,255,240,0.6);
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        @media (max-width: 760px) {
            body {
                padding: 0.8rem;
                align-items: flex-start;
            }
            .dashboard {
                flex-direction: column;
                gap: 1rem;
            }
            .result-panel {
                margin-top: 0.2rem;
            }
        }

        .card {
            background: var(--surface);
            border-radius: 28px;
            padding: 1.2rem 1.2rem;
            box-shadow: var(--shadow-sm);
            transition: transform var(--transition-fast), box-shadow var(--transition-fast);
            border: 1px solid rgba(255,255,240,0.5);
        }
        .card:hover {
            box-shadow: var(--shadow-md);
            transform: translateY(-2px);
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            margin-bottom: 1.2rem;
            flex-wrap: wrap;
            gap: 0.8rem;
        }
        .site-title {
            font-family: 'Playfair Display', serif;
            font-size: 1.8rem;
            letter-spacing: -0.3px;
            line-height: 1.2;
        }
        .site-title span {
            color: var(--accent);
        }
        .admin-btn {
            background: #fff3ea;
            border: 1px solid #d9cdbf;
            border-radius: 60px;
            padding: 0.3rem 1.2rem;
            text-decoration: none;
            color: #5e5044;
            font-size: 0.8rem;
            font-weight: 500;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .admin-btn:hover {
            background: var(--accent);
            color: white;
            border-color: var(--accent);
        }

        .level-group {
            display: flex;
            background: #f6f1ea;
            border-radius: 60px;
            padding: 4px;
            margin-bottom: 1rem;
            gap: 4px;
            border: 1px solid var(--border);
        }
        .level-item {
            flex: 1;
            text-align: center;
            padding: 0.55rem 0.2rem;
            cursor: pointer;
            border-radius: 50px;
            font-weight: 500;
            transition: all var(--transition-fast);
            background: transparent;
            color: var(--text-soft);
            font-size: 0.85rem;
            white-space: nowrap;
        }
        @media (max-width: 520px) {
            .level-item { font-size: 0.7rem; padding: 0.45rem 0.1rem; }
        }
        .level-item.active {
            background: var(--accent);
            color: white;
            box-shadow: 0 2px 8px rgba(192,103,58,0.3);
        }
        .level-item:not(.active):hover {
            background: #e8dfd5;
            color: var(--accent-dark);
        }

        .random-option {
            display: flex;
            justify-content: center;
            gap: 20px;
            background: #faf7f2;
            padding: 0.6rem 0.8rem;
            border-radius: 48px;
            margin-bottom: 1rem;
            border: 1px solid var(--border);
            flex-wrap: wrap;
        }
        @media (max-width: 480px) {
            .random-option { gap: 12px; padding: 0.5rem; }
            .random-option label { font-size: 0.75rem; white-space: nowrap; }
        }
        .random-option label {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            font-size: 0.85rem;
            font-weight: 500;
            color: var(--text-soft);
            padding: 4px 8px;
            border-radius: 40px;
        }
        .random-option label:hover {
            background: #f0e8df;
        }
        input[type="radio"][name="random_choice"] {
            appearance: none;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            border: 2px solid #c7bcae;
            background: white;
            transition: all 0.2s;
            cursor: pointer;
        }
        input[type="radio"][name="random_choice"]:checked {
            border-color: var(--accent);
            background-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(192,103,58,0.2);
        }

        .upload-zone {
            background: #fefaf5;
            border: 2px dashed #d9cdc1;
            border-radius: 24px;
            padding: 0.8rem 0.8rem;
            text-align: center;
            cursor: pointer;
            transition: all var(--transition-fast);
        }
        .upload-zone:hover {
            border-color: var(--accent);
            background: #fff9f3;
        }
        .upload-icon {
            font-size: 2rem;
            display: inline-block;
        }
        .upload-text {
            font-size: 0.9rem;
            margin: 4px 0;
        }
        .upload-hint {
            font-size: 0.7rem;
            color: #8a7f74;
            margin-bottom: 6px;
        }
        .btn-select {
            background: #fff;
            border: 1px solid var(--border);
            padding: 4px 16px;
            border-radius: 40px;
            font-size: 0.7rem;
            cursor: pointer;
            font-family: inherit;
        }
        .btn-select:hover {
            background: var(--accent);
            color: white;
        }

        .preview-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(70px, 1fr));
            gap: 8px;
            margin-top: 0.8rem;
            max-height: 180px;
            overflow-y: auto;
        }
        .preview-item {
            position: relative;
            border-radius: 16px;
            overflow: hidden;
            aspect-ratio: 1 / 1;
            background: #f2ede4;
            box-shadow: 0 2px 6px rgba(0,0,0,0.05);
        }
        .preview-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .cancel-btn {
            position: absolute;
            top: 4px;
            right: 4px;
            background: rgba(0,0,0,0.6);
            backdrop-filter: blur(2px);
            color: white;
            border: none;
            border-radius: 30px;
            width: 24px;
            height: 24px;
            font-size: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        .cancel-btn:hover {
            background: #c04040;
        }

        .btn-submit {
            width: 100%;
            background: linear-gradient(95deg, var(--accent) 0%, var(--accent-light) 100%);
            color: #fff;
            border: none;
            padding: 0.7rem;
            border-radius: 60px;
            font-size: 1rem;
            font-weight: 600;
            font-family: 'DM Mono', monospace;
            margin-top: 0.6rem;
            cursor: pointer;
            transition: all 0.25s;
        }
        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px -6px rgba(192,103,58,0.4);
        }
        .btn-submit.loading {
            pointer-events: none;
            opacity: 0.8;
            position: relative;
            color: transparent;
        }
        .btn-submit.loading::before {
            content: "";
            position: absolute;
            left: 50%;
            top: 50%;
            width: 22px;
            height: 22px;
            border: 2px solid rgba(255,255,255,0.6);
            border-top-color: white;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
            transform: translate(-50%, -50%);
        }
        @keyframes spin {
            to { transform: translate(-50%, -50%) rotate(360deg);}
        }

        .result-panel {
            background: rgba(255, 255, 255, 0.7);
            backdrop-filter: blur(8px);
        }
        .result-header {
            padding: 1rem 1rem 0.5rem 1rem;
            font-weight: bold;
            border-bottom: 1px solid var(--border);
            font-size: 0.9rem;
        }
        .result-scroll-area {
            padding: 1rem;
            overflow-y: auto;
            max-height: 500px;
            flex: 1;
        }
        .horizontal-scroll {
            display: flex;
            gap: 12px;
            overflow-x: auto;
            padding-bottom: 8px;
            scrollbar-width: thin;
        }
        .image-card {
            flex: 0 0 90px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
            background: #fff;
            border-radius: 18px;
            padding: 8px 6px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        .preview-thumb {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 12px;
            border: 1px solid var(--border);
        }
        .copy-url-btn {
            background: var(--accent);
            border: none;
            color: white;
            font-size: 0.65rem;
            padding: 5px 10px;
            border-radius: 40px;
            cursor: pointer;
            width: 100%;
        }
        .copy-url-btn:hover {
            background: var(--accent-dark);
        }
        .compress-badge {
            background: #e8ddd2;
            border-radius: 40px;
            padding: 2px 10px;
            font-size: 0.65rem;
            margin-left: 8px;
            color: #4a3b30;
            white-space: nowrap;
        }
        .empty-result {
            text-align: center;
            color: #9a8e82;
            padding: 2rem;
            font-size: 0.8rem;
        }

        .confirm-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(6px);
            align-items: center;
            justify-content: center;
            z-index: 1200;
        }
        .confirm-modal.show { display: flex; }
        .confirm-card {
            background: #fffef8;
            border-radius: 32px;
            max-width: 380px;
            width: 90%;
            overflow: hidden;
            box-shadow: 0 30px 40px rgba(0,0,0,0.2);
        }
        .confirm-header {
            background: #f8f1ea;
            padding: 0.9rem 1.2rem;
            font-weight: bold;
            display: flex;
            justify-content: space-between;
            border-bottom: 1px solid var(--border);
        }
        .confirm-close {
            background: none;
            border: none;
            font-size: 1.6rem;
            cursor: pointer;
        }
        .confirm-body { padding: 1.2rem; }
        .confirm-buttons {
            display: flex;
            gap: 12px;
            margin-top: 20px;
            justify-content: flex-end;
        }
        .confirm-cancel, .confirm-ok {
            padding: 8px 18px;
            border-radius: 60px;
            border: none;
            font-weight: 500;
            cursor: pointer;
        }
        .confirm-cancel { background: #eae2d8; }
        .confirm-ok { background: var(--accent); color: white; }
        .password-input {
            width: 100%;
            padding: 12px 14px;
            margin: 12px 0;
            border: 1px solid var(--border);
            border-radius: 50px;
        }
        .error-msg { color: var(--error); font-size: 0.7rem; }
        .toast {
            position: fixed;
            bottom: 28px;
            left: 50%;
            transform: translateX(-50%) scale(0.9);
            background: #2c241ee6;
            backdrop-filter: blur(8px);
            color: #fff0e0;
            padding: 10px 22px;
            border-radius: 60px;
            font-size: 0.8rem;
            opacity: 0;
            transition: all 0.2s;
            pointer-events: none;
            z-index: 1300;
        }
        .toast.show {
            opacity: 1;
            transform: translateX(-50%) scale(1);
        }
    </style>
</head>
<body>
<div class="dashboard">
    <div class="upload-panel">
        <div class="card">
            <div class="card-header">
                <div class="site-title">Simple <span>ImgHub</span></div>
                <a href="admin.php" target="_blank" class="admin-btn">⚙️ 管理</a>
            </div>
            <div class="level-group">
                <div class="level-item" data-level="small">⚡ 更少空间</div>
                <div class="level-item active" data-level="balance">⚖️ 平衡画质</div>
                <div class="level-item" data-level="high">✨ 更好画质</div>
                <div class="level-item" data-level="origin">📦 原图保存</div>
            </div>
            <input type="hidden" id="qualityLevel" value="balance">

            <div class="random-option">
                <label><input type="radio" name="random_choice" value="1" checked> ✅ 加入图池</label>
                <label><input type="radio" name="random_choice" value="0"> 📁 仅存储</label>
            </div>

            <div class="upload-zone" id="uploadArea">
                <span class="upload-icon">📤</span>
                <p class="upload-text">点击或拖拽图片至此</p>
                <p class="upload-hint">最多 <?= MAX_UPLOAD_COUNT ?> 张 · 单张 ≤ <?= formatSize(MAX_SIZE) ?></p>
                <button type="button" class="btn-select" id="selectBtn">选择图片</button>
                <input type="file" id="fileInput" accept="image/*" style="display:none;" multiple>
            </div>
            <div class="preview-grid" id="previewGrid"></div>
            <button class="btn-submit" id="submitBtn">开始上传</button>
        </div>
    </div>

    <div class="result-panel">
        <div class="result-header">📋 上传结果</div>
        <div class="result-scroll-area" id="resultContainer">
            <div class="empty-result">暂无上传记录，图片上传后将显示在此处</div>
        </div>
    </div>
</div>

<!-- 密码验证模态框 -->
<div id="passwordModal" class="confirm-modal">
    <div class="confirm-card">
        <div class="confirm-header">
            <span>🔐 管理员验证</span>
            <button class="confirm-close" id="passwordModalClose">&times;</button>
        </div>
        <div class="confirm-body">
            <p>请输入管理密码以继续上传</p>
            <input type="password" id="uploadPassword" class="password-input" placeholder="管理密码" autofocus>
            <div id="passwordError" class="error-msg"></div>
            <div class="confirm-buttons">
                <button class="confirm-cancel" id="passwordCancel">取消</button>
                <button class="confirm-ok" id="passwordConfirm">确认</button>
            </div>
        </div>
    </div>
</div>

<!-- 二次确认模态框 -->
<div id="confirmModal" class="confirm-modal">
    <div class="confirm-card">
        <div class="confirm-header"><span>📋 上传确认</span><button class="confirm-close" id="confirmModalClose">&times;</button></div>
        <div class="confirm-body">
            <div class="confirm-info" id="confirmInfo"></div>
            <div class="confirm-buttons">
                <button class="confirm-cancel" id="confirmCancel">取消</button>
                <button class="confirm-ok" id="confirmOk">确认上传</button>
            </div>
        </div>
    </div>
</div>

<div class="toast" id="toast">已复制</div>

<script>
    const MAX_COUNT = <?= MAX_UPLOAD_COUNT ?>;
    let selectedFiles = [];
    const previewGrid = document.getElementById('previewGrid');
    const fileInput = document.getElementById('fileInput');
    const uploadArea = document.getElementById('uploadArea');
    const selectBtn = document.getElementById('selectBtn');
    const submitBtn = document.getElementById('submitBtn');
    const qualityLevel = document.getElementById('qualityLevel');
    const toast = document.getElementById('toast');
    const resultContainer = document.getElementById('resultContainer');
    const confirmModal = document.getElementById('confirmModal');
    const confirmInfo = document.getElementById('confirmInfo');
    const confirmOk = document.getElementById('confirmOk');
    const confirmCancel = document.getElementById('confirmCancel');
    const confirmModalClose = document.getElementById('confirmModalClose');
    const passwordModal = document.getElementById('passwordModal');
    const uploadPassword = document.getElementById('uploadPassword');
    const passwordError = document.getElementById('passwordError');
    const passwordConfirm = document.getElementById('passwordConfirm');
    const passwordCancel = document.getElementById('passwordCancel');
    const passwordModalClose = document.getElementById('passwordModalClose');

    function showToast(msg) {
        toast.textContent = msg;
        toast.classList.add('show');
        setTimeout(() => toast.classList.remove('show'), 2500);
    }

    function renderPreview() {
        previewGrid.innerHTML = '';
        selectedFiles.forEach((file, idx) => {
            const reader = new FileReader();
            reader.onload = (e) => {
                const div = document.createElement('div');
                div.className = 'preview-item';
                div.setAttribute('data-index', idx);
                div.innerHTML = `<img src="${e.target.result}" class="preview-img"><button class="cancel-btn" data-index="${idx}">✕</button>`;
                previewGrid.appendChild(div);
            };
            reader.readAsDataURL(file);
        });
    }

    function removeFile(index) {
        if (index >= 0 && index < selectedFiles.length) {
            selectedFiles.splice(index, 1);
            renderPreview();
        }
    }

    // 修复：最多添加 MAX_COUNT 张，超出部分自动截断并提示
    function addFiles(newFiles) {
        const availableSlots = MAX_COUNT - selectedFiles.length;
        if (availableSlots <= 0) {
            showToast(`最多只能选择 ${MAX_COUNT} 张图片，请先移除部分图片`);
            return;
        }

        let added = 0;
        // 只取前 availableSlots 个文件
        const filesToAdd = newFiles.slice(0, availableSlots);
        if (newFiles.length > availableSlots) {
            showToast(`一次最多选择 ${MAX_COUNT} 张，已自动选取前 ${availableSlots} 张`);
        }

        for (let f of filesToAdd) {
            const isDuplicate = selectedFiles.some(ex => ex.name === f.name && ex.size === f.size);
            if (isDuplicate) continue;
            const ext = f.name.split('.').pop().toLowerCase();
            if (!['jpg','jpeg','png','gif','webp'].includes(ext)) {
                showToast(`不支持的文件类型: ${f.name}`);
                continue;
            }
            if (f.size > <?= MAX_SIZE ?>) {
                showToast(`${f.name} 超过限制`);
                continue;
            }
            selectedFiles.push(f);
            added++;
        }
        if (added) renderPreview();
    }

    let isProcessing = false;
    fileInput.addEventListener('change', (e) => {
        if (isProcessing) return;
        isProcessing = true;
        try {
            if (e.target.files.length) addFiles(Array.from(e.target.files));
            fileInput.value = '';
        } finally { isProcessing = false; }
    });

    let clickLock = false;
    function openFileSelector() {
        if (clickLock) return;
        clickLock = true;
        fileInput.click();
        setTimeout(() => { clickLock = false; }, 300);
    }
    selectBtn.addEventListener('click', (e) => { e.stopPropagation(); openFileSelector(); });
    uploadArea.addEventListener('click', () => openFileSelector());
    uploadArea.addEventListener('dragover', (e) => { e.preventDefault(); uploadArea.classList.add('dragover'); });
    uploadArea.addEventListener('dragleave', () => { uploadArea.classList.remove('dragover'); });
    uploadArea.addEventListener('drop', (e) => {
        e.preventDefault();
        uploadArea.classList.remove('dragover');
        if (e.dataTransfer.files.length) addFiles(Array.from(e.dataTransfer.files));
    });

    document.querySelectorAll('.level-item').forEach(item => {
        item.addEventListener('click', () => {
            document.querySelectorAll('.level-item').forEach(i => i.classList.remove('active'));
            item.classList.add('active');
            qualityLevel.value = item.dataset.level;
        });
    });

    previewGrid.addEventListener('click', (e) => {
        const btn = e.target.closest('.cancel-btn');
        if (btn) {
            e.stopPropagation();
            const idx = parseInt(btn.getAttribute('data-index'));
            if (!isNaN(idx)) removeFile(idx);
        }
    });

    function getLevelDisplayText() {
        const level = qualityLevel.value;
        const map = { 'small': '⚡更少空间', 'balance': '⚖️平衡画质', 'high': '✨更好画质', 'origin': '📦原图保存' };
        return map[level] || '⚖️平衡画质';
    }
    function getRandomChoiceDisplay() {
        const radioSelected = document.querySelector('input[name="random_choice"]:checked');
        return (radioSelected && radioSelected.value === '1') ? '✅ 加入图池' : '📁 仅存储';
    }
    function getRandomChoiceValue() {
        const radioSelected = document.querySelector('input[name="random_choice"]:checked');
        return radioSelected ? radioSelected.value : '1';
    }

    async function verifyPassword(pwd) {
        const formData = new FormData();
        formData.append('action', 'verify_upload_password');
        formData.append('password', pwd);
        try {
            const resp = await fetch('', { method: 'POST', body: formData });
            const data = await resp.json();
            return data.success;
        } catch (err) { return false; }
    }

    async function doUploadWithAuth() {
        if (selectedFiles.length === 0) { showToast('请先选择图片'); return false; }
        const formData = new FormData();
        selectedFiles.forEach(file => formData.append('images[]', file));
        formData.append('quality_level', qualityLevel.value);
        formData.append('include_random', getRandomChoiceValue());

        submitBtn.classList.add('loading');
        submitBtn.textContent = '上传中…';
        resultContainer.innerHTML = '<div class="empty-result">⏳ 上传中...</div>';

        try {
            const resp = await fetch('', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: formData });
            const data = await resp.json();
            if (data.message === 'UNAUTHORIZED') {
                submitBtn.classList.remove('loading');
                submitBtn.textContent = '开始上传';
                showPasswordModal();
                resultContainer.innerHTML = '<div class="empty-result">请先验证管理员密码</div>';
                return false;
            }
            if (data.success) {
                let html = '';
                if (data.compress_info) {
                    html += `<div style="background:#f6efe7; border-radius: 20px; padding: 6px 12px; margin-bottom: 12px; font-size:0.7rem; display:flex; flex-wrap:wrap;">📊 ${data.compress_info}</div>`;
                }
                if (data.urls && data.urls.length) {
                    html += `<div class="horizontal-scroll">`;
                    data.urls.forEach(url => {
                        html += `
                            <div class="image-card">
                                <img src="${url}" class="preview-thumb" loading="lazy" onerror="this.src='data:image/svg+xml,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%2280%22%20height%3D%2280%22%20viewBox%3D%220%200%2024%2024%22%20fill%3D%22%23ccc%22%3E%3Cpath%20d%3D%22M19%203H5c-1.1%200-2%20.9-2%202v14c0%201.1.9%202%202%202h14c1.1%200%202-.9%202-2V5c0-1.1-.9-2-2-2zm-1%2015h-4v-4h4v4zm0-6h-4V7h4v5zM9%207h4v5H9V7zm0%206h4v4H9v-4zM5%207h4v5H5V7zm0%206h4v4H5v-4z%22%2F%3E%3C%2Fsvg%3E'">
                                <button class="copy-url-btn" data-url="${url}">复制链接</button>
                            </div>
                        `;
                    });
                    html += `</div>`;
                } else {
                    html += `<div class="empty-result">没有生成链接</div>`;
                }
                resultContainer.innerHTML = html;
                selectedFiles = []; renderPreview();
                showToast('上传成功');
            } else {
                resultContainer.innerHTML = `<div class="empty-result" style="color:var(--error);">❌ ${data.message}</div>`;
                showToast('上传失败');
            }
        } catch (err) {
            resultContainer.innerHTML = `<div class="empty-result" style="color:var(--error);">网络错误，请重试</div>`;
            showToast('网络错误');
        } finally {
            submitBtn.classList.remove('loading');
            submitBtn.textContent = '开始上传';
        }
        return true;
    }

    function showPasswordModal() {
        passwordError.innerText = '';
        uploadPassword.value = '';
        passwordModal.classList.add('show');
        uploadPassword.focus();
    }
    function hidePasswordModal() { passwordModal.classList.remove('show'); }

    passwordConfirm.addEventListener('click', async () => {
        const pwd = uploadPassword.value.trim();
        if (!pwd) { passwordError.innerText = '请输入密码'; return; }
        passwordError.innerText = '';
        const ok = await verifyPassword(pwd);
        if (ok) { hidePasswordModal(); doUploadWithAuth(); }
        else { passwordError.innerText = '密码错误，请重试'; uploadPassword.value = ''; uploadPassword.focus(); }
    });
    function closePasswordModal() { hidePasswordModal(); }
    passwordCancel.addEventListener('click', closePasswordModal);
    passwordModalClose.addEventListener('click', closePasswordModal);
    passwordModal.addEventListener('click', (e) => { if (e.target === passwordModal) closePasswordModal(); });

    function showUploadConfirm() {
        if (selectedFiles.length === 0) { showToast('请先选择图片'); return false; }
        confirmInfo.innerHTML = `<p>📷 图片张数：${selectedFiles.length} 张</p><p>🗜️ 压缩档位：${getLevelDisplayText()}</p><p>🎲 随机图池：${getRandomChoiceDisplay()}</p>`;
        confirmModal.classList.add('show');
        return true;
    }

    submitBtn.addEventListener('click', () => { if (selectedFiles.length === 0) showToast('请先选择图片'); else showUploadConfirm(); });
    confirmOk.addEventListener('click', () => { confirmModal.classList.remove('show'); doUploadWithAuth(); });
    function closeConfirmModal() { confirmModal.classList.remove('show'); }
    confirmCancel.addEventListener('click', closeConfirmModal);
    confirmModalClose.addEventListener('click', closeConfirmModal);
    confirmModal.addEventListener('click', (e) => { if (e.target === confirmModal) closeConfirmModal(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && confirmModal.classList.contains('show')) closeConfirmModal(); });

    resultContainer.addEventListener('click', (e) => {
        const btn = e.target.closest('.copy-url-btn');
        if (btn && btn.dataset.url) {
            navigator.clipboard.writeText(btn.dataset.url);
            showToast('链接已复制');
        }
    });
</script>
</body>
</html>