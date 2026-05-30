<?php
require 'config.php';
session_start();

// 处理退出登录
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: admin.php');
    exit;
}

$isLoggedIn = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_password'])) {
    $inputPassword = $_POST['login_password'];
    if ($inputPassword === ADMIN_PASSWORD) {
        $_SESSION['admin_logged_in'] = true;
        $isLoggedIn = true;
        header('Location: admin.php');
        exit;
    } else {
        $loginError = '密码错误，请重试。';
    }
}

if (!$isLoggedIn) {
    ?>
    <!DOCTYPE html>
    <html lang="zh-CN">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>管理员登录 - 图床后台</title>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;700&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
        <style>
            /* 登录页样式 (省略重复，保持原有美观样式) */
            *,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
            :root {
                --bg: #f5f0e8;
                --surface: #ffffff;
                --accent: #b85a2a;
                --accent-light: #f0ddd0;
                --text: #2a2520;
                --text-muted: #9a9188;
                --border: #e2dbd0;
                --border-strong: #9a9188;
                --error: #c04040;
                --shadow-md: 0 4px 16px rgba(42,37,32,0.08);
            }
            body {
                background: var(--bg);
                color: var(--text);
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                font-family: 'DM Mono', monospace;
                padding: 1rem;
            }
            .login-card {
                background: var(--surface);
                border: 1px solid var(--border);
                border-radius: 22px;
                width: 100%;
                max-width: 400px;
                padding: 2.5rem 2rem;
                text-align: center;
                box-shadow: var(--shadow-md);
                animation: fadeUp 0.5s ease forwards;
            }
            h1 {
                font-family: 'Playfair Display', Georgia, serif;
                font-size: 1.8rem;
                font-weight: 700;
                color: var(--text);
                margin-bottom: 0.3rem;
            }
            h1 span { color: var(--accent); }
            .sub {
                color: var(--text-muted);
                font-size: 0.73rem;
                margin-bottom: 2rem;
                letter-spacing: 0.1em;
                text-transform: uppercase;
            }
            input[type="password"] {
                width: 100%;
                padding: 0.85rem 1.1rem;
                background: var(--bg);
                border: 1px solid var(--border);
                border-radius: 12px;
                font-family: 'DM Mono', monospace;
                font-size: 0.85rem;
                color: var(--text);
                outline: none;
                transition: border-color 0.25s;
                margin-bottom: 1.2rem;
            }
            input[type="password"]::placeholder { color: var(--text-muted); }
            input[type="password"]:focus { border-color: var(--accent); }
            button {
                width: 100%;
                background: var(--accent);
                color: #fff;
                border: none;
                padding: 0.85rem;
                border-radius: 12px;
                cursor: pointer;
                font-family: 'Playfair Display', Georgia, serif;
                font-size: 1rem;
                font-weight: 700;
                letter-spacing: 0.02em;
                transition: all 0.25s;
                box-shadow: 0 4px 16px rgba(184,90,42,0.12);
            }
            button:hover {
                transform: translateY(-2px);
                box-shadow: 0 8px 30px rgba(184,90,42,0.2);
            }
            .error {
                background: #fdf0f0;
                border: 1px solid #e8c5c5;
                color: var(--error);
                padding: 0.6rem 1rem;
                border-radius: 10px;
                font-size: 0.8rem;
                margin-bottom: 1.2rem;
            }
            @keyframes fadeUp {
                from { opacity: 0; transform: translateY(16px); }
                to   { opacity: 1; transform: translateY(0); }
            }
        </style>
    </head>
    <body>
        <div class="login-card">
            <h1>管理<span>后台</span></h1>
            <div class="sub">输入密码以访问图片管理</div>
            <?php if(isset($loginError)): ?>
                <div class="error"><?= htmlspecialchars($loginError) ?></div>
            <?php endif; ?>
            <form method="post">
                <input type="password" name="login_password" placeholder="管理密码" autofocus required>
                <button type="submit">登录</button>
            </form>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// ── 已登录 ── (以下为管理界面)
$images = [];
if(is_dir(UPLOAD_STORE_DIR)){
    $handle = opendir(UPLOAD_STORE_DIR);
    while(($file = readdir($handle)) !== false){
        $path = UPLOAD_STORE_DIR . $file;
        if(is_file($path)){
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if(in_array($ext, ALLOW_TYPE)){
                $images[] = [
                    'name' => $file,
                    'url'  => DOMAIN . UPLOAD_WEB_DIR . $file,
                    'time' => date('Y-m-d H:i:s', filemtime($path)),
                    'timestamp' => filemtime($path),
                    'size' => filesize($path)
                ];
            }
        }
    }
    closedir($handle);
}

usort($images, function($a,$b){ return $b['timestamp'] - $a['timestamp']; });

$grouped = [];
foreach ($images as $img) {
    $dateKey = date('Y-m-d', $img['timestamp']);
    if (!isset($grouped[$dateKey])) {
        $grouped[$dateKey] = ['date' => $dateKey, 'count' => 0, 'images' => []];
    }
    $grouped[$dateKey]['count']++;
    $grouped[$dateKey]['images'][] = $img;
}
krsort($grouped);

$apiBaseUrl = DOMAIN . '/api.php';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
    <title>图片管理 · 时间轴</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;700&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
    <style>
        /* 管理后台样式（保持之前所有优化） */
        *,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
        :root {
            --bg: #f5f0e8;
            --bg-warm: #ece6da;
            --surface: #ffffff;
            --surface-alt: #faf7f2;
            --accent: #b85a2a;
            --accent-light: #f0ddd0;
            --accent-glow: rgba(184,90,42,0.12);
            --text: #2a2520;
            --text-secondary: #5c554d;
            --text-muted: #9a9188;
            --text-dim: #c2b9ac;
            --border: #e2dbd0;
            --border-light: #ede8e0;
            --border-strong: #9a9188;
            --success: #3d8b5e;
            --error: #c04040;
            --shadow-sm: 0 1px 3px rgba(42,37,32,0.06);
            --shadow-md: 0 4px 16px rgba(42,37,32,0.08);
            --shadow-lg: 0 12px 40px rgba(42,37,32,0.1);
            --selected-glow: 0 0 0 2px var(--accent), 0 8px 20px rgba(184,90,42,0.25);
        }
        body {
            background: var(--bg);
            color: var(--text);
            font-family: 'DM Mono', monospace;
            font-size: 14px;
            line-height: 1.6;
            min-height: 100vh;
            padding: 2.5rem 2rem 5rem;
        }
        .page-wrap { max-width: 1400px; margin: 0 auto; }
        .header { text-align: center; margin-bottom: 2.5rem; opacity: 0; animation: fadeUp 0.6s ease forwards; }
        .nav-group { display: flex; justify-content: center; gap: 15px; flex-wrap: wrap; margin-top: 0; }
        .nav-group a, .nav-group .api-trigger, .nav-group .logout-btn {
            display: inline-block;
            color: var(--text-muted);
            text-decoration: none;
            font-size: 0.9rem;
            letter-spacing: 0.05em;
            padding: 0.7rem 1.6rem;
            border: 1.5px solid var(--border-strong);
            border-radius: 12px;
            cursor: pointer;
            font-family: 'DM Mono', monospace;
            font-weight: 500;
            transition: all 0.25s;
            background: var(--surface);
        }
        .nav-group a:hover, .nav-group .api-trigger:hover, .nav-group .logout-btn:hover {
            border-color: var(--accent);
            color: var(--accent);
            background: var(--accent-light);
            transform: translateY(-2px);
        }
        /* 分组头部 */
        .timeline-group { margin-bottom: 2.5rem; }
        .date-header {
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 1.2rem;
            padding-bottom: 0.7rem;
            border-bottom: 1px solid var(--border);
        }
        .date-badge {
            font-family: 'Playfair Display', Georgia, serif;
            font-size: 1.15rem;
            font-weight: 700;
            color: var(--accent);
            letter-spacing: -0.01em;
        }
        .upload-count {
            font-size: 0.7rem;
            color: var(--text-muted);
            background: var(--surface-alt);
            border: 1px solid var(--border-light);
            padding: 3px 10px;
            border-radius: 6px;
            font-weight: 500;
        }
        .group-actions {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            margin-left: auto;
        }
        .group-select-all {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: var(--surface-alt);
            padding: 4px 12px;
            border-radius: 20px;
            border: 1px solid var(--border-light);
            font-size: 0.75rem;
            cursor: pointer;
            transition: all 0.2s;
        }
        .group-select-all:hover { border-color: var(--accent); background: var(--accent-light); }
        .group-select-all input { margin: 0; width: 16px; height: 16px; accent-color: var(--accent); cursor: pointer; }
        .group-delete-btn {
            background: transparent;
            border: 1px solid var(--error);
            color: var(--error);
            padding: 4px 14px;
            border-radius: 20px;
            cursor: pointer;
            font-family: 'DM Mono', monospace;
            font-size: 0.75rem;
            font-weight: 500;
            transition: all 0.2s;
        }
        .group-delete-btn:hover { background: var(--error); color: #fff; transform: translateY(-2px); }
        /* 卡片网格 */
        .card-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 20px; }
        .card {
            position: relative;
            background: var(--surface);
            border: 1px solid var(--border-light);
            border-radius: 16px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            box-shadow: var(--shadow-sm);
            opacity: 0;
            transform: translateY(20px);
            transition: opacity 0.5s ease, transform 0.5s ease, box-shadow 0.2s, border-color 0.2s;
        }
        .card.visible { opacity: 1; transform: translateY(0); }
        .card.selected { border-color: var(--accent); box-shadow: var(--selected-glow); background: var(--accent-light); }
        .card:hover { border-color: var(--accent); transform: translateY(-4px); box-shadow: var(--shadow-lg); }
        .card-img { width: 100%; aspect-ratio: 1/1; object-fit: cover; background: var(--bg-warm); display: block; }
        .card-actions {
            padding: 10px 12px;
            display: flex;
            justify-content: center;
            gap: 10px;
            background: var(--surface);
            border-top: 1px solid var(--border-light);
        }
        .action-link, .action-copy {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: var(--surface-alt);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 5px 12px;
            font-size: 0.7rem;
            font-weight: 500;
            color: var(--text-secondary);
            text-decoration: none;
            cursor: pointer;
            transition: all 0.2s;
            font-family: 'DM Mono', monospace;
        }
        .action-link:hover, .action-copy:hover { border-color: var(--accent); color: var(--accent); }
        .action-copy { background: transparent; border-color: var(--accent); color: var(--accent); }
        .action-copy:hover { background: var(--accent); color: #fff; }
        .card .del {
            position: absolute;
            top: 10px;
            right: 10px;
            background: rgba(255,255,255,0.85);
            backdrop-filter: blur(8px);
            color: var(--error);
            width: 28px;
            height: 28px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: none;
            cursor: pointer;
            font-size: 16px;
            font-weight: bold;
            box-shadow: var(--shadow-sm);
            opacity: 0;
            transition: opacity 0.2s;
        }
        .card:hover .del { opacity: 1; }
        .card .del:hover { background: var(--error); color: #fff; }
        .check {
            position: absolute;
            top: 10px;
            left: 10px;
            width: 18px;
            height: 18px;
            z-index: 12;
            cursor: pointer;
            accent-color: var(--accent);
            border-radius: 4px;
            opacity: 0;
            transition: opacity 0.2s;
        }
        .card:hover .check { opacity: 1; }
        .card.selected .check { opacity: 1; }
        .empty {
            text-align: center;
            padding: 4rem 2rem;
            color: var(--text-dim);
            font-size: 0.88rem;
            background: var(--surface);
            border: 1px solid var(--border-light);
            border-radius: 18px;
            box-shadow: var(--shadow-sm);
        }
        .empty a { color: var(--accent); text-decoration: none; border-bottom: 1px solid var(--accent-light); }
        .empty a:hover { border-color: var(--accent); }
        /* API Modal */
        .api-modal {
            display: none;
            position: fixed;
            top: 0; left: 0;
            width: 100%; height: 100%;
            background: rgba(42,37,32,0.3);
            backdrop-filter: blur(8px);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        .api-modal.show { display: flex; }
        .api-card {
            background: var(--surface);
            border: 1px solid var(--border);
            max-width: 520px;
            width: 92%;
            border-radius: 22px;
            overflow: hidden;
            animation: fadeUp 0.25s ease;
            box-shadow: var(--shadow-lg);
        }
        .api-header {
            background: var(--surface-alt);
            color: var(--text);
            padding: 1rem 1.5rem;
            font-family: 'Playfair Display', Georgia, serif;
            font-weight: 700;
            font-size: 1.1rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid var(--border);
        }
        .api-close { background: none; border: none; color: var(--text-muted); font-size: 24px; cursor: pointer; }
        .api-close:hover { color: var(--text); }
        .api-body { padding: 1.5rem; }
        .api-item {
            background: var(--surface-alt);
            border: 1px solid var(--border-light);
            border-radius: 12px;
            padding: 12px 14px;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }
        .api-label {
            font-weight: 500;
            background: var(--surface);
            border: 1px solid var(--border);
            padding: 3px 10px;
            border-radius: 6px;
            font-size: 0.7rem;
            color: var(--text-secondary);
            white-space: nowrap;
        }
        .api-url {
            font-family: 'DM Mono', monospace;
            font-size: 0.7rem;
            background: var(--surface);
            padding: 5px 10px;
            border-radius: 8px;
            word-break: break-all;
            flex: 1;
            color: var(--text-muted);
            border: 1px solid var(--border);
        }
        .api-copy-btn {
            background: transparent;
            border: 1px solid var(--accent);
            color: var(--accent);
            padding: 5px 12px;
            border-radius: 8px;
            cursor: pointer;
            font-family: 'DM Mono', monospace;
            font-size: 0.68rem;
            font-weight: 500;
            transition: all 0.2s;
        }
        .api-copy-btn:hover { background: var(--accent); color: #fff; }
        .api-note { font-size: 0.7rem; color: var(--text-dim); margin-top: 12px; text-align: center; line-height: 1.7; }
        .toast-msg {
            position: fixed;
            bottom: 28px;
            left: 50%;
            transform: translateX(-50%) translateY(10px);
            background: var(--text);
            color: var(--bg);
            padding: 10px 28px;
            border-radius: 12px;
            font-size: 0.8rem;
            font-weight: 500;
            opacity: 0;
            transition: all 0.3s ease;
            pointer-events: none;
            z-index: 999;
            box-shadow: var(--shadow-lg);
        }
        .toast-msg.show { opacity: 1; transform: translateX(-50%) translateY(0); }
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(16px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @media (max-width: 700px) {
            body { padding: 1.5rem 1.2rem 4rem; }
            .card-grid { grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 12px; }
            .date-header { flex-direction: column; align-items: flex-start; }
            .group-actions { margin-left: 0; margin-top: 8px; }
        }
    </style>
</head>
<body>
<div class="page-wrap">
    <div class="header">
        <div class="nav-group">
            <a href="index.php">上传页面</a>
            <div class="api-trigger" id="apiTrigger">API 接口</div>
            <!-- 退出链接改为 ?logout=1，不再依赖 logout.php -->
            <a href="?logout=1" class="logout-btn">退出登录</a>
        </div>
    </div>

    <?php if(empty($grouped)): ?>
        <div class="empty">暂无图片，前往 <a href="index.php">上传页面</a> 添加</div>
    <?php else: foreach($grouped as $dateKey => $group): ?>
        <div class="timeline-group" data-group-date="<?= $dateKey ?>">
            <div class="date-header">
                <div class="date-badge"><?= date('Y年m月d日', strtotime($dateKey)) ?></div>
                <div class="upload-count">共 <?= $group['count'] ?> 张</div>
                <div class="group-actions">
                    <label class="group-select-all">
                        <input type="checkbox" class="group-checkbox" data-group="<?= $dateKey ?>">
                        <span>全选</span>
                    </label>
                    <button type="button" class="group-delete-btn" data-group="<?= $dateKey ?>">删除图片</button>
                </div>
            </div>
            <div class="card-grid">
                <?php foreach($group['images'] as $img): ?>
                <div class="card" data-url="<?= htmlspecialchars($img['url']) ?>">
                    <input type="checkbox" name="files[]" value="<?= htmlspecialchars($img['name']) ?>" class="check item-checkbox" data-group="<?= $dateKey ?>">
                    <img class="card-img" src="<?= htmlspecialchars($img['url']) ?>" alt="预览图" loading="lazy">
                    <div class="card-actions">
                        <a href="<?= htmlspecialchars($img['url']) ?>" target="_blank" class="action-link">原图</a>
                        <button type="button" class="action-copy" data-copy-url="<?= htmlspecialchars($img['url']) ?>">复制链接</button>
                    </div>
                    <a href="delete.php?file=<?= urlencode($img['name']) ?>" onclick="return confirm('确定永久删除这张图片？')">
                        <button class="del" type="button">&times;</button>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; endif; ?>
</div>

<!-- API Modal -->
<div id="apiModal" class="api-modal">
    <div class="api-card">
        <div class="api-header"><span>API 随机图片接口</span><button class="api-close" id="closeModalBtn">&times;</button></div>
        <div class="api-body">
            <div class="api-item"><span class="api-label">竖屏</span><span class="api-url"><?= $apiBaseUrl ?>?orientation=portrait</span><button class="api-copy-btn" data-copy-url="<?= $apiBaseUrl ?>?orientation=portrait">复制</button></div>
            <div class="api-item"><span class="api-label">横屏</span><span class="api-url"><?= $apiBaseUrl ?>?orientation=landscape</span><button class="api-copy-btn" data-copy-url="<?= $apiBaseUrl ?>?orientation=landscape">复制</button></div>
            <div class="api-item"><span class="api-label">全部随机</span><span class="api-url"><?= $apiBaseUrl ?></span><button class="api-copy-btn" data-copy-url="<?= $apiBaseUrl ?>">复制</button></div>
            <div class="api-note">直接访问链接即可随机返回一张符合方向的图片<br>无参数则全部图片随机</div>
        </div>
    </div>
</div>
<div id="copyToast" class="toast-msg">链接已复制</div>

<script>
// 滚动动画
const cards = document.querySelectorAll('.card');
const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
        if (entry.isIntersecting) {
            entry.target.classList.add('visible');
            observer.unobserve(entry.target);
        }
    });
}, { threshold: 0.1, rootMargin: "0px 0px -20px 0px" });
cards.forEach(card => observer.observe(card));

// 分组全选逻辑
function updateGroupCheckbox(groupDate) {
    const groupContainer = document.querySelector(`.timeline-group[data-group-date="${groupDate}"]`);
    if (!groupContainer) return;
    const checkboxes = groupContainer.querySelectorAll('.item-checkbox');
    const groupCheckbox = groupContainer.querySelector('.group-checkbox');
    if (!groupCheckbox) return;
    const total = checkboxes.length;
    const checked = Array.from(checkboxes).filter(cb => cb.checked).length;
    groupCheckbox.checked = (total > 0 && checked === total);
    groupCheckbox.indeterminate = (checked > 0 && checked < total);
}
function updateCardHighlight(card, isChecked) {
    if (isChecked) card.classList.add('selected');
    else card.classList.remove('selected');
}
document.querySelectorAll('.item-checkbox').forEach(cb => {
    cb.addEventListener('change', function(e) {
        const groupDate = this.dataset.group;
        const card = this.closest('.card');
        if (card) updateCardHighlight(card, this.checked);
        if (groupDate) updateGroupCheckbox(groupDate);
        e.stopPropagation();
    });
    const card = cb.closest('.card');
    if (card && cb.checked) card.classList.add('selected');
});
document.querySelectorAll('.group-checkbox').forEach(groupCb => {
    groupCb.addEventListener('change', function(e) {
        const groupDate = this.dataset.group;
        const groupContainer = document.querySelector(`.timeline-group[data-group-date="${groupDate}"]`);
        if (!groupContainer) return;
        const checkboxes = groupContainer.querySelectorAll('.item-checkbox');
        const isChecked = this.checked;
        checkboxes.forEach(cb => {
            cb.checked = isChecked;
            const card = cb.closest('.card');
            if (card) updateCardHighlight(card, isChecked);
        });
        this.indeterminate = false;
        e.stopPropagation();
    });
});
document.querySelectorAll('.timeline-group').forEach(group => {
    const groupDate = group.dataset.groupDate;
    if (groupDate) updateGroupCheckbox(groupDate);
});

// 分组删除按钮 AJAX
document.querySelectorAll('.group-delete-btn').forEach(btn => {
    btn.addEventListener('click', async function(e) {
        const groupDate = this.dataset.group;
        const groupContainer = document.querySelector(`.timeline-group[data-group-date="${groupDate}"]`);
        if (!groupContainer) return;
        const checkedBoxes = groupContainer.querySelectorAll('.item-checkbox:checked');
        if (checkedBoxes.length === 0) {
            alert('请至少选择一张图片进行删除');
            return;
        }
        if (!confirm('确定要删除选中的图片吗？此操作不可恢复。')) return;
        const files = Array.from(checkedBoxes).map(cb => cb.value);
        const formData = new FormData();
        files.forEach(file => formData.append('files[]', file));
        try {
            const resp = await fetch('delete.php', { method: 'POST', body: formData });
            if (resp.ok) window.location.href = 'admin.php';
            else alert('删除失败，请稍后重试');
        } catch (err) { alert('网络错误，删除失败'); }
    });
});

// 复制链接
const toastEl = document.getElementById('copyToast');
let toastTimer = null;
function showCopyToast(msg = '链接已复制') {
    if(toastTimer) clearTimeout(toastTimer);
    toastEl.textContent = msg;
    toastEl.classList.add('show');
    toastTimer = setTimeout(() => toastEl.classList.remove('show'), 2000);
}
function copyText(url, msg) {
    if(navigator.clipboard?.writeText) navigator.clipboard.writeText(url).then(() => showCopyToast(msg)).catch(() => fallbackCopy(url, msg));
    else fallbackCopy(url, msg);
}
function fallbackCopy(text, msg) {
    const ta = document.createElement('textarea');
    ta.value = text;
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); showCopyToast(msg); } catch(e) { showCopyToast('复制失败'); }
    document.body.removeChild(ta);
}
document.body.addEventListener('click', e => {
    const btn = e.target.closest('.action-copy');
    if(btn && btn.dataset.copyUrl) { e.preventDefault(); copyText(btn.dataset.copyUrl, '图片链接已复制'); return; }
    const apiBtn = e.target.closest('.api-copy-btn');
    if(apiBtn && apiBtn.dataset.copyUrl) { e.preventDefault(); copyText(apiBtn.dataset.copyUrl, 'API链接已复制'); }
});

// API Modal
const modal = document.getElementById('apiModal'), trigger = document.getElementById('apiTrigger'), closeBtn = document.getElementById('closeModalBtn');
if (trigger) trigger.addEventListener('click', () => modal.classList.add('show'));
if (closeBtn) closeBtn.addEventListener('click', () => modal.classList.remove('show'));
if (modal) modal.addEventListener('click', e => { if(e.target === modal) modal.classList.remove('show'); });
document.addEventListener('keydown', e => { if(e.key === 'Escape' && modal.classList.contains('show')) modal.classList.remove('show'); });
</script>
</body>
</html>