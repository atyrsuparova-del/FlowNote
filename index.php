<?php

require_once 'includes/db.php';
session_start();

// Если уже вошёл — перенаправляем
if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_POST) {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username && $password) {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare("SELECT id, password FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            header('Location: dashboard.php');
            exit;
        }
    }
    $error = "Неверный логин или пароль";
}
?>

<!DOCTYPE html>
<html lang="ru" data-theme="light">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Вход — FlowNote</title>
  <meta name="description" content="Войдите в FlowNote — ваш персональный менеджер задач, заметок и совместной работы.">
  <link rel="stylesheet" href="css/style.css">
  <script>
    // Управление темой
    document.addEventListener('DOMContentLoaded', () => {
      const saved = localStorage.getItem('theme') || 'light';
      document.documentElement.setAttribute('data-theme', saved);
      
      document.querySelector('.theme-toggle').addEventListener('click', () => {
        const current = document.documentElement.getAttribute('data-theme');
        const next = current === 'light' ? 'dark' : 'light';
        document.documentElement.setAttribute('data-theme', next);
        localStorage.setItem('theme', next);
        
        // Обновляем иконку
        const btn = document.querySelector('.theme-toggle');
        btn.textContent = next === 'dark' ? '☀️' : '🌙';
      });
    });
  </script>
</head>
<body>
  <button class="theme-toggle" title="Сменить тему">🌙</button>
  <div class="container">
    <div class="header">FlowNote</div>
    
    <div class="form-box">
      <h2 style="text-align:center; margin-bottom:24px;">Вход в аккаунт</h2>
      
      <?php if ($error): ?>
        <div class="message error"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>
      
      <form method="POST">
        <div class="form-group">
          <label for="username">Имя пользователя (логин)</label>
          <input type="text" id="username" name="username" required 
                 value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label for="password">Пароль</label>
          <input type="password" id="password" name="password" required>
        </div>
        <button type="submit">Войти</button>
      </form>
      
      <a href="register.php" class="link">Нет аккаунта? Зарегистрироваться</a>
    </div>
  </div>
</body>
</html>