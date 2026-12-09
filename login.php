<?php
require_once __DIR__ . '/lib/app.php';
start_session();

if (!is_installed()) {
    redirect('install.php');
}

$loggedOut = false;

if ((string)($_GET['w'] ?? '') === '3') {
    // 退出登录：彻底清理会话与 Cookie
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires'  => time() - 42000,
                'path'     => $params['path'],
                'domain'   => $params['domain'],
                'secure'   => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => 'Lax',
            ]
        );
    }
    session_destroy();
    start_session();
    $loggedOut = true;
} elseif (is_logged_in()) {
    redirect('index.php');
}

$error = '';
switch ((string)($_GET['w'] ?? '')) {
    case '1':
        $error = '通行密钥不正确';
        break;
    case '2':
        $error = '未登录或登录已失效，请重新登录';
        break;
    case '3':
        $error = '你已退出登录';
        break;
}

$extraHead = <<<'HTML'
<style>
    .login-form { display: flex; flex-direction: column; align-items: stretch; }
    .login-form .google-input { width: 100%; }
    .login-error {
        display: block;
        min-height: 22px;
        padding-left: 6px;
        color: #e05a5a;
        font-size: 14px;
        transition: color .2s;
    }
    .login-form .fixed-submit-button { z-index: 2; }
    @media (prefers-reduced-motion: no-preference) {
        .login-error:not(:empty) { animation: shake .35s ease; }
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-4px); }
            75% { transform: translateX(4px); }
        }
    }
    .login-tip { font-size: 13px; color: gray; padding-left: 6px; }
</style>
HTML;

page_open('登录 · D', $extraHead);
?>
<div class="toolbar mdui-toolbar mdui-appbar-fixed" style="height:65px;">
  <h2>D</h2>
</div>

<div class="mdui-container">
  <br /><br />
  <div align="center">
      <h2>登录</h2>
      <p class="g">使用通行密钥以继续</p>
      <br />
  </div>

  <div class="input-container">
      <form action="sever_login.php" method="post" class="login-form" id="login-form">
          <div style="position:relative">
              <input type="password" class="google-input" id="password" name="password"
                     placeholder=" " autocomplete="current-password" autofocus required>
              <label for="password" class="input-label">输入密钥</label>
          </div>
          <br />
          <span class="login-error" id="login-error"><?= h($error) ?></span>
          <span class="login-tip" id="login-tip"><?= $loggedOut ? '期待你再次记录。' : '' ?></span>
          <button type="submit" id="login-submit"
                  class="mdui-btn mdui-color-indigo-a200 mdui-ripple fixed-submit-button"
                  style="border-radius:27px">下一步</button>
      </form>
  </div>
</div>

<script>
    (function () {
        var form = document.getElementById('login-form');
        var button = document.getElementById('login-submit');
        form.addEventListener('submit', function () {
            if (!document.getElementById('password').value) {
                return;
            }
            button.disabled = true;
            button.textContent = '验证中…';
        });
    })();
</script>
<?php page_close(); ?>
