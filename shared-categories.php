<?php
// shared-categories.php
require_once 'includes/auth.php';
require_once 'includes/db.php';

requireAuth();
$user = getCurrentUser();
if (!$user) {
    header('Location: index.php');
    exit;
}

$pdo = getDbConnection();

// ===================================================================
// === ВСЕ ОБРАБОТЧИКИ POST-ЗАПРОСОВ — СТРОГО В НАЧАЛЕ, ДО ЛЮБОГО ВЫВОДА ===
// ===================================================================

$message = ''; // Инициализируем здесь, чтобы использовать в обработчиках

// === ОБРАБОТКА ОБНОВЛЕНИЯ СТАТУСА ЗАДАЧИ ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $task_id = (int)($_POST['task_id'] ?? 0);
    $status = $_POST['status'] ?? 'not-started';
    
    // Проверка: назначен ли пользователь на задачу
    $stmt = $pdo->prepare("SELECT 1 FROM shared_task_assignees WHERE task_id = ? AND user_id = ?");
    $stmt->execute([$task_id, $user['id']]);
    if (!$stmt->fetchColumn()) {
        $redirect = $_POST['redirect'] ?? $_SERVER['HTTP_REFERER'] ?? 'shared-categories.php';
        header("Location: " . $redirect);
        exit;
    }

    $file_path = null;

    // Обработка файла
    if (!empty($_FILES['proof']['name'])) {
        $upload_dir = __DIR__ . '/uploads/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        if ($_FILES['proof']['error'] === UPLOAD_ERR_OK) {
            $file_name = uniqid() . '_' . basename($_FILES['proof']['name']);
            $file_path = 'uploads/' . $file_name;
            $full_path = $upload_dir . $file_name;
            
            // Удаляем старый файл, если он существует
            if (!empty($file_path)) {
                // Сначала получим текущий файл пользователя для этой задачи
                $stmt_check = $pdo->prepare("SELECT file_path FROM shared_task_results WHERE task_id = ? AND user_id = ?");
                $stmt_check->execute([$task_id, $user['id']]);
                $existing = $stmt_check->fetch();
                if ($existing && !empty($existing['file_path']) && file_exists(__DIR__ . '/' . $existing['file_path'])) {
                    unlink(__DIR__ . '/' . $existing['file_path']);
                }
            }
            
            if (!move_uploaded_file($_FILES['proof']['tmp_name'], $full_path)) {
                $message = '<div class="message error">Не удалось сохранить файл.</div>';
            }
        } else {
            $message = '<div class="message error">Ошибка загрузки файла.</div>';
        }
    }

    // Сначала проверим, существует ли уже запись
    $stmt_check = $pdo->prepare("SELECT id FROM shared_task_results WHERE task_id = ? AND user_id = ?");
    $stmt_check->execute([$task_id, $user['id']]);
    $existing = $stmt_check->fetch();

    if ($existing) {
        // Обновляем существующую запись
        $stmt_update = $pdo->prepare("
            UPDATE shared_task_results 
            SET status = ?, file_path = ?, updated_at = NOW() 
            WHERE task_id = ? AND user_id = ?
        ");
        $stmt_update->execute([$status, $file_path, $task_id, $user['id']]);
    } else {
        // Создаем новую запись
        $stmt_insert = $pdo->prepare("
            INSERT INTO shared_task_results (task_id, user_id, status, file_path) 
            VALUES (?, ?, ?, ?)
        ");
        $stmt_insert->execute([$task_id, $user['id'], $status, $file_path]);
    }

    $redirect = $_POST['redirect'] ?? $_SERVER['HTTP_REFERER'] ?? 'shared-categories.php';
    header("Location: " . $redirect);
    exit;
}

// === ОБРАБОТКА СОЗДАНИЯ КАТЕГОРИИ ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_category'])) {
    $name = trim($_POST['name'] ?? '');
    $selected_friends = $_POST['friends'] ?? [];

    if (!$name) {
        $message = '<div class="message error">Укажите название категории</div>';
    } else {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("INSERT INTO shared_categories (name, owner_id) VALUES (?, ?)");
            $stmt->execute([$name, $user['id']]);
            $category_id = $pdo->lastInsertId();

            $stmt = $pdo->prepare("INSERT INTO shared_category_members (category_id, user_id, role) VALUES (?, ?, 'editor')");
            $stmt->execute([$category_id, $user['id']]);

            foreach ($selected_friends as $fid) {
                $stmt = $pdo->prepare("INSERT INTO shared_category_members (category_id, user_id, role) VALUES (?, ?, 'viewer')");
                $stmt->execute([$category_id, (int)$fid]);
            }

            $pdo->commit();
            header("Location: shared-categories.php?category=$category_id");
            exit;
        } catch (Exception $e) {
            $pdo->rollback();
            $message = '<div class="message error">Ошибка создания категории</div>';
        }
    }
}

// === ОБРАБОТКА СОЗДАНИЯ ЗАДАЧИ ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_task'])) {
    $cat_id = (int)($_GET['category'] ?? 0);
    if (!$cat_id) {
        $message = '<div class="message error">Категория не выбрана</div>';
    } else {
        $stmt = $pdo->prepare("
            SELECT sc.*, u.fullname as owner_name
            FROM shared_categories sc
            JOIN users u ON sc.owner_id = u.id
            WHERE sc.id = ?
        ");
        $stmt->execute([$cat_id]);
        $selected_category = $stmt->fetch();

        if (!$selected_category) {
            $message = '<div class="message error">Категория не найдена</div>';
        } else {
            $is_admin = ($selected_category['owner_id'] == $user['id']);
            $stmt = $pdo->prepare("SELECT 1 FROM shared_category_members WHERE category_id = ? AND user_id = ?");
            $stmt->execute([$cat_id, $user['id']]);
            $is_member = (bool) $stmt->fetchColumn();

            if (!$is_admin && !$is_member) {
                $message = '<div class="message error">У вас нет доступа к этой категории</div>';
            } else {
                $title = trim($_POST['title'] ?? '');
                $desc = trim($_POST['description'] ?? '');
                $deadline = $_POST['deadline'] ?? null;
                $assignees = $_POST['assignees'] ?? [];

                if (!$title) {
                    $message = '<div class="message error">Укажите название задачи</div>';
                } else {
                    $pdo->beginTransaction();
                    try {
                        $stmt = $pdo->prepare("INSERT INTO shared_tasks (category_id, title, description, deadline, created_by) VALUES (?, ?, ?, ?, ?)");
                        $stmt->execute([$selected_category['id'], $title, $desc, $deadline ? date('Y-m-d H:i:s', strtotime($deadline)) : null, $user['id']]);
                        $task_id = $pdo->lastInsertId();

                        foreach ($assignees as $uid) {
                            $stmt = $pdo->prepare("INSERT INTO shared_task_assignees (task_id, user_id) VALUES (?, ?)");
                            $stmt->execute([$task_id, (int)$uid]);
                        }

                        foreach ($assignees as $uid) {
                            $stmt = $pdo->prepare("INSERT INTO shared_task_results (task_id, user_id, status) VALUES (?, ?, 'not-started')");
                            $stmt->execute([$task_id, (int)$uid]);
                        }

                        $pdo->commit();
                        header("Location: shared-categories.php?category=" . $selected_category['id']);
                        exit;
                    } catch (Exception $e) {
                        $pdo->rollback();
                        $message = '<div class="message error">Ошибка создания задачи</div>';
                    }
                }
            }
        }
    }
}

// === ОБРАБОТКА СОЗДАНИЯ ЗАМЕТКИ ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_note'])) {
    $cat_id = (int)($_GET['category'] ?? 0);
    if (!$cat_id) {
        $message = '<div class="message error">Категория не выбрана</div>';
    } else {
        $stmt = $pdo->prepare("
            SELECT sc.*, u.fullname as owner_name
            FROM shared_categories sc
            JOIN users u ON sc.owner_id = u.id
            WHERE sc.id = ?
        ");
        $stmt->execute([$cat_id]);
        $selected_category = $stmt->fetch();

        if (!$selected_category) {
            $message = '<div class="message error">Категория не найдена</div>';
        } else {
            $is_admin = ($selected_category['owner_id'] == $user['id']);
            $stmt = $pdo->prepare("SELECT 1 FROM shared_category_members WHERE category_id = ? AND user_id = ?");
            $stmt->execute([$cat_id, $user['id']]);
            $is_member = (bool) $stmt->fetchColumn();

            if (!$is_admin && !$is_member) {
                $message = '<div class="message error">У вас нет доступа</div>';
            } else {
                $title = trim($_POST['title'] ?? '');
                $desc = trim($_POST['description'] ?? '');

                if (!$title) {
                    $message = '<div class="message error">Укажите название заметки</div>';
                } else {
                    $stmt = $pdo->prepare("INSERT INTO shared_notes (category_id, title, description, created_by) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$selected_category['id'], $title, $desc, $user['id']]);
                    header("Location: shared-categories.php?category=" . $selected_category['id']);
                    exit;
                }
            }
        }
    }
}

// ===================================================================
// === ЗАГРУЗКА ДАННЫХ ДЛЯ ОТОБРАЖЕНИЯ ===
// ===================================================================

// $message уже может содержать ошибку из обработчика update_status

$categories = [];
$selected_category = null;
$tasks = [];
$notes = [];
$members = [];
$is_admin = false;
$is_member = false;
$friends = [];

// ... остальной код загрузки данных (без изменений) ...

// === ЗАГРУЗКА ДРУЗЕЙ ===
$stmt = $pdo->prepare("
    SELECT u.id, u.fullname
    FROM friendships f
    JOIN users u ON 
        CASE 
            WHEN f.user_id = ? THEN f.friend_id 
            ELSE f.user_id 
        END = u.id
    WHERE (f.user_id = ? OR f.friend_id = ?) 
      AND f.status = 'accepted'
");
$stmt->execute([$user['id'], $user['id'], $user['id']]);
$friends = $stmt->fetchAll(PDO::FETCH_ASSOC);

// === ЗАГРУЗКА ОБЩИХ КАТЕГОРИЙ ===
$stmt = $pdo->prepare("
    SELECT sc.*, u.fullname as owner_name
    FROM shared_categories sc
    LEFT JOIN users u ON sc.owner_id = u.id
    LEFT JOIN shared_category_members m ON sc.id = m.category_id
    WHERE sc.owner_id = ? OR m.user_id = ?
    GROUP BY sc.id
    ORDER BY sc.created_at DESC
");
$stmt->execute([$user['id'], $user['id']]);
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

// === ВЫБОР КАТЕГОРИИ ===
if (isset($_GET['category'])) {
    $cat_id = (int)$_GET['category'];
    
    $stmt = $pdo->prepare("
        SELECT sc.*, u.fullname as owner_name
        FROM shared_categories sc
        JOIN users u ON sc.owner_id = u.id
        WHERE sc.id = ?
    ");
    $stmt->execute([$cat_id]);
    $selected_category = $stmt->fetch();

    if ($selected_category) {
        $is_admin = ($selected_category['owner_id'] == $user['id']);
        $stmt = $pdo->prepare("SELECT 1 FROM shared_category_members WHERE category_id = ? AND user_id = ?");
        $stmt->execute([$cat_id, $user['id']]);
        $is_member = (bool) $stmt->fetchColumn();

        if (!$is_admin && !$is_member) {
            $message = '<div class="message error">У вас нет доступа к этой категории</div>';
            $selected_category = null;
        } else {
            // Участники
            $stmt = $pdo->prepare("
                SELECT u.id, u.fullname, m.role
                FROM shared_category_members m
                JOIN users u ON m.user_id = u.id
                WHERE m.category_id = ?
                ORDER BY u.fullname
            ");
            $stmt->execute([$cat_id]);
            $members = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Задачи
            $stmt = $pdo->prepare("
                SELECT t.*, u.fullname as creator_name
                FROM shared_tasks t
                JOIN users u ON t.created_by = u.id
                WHERE t.category_id = ?
                ORDER BY t.deadline ASC, t.created_at DESC
            ");
            $stmt->execute([$cat_id]);
            $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Заметки
            $stmt = $pdo->prepare("
                SELECT n.*, u.fullname as creator_name
                FROM shared_notes n
                JOIN users u ON n.created_by = u.id
                WHERE n.category_id = ?
                ORDER BY n.created_at DESC
            ");
            $stmt->execute([$cat_id]);
            $notes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
}

?>

<!DOCTYPE html>
<html lang="ru" data-theme="light">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Общие категории — FlowNote</title>
  <meta name="description" content="Создавайте совместные категории с друзьями: задачи, заметки, распределение обязанностей.">
  <link rel="stylesheet" href="css/style.css">
  <style>
    html, body {
      height: 100%;
      margin: 0;
      padding: 0;
      overflow-x: hidden;
      font-family: 'Segoe UI', sans-serif;
    }

    .full-container {
      min-height: 100vh;
      padding: 20px;
      display: flex;
      flex-direction: column;
    }

    header {
      background: var(--header-bg);
      color: var(--header-text);
      padding: 16px 24px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      position: relative;
      border-radius: 12px;
      margin-bottom: 32px;
    }

    header .logo { font-size: 24px; font-weight: bold; color: #f5f5f5ff; }
    header .welcome { flex: 1; text-align: center; font-size: 18px; font-weight: 500; margin: 0 30px; }

    .header-right { position: relative; display: flex; align-items: center; gap: 12px; }
    .avatar-btn {
      width: 40px; height: 40px; border-radius: 50%;
      background: rgba(255, 255, 255, 0.15); color: white;
      display: flex; align-items: center; justify-content: center;
      cursor: pointer; font-size: 20px; border: none;
      margin-right: 40px; transition: background 0.2s, transform 0.2s; position: relative; z-index: 2;
    }
    .theme-toggle {
      position: absolute; top: 14px; right: 14px;
      width: 40px; height: 40px; border: none; border-radius: 50%;
      background: rgba(255,255,255,0.2); color: white; font-size: 18px;
      cursor: pointer; display: flex; align-items: center; justify-content: center;
    }
    .avatar-btn:hover, .theme-toggle:hover {
      background: rgba(255, 255, 255, 0.3); transform: scale(1.05);
    }

    .profile-menu {
      position: absolute; top: calc(100% + 8px); right: 0;
      background: var(--bg); color: var(--text);
      border: 1px solid var(--border); border-radius: 10px;
      box-shadow: 0 8px 25px rgba(0,0,0,0.15); width: 200px; z-index: 1000;
      padding: 16px; display: none; opacity: 0; transform: translateY(-10px);
      transition: all 0.2s ease;
    }
    .profile-menu.show {
      display: block; opacity: 1; transform: translateY(0);
    }
    .profile-menu .user-name {
      font-weight: 600; margin-bottom: 12px; padding-bottom: 10px; border-bottom: 1px solid var(--border);
    }
    .profile-menu .logout-link {
      display: block; padding: 10px 14px; background: var(--btn-primary); color: white;
      text-align: center; text-decoration: none; border-radius: 8px; font-size: 14px;
      transition: background 0.2s;
    }
    .profile-menu .logout-link:hover { background: var(--btn-hover); }

    .content { width: 100%; margin: 0; padding: 0; }
    .content-wrapper {
      max-width: 1000px; margin: 0 auto; width: 100%; padding: 0 20px; box-sizing: border-box;
    }
    .page-title { text-align: center; margin: 0 0 24px; font-size: 28px; }
    .message { padding: 12px; margin: 16px 0; border-radius: 8px; text-align: center; }
    .message.success { background: #e8f5e9; color: #2e7d32; }
    .message.error { background: #ffebee; color: #c62828; }

    .section { margin-bottom: 32px; }
    .form-group { margin-bottom: 16px; }
    label { display: block; margin-bottom: 6px; font-weight: 500; }
    input, textarea, select {
      width: 100%; padding: 10px;
      border: 1px solid var(--border);
      border-radius: 8px;
      background: var(--bg); color: var(--text);
    }
    button {
      padding: 10px 20px; background: var(--btn-primary); color: white;
      border: none; border-radius: 6px; cursor: pointer; font-size: 16px;
    }

    .task-card, .note-card, .category-card {
      background: var(--card-bg); border: 1px solid var(--border);
      border-radius: 12px; padding: 16px; margin-bottom: 16px; position: relative;
    }
    .assignee-list { font-size: 14px; color: #777; margin-top: 8px; }
    .status-badge { padding: 4px 8px; border-radius: 4px; font-size: 12px; font-weight: bold; }
    .status-not-started { background: #ffebee; color: #c62828; }
    .status-in-progress { background: #fff8e1; color: #ef6c00; }
    .status-done { background: #e8f5e9; color: #2e7d32; }

    .file-preview {
      max-width: 100%; border-radius: 8px; margin-top: 8px;
    }
    .file-link {
      color: var(--btn-primary); text-decoration: underline;
      display: inline-block; margin-top: 6px;
    }
    .results-btn {
      background: #9c27b0; padding: 6px 12px; font-size: 14px;
      border: none; border-radius: 4px; color: white; cursor: pointer;
    }
    .back-link {
      display: inline-block; margin: 16px 0; color: var(--btn-primary); text-decoration: none;
    }

    /* Modal */
    #results-modal {
      display: none;
      position: fixed;
      top: 0; left: 0;
      width: 100%; height: 100%;
      background: rgba(0,0,0,0.6);
      z-index: 9999;
      justify-content: center;
      align-items: center;
    }
    #results-modal > div {
      background: var(--bg);
      color: var(--text);
      border-radius: 12px;
      max-width: 600px;
      width: 90%;
      padding: 24px;
      box-shadow: 0 8px 30px rgba(0,0,0,0.3);
      position: relative;
    }
    #close-modal {
      position: absolute;
      top: 12px; right: 12px;
      background: #ccc;
      border: none;
      width: 30px; height: 30px;
      border-radius: 50%;
      cursor: pointer;
      font-weight: bold;
    }
  </style>
  <script>
    document.addEventListener('DOMContentLoaded', () => {
      const saved = localStorage.getItem('theme') || 'light';
      document.documentElement.setAttribute('data-theme', saved);
      document.querySelector('.theme-toggle').textContent = saved === 'dark' ? '☀️' : '🌙';
      document.querySelector('.theme-toggle').addEventListener('click', () => {
        const next = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
        document.documentElement.setAttribute('data-theme', next);
        localStorage.setItem('theme', next);
        document.querySelector('.theme-toggle').textContent = next === 'dark' ? '☀️' : '🌙';
      });

      const avatar = document.getElementById('avatar-btn');
      const menu = document.getElementById('profile-menu');
      if (avatar && menu) {
        avatar.addEventListener('click', (e) => {
          e.stopPropagation();
          menu.classList.toggle('show');
        });
        document.addEventListener('click', (e) => {
          if (!menu.contains(e.target) && e.target !== avatar) {
            menu.classList.remove('show');
          }
        });
      }
    });

    function showResultsModal(btn) {
      const title = JSON.parse(btn.getAttribute('data-title'));
      const desc = JSON.parse(btn.getAttribute('data-desc'));
      const status = JSON.parse(btn.getAttribute('data-status'));
      const fileHtml = JSON.parse(btn.getAttribute('data-file'));

      document.getElementById('modal-task-title').textContent = title;
      document.getElementById('modal-task-desc').textContent = desc;
      document.getElementById('modal-status').innerHTML = status;
      document.getElementById('modal-file').innerHTML = fileHtml;

      document.getElementById('results-modal').style.display = 'flex';
    }

    document.addEventListener('DOMContentLoaded', () => {
      const closeBtn = document.getElementById('close-modal');
      const modal = document.getElementById('results-modal');
      if (closeBtn) {
        closeBtn.addEventListener('click', () => {
          modal.style.display = 'none';
        });
      }
      if (modal) {
        modal.addEventListener('click', (e) => {
          if (e.target === modal) {
            modal.style.display = 'none';
          }
        });
      }
    });
  </script>
</head>
<body>
  <div class="full-container">
    <header>
      <div class="logo">FlowNote</div>
      <div class="welcome">
        Привет, <?= htmlspecialchars($user['fullname']) ?>!
      </div>
      <div class="header-right">
        <button id="avatar-btn" class="avatar-btn" title="Профиль">👤</button>
        <div id="profile-menu" class="profile-menu">
          <div class="user-name">@<?= htmlspecialchars($user['username']) ?></div>
          <a href="logout.php" class="logout-link">Выйти</a>
        </div>
      </div>
      <button class="theme-toggle" title="Сменить тему">🌙</button>
    </header>

    <div class="content">
      <div class="content-wrapper">
        <h1 class="page-title">Общие категории</h1>
        <a href="dashboard.php" class="back-link">← Назад на главную</a>
        <?= $message ?>

        <?php if (!$selected_category): ?>
          <?php if (empty($categories)): ?>
            <p>У вас нет общих категорий</p>
          <?php else: ?>
            <?php foreach ($categories as $cat): ?>
              <div class="category-card">
                <h3><?= htmlspecialchars($cat['name']) ?></h3>
                <p>Админ: <?= htmlspecialchars($cat['owner_name']) ?></p>
                <a href="shared-categories.php?category=<?= $cat['id'] ?>">Открыть</a>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>

          <div class="section">
            <h2>Создать общую категорию</h2>
            <form method="POST">
              <div class="form-group">
                <label>Название *</label>
                <input type="text" name="name" required>
              </div>
              <div class="form-group">
                <label>Добавить друзей (необязательно)</label>
                <?php foreach ($friends as $f): ?>
                  <label style="display: block; margin: 4px 0;">
                    <input type="checkbox" name="friends[]" value="<?= (int)$f['id'] ?>"> <?= htmlspecialchars($f['fullname']) ?>
                  </label>
                <?php endforeach; ?>
              </div>
              <button type="submit" name="create_category">Создать категорию</button>
            </form>
          </div>
        <?php else: ?>
          <div class="section">
            <h2><?= htmlspecialchars($selected_category['name']) ?></h2>
            <p><strong>Админ:</strong> <?= htmlspecialchars($selected_category['owner_name']) ?></p>
            <p><strong>Участники (<?= count($members) ?>):</strong></p>
            <ul>
              <?php foreach ($members as $m): ?>
                <li>
                  <?= htmlspecialchars($m['fullname']) ?>
                  <?php if ($m['role'] === 'editor'): ?> <small>(соавтор)</small> <?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>

          <div class="section">
            <h3>Заметки</h3>
            <?php if ($is_admin || $is_member): ?>
              <form method="POST" style="margin-bottom: 20px;">
                <div class="form-group">
                  <input type="text" name="title" placeholder="Название заметки" required>
                </div>
                <div class="form-group">
                  <textarea name="description" placeholder="Описание"></textarea>
                </div>
                <button type="submit" name="create_note">Добавить заметку</button>
              </form>
            <?php endif; ?>

            <?php foreach ($notes as $note): ?>
              <div class="note-card">
                <h4><?= htmlspecialchars($note['title']) ?></h4>
                <p><?= htmlspecialchars($note['description'] ?: '—') ?></p>
                <small>Автор: <?= htmlspecialchars($note['creator_name']) ?>, <?= date('d.m.Y H:i', strtotime($note['created_at'])) ?></small>
              </div>
            <?php endforeach; ?>
          </div>

          <div class="section">
            <h3>Задачи</h3>
            <?php if ($is_admin || $is_member): ?>
              <form method="POST" style="margin-bottom: 20px;">
                <div class="form-group">
                  <input type="text" name="title" placeholder="Название задачи" required>
                </div>
                <div class="form-group">
                  <textarea name="description" placeholder="Описание"></textarea>
                </div>
                <div class="form-group">
                  <label>Дедлайн</label>
                  <input type="datetime-local" name="deadline">
                </div>
                <div class="form-group">
                  <label>Назначить участникам</label>
                  <?php foreach ($members as $m): ?>
                    <?php if ($m['id'] != $user['id'] || $is_admin): ?>
                      <label style="display: block; margin: 4px 0;">
                        <input type="checkbox" name="assignees[]" value="<?= (int)$m['id'] ?>" <?= ($m['id'] == $user['id']) ? 'checked disabled' : '' ?>>
                        <?= htmlspecialchars($m['fullname']) ?>
                      </label>
                    <?php endif; ?>
                  <?php endforeach; ?>
                </div>
                <button type="submit" name="create_task">Создать задачу</button>
              </form>
            <?php endif; ?>

            <?php foreach ($tasks as $task): ?>
              <?php
                $stmt_check = $pdo->prepare("SELECT 1 FROM shared_task_assignees WHERE task_id = ? AND user_id = ?");
                $stmt_check->execute([$task['id'], $user['id']]);
                $is_assigned = (bool) $stmt_check->fetchColumn();

                $result = null;
                if ($is_assigned) {
                    $stmt_res = $pdo->prepare("SELECT * FROM shared_task_results WHERE task_id = ? AND user_id = ?");
                    $stmt_res->execute([$task['id'], $user['id']]);
                    $result = $stmt_res->fetch();
                }

                $all_results = [];
                if ($is_admin) {
                    $stmt_all = $pdo->prepare("
                        SELECT r.*, u.fullname
                        FROM shared_task_results r
                        JOIN users u ON r.user_id = u.id
                        WHERE r.task_id = ?
                    ");
                    $stmt_all->execute([$task['id']]);
                    $all_results = $stmt_all->fetchAll(PDO::FETCH_ASSOC);
                }

                $modalData = [
                    'title' => $task['title'],
                    'description' => $task['description'] ?: '—',
                    'status' => '',
                    'file_html' => ''
                ];

                if ($is_admin) {
                    $parts = [];
                    foreach ($all_results as $r) {
                        $statusText = match($r['status']) {
                            'not-started' => 'Не начато',
                            'in-progress' => 'В процессе',
                            'done' => 'Выполнено',
                            default => 'Неизвестно'
                        };
                        $userPart = '<strong>' . htmlspecialchars($r['fullname']) . ':</strong> ' . $statusText;
                        if (!empty($r['file_path']) && file_exists(__DIR__ . '/' . $r['file_path'])) {
                            $ext = pathinfo($r['file_path'], PATHINFO_EXTENSION);
                            $isImage = in_array(strtolower($ext), ['jpg', 'jpeg', 'png', 'gif', 'webp']);
                            if ($isImage) {
                                $userPart .= '<br><img src="' . htmlspecialchars($r['file_path']) . '" class="file-preview" style="max-width:150px; margin-top:6px;">';
                            } else {
                                $userPart .= '<br><a href="' . htmlspecialchars($r['file_path']) . '" target="_blank" class="file-link">📎 Файл</a>';
                            }
                        }
                        $parts[] = $userPart;
                    }
                    $modalData['status'] = !empty($parts) ? implode('<hr style="margin:10px 0;">', $parts) : '<em>Пока никто не отправил результаты.</em>';
                } else {
                    if ($result) {
                        $statusText = match($result['status']) {
                            'not-started' => 'Не начато',
                            'in-progress' => 'В процессе',
                            'done' => 'Выполнено',
                            default => 'Не задано'
                        };
                        $modalData['status'] = '<strong>Ваш статус:</strong> ' . $statusText;
                        if (!empty($result['file_path']) && file_exists(__DIR__ . '/' . $result['file_path'])) {
                            $ext = pathinfo($result['file_path'], PATHINFO_EXTENSION);
                            $isImage = in_array(strtolower($ext), ['jpg', 'jpeg', 'png', 'gif', 'webp']);
                            if ($isImage) {
                                $modalData['file_html'] = '<img src="' . htmlspecialchars($result['file_path']) . '" class="file-preview" style="max-width:200px; margin-top:10px;">';
                            } else {
                                $modalData['file_html'] = '<a href="' . htmlspecialchars($result['file_path']) . '" target="_blank" class="file-link">📎 Прикреплённый файл</a>';
                            }
                        }
                    } else {
                        $modalData['status'] = '<em>Ваш результат ещё не сохранён.</em>';
                    }
                }
              ?>
              <div class="task-card">
                <h4><?= htmlspecialchars($task['title']) ?></h4>
                <p><?= htmlspecialchars($task['description'] ?: '—') ?></p>
                <p><small>Автор: <?= htmlspecialchars($task['creator_name']) ?></small></p>
                <?php if ($task['deadline']): ?>
                  <p><small>📅 Дедлайн: <?= date('d.m.Y H:i', strtotime($task['deadline'])) ?></small></p>
                <?php endif; ?>

              <?php if ($is_assigned): ?>
  <!-- Форма обновления статуса — ОТДЕЛЬНАЯ, БЕЗ РИСКА ВЛОЖЕННОСТИ -->
  <form method="POST" enctype="multipart/form-data" style="margin-top: 12px;">
    <input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>">
    <input type="hidden" name="redirect" value="<?= htmlspecialchars($_SERVER['REQUEST_URI']) ?>">
    <div style="display: flex; gap: 8px; align-items: end; flex-wrap: wrap;">
      <select name="status" style="padding: 6px; font-size: 14px;">
        <option value="not-started" <?= ($result['status'] ?? 'not-started') === 'not-started' ? 'selected' : '' ?>>Не начато</option>
        <option value="in-progress" <?= ($result['status'] ?? '') === 'in-progress' ? 'selected' : '' ?>>В процессе</option>
        <option value="done" <?= ($result['status'] ?? '') === 'done' ? 'selected' : '' ?>>Выполнено</option>
      </select>
      <input type="file" name="proof" style="font-size: 12px;">
      <button type="submit" name="update_status" value="1" style="padding: 6px 12px; font-size: 14px;">Сохранить</button>
    </div>
    <?php if (!empty($result['file_path']) && file_exists(__DIR__ . '/' . $result['file_path'])): ?>
      <div style="margin-top: 8px;">
        <?php
        $ext = pathinfo($result['file_path'], PATHINFO_EXTENSION);
        $isImage = in_array(strtolower($ext), ['jpg', 'jpeg', 'png', 'gif', 'webp']);
        if ($isImage): ?>
          <img src="<?= htmlspecialchars($result['file_path']) ?>" class="file-preview" alt="Доказательство">
        <?php else: ?>
          <a href="<?= htmlspecialchars($result['file_path']) ?>" target="_blank">📎 Файл</a>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </form>
<?php endif; ?>

                <?php if ($is_assigned || $is_admin): ?>
                  <button class="results-btn"
                    data-title="<?= htmlspecialchars(json_encode($modalData['title'], JSON_UNESCAPED_UNICODE)) ?>"
                    data-desc="<?= htmlspecialchars(json_encode($modalData['description'], JSON_UNESCAPED_UNICODE)) ?>"
                    data-status="<?= htmlspecialchars(json_encode($modalData['status'], JSON_UNESCAPED_UNICODE)) ?>"
                    data-file="<?= htmlspecialchars(json_encode($modalData['file_html'], JSON_UNESCAPED_UNICODE)) ?>"
                    onclick="showResultsModal(this)">
                    Результаты
                  </button>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>

          <a href="shared-categories.php">← Назад к списку категорий</a>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Модальное окно -->
  <div id="results-modal">
    <div>
      <button id="close-modal">×</button>
      <h3 id="modal-task-title"></h3>
      <p id="modal-task-desc"></p>
      <p id="modal-status"></p>
      <div id="modal-file"></div>
    </div>
  </div>
</body>
</html>