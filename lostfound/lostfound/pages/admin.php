<?php
// ============================================================
// 管理者の画面: ユーザ管理、場所の管理、統計
// ============================================================

// ---------- ユーザ管理: 遷移の処理 ----------

// t_user_list : ユーザの一覧
function trans_user_list()
{
    page_user_list(post('f_role'), post('f_keyword'));
}

// t_user_new : ユーザ追加の入力画面へ
function trans_user_new()
{
    page_user_input(array('id' => 0, 'login_id' => '', 'name' => '', 'role' => 'student'));
}

// t_user_edit : ユーザ変更の入力画面へ
function trans_user_edit()
{
    $user = db_fetch_one('SELECT id, login_id, name, role FROM users WHERE id = ?', array(post_int('user_id')));
    if ($user === null)
    {
        redirect_to('user_list', 'そのユーザは見つかりません。');
    }
    page_user_input($user);
}

// t_user_save : ユーザの追加・変更を保存する
function trans_user_save()
{
    $me = current_user();
    $user = array(
        'id'       => post_int('user_id'),
        'login_id' => post('login_id'),
        'name'     => post('name'),
        'role'     => post('role'),
    );
    $p1 = post('password');
    $p2 = post('password2');
    $is_new = ($user['id'] == 0);

    $errors = array();
    if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $user['login_id']))
    {
        $errors[] = 'ユーザIDは半角英数字とアンダーバー (_) で3〜20文字にしてください。';
    }
    else
    {
        $dup = db_fetch_value('SELECT COUNT(*) FROM users WHERE login_id = ? AND id <> ?', array($user['login_id'], $user['id']));
        if ($dup > 0)
        {
            $errors[] = 'そのユーザIDはすでに使われています。';
        }
    }
    check_length($user['name'], 1, 30, '氏名', $errors);
    check_choice($user['role'], array_keys(ROLES), '役割', $errors);
    if (!$is_new && $user['id'] == (int)$me['id'] && $user['role'] != $me['role'])
    {
        $errors[] = '自分自身の役割は変更できません (管理者がいなくなるのを防ぐため)。';
    }
    if ($is_new || $p1 != '' || $p2 != '')
    {
        check_password_rule($p1, $p2, $errors);
    }
    if (!$is_new && db_fetch_value('SELECT COUNT(*) FROM users WHERE id = ?', array($user['id'])) == 0)
    {
        redirect_to('user_list', 'そのユーザは見つかりません。');
    }
    if (count($errors) > 0)
    {
        page_user_input($user, $errors);
        return;
    }

    if ($is_new)
    {
        db_execute('INSERT INTO users (login_id, password_hash, name, role, created_at) VALUES (?, ?, ?, ?, NOW())',
                   array($user['login_id'], password_hash($p1, PASSWORD_DEFAULT), $user['name'], $user['role']));
        redirect_to('user_list', "ユーザ「{$user['name']}」を追加しました。");
    }
    db_execute('UPDATE users SET login_id = ?, name = ?, role = ? WHERE id = ?',
               array($user['login_id'], $user['name'], $user['role'], $user['id']));
    if ($p1 != '')
    {
        db_execute('UPDATE users SET password_hash = ? WHERE id = ?', array(password_hash($p1, PASSWORD_DEFAULT), $user['id']));
    }
    redirect_to('user_list', "ユーザ「{$user['name']}」の情報を変更しました。");
}

// t_user_delete : ユーザ削除の確認画面へ
function trans_user_delete()
{
    $me = current_user();
    $user = db_fetch_one('SELECT id, login_id, name, role, created_at FROM users WHERE id = ?', array(post_int('user_id')));
    if ($user === null)
    {
        redirect_to('user_list', 'そのユーザは見つかりません。');
    }
    if ((int)$user['id'] == (int)$me['id'])
    {
        redirect_to('user_list', '自分自身は削除できません。');
    }
    page_user_delete($user);
}

// t_user_delete_do : ユーザを削除する
//   審査待ちの照会申請は取り消しにする。届けた拾得物や審査の記録は残す (表示は「削除済みユーザ」)
function trans_user_delete_do()
{
    $me = current_user();
    $id = post_int('user_id');
    $user = db_fetch_one('SELECT id, name FROM users WHERE id = ?', array($id));
    if ($user === null || $id == (int)$me['id'])
    {
        redirect_to('user_list', 'そのユーザは削除できません。');
    }
    db_begin();
    $items = db_fetch_all('SELECT DISTINCT item_id FROM claims WHERE claimant_id = ? AND status = \'pending\'', array($id));
    db_execute('UPDATE claims SET status = \'cancelled\', staff_comment = \'ユーザの削除により取り消されました。\'
                 WHERE claimant_id = ? AND status = \'pending\'', array($id));
    foreach ($items as $r)
    {
        refresh_item_status((int)$r['item_id']);
    }
    db_execute('DELETE FROM users WHERE id = ?', array($id));
    db_commit();
    redirect_to('user_list', "ユーザ「{$user['name']}」を削除しました。");
}

// ---------- 場所の管理: 遷移の処理 ----------

// t_location_add : 場所を追加する (一覧画面の追加フォームから)
function trans_location_add()
{
    $loc = array('id' => 0, 'building' => post('building'), 'name' => post('name'));
    $errors = validate_location($loc);
    if (count($errors) > 0)
    {
        page_location_list($errors, $loc);
        return;
    }
    db_execute('INSERT INTO locations (building, name) VALUES (?, ?)', array($loc['building'], $loc['name']));
    redirect_to('location_list', "場所「{$loc['building']} / {$loc['name']}」を追加しました。");
}

// t_location_edit : 場所の変更画面へ
function trans_location_edit()
{
    $loc = db_fetch_one('SELECT * FROM locations WHERE id = ?', array(post_int('location_id')));
    if ($loc === null)
    {
        redirect_to('location_list', 'その場所は見つかりません。');
    }
    page_location_input($loc);
}

// t_location_save : 場所の変更を保存する
function trans_location_save()
{
    $loc = array('id' => post_int('location_id'), 'building' => post('building'), 'name' => post('name'));
    if (db_fetch_value('SELECT COUNT(*) FROM locations WHERE id = ?', array($loc['id'])) == 0)
    {
        redirect_to('location_list', 'その場所は見つかりません。');
    }
    $errors = validate_location($loc);
    if (count($errors) > 0)
    {
        page_location_input($loc, $errors);
        return;
    }
    db_execute('UPDATE locations SET building = ?, name = ? WHERE id = ?', array($loc['building'], $loc['name'], $loc['id']));
    redirect_to('location_list', "場所「{$loc['building']} / {$loc['name']}」を変更しました。");
}

// t_location_delete : 場所を削除する (拾得物の登録に使われている場所は削除できない)
function trans_location_delete()
{
    $id = post_int('location_id');
    $loc = db_fetch_one('SELECT * FROM locations WHERE id = ?', array($id));
    if ($loc === null)
    {
        redirect_to('location_list', 'その場所は見つかりません。');
    }
    $used = db_fetch_value('SELECT COUNT(*) FROM items WHERE location_id = ?', array($id));
    if ($used > 0)
    {
        redirect_to('location_list', "「{$loc['building']} / {$loc['name']}」は拾得物 {$used} 件で使われているため削除できません。名前の変更はできます。");
    }
    db_begin();
    db_execute('UPDATE claims SET lost_location_id = NULL WHERE lost_location_id = ?', array($id));
    db_execute('DELETE FROM locations WHERE id = ?', array($id));
    db_commit();
    redirect_to('location_list', "場所「{$loc['building']} / {$loc['name']}」を削除しました。");
}

function validate_location($loc)
{
    $errors = array();
    check_length($loc['building'], 1, 20, '建物', $errors);
    check_length($loc['name'], 1, 30, '場所の名前', $errors);
    if (count($errors) == 0)
    {
        $dup = db_fetch_value('SELECT COUNT(*) FROM locations WHERE building = ? AND name = ? AND id <> ?',
                              array($loc['building'], $loc['name'], $loc['id']));
        if ($dup > 0)
        {
            $errors[] = '同じ建物に同じ名前の場所がすでにあります。';
        }
    }
    return $errors;
}

// ---------- 画面 ----------

// page_user_list : ユーザの一覧
function page_user_list($role = '', $keyword = '')
{
    $me = current_user();
    $where = array();
    $params = array();
    if (array_key_exists($role, ROLES))
    {
        $where[] = 'u.role = ?';
        $params[] = $role;
    }
    if ($keyword != '')
    {
        $where[] = '(u.login_id LIKE ? OR u.name LIKE ?)';
        $like = '%' . addcslashes(u_substr($keyword, 30), '%_\\') . '%';
        array_push($params, $like, $like);
    }
    $sql = 'SELECT u.*, (SELECT COUNT(*) FROM items i WHERE i.finder_id = u.id) AS found_count,
                        (SELECT COUNT(*) FROM claims c WHERE c.claimant_id = u.id) AS claim_count
              FROM users u';
    if (count($where) > 0)
    {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY FIELD(u.role, \'admin\', \'staff\', \'student\'), u.login_id';
    $rows = db_fetch_all($sql, $params);

    html_header('ユーザ管理');
    echo "<h1>ユーザ管理</h1>\n";
    $token = token_field();
    $ropt = select_options(ROLES, $role, 'すべての役割');
    $kw = h($keyword);
    echo <<<EOT
<form method="post" action="index.php" class="filter">
    $token
    <label>役割<select name="f_role">$ropt</select></label>
    <label>ユーザID / 氏名<input type="text" name="f_keyword" value="$kw" maxlength="30"></label>
    <button name="transition" value="t_user_list">絞り込む</button>
    <button class="primary" name="transition" value="t_user_new">ユーザを追加</button>
</form>

EOT;
    echo '<section class="card"><p>' . count($rows) . " 人</p>\n";
    echo "<table><tr><th>ユーザID</th><th>氏名</th><th>役割</th><th>届けた数</th><th>照会数</th><th>登録日</th><th>操作</th></tr>\n";
    foreach ($rows as $r)
    {
        $btn = button_form('t_user_edit', '変更', array('user_id' => $r['id']), 'small');
        if ((int)$r['id'] != (int)$me['id'])
        {
            $btn .= button_form('t_user_delete', '削除', array('user_id' => $r['id']), 'small danger');
        }
        echo '<tr><td>' . h($r['login_id']) . ((int)$r['id'] == (int)$me['id'] ? ' <small>(あなた)</small>' : '') . '</td><td>' . h($r['name'])
           . '</td><td><span class="badge badge-role-' . h($r['role']) . '">' . h(label_of(ROLES, $r['role'])) . '</span></td><td>'
           . (int)$r['found_count'] . '</td><td>' . (int)$r['claim_count'] . '</td><td>' . h(fmt_date(substr($r['created_at'], 0, 10)))
           . '</td><td class="btns">' . $btn . "</td></tr>\n";
    }
    echo "</table></section>\n";
    html_footer();
}

// page_user_input : ユーザの追加・変更画面
function page_user_input($user, $errors = array())
{
    $is_new = ($user['id'] == 0);
    $title = $is_new ? 'ユーザの追加' : 'ユーザの変更';
    html_header($title);
    echo '<section class="card narrow">' . "\n";
    echo '<h1>' . $title . "</h1>\n";
    show_errors($errors);
    $token = token_field();
    $id = (int)$user['id'];
    $lid = h($user['login_id']);
    $name = h($user['name']);
    $ropt = select_options(ROLES, $user['role']);
    $preq = $is_new ? ' <em>必須</em>' : '';
    $req = $is_new ? ' required' : '';
    $pnote = $is_new ? '8〜64文字。英字と数字を両方含めてください。' : '変更するときだけ入力してください (8〜64文字、英字と数字を含む)。';
    echo <<<EOT
<form method="post" action="index.php">
    $token
    <input type="hidden" name="user_id" value="$id">
    <label>ユーザID <em>必須</em><input type="text" name="login_id" value="$lid" maxlength="20" required pattern="[A-Za-z0-9_]{3,20}">
        <small>半角英数字とアンダーバー (_) で3〜20文字。学生は学籍番号にしてください。</small></label>
    <label>氏名 <em>必須</em><input type="text" name="name" value="$name" maxlength="30" required></label>
    <label>役割 <em>必須</em><select name="role">$ropt</select></label>
    <label>パスワード$preq<input type="password" name="password" maxlength="64" autocomplete="new-password"$req>
        <small>$pnote</small></label>
    <label>パスワード (確認)$preq<input type="password" name="password2" maxlength="64" autocomplete="new-password"$req></label>
    <div class="actions">
        <button class="primary" name="transition" value="t_user_save">保存する</button>
        <button name="transition" value="t_user_list" formnovalidate>やめる</button>
    </div>
</form>
</section>

EOT;
    html_footer();
}

// page_user_delete : ユーザ削除の確認画面
function page_user_delete($user)
{
    $pending = db_fetch_value('SELECT COUNT(*) FROM claims WHERE claimant_id = ? AND status = \'pending\'', array((int)$user['id']));
    html_header('ユーザの削除');
    echo '<section class="card narrow">' . "\n";
    echo "<h1>ユーザの削除</h1>\n";
    echo "<table class=\"detail\">\n";
    echo '<tr><th>ユーザID</th><td>' . h($user['login_id']) . "</td></tr>\n";
    echo '<tr><th>氏名</th><td>' . h($user['name']) . "</td></tr>\n";
    echo '<tr><th>役割</th><td>' . h(label_of(ROLES, $user['role'])) . "</td></tr>\n";
    echo "</table>\n";
    echo '<p>このユーザを削除すると、ログインできなくなります。<b>元に戻せません。</b></p>' . "\n";
    if ($pending > 0)
    {
        echo '<p class="note">このユーザの審査待ちの照会申請 ' . (int)$pending . ' 件は「取り消し」になります。</p>' . "\n";
    }
    echo '<p class="note">このユーザが届けた拾得物や審査の記録は残り、「(削除済みユーザ)」と表示されます。</p>' . "\n";
    echo '<form method="post" action="index.php" class="actions">' . token_field() . hidden_fields(array('user_id' => $user['id']))
       . '<button class="danger" name="transition" value="t_user_delete_do">削除する</button>'
       . '<button name="transition" value="t_user_list">やめる</button>'
       . "</form>\n</section>\n";
    html_footer();
}

// page_location_list : 場所の一覧と追加フォーム
function page_location_list($errors = array(), $new = null)
{
    if ($new === null)
    {
        $new = array('building' => '', 'name' => '');
    }
    $rows = db_fetch_all('SELECT l.*, (SELECT COUNT(*) FROM items i WHERE i.location_id = l.id) AS used
                            FROM locations l ORDER BY l.building, l.name');
    html_header('場所の管理');
    echo "<h1>場所の管理</h1>\n";
    echo '<p class="lead">拾得物の登録や検索で選ぶ場所の一覧です。同じ建物の場所は、検索の一致度で「同じ建物」として部分点が付きます。</p>' . "\n";
    show_errors($errors);
    $token = token_field();
    $b = h($new['building']);
    $n = h($new['name']);
    echo <<<EOT
<form method="post" action="index.php" class="filter">
    $token
    <label>建物<input type="text" name="building" value="$b" maxlength="20" placeholder="例: 2号館" required></label>
    <label>場所の名前<input type="text" name="name" value="$n" maxlength="30" placeholder="例: 201教室" required></label>
    <button class="primary" name="transition" value="t_location_add">追加する</button>
</form>

EOT;
    echo '<section class="card"><table><tr><th>建物</th><th>場所の名前</th><th>登録された拾得物</th><th>操作</th></tr>' . "\n";
    foreach ($rows as $r)
    {
        $btn = button_form('t_location_edit', '変更', array('location_id' => $r['id']), 'small');
        if ((int)$r['used'] == 0)
        {
            $btn .= button_form('t_location_delete', '削除', array('location_id' => $r['id']), 'small danger');
        }
        echo '<tr><td>' . h($r['building']) . '</td><td>' . h($r['name']) . '</td><td>' . (int)$r['used'] . ' 件</td><td class="btns">'
           . $btn . "</td></tr>\n";
    }
    echo "</table></section>\n";
    html_footer();
}

// page_location_input : 場所の変更画面
function page_location_input($loc, $errors = array())
{
    html_header('場所の変更');
    echo '<section class="card narrow">' . "\n";
    echo "<h1>場所の変更</h1>\n";
    show_errors($errors);
    $token = token_field();
    $id = (int)$loc['id'];
    $b = h($loc['building']);
    $n = h($loc['name']);
    echo <<<EOT
<form method="post" action="index.php">
    $token
    <input type="hidden" name="location_id" value="$id">
    <label>建物 <em>必須</em><input type="text" name="building" value="$b" maxlength="20" required></label>
    <label>場所の名前 <em>必須</em><input type="text" name="name" value="$n" maxlength="30" required></label>
    <div class="actions">
        <button class="primary" name="transition" value="t_location_save">保存する</button>
        <button name="transition" value="t_location_list" formnovalidate>やめる</button>
    </div>
</form>
</section>

EOT;
    html_footer();
}

// page_stats : 統計
function page_stats()
{
    html_header('統計');
    echo "<h1>統計</h1>\n";

    $total = (int)db_fetch_value('SELECT COUNT(*) FROM items');
    $by_status = array();
    foreach (db_fetch_all('SELECT status, COUNT(*) AS n FROM items GROUP BY status') as $r)
    {
        $by_status[$r['status']] = (int)$r['n'];
    }
    $returned = $by_status['returned'] ?? 0;
    $rate = $total > 0 ? round($returned * 100 / $total, 1) : 0;
    $avg_days = db_fetch_value('SELECT AVG(DATEDIFF(returned_at, found_date)) FROM items WHERE status = \'returned\'');
    $claims = array();
    foreach (db_fetch_all('SELECT status, COUNT(*) AS n FROM claims GROUP BY status') as $r)
    {
        $claims[$r['status']] = (int)$r['n'];
    }
    $decided = ($claims['approved'] ?? 0) + ($claims['rejected'] ?? 0);
    $approve_rate = $decided > 0 ? round(($claims['approved'] ?? 0) * 100 / $decided, 1) : 0;

    echo '<div class="tiles">' . "\n";
    echo '  <div class="tile"><span class="num">' . $total . '</span><span>登録された拾得物</span></div>' . "\n";
    echo '  <div class="tile"><span class="num">' . $rate . '<small>%</small></span><span>持ち主に返却できた割合</span></div>' . "\n";
    echo '  <div class="tile"><span class="num">' . ($avg_days === null ? '-' : round((float)$avg_days, 1)) . '<small>日</small></span><span>拾得から返却までの平均</span></div>' . "\n";
    echo '  <div class="tile"><span class="num">' . $approve_rate . '<small>%</small></span><span>照会の承認率</span></div>' . "\n";
    echo "</div>\n";

    echo '<div class="cols">' . "\n";
    // 状態別
    echo '<section class="card"><h2>状態別の件数</h2><table>' . "\n";
    foreach (ITEM_STATUS as $k => $v)
    {
        $n = $by_status[$k] ?? 0;
        echo '<tr><td>' . status_badge($k, ITEM_STATUS) . '</td><td class="num">' . $n . ' 件</td><td class="barcell">' . bar($n, $total) . "</td></tr>\n";
    }
    echo "</table></section>\n";

    // 照会の状態別
    $ctotal = array_sum($claims);
    echo '<section class="card"><h2>照会申請の件数</h2><table>' . "\n";
    foreach (CLAIM_STATUS as $k => $v)
    {
        $n = $claims[$k] ?? 0;
        echo '<tr><td>' . status_badge($k, CLAIM_STATUS) . '</td><td class="num">' . $n . ' 件</td><td class="barcell">' . bar($n, $ctotal) . "</td></tr>\n";
    }
    echo "</table></section>\n</div>\n";

    // 品目別
    $rows = db_fetch_all('SELECT category, COUNT(*) AS n, SUM(status = \'returned\') AS r FROM items GROUP BY category ORDER BY n DESC');
    $max = 0;
    foreach ($rows as $r) { $max = max($max, (int)$r['n']); }
    echo '<section class="card"><h2>品目別 (拾得件数と返却率)</h2><table><tr><th>品目</th><th>拾得</th><th></th><th>返却</th><th>返却率</th></tr>' . "\n";
    foreach ($rows as $r)
    {
        $n = (int)$r['n'];
        $rr = (int)$r['r'];
        echo '<tr><td>' . h($r['category']) . '</td><td class="num">' . $n . '</td><td class="barcell">' . bar($n, $max) . '</td><td class="num">' . $rr
           . '</td><td class="num">' . ($n > 0 ? round($rr * 100 / $n) : 0) . "%</td></tr>\n";
    }
    echo "</table></section>\n";

    echo '<div class="cols">' . "\n";
    // 場所別 (上位8)
    $rows = db_fetch_all('SELECT l.building, l.name, COUNT(*) AS n FROM items i JOIN locations l ON i.location_id = l.id
                           GROUP BY l.id, l.building, l.name ORDER BY n DESC, l.building LIMIT 8');
    $max = 0;
    foreach ($rows as $r) { $max = max($max, (int)$r['n']); }
    echo '<section class="card"><h2>拾得が多い場所</h2><table>' . "\n";
    foreach ($rows as $r)
    {
        echo '<tr><td>' . h($r['building'] . ' / ' . $r['name']) . '</td><td class="num">' . (int)$r['n'] . ' 件</td><td class="barcell">'
           . bar((int)$r['n'], $max) . "</td></tr>\n";
    }
    echo "</table></section>\n";

    // 月別 (直近6か月)
    echo '<section class="card"><h2>月別の拾得・返却 (直近6か月)</h2><table><tr><th>月</th><th>拾得</th><th>返却</th></tr>' . "\n";
    for ($k = 5; $k >= 0; $k--)
    {
        $first = date('Y-m-01', strtotime("first day of -$k month"));
        $next = date('Y-m-01', strtotime($first . ' +1 month'));
        $f = db_fetch_value('SELECT COUNT(*) FROM items WHERE found_date >= ? AND found_date < ?', array($first, $next));
        $r = db_fetch_value('SELECT COUNT(*) FROM items WHERE returned_at >= ? AND returned_at < ?', array($first, $next));
        echo '<tr><td>' . date('Y年n月', strtotime($first)) . '</td><td class="num">' . (int)$f . '</td><td class="num">' . (int)$r . "</td></tr>\n";
    }
    echo "</table></section>\n</div>\n";
    html_footer();
}

// 棒グラフの1本分の HTML (割合を CSS の幅で表す)
function bar($n, $max)
{
    $w = $max > 0 ? round($n * 100 / $max) : 0;
    return '<div class="hbar"><div style="width:' . $w . '%"></div></div>';
}
