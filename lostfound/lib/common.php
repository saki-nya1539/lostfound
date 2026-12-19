<?php
// ============================================================
// 共通の関数 (HTML 出力、セッション、ログイン状態、入力チェック)
// ============================================================

// ---------- HTML 出力の基本 ----------

// HTML に埋め込む文字列をエスケープする (表示するときは必ず通す)
function h($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// 選択肢の値を日本語の表示名に直す (見つからなければそのまま)
function label_of($list, $key)
{
    if (array_key_exists($key, $list))
    {
        return $list[$key];
    }
    return $key;
}

// 状態を色付きのバッジで表示する HTML
function status_badge($status, $list)
{
    return '<span class="badge badge-' . h($status) . '">' . h(label_of($list, $status)) . '</span>';
}

// 日付 'YYYY-MM-DD' を '2026/10/25(日)' の形にする
function fmt_date($date)
{
    if ($date === null || $date === '')
    {
        return '';
    }
    $t = strtotime($date);
    $w = array('日', '月', '火', '水', '木', '金', '土');
    return date('Y/m/d', $t) . '(' . $w[(int)date('w', $t)] . ')';
}

// 日時を '2026/10/25 13:05' の形にする
function fmt_datetime($dt)
{
    if ($dt === null || $dt === '')
    {
        return '';
    }
    return date('Y/m/d H:i', strtotime($dt));
}

// 拾得日から保管期限の日付を求める
function expire_date($found_date)
{
    return date('Y-m-d', strtotime($found_date . ' +' . KEEP_DAYS . ' days'));
}

// 保管期限を過ぎているか
function is_expired($found_date)
{
    return expire_date($found_date) < date('Y-m-d');
}

// ---------- セッションとログイン状態 ----------

function start_session()
{
    if (session_status() !== PHP_SESSION_ACTIVE)
    {
        session_name('LOSTFOUND_SID');
        session_start();
    }
    if (empty($_SESSION['token']))
    {
        $_SESSION['token'] = bin2hex(random_bytes(16));
    }
}

// ログイン中のユーザ (未ログインなら null)
//   セッションには id だけを持ち、役割や名前は毎回 DB から読む
//   (管理者が役割を変えたり削除したりしたら、すぐに反映されるようにするため)
function current_user()
{
    static $user = false;
    if ($user !== false)
    {
        return $user;
    }
    $user = null;
    if (!empty($_SESSION['user_id']))
    {
        $user = db_fetch_one('SELECT id, login_id, name, role FROM users WHERE id = ?',
                             array((int)$_SESSION['user_id']));
        if ($user === null)
        {
            // 削除されたユーザのセッションは無効にする
            unset($_SESSION['user_id']);
        }
    }
    return $user;
}

function user_role()
{
    $u = current_user();
    return $u === null ? '' : $u['role'];
}

// 窓口スタッフの機能が使えるか (管理者は窓口スタッフの機能も使える)
function is_staff_or_admin()
{
    return in_array(user_role(), array('staff', 'admin'), true);
}

// ---------- フォーム送信の安全対策 (CSRF 対策) ----------

// フォームに埋め込むトークン
function token_field()
{
    return '<input type="hidden" name="token" value="' . h($_SESSION['token']) . '">';
}

// 送られてきたトークンが正しいか
function check_token()
{
    return isset($_POST['token']) && hash_equals($_SESSION['token'], (string)$_POST['token']);
}

// ---------- 画面遷移の補助 ----------

// $_POST の値を文字列で取り出す (無ければ既定値)。前後の空白は取り除く
function post($key, $default = '')
{
    if (!array_key_exists($key, $_POST) || !is_string($_POST[$key]))
    {
        return $default;
    }
    return trim($_POST[$key]);
}

// $_POST の値を整数で取り出す
function post_int($key)
{
    $v = post($key, '0');
    if (!preg_match('/^[0-9]+$/', $v))
    {
        return 0;
    }
    return (int)$v;
}

// 更新処理のあと、結果メッセージと次に表示するページを覚えてリダイレクトする
//   (Post/Redirect/Get: ブラウザの再読み込みで同じ登録が二重に行われるのを防ぐ)
function redirect_to($page, $message)
{
    $_SESSION['flash'] = $message;
    $_SESSION['next_page'] = $page;
    header('Location: index.php');
    exit;
}

// リダイレクト後に表示する結果メッセージを1回だけ取り出す
function take_flash()
{
    if (empty($_SESSION['flash']))
    {
        return '';
    }
    $m = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $m;
}

// ---------- 画面の共通部品 ----------

// ページの先頭部分 (ヘッダとメニュー) を出力する
function html_header($title)
{
    $app = h(APP_NAME);
    $t = h($title);
    echo <<<EOT
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>$t - $app</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header class="topbar">
    <div class="brand"><span class="tag">落</span>$app</div>

EOT;
    $u = current_user();
    if ($u !== null)
    {
        echo '    <nav class="menu">' . "\n";
        echo '        <form method="post" action="index.php">' . token_field() . "\n";
        echo '            <button class="nav" name="transition" value="t_home">ホーム</button>' . "\n";
        if ($u['role'] == 'student')
        {
            echo '            <button class="nav" name="transition" value="t_search">落とし物を探す</button>' . "\n";
            echo '            <button class="nav" name="transition" value="t_item_new">拾った物を届ける</button>' . "\n";
            echo '            <button class="nav" name="transition" value="t_mypage">マイページ</button>' . "\n";
        }
        else
        {
            echo '            <button class="nav" name="transition" value="t_claim_list">照会審査</button>' . "\n";
            echo '            <button class="nav" name="transition" value="t_item_list">拾得物管理</button>' . "\n";
            echo '            <button class="nav" name="transition" value="t_item_new">拾得物登録</button>' . "\n";
        }
        if ($u['role'] == 'admin')
        {
            echo '            <button class="nav" name="transition" value="t_user_list">ユーザ管理</button>' . "\n";
            echo '            <button class="nav" name="transition" value="t_location_list">場所管理</button>' . "\n";
            echo '            <button class="nav" name="transition" value="t_stats">統計</button>' . "\n";
        }
        echo '        </form>' . "\n";
        echo '    </nav>' . "\n";
        echo '    <div class="who">' . "\n";
        echo '        <span>' . h($u['name']) . ' さん (' . h(label_of(ROLES, $u['role'])) . ')</span>' . "\n";
        echo '        <form method="post" action="index.php">' . token_field() . "\n";
        echo '            <button class="link" name="transition" value="t_password">パスワード変更</button>' . "\n";
        echo '            <button class="link" name="transition" value="t_logout">ログアウト</button>' . "\n";
        echo '        </form>' . "\n";
        echo '    </div>' . "\n";
    }
    echo "</header>\n<main>\n";

    $flash = take_flash();
    if ($flash != '')
    {
        echo '<p class="flash">' . h($flash) . "</p>\n";
    }
}

// ページの末尾部分を出力する
function html_footer()
{
    echo <<<EOT
</main>
<footer class="foot">学内落とし物マッチングシステム ― 拾得物の保管期限は拾得日から
EOT;
    echo KEEP_DAYS . " 日です。</footer>\n</body>\n</html>\n";
}

// 入力エラーの一覧を表示する
function show_errors($errors)
{
    if (count($errors) == 0)
    {
        return;
    }
    echo '<div class="errors"><p>入力内容を確認してください。</p><ul>' . "\n";
    foreach ($errors as $e)
    {
        echo '<li>' . h($e) . "</li>\n";
    }
    echo "</ul></div>\n";
}

// 1つのボタンだけのフォーム (一覧の各行の「詳細」「編集」ボタンなどに使う)
//   $hidden に渡した値は hidden で一緒に送る
function button_form($transition, $label, $hidden = array(), $class = '')
{
    $s = '<form method="post" action="index.php" class="inline">' . token_field();
    foreach ($hidden as $k => $v)
    {
        $s .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    }
    $s .= '<button name="transition" value="' . h($transition) . '" class="' . h($class) . '">'
        . h($label) . '</button></form>';
    return $s;
}

// hidden フィールドをまとめて出力する
function hidden_fields($values)
{
    $s = '';
    foreach ($values as $k => $v)
    {
        $s .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">' . "\n";
    }
    return $s;
}

// <select> の選択肢を作る
//   $options が連想配列ならキーを値に、そうでなければ要素をそのまま値にする
function select_options($options, $selected, $placeholder = '')
{
    $s = '';
    if ($placeholder != '')
    {
        $s .= '<option value="">' . h($placeholder) . '</option>';
    }
    $assoc = array_keys($options) !== range(0, count($options) - 1);
    foreach ($options as $k => $v)
    {
        $value = $assoc ? (string)$k : (string)$v;
        $sel = ($value === (string)$selected) ? ' selected' : '';
        $s .= '<option value="' . h($value) . '"' . $sel . '>' . h($v) . '</option>';
    }
    return $s;
}

// 場所の一覧 (id => '建物 / 場所名')
function location_options()
{
    $rows = db_fetch_all('SELECT id, name, building FROM locations ORDER BY building, name');
    $list = array();
    foreach ($rows as $r)
    {
        $list[$r['id']] = $r['building'] . ' / ' . $r['name'];
    }
    return $list;
}

// ---------- 日本語 (UTF-8) の文字列の補助 ----------
//   授業の Docker 環境には mbstring 拡張が入っていないため、
//   mb_strlen() などの代わりに正規表現 (u 修飾子) で1文字ずつ扱う

// 文字数 (日本語も1文字と数える)。UTF-8 として正しくない文字列は -1
function u_len($s)
{
    $n = preg_match_all('/./us', (string)$s);
    return $n === false ? -1 : $n;
}

// 先頭から $n 文字を取り出す
function u_substr($s, $n)
{
    if (preg_match('/^.{0,' . (int)$n . '}/us', (string)$s, $m))
    {
        return $m[0];
    }
    return '';
}

// $n 文字を超える部分を「…」にする (一覧表示用)
function u_cut($s, $n)
{
    return u_len($s) > $n ? u_substr($s, $n - 1) . '…' : (string)$s;
}

// 比較用に正規化する: 全角英数字・記号を半角に、全角スペースを半角に、英字を小文字に
function u_normalize($s)
{
    $s = str_replace('　', ' ', (string)$s);
    $s = preg_replace_callback('/[\x{FF01}-\x{FF5E}]/u', function ($m) {
        $code = (ord($m[0][0]) & 0x0F) << 12 | (ord($m[0][1]) & 0x3F) << 6 | (ord($m[0][2]) & 0x3F);
        return chr($code - 0xFEE0);
    }, $s);
    return strtolower($s);
}

// ---------- 入力チェックの部品 ----------

// 文字数が範囲内か (日本語も1文字として数える)
function check_length($value, $min, $max, $label, &$errors)
{
    $n = u_len($value);
    if ($n < 0)
    {
        $errors[] = "{$label}に使えない文字が含まれています。";
    }
    elseif ($n < $min)
    {
        $errors[] = ($min == 1) ? "{$label}を入力してください。" : "{$label}は{$min}文字以上で入力してください。";
    }
    elseif ($n > $max)
    {
        $errors[] = "{$label}は{$max}文字以内で入力してください。";
    }
}

// 選択肢の中から選ばれているか
function check_choice($value, $choices, $label, &$errors)
{
    if (!in_array($value, $choices, true))
    {
        $errors[] = "{$label}を選択肢から選んでください。";
    }
}

// 日付が正しく、今日以前か ('YYYY-MM-DD')
function check_past_date($value, $label, &$errors)
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]))
    {
        $errors[] = "{$label}を正しく入力してください。";
        return;
    }
    if ($value > date('Y-m-d'))
    {
        $errors[] = "{$label}に未来の日付は指定できません。";
    }
    elseif ($value < date('Y-m-d', strtotime('-1 year')))
    {
        $errors[] = "{$label}は1年以内の日付を指定してください。";
    }
}

// 場所 id が存在するか
function check_location($id, $label, &$errors, $allow_empty = false)
{
    if ($allow_empty && $id == 0)
    {
        return;
    }
    if (db_fetch_value('SELECT COUNT(*) FROM locations WHERE id = ?', array($id)) == 0)
    {
        $errors[] = "{$label}を選択肢から選んでください。";
    }
}

// ---------- 致命的なエラー ----------

// 処理を続けられないエラーの画面を出して終了する
function show_fatal_error($message)
{
    if (!headers_sent())
    {
        http_response_code(500);
    }
    echo '<!DOCTYPE html><html lang="ja"><head><meta charset="UTF-8"><title>エラー</title>'
       . '<link rel="stylesheet" href="style.css"></head><body><main>'
       . '<div class="card"><h1>エラーが発生しました</h1><p>' . h($message) . '</p>'
       . '<p><a href="index.php">トップページに戻る</a></p></div></main></body></html>';
    exit;
}
