<?php
// ============================================================
// 窓口スタッフの画面: ホーム、照会の審査、拾得物の管理、期限切れの処分
//   (管理者もこれらの機能を使える)
// ============================================================

// ---------- 遷移の処理 ----------

// t_claim_review : 照会の審査画面へ
function trans_claim_review()
{
    $claim = find_claim(post_int('claim_id'));
    if ($claim === null)
    {
        redirect_to('claim_list', 'その照会申請は見つかりません。');
    }
    page_claim_review($claim);
}

// t_claim_approve : 承認 (本人と確認して返却した)
//   1. この申請を「承認」にする  2. 拾得物を「返却済」にする
//   3. 同じ拾得物へのほかの審査待ちの申請を「却下」にする
//   をトランザクションでまとめて行う
function trans_claim_approve()
{
    $u = current_user();
    $claim = find_claim(post_int('claim_id'));
    $comment = post('staff_comment');
    $errors = array();
    check_length($comment, 0, 300, '申請者への連絡', $errors);
    if ($claim === null || $claim['status'] != 'pending')
    {
        redirect_to('claim_list', 'その照会申請はすでに審査済みです。');
    }
    if (count($errors) > 0)
    {
        page_claim_review($claim, $errors, $comment);
        return;
    }

    db_begin();
    // ほかのスタッフが同時に審査した場合に備え、「審査待ち」のときだけ更新する
    db_execute('UPDATE claims SET status = \'approved\', staff_comment = ?, reviewed_by = ?, reviewed_at = NOW()
                 WHERE id = ? AND status = \'pending\'',
               array($comment, (int)$u['id'], (int)$claim['id']));
    if (db_affected() != 1)
    {
        db_rollback_if_needed();
        redirect_to('claim_list', 'その照会申請はすでに審査済みです。');
    }
    db_execute('UPDATE items SET status = \'returned\', returned_to = ?, returned_at = NOW(), updated_at = NOW()
                 WHERE id = ?',
               array((int)$claim['claimant_id'], (int)$claim['item_id']));
    db_execute('UPDATE claims SET status = \'rejected\', staff_comment = ?, reviewed_by = ?, reviewed_at = NOW()
                 WHERE item_id = ? AND status = \'pending\'',
               array('この拾得物は、本人確認の結果ほかの方に返却されました。', (int)$u['id'], (int)$claim['item_id']));
    $others = db_affected();
    db_commit();

    $msg = "照会 No.{$claim['id']} を承認し、拾得物 No.{$claim['item_id']} を返却済みにしました。";
    if ($others > 0)
    {
        $msg .= " 同じ拾得物へのほかの申請 {$others} 件は自動的に却下しました。";
    }
    redirect_to('claim_list', $msg);
}

// t_claim_reject : 却下 (理由の入力が必須)
function trans_claim_reject()
{
    $u = current_user();
    $claim = find_claim(post_int('claim_id'));
    $comment = post('staff_comment');
    if ($claim === null || $claim['status'] != 'pending')
    {
        redirect_to('claim_list', 'その照会申請はすでに審査済みです。');
    }
    $errors = array();
    check_length($comment, 1, 300, '却下の理由 (申請者への連絡)', $errors);
    if (count($errors) > 0)
    {
        page_claim_review($claim, $errors, $comment);
        return;
    }
    db_begin();
    db_execute('UPDATE claims SET status = \'rejected\', staff_comment = ?, reviewed_by = ?, reviewed_at = NOW()
                 WHERE id = ? AND status = \'pending\'',
               array($comment, (int)$u['id'], (int)$claim['id']));
    if (db_affected() != 1)
    {
        db_rollback_if_needed();
        redirect_to('claim_list', 'その照会申請はすでに審査済みです。');
    }
    refresh_item_status((int)$claim['item_id']);
    db_commit();
    redirect_to('claim_list', "照会 No.{$claim['id']} を却下しました。");
}

// t_item_list : 拾得物の管理一覧 (絞り込み条件付き)
function trans_item_list()
{
    page_item_list(array(
        'view'     => post('view', 'active'),
        'category' => post('f_category'),
        'keyword'  => post('f_keyword'),
    ));
}

// t_item_dispose : 処分の確認画面へ
function trans_item_dispose()
{
    $item = find_item(post_int('item_id'));
    if (!can_dispose_item($item))
    {
        redirect_to('item_list', 'その拾得物は処分できません (保管期限を過ぎた「保管中」の物だけ処分できます)。');
    }
    page_item_dispose($item);
}

// t_item_dispose_do : 処分する
function trans_item_dispose_do()
{
    $item = find_item(post_int('item_id'));
    if (!can_dispose_item($item))
    {
        redirect_to('item_list', 'その拾得物は処分できません。');
    }
    db_execute('UPDATE items SET status = \'disposed\', updated_at = NOW() WHERE id = ? AND status = \'stored\'',
               array((int)$item['id']));
    redirect_to('item_list', "拾得物 No.{$item['id']} を処分済みにしました。");
}

// ---------- 補助 ----------

function find_claim($id)
{
    return db_fetch_one(
        'SELECT c.*, u.name AS claimant_name, u.login_id AS claimant_login, ll.name AS lost_location_name,
                ll.building AS lost_building, r.name AS reviewer_name
           FROM claims c
           LEFT JOIN users u ON c.claimant_id = u.id
           LEFT JOIN locations ll ON c.lost_location_id = ll.id
           LEFT JOIN users r ON c.reviewed_by = r.id
          WHERE c.id = ?',
        array($id));
}

// 処分できるのは「保管中」(審査待ちの照会がない) で、保管期限を過ぎた物
function can_dispose_item($item)
{
    return $item !== null && $item['status'] == 'stored' && is_expired($item['found_date']);
}

// ---------- 画面 ----------

// page_staff_home : 窓口スタッフ・管理者のホーム画面
function page_staff_home()
{
    $u = current_user();
    html_header('ホーム');
    echo '<h1>' . h($u['name']) . ' さん (' . h(label_of(ROLES, $u['role'])) . ")</h1>\n";

    $pending = db_fetch_value('SELECT COUNT(*) FROM claims WHERE status = \'pending\'');
    $stored = db_fetch_value('SELECT COUNT(*) FROM items WHERE status IN (\'stored\', \'claimed\')');
    $expired = db_fetch_value('SELECT COUNT(*) FROM items WHERE status = \'stored\' AND found_date < ?',
                              array(date('Y-m-d', strtotime('-' . KEEP_DAYS . ' days'))));
    $returned = db_fetch_value('SELECT COUNT(*) FROM items WHERE status = \'returned\' AND returned_at >= ?',
                               array(date('Y-m-01')));
    echo '<div class="tiles">' . "\n";
    echo '  <div class="tile' . ($pending > 0 ? ' alert' : '') . '"><span class="num">' . (int)$pending . '</span><span>審査待ちの照会</span></div>' . "\n";
    echo '  <div class="tile"><span class="num">' . (int)$stored . '</span><span>保管中の拾得物</span></div>' . "\n";
    echo '  <div class="tile' . ($expired > 0 ? ' warn' : '') . '"><span class="num">' . (int)$expired . '</span><span>保管期限切れ</span></div>' . "\n";
    echo '  <div class="tile"><span class="num">' . (int)$returned . '</span><span>今月の返却</span></div>' . "\n";
    echo "</div>\n";

    $rows = db_fetch_all(
        'SELECT c.id, c.created_at, i.category, i.color, u.name AS claimant_name
           FROM claims c JOIN items i ON c.item_id = i.id LEFT JOIN users u ON c.claimant_id = u.id
          WHERE c.status = \'pending\' ORDER BY c.created_at ASC, c.id ASC LIMIT 5');
    echo '<section class="card"><h2>審査待ちの照会 (古い順)</h2>' . "\n";
    if (count($rows) == 0)
    {
        echo "<p>審査待ちの照会はありません。</p>\n";
    }
    else
    {
        echo "<table><tr><th>申請日時</th><th>申請者</th><th>拾得物</th><th></th></tr>\n";
        foreach ($rows as $r)
        {
            echo '<tr><td>' . h(fmt_datetime($r['created_at'])) . '</td><td>' . h($r['claimant_name'] ?? '(削除済みユーザ)')
               . '</td><td>' . h($r['category'] . '（' . $r['color'] . '）') . '</td><td>'
               . button_form('t_claim_review', '審査する', array('claim_id' => $r['id']), 'small primary') . "</td></tr>\n";
        }
        echo "</table>\n";
    }
    echo '<div class="actions">' . button_form('t_claim_list', '照会の一覧へ') . button_form('t_item_list', '拾得物の管理へ')
       . button_form('t_item_new', '拾得物を登録する', array(), 'primary') . "</div>\n";
    echo "</section>\n";
    html_footer();
}

// page_claim_list : 照会申請の一覧 (審査待ち / 審査済み)
function page_claim_list()
{
    $view = post('view', 'pending');
    if (!in_array($view, array('pending', 'done'), true))
    {
        $view = 'pending';
    }
    html_header('照会の審査');
    echo "<h1>照会の審査</h1>\n";
    echo '<div class="tabs">'
       . button_form('t_claim_list', '審査待ち', array('view' => 'pending'), $view == 'pending' ? 'tab on' : 'tab')
       . button_form('t_claim_list', '審査済み (最近50件)', array('view' => 'done'), $view == 'done' ? 'tab on' : 'tab')
       . "</div>\n";

    if ($view == 'pending')
    {
        $rows = db_fetch_all(
            'SELECT c.*, i.category, i.color, i.found_date, u.name AS claimant_name,
                    (SELECT COUNT(*) FROM claims c2 WHERE c2.item_id = c.item_id AND c2.status = \'pending\') AS rivals
               FROM claims c JOIN items i ON c.item_id = i.id LEFT JOIN users u ON c.claimant_id = u.id
              WHERE c.status = \'pending\' ORDER BY c.created_at ASC, c.id ASC');
    }
    else
    {
        $rows = db_fetch_all(
            'SELECT c.*, i.category, i.color, i.found_date, u.name AS claimant_name, 0 AS rivals
               FROM claims c JOIN items i ON c.item_id = i.id LEFT JOIN users u ON c.claimant_id = u.id
              WHERE c.status <> \'pending\' ORDER BY COALESCE(c.reviewed_at, c.created_at) DESC, c.id DESC LIMIT 50');
    }
    echo '<section class="card">' . "\n";
    if (count($rows) == 0)
    {
        echo '<p>' . ($view == 'pending' ? '審査待ちの照会はありません。' : '審査済みの照会はありません。') . "</p>\n";
    }
    else
    {
        echo "<table><tr><th>照会</th><th>申請日時</th><th>申請者</th><th>拾得物</th><th>状態</th><th></th></tr>\n";
        foreach ($rows as $r)
        {
            $rival = ((int)$r['rivals'] > 1) ? ' <span class="badge badge-warn">申請 ' . (int)$r['rivals'] . ' 件</span>' : '';
            echo '<tr><td>No.' . (int)$r['id'] . '</td><td>' . h(fmt_datetime($r['created_at'])) . '</td><td>'
               . h($r['claimant_name'] ?? '(削除済みユーザ)') . '</td><td>No.' . (int)$r['item_id'] . ' '
               . h($r['category'] . '（' . $r['color'] . '）') . $rival . '</td><td>' . status_badge($r['status'], CLAIM_STATUS)
               . '</td><td>' . button_form('t_claim_review', $r['status'] == 'pending' ? '審査する' : '詳細',
                                           array('claim_id' => $r['id']), 'small' . ($r['status'] == 'pending' ? ' primary' : ''))
               . "</td></tr>\n";
        }
        echo "</table>\n";
    }
    echo "</section>\n";
    html_footer();
}

// page_claim_review : 照会の審査画面 (拾得時の記録と申請内容を並べて比べる)
function page_claim_review($claim, $errors = array(), $comment = '')
{
    $item = find_item((int)$claim['item_id']);
    $finder = db_fetch_value('SELECT name FROM users WHERE id = ?', array((int)$item['finder_id']));
    html_header('照会の審査');
    echo '<h1>照会 No.' . (int)$claim['id'] . ' の審査 ' . status_badge($claim['status'], CLAIM_STATUS) . "</h1>\n";
    show_errors($errors);

    echo '<div class="compare">' . "\n";
    echo '<section class="card"><h2>拾得時の記録 (No.' . (int)$item['id'] . ')</h2><table class="detail">' . "\n";
    echo '<tr><th>品目・色</th><td>' . h($item['category'] . '（' . $item['color'] . '）') . ' ' . status_badge($item['status'], ITEM_STATUS) . "</td></tr>\n";
    echo '<tr><th>拾った場所</th><td>' . h($item['building'] . ' / ' . $item['location_name']) . "</td></tr>\n";
    echo '<tr><th>拾った日</th><td>' . h(fmt_date($item['found_date'])) . "</td></tr>\n";
    echo '<tr><th>見た目の特徴</th><td>' . nl2br(h($item['features'])) . "</td></tr>\n";
    echo '<tr class="secret"><th>本人確認用のメモ</th><td>' . ($item['secret_note'] == '' ? '(なし)' : nl2br(h($item['secret_note']))) . "</td></tr>\n";
    echo '<tr><th>届けた人</th><td>' . h($finder ?? '(削除済みユーザ)') . "</td></tr>\n";
    echo '<tr><th>保管場所</th><td>' . h($item['storage']) . "</td></tr>\n";
    echo "</table></section>\n";

    echo '<section class="card"><h2>申請の内容</h2><table class="detail">' . "\n";
    echo '<tr><th>申請者</th><td>' . h(($claim['claimant_name'] ?? '(削除済みユーザ)') . ' (' . ($claim['claimant_login'] ?? '-') . ')') . "</td></tr>\n";
    echo '<tr><th>申請日時</th><td>' . h(fmt_datetime($claim['created_at'])) . "</td></tr>\n";
    echo '<tr><th>落とした日</th><td>' . h(fmt_date($claim['lost_date'])) . "</td></tr>\n";
    $lost = $claim['lost_location_id'] ? $claim['lost_building'] . ' / ' . $claim['lost_location_name'] : '分からない';
    echo '<tr><th>落とした場所</th><td>' . h($lost) . "</td></tr>\n";
    echo '<tr class="secret"><th>本人確認のための情報</th><td>' . nl2br(h($claim['description'])) . "</td></tr>\n";
    if ($claim['status'] != 'pending')
    {
        echo '<tr><th>審査</th><td>' . h(fmt_datetime($claim['reviewed_at']) . ' ' . ($claim['reviewer_name'] ?? '')) . "</td></tr>\n";
        echo '<tr><th>申請者への連絡</th><td>' . nl2br(h($claim['staff_comment'])) . "</td></tr>\n";
    }
    echo "</table></section>\n</div>\n";

    if ($claim['status'] == 'pending')
    {
        $others = db_fetch_value('SELECT COUNT(*) FROM claims WHERE item_id = ? AND status = \'pending\' AND id <> ?',
                                 array((int)$item['id'], (int)$claim['id']));
        echo '<section class="card">' . "\n";
        if ($others > 0)
        {
            echo '<p class="note">この拾得物には、ほかに審査待ちの申請が ' . (int)$others . ' 件あります。承認すると、それらは自動的に却下されます。</p>' . "\n";
        }
        echo '<p>窓口で申請者の学生証を確認し、「本人確認のための情報」が拾得時の記録と合っていれば、物を渡して「承認」してください。</p>' . "\n";
        echo '<form method="post" action="index.php">' . token_field() . hidden_fields(array('claim_id' => $claim['id']))
           . '<label>申請者への連絡 (却下するときは必須)<textarea name="staff_comment" rows="3" maxlength="300">' . h($comment) . '</textarea></label>'
           . '<div class="actions"><button class="primary" name="transition" value="t_claim_approve">承認して返却済みにする</button>'
           . '<button class="danger" name="transition" value="t_claim_reject">却下する</button>'
           . '<button name="transition" value="t_claim_list">一覧に戻る</button></div></form>' . "\n";
        echo "</section>\n";
    }
    else
    {
        echo '<div class="actions">' . button_form('t_claim_list', '一覧に戻る', array('view' => 'done')) . "</div>\n";
    }
    html_footer();
}

// page_item_list : 拾得物の管理一覧
function page_item_list($f)
{
    $views = array('active' => '保管中・照会中', 'expired' => '期限切れ (未処分)', 'returned' => '返却済', 'disposed' => '処分済', 'all' => 'すべて');
    if (!array_key_exists($f['view'], $views))
    {
        $f['view'] = 'active';
    }
    $where = array();
    $params = array();
    if ($f['view'] == 'active')       { $where[] = 'i.status IN (\'stored\', \'claimed\')'; }
    elseif ($f['view'] == 'expired')  { $where[] = 'i.status = \'stored\' AND i.found_date < ?'; $params[] = date('Y-m-d', strtotime('-' . KEEP_DAYS . ' days')); }
    elseif ($f['view'] == 'returned') { $where[] = 'i.status = \'returned\''; }
    elseif ($f['view'] == 'disposed') { $where[] = 'i.status = \'disposed\''; }
    if (in_array($f['category'], CATEGORIES, true))
    {
        $where[] = 'i.category = ?';
        $params[] = $f['category'];
    }
    if ($f['keyword'] != '')
    {
        $kw = u_substr($f['keyword'], 30);
        if (preg_match('/^(No\.?)?([0-9]+)$/i', $kw, $m))
        {
            $where[] = 'i.id = ?';
            $params[] = (int)$m[2];
        }
        else
        {
            $where[] = '(i.features LIKE ? OR i.secret_note LIKE ? OR i.storage LIKE ?)';
            $like = '%' . addcslashes($kw, '%_\\') . '%';
            array_push($params, $like, $like, $like);
        }
    }
    $sql = 'SELECT i.*, l.name AS location_name, l.building,
                   (SELECT COUNT(*) FROM claims c WHERE c.item_id = i.id) AS claim_count
              FROM items i JOIN locations l ON i.location_id = l.id';
    if (count($where) > 0)
    {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY i.found_date DESC, i.id DESC LIMIT 200';
    $rows = db_fetch_all($sql, $params);

    html_header('拾得物の管理');
    echo "<h1>拾得物の管理</h1>\n";
    $token = token_field();
    $vopt = select_options($views, $f['view']);
    $copt = select_options(CATEGORIES, $f['category'], 'すべての品目');
    $kw = h($f['keyword']);
    echo <<<EOT
<form method="post" action="index.php" class="filter">
    $token
    <label>表示<select name="view">$vopt</select></label>
    <label>品目<select name="f_category">$copt</select></label>
    <label>キーワード / 番号<input type="text" name="f_keyword" value="$kw" maxlength="30" placeholder="特徴・メモ・保管場所、No.12"></label>
    <button name="transition" value="t_item_list">絞り込む</button>
</form>

EOT;
    echo '<section class="card">' . "\n";
    echo '<p>' . count($rows) . " 件" . (count($rows) == 200 ? ' (最大200件まで表示)' : '') . "</p>\n";
    if (count($rows) > 0)
    {
        echo "<table class=\"list\"><tr><th>番号</th><th>拾得日</th><th>品目・色</th><th>拾った場所</th><th>保管場所</th><th>保管期限</th><th>状態</th><th>操作</th></tr>\n";
        foreach ($rows as $r)
        {
            $exp = expire_date($r['found_date']);
            $expired = in_array($r['status'], array('stored', 'claimed'), true) && is_expired($r['found_date']);
            $btn = '';
            if (can_edit_item($r))
            {
                $btn .= button_form('t_item_edit', '編集', array('item_id' => $r['id']), 'small');
            }
            if ($r['status'] == 'stored' && (int)$r['claim_count'] == 0)
            {
                $btn .= button_form('t_item_delete', '削除', array('item_id' => $r['id']), 'small danger');
            }
            if (can_dispose_item($r))
            {
                $btn .= button_form('t_item_dispose', '処分', array('item_id' => $r['id']), 'small warn');
            }
            echo '<tr' . ($expired ? ' class="expired"' : '') . '><td>No.' . (int)$r['id'] . '</td><td>' . h(fmt_date($r['found_date']))
               . '</td><td>' . h($r['category'] . '（' . $r['color'] . '）') . '<br><small>' . h(u_cut($r['features'], 20))
               . '</small></td><td>' . h($r['building'] . ' / ' . $r['location_name']) . '</td><td>' . h($r['storage'])
               . '</td><td>' . h(fmt_date($exp)) . ($expired ? ' <span class="badge badge-warn">期限切れ</span>' : '')
               . '</td><td>' . status_badge($r['status'], ITEM_STATUS) . '</td><td class="btns">' . $btn . "</td></tr>\n";
        }
        echo "</table>\n";
    }
    echo "</section>\n";
    html_footer();
}

// page_item_dispose : 処分の確認画面
function page_item_dispose($item)
{
    html_header('拾得物の処分');
    echo '<section class="card narrow">' . "\n";
    echo "<h1>拾得物の処分</h1>\n";
    echo '<p>保管期限 (' . h(fmt_date(expire_date($item['found_date']))) . ') を過ぎた次の拾得物を「処分済」にします。</p>' . "\n";
    echo "<table class=\"detail\">\n";
    echo '<tr><th>拾得物番号</th><td>No.' . (int)$item['id'] . "</td></tr>\n";
    echo '<tr><th>品目・色</th><td>' . h($item['category'] . '（' . $item['color'] . '）') . "</td></tr>\n";
    echo '<tr><th>拾った場所・日</th><td>' . h($item['building'] . ' / ' . $item['location_name'] . '、' . fmt_date($item['found_date'])) . "</td></tr>\n";
    echo '<tr><th>見た目の特徴</th><td>' . nl2br(h($item['features'])) . "</td></tr>\n";
    echo '<tr><th>保管場所</th><td>' . h($item['storage']) . "</td></tr>\n";
    echo "</table>\n";
    echo '<form method="post" action="index.php" class="actions">' . token_field() . hidden_fields(array('item_id' => $item['id']))
       . '<button class="warn" name="transition" value="t_item_dispose_do">処分済みにする</button>'
       . '<button name="transition" value="t_item_list">やめる</button>'
       . "</form>\n</section>\n";
    html_footer();
}
