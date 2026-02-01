<?php
// dashboard.php
require_once 'includes/auth.php';
require_once 'includes/db.php';

requireAuth();
$user = getCurrentUser();
if (!$user) {
    header('Location: index.php');
    exit;
}
?>

<!DOCTYPE html>
<html lang="ru" data-theme="light">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>FlowNote — Главная</title>
  <meta name="description" content="FlowNote — ваш персональный и совместный менеджер задач, заметок и категорий.">
  <link rel="stylesheet" href="css/style.css">
  
  <script>
    document.addEventListener('DOMContentLoaded', () => {
      // --- Смена темы ---
      const saved = localStorage.getItem('theme') || 'light';
      document.documentElement.setAttribute('data-theme', saved);
      document.querySelector('.theme-toggle').textContent = saved === 'dark' ? '☀️' : '🌙';

      document.querySelector('.theme-toggle').addEventListener('click', () => {
        const next = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
        document.documentElement.setAttribute('data-theme', next);
        localStorage.setItem('theme', next);
        document.querySelector('.theme-toggle').textContent = next === 'dark' ? '☀️' : '🌙';
      });

      // --- Меню профиля ---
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
  </script>

  <style>
    html, body {
      height: 100%;
      margin: 0;
      padding: 0;
      overflow-x: hidden;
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

    header .logo {
      font-size: 24px;
      font-weight: bold;
      color: #f5f5f5ff;
    }

    header .welcome {
      flex: 1;
      text-align: center;
      font-size: 18px;
      font-weight: 500;
      margin: 0 30px;
    }

    /* ---- Правый блок (кнопки) ---- */
    .header-right {
      position: relative;
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .avatar-btn {
      width: 40px;
      height: 40px;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.15);
      color: white;
      display: flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      font-size: 20px;
      border: none;
      margin-right: 40px;
      transition: background 0.2s, transform 0.2s;
      position: relative;
      z-index: 2;
    }

     .theme-toggle {
      position: absolute;
      top: 14px;
      right: 14px;
      width: 40px;
      height: 40px;
      border: none;
      border-radius: 50%;
      background: rgba(255,255,255,0.2);
      color: white;
      font-size: 18px;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
    }


    .avatar-btn:hover,
    .theme-toggle:hover {
      background: rgba(255, 255, 255, 0.3);
      transform: scale(1.05);
    }

    /* ---- Выпадающее меню профиля ---- */
    .profile-menu {
      position: absolute;
      top: calc(100% + 8px);
      right: 0;
      background: var(--bg);
      color: var(--text);
      border: 1px solid var(--border);
      border-radius: 10px;
      box-shadow: 0 8px 25px rgba(0,0,0,0.15);
      width: 200px;
      z-index: 1000;
      padding: 16px;
      display: none;
      opacity: 0;
      transform: translateY(-10px);
      transition: all 0.2s ease;
    }

    .profile-menu.show {
      display: block;
      opacity: 1;
      transform: translateY(0);
    }

    .profile-menu .user-name {
      font-weight: 600;
      margin-bottom: 12px;
      padding-bottom: 10px;
      border-bottom: 1px solid var(--border);
    }

    .profile-menu .logout-link {
      display: block;
      padding: 10px 14px;
      background: var(--btn-primary);
      color: white;
      text-align: center;
      text-decoration: none;
      border-radius: 8px;
      font-size: 14px;
      transition: background 0.2s;
    }

    .profile-menu .logout-link:hover {
      background: var(--btn-hover);
    }

    /* ---- Навигация ---- */
    .nav-container {
      display: flex;
      flex-wrap: wrap;
      gap: 20px;
      justify-content: center;
    }

    .nav-card {
      flex: 1 1 200px;
      max-width: 280px;
      background: var(--card-bg);
      border: 1px solid var(--border);
      border-radius: 14px;
      padding: 28px 20px;
      text-align: center;
      text-decoration: none;
      color: var(--text);
      font-size: 17px;
      font-weight: 500;
      transition: all 0.25s ease;
    }

    .nav-card:hover {
      transform: translateY(-6px);
      box-shadow: var(--shadow);
      background: var(--btn-primary);
      color: white;
    }

    /* ---- Мобильная версия ---- */
    @media (max-width: 768px) {
      header {
        flex-direction: column;
        gap: 16px;
        text-align: center;
      }

      .welcome {
        order: -1;
        margin: 0;
      }

      .header-right {
        width: 100%;
        justify-content: center;
      }

      .profile-menu {
        right: 50%;
        transform: translateX(50%);
      }

      .profile-menu.show {
        transform: translateX(50%) translateY(0);
      }
    }
  </style>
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

    <div class="nav-container">
      <a href="categories.php" class="nav-card">Категории</a>
      <a href="tasks.php" class="nav-card">Задачи</a>
      <a href="notes.php" class="nav-card">Заметки</a>
      <a href="shared-categories.php" class="nav-card">Общие категории</a>
      <a href="friends.php" class="nav-card">Друзья</a>
      <a href="chat.php" class="nav-card">Чат</a>
    </div>
  </div>
</body>
</html>
