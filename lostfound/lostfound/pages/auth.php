<?php
// ============================================================
// ログイン・ログアウト・パスワード変更・ホーム画面
// ============================================================

// ---------- 遷移の処理 ----------

// t_login : ログインボタン
function trans_login()
{
    $login_id = post('login_id');
    $password = post('password');

    $user = db_fetch_one('SELECT id, password_hash FROM users WHERE login_id = ?', array($login_id));
    if ($user === null || !password_verify($password, $user['password_hash']))
    {
        page_login('ユーザIDまたはパスワードが違います。', $login_id);
        return;
    }
    // ログイン成功: セッションIDを作り直してから (セッション固定攻撃の対策) ユーザを記録する
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    redirect_to('home', 'ログインしました。');
}

// t_logout : ログアウト
function trans_logout()
{
    $_SESSION = array();
    session_regenerate_id(true);
    $_SESSION['token'] = bin2hex(random_bytes(16));
    redirect_to('login', 'ログアウトしました。');
}

// t_password_save : パスワード変更の保存
function trans_password_save()
{
    $u = current_user();
    $current = post('current_password');
    $new1 = post('new_password');
    $new2 = post('new_password2');

    $errors = array();
    $hash = db_fetch_value('SELECT password_hash FROM users WHERE id = ?', array((int)$u['id']));
    if (!password_verify($current, $hash))
    {
        $errors[] = '現在のパスワードが違います。';
    }
    check_password_rule($new1, $new2, $errors);
    if (count($errors) > 0)
    {
        page_password($errors);
        return;
    }
    db_execute('UPDATE users SET password_hash = ? WHERE id = ?',
               array(password_hash($new1, PASSWORD_DEFAULT), (int)$u['id']));
    redirect_to('home', 'パスワードを変更しました。');
}

// パスワードの決まり (8〜64文字、英字と数字を両方含む、確認用と一致)
function check_password_rule($p1, $p2, &$errors)
{
    if (strlen($p1) < 8 || strlen($p1) > 64)
    {
        $errors[] = 'パスワードは8〜64文字で入力してください。';
    }
    elseif (!preg_match('/[A-Za-z]/', $p1) || !preg_match('/[0-9]/', $p1))
    {
        $errors[] = 'パスワードには英字と数字を両方含めてください。';
    }
    if ($p1 !== $p2)
    {
        $errors[] = '確認用のパスワードが一致しません。';
    }
}

// ---------- 画面 ----------

// page_login : ログイン画面
function page_login($error = '', $login_id = '')
{
    html_header('ログイン');
    echo '<div class="login-wrap">' . "\n";
    echo '<section class="card login">' . "\n";
    echo '<h1>ログイン</h1>' . "\n";
    echo '<p class="lead">なくした物を探す・拾った物を届けるには、ログインしてください。</p>' . "\n";
    if ($error != '')
    {
        echo '<p class="error-msg">' . h($error) . "</p>\n";
    }
    $id = h($login_id);
    $token = token_field();
    echo <<<EOT
<form method="post" action="index.php">
    $token
    <label>ユーザID<input type="text" name="login_id" value="$id" maxlength="20" autocomplete="username" required></label>
    <label>パスワード<input type="password" name="password" maxlength="64" autocomplete="current-password" required></label>
    <button class="primary wide" name="transition" value="t_login">ログイン</button>
</form>
</section>
<section class="about">
    <h2>このシステムでできること</h2>
    <ul>
        <li><b>落とし物を探す</b> ― 品目・色・場所・日付から、窓口に届いた拾得物を一致度の高い順に表示します。</li>
        <li><b>照会を申請する</b> ― 「自分の物かも」と思ったら、本人確認の情報を添えて申請します。</li>
        <li><b>拾った物を届ける</b> ― 拾った物を登録してから窓口に届けると、持ち主が見つけやすくなります。</li>
    </ul>
</section>
</div>

EOT;
    html_footer();
}

// page_password : パスワード変更画面
function page_password($errors = array())
{
    html_header('パスワード変更');
    echo '<section class="card narrow">' . "\n";
    echo "<h1>パスワード変更</h1>\n";
    show_errors($errors);
    $token = token_field();
    echo <<<EOT
<form method="post" action="index.php">
    $token
    <label>現在のパスワード<input type="password" name="current_password" maxlength="64" required></label>
    <label>新しいパスワード<input type="password" name="new_password" maxlength="64" required>
        <small>8〜64文字。英字と数字を両方含めてください。</small></label>
    <label>新しいパスワード (確認)<input type="password" name="new_password2" maxlength="64" required></label>
    <div class="actions">
        <button class="primary" name="transition" value="t_password_save">変更する</button>
        <button name="transition" value="t_home" formnovalidate>戻る</button>
    </div>
</form>
</section>

EOT;
    html_footer();
}

// page_home : ホーム画面 (役割によって内容が変わる)
function page_home()
{
    if (user_role() == 'student')
    {
        page_student_home();
    }
    else
    {
        page_staff_home();
    }
}
