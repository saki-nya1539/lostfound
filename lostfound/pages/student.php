<?php
// ============================================================
// 学生の画面: ホーム、落とし物検索、拾得物詳細、照会申請、マイページ
// ============================================================

// ---------- 検索条件の受け渡し ----------
// 検索結果 → 詳細 → 照会申請 と進んでも「検索結果に戻る」ができるように、
// 検索条件を s_ で始まる hidden フィールドで引き継ぐ

function read_search_cond()
{
    $cond = array(
        'category'    => post('s_category'),
        'color'       => post('s_color'),
        'location_id' => post_int('s_location_id'),
        'lost_date'   => post('s_lost_date'),
        'keywords_raw'=> post('s_keywords'),
    );
    $cond['keywords'] = split_keywords($cond['keywords_raw']);
    $cond['building'] = '';
    if ($cond['location_id'] > 0)
    {
        $b = db_fetch_value('SELECT building FROM locations WHERE id = ?', array($cond['location_id']));
        $cond['building'] = ($b === null) ? '' : $b;
    }
    return $cond;
}

function search_hidden($cond)
{
    return hidden_fields(array(
        's_category'    => $cond['category'],
        's_color'       => $cond['color'],
        's_location_id' => $cond['location_id'],
        's_lost_date'   => $cond['lost_date'],
        's_keywords'    => $cond['keywords_raw'],
    ));
}

function validate_search_cond($cond)
{
    $errors = array();
    check_choice($cond['category'], CATEGORIES, '品目', $errors);
    if ($cond['color'] != '')
    {
        check_choice($cond['color'], COLORS, '色', $errors);
    }
    check_location($cond['location_id'], '落とした場所', $errors, true);
    check_past_date($cond['lost_date'], '落とした日', $errors);
    check_length($cond['keywords_raw'], 0, 50, 'キーワード', $errors);
    return $errors;
}

// ---------- 遷移の処理 ----------

// t_search_run : 検索ボタン (入力チェック → 結果 or 入力画面)
function trans_search_run()
{
    $cond = read_search_cond();
    $errors = validate_search_cond($cond);
    if (count($errors) > 0)
    {
        page_search($cond, $errors);
        return;
    }
    page_search_result($cond);
}

// t_search_back : 検索結果に戻る
function trans_search_back()
{
    $cond = read_search_cond();
    if (count(validate_search_cond($cond)) > 0)
    {
        page_search($cond);
        return;
    }
    page_search_result($cond);
}

// t_item_detail : 拾得物の詳細
function trans_item_detail()
{
    $item = find_item_for_student(post_int('item_id'));
    if ($item === null)
    {
        page_student_home('その拾得物は見つからないか、照会できる状態ではありません。');
        return;
    }
    page_item_detail($item, read_search_cond());
}

// t_claim_input : 照会申請の入力画面へ (初回) / t_claim_fix : 確認画面から修正
function trans_claim_input()
{
    $item = find_item_for_student(post_int('item_id'));
    $cond = read_search_cond();
    $reason = claim_blocked_reason($item);
    if ($reason != '')
    {
        page_student_home($reason);
        return;
    }
    $claim = read_claim_input();
    if (post('transition') == 't_claim_input')
    {
        // 初めて開いたときは、検索条件の日付と場所を初期値にする
        $claim['lost_date'] = $cond['lost_date'];
        $claim['lost_location_id'] = $cond['location_id'];
    }
    page_claim_input($item, $claim, $cond);
}

// t_claim_confirm : 確認画面へ (入力チェック → 確認 or 入力画面)
function trans_claim_confirm()
{
    $item = find_item_for_student(post_int('item_id'));
    $cond = read_search_cond();
    $reason = claim_blocked_reason($item);
    if ($reason != '')
    {
        page_student_home($reason);
        return;
    }
    $claim = read_claim_input();
    $errors = validate_claim($claim);
    if (count($errors) > 0)
    {
        page_claim_input($item, $claim, $cond, $errors);
        return;
    }
    page_claim_confirm($item, $claim, $cond);
}

// t_claim_submit : 申請する (照会を登録し、拾得物を「照会中」にする)
function trans_claim_submit()
{
    $u = current_user();
    $item = find_item_for_student(post_int('item_id'));
    $reason = claim_blocked_reason($item);
    if ($reason != '')
    {
        page_student_home($reason);
        return;
    }
    $claim = read_claim_input();
    $errors = validate_claim($claim);
    if (count($errors) > 0)
    {
        page_claim_input($item, $claim, read_search_cond(), $errors);
        return;
    }

    db_begin();
    db_execute('INSERT INTO claims (item_id, claimant_id, lost_date, lost_location_id, description, status, created_at)
                VALUES (?, ?, ?, ?, ?, \'pending\', NOW())',
               array((int)$item['id'], (int)$u['id'], $claim['lost_date'],
                     $claim['lost_location_id'] > 0 ? $claim['lost_location_id'] : null, $claim['description']));
    db_execute('UPDATE items SET status = \'claimed\', updated_at = NOW() WHERE id = ? AND status = \'stored\'',
               array((int)$item['id']));
    db_commit();

    redirect_to('mypage', '照会を申請しました。窓口スタッフの審査結果をマイページで確認してください。');
}

// t_claim_cancel : 自分の照会申請を取り消す
function trans_claim_cancel()
{
    $u = current_user();
    $claim = db_fetch_one('SELECT * FROM claims WHERE id = ? AND claimant_id = ?',
                          array(post_int('claim_id'), (int)$u['id']));
    if ($claim === null || $claim['status'] != 'pending')
    {
        redirect_to('mypage', 'その申請は取り消せません (すでに審査済みの可能性があります)。');
    }
    db_begin();
    db_execute('UPDATE claims SET status = \'cancelled\' WHERE id = ? AND status = \'pending\'', array((int)$claim['id']));
    refresh_item_status((int)$claim['item_id']);
    db_commit();
    redirect_to('mypage', '照会申請を取り消しました。');
}

// ---------- 照会申請の補助 ----------

function read_claim_input()
{
    return array(
        'lost_date'        => post('lost_date'),
        'lost_location_id' => post_int('lost_location_id'),
        'description'      => post('description'),
    );
}

function validate_claim($claim)
{
    $errors = array();
    check_past_date($claim['lost_date'], '落とした日', $errors);
    check_location($claim['lost_location_id'], '落とした場所', $errors, true);
    check_length($claim['description'], 10, 500, '本人確認のための情報', $errors);
    return $errors;
}

// 学生が見てよい拾得物 (保管中・照会中のもの) を取り出す
function find_item_for_student($id)
{
    return db_fetch_one(
        'SELECT i.*, l.name AS location_name, l.building
           FROM items i JOIN locations l ON i.location_id = l.id
          WHERE i.id = ? AND i.status IN (\'stored\', \'claimed\')',
        array($id));
}

// 照会申請ができない理由 (できるなら空文字)
function claim_blocked_reason($item)
{
    $u = current_user();
    if ($item === null)
    {
        return 'その拾得物は見つからないか、照会できる状態ではありません。';
    }
    if ((int)$item['finder_id'] == (int)$u['id'])
    {
        return '自分が届けた拾得物には照会を申請できません。';
    }
    $n = db_fetch_value('SELECT COUNT(*) FROM claims WHERE item_id = ? AND claimant_id = ? AND status = \'pending\'',
                        array((int)$item['id'], (int)$u['id']));
    if ($n > 0)
    {
        return 'この拾得物にはすでに照会を申請しています。審査結果をお待ちください。';
    }
    return '';
}

// 審査待ちの照会が残っているかどうかで、拾得物の状態を「保管中/照会中」に合わせる
function refresh_item_status($item_id)
{
    $n = db_fetch_value('SELECT COUNT(*) FROM claims WHERE item_id = ? AND status = \'pending\'', array($item_id));
    db_execute('UPDATE items SET status = ?, updated_at = NOW() WHERE id = ? AND status IN (\'stored\', \'claimed\')',
               array($n > 0 ? 'claimed' : 'stored', $item_id));
}

// ---------- 画面 ----------

// page_student_home : 学生のホーム画面
function page_student_home($notice = '')
{
    $u = current_user();
    html_header('ホーム');
    if ($notice != '')
    {
        echo '<p class="error-msg">' . h($notice) . "</p>\n";
    }
    $pending = db_fetch_value('SELECT COUNT(*) FROM claims WHERE claimant_id = ? AND status = \'pending\'', array((int)$u['id']));
    $returned = db_fetch_value('SELECT COUNT(*) FROM claims WHERE claimant_id = ? AND status = \'approved\'', array((int)$u['id']));
    $found = db_fetch_value('SELECT COUNT(*) FROM items WHERE finder_id = ?', array((int)$u['id']));

    echo '<h1>' . h($u['name']) . " さん、こんにちは</h1>\n";
    echo '<div class="tiles">' . "\n";
    echo '  <div class="tile"><span class="num">' . (int)$pending . '</span><span>審査待ちの照会</span></div>' . "\n";
    echo '  <div class="tile"><span class="num">' . (int)$returned . '</span><span>手元に戻った物</span></div>' . "\n";
    echo '  <div class="tile"><span class="num">' . (int)$found . '</span><span>届けた拾得物</span></div>' . "\n";
    echo "</div>\n";

    echo '<div class="cols">' . "\n";
    echo '<section class="card big-action"><h2>なくし物をしたら</h2>'
       . '<p>品目・色・場所・日付から、窓口に届いている物を一致度の高い順に探せます。</p>'
       . button_form('t_search', '落とし物を探す', array(), 'primary') . "</section>\n";
    echo '<section class="card big-action"><h2>落とし物を拾ったら</h2>'
       . '<p>拾った物の情報を登録して、学生支援センター窓口に届けてください。</p>'
       . button_form('t_item_new', '拾った物を届ける', array(), 'primary') . "</section>\n";
    echo "</div>\n";

    // 最近届いた拾得物 (5件)
    $rows = db_fetch_all(
        'SELECT i.id, i.category, i.color, i.found_date, l.name AS location_name, l.building
           FROM items i JOIN locations l ON i.location_id = l.id
          WHERE i.status IN (\'stored\', \'claimed\')
          ORDER BY i.found_date DESC, i.id DESC LIMIT 5');
    echo '<section class="card"><h2>最近届いた拾得物</h2>' . "\n";
    if (count($rows) == 0)
    {
        echo "<p>現在、保管中の拾得物はありません。</p>\n";
    }
    else
    {
        echo "<table><tr><th>拾得日</th><th>品目</th><th>色</th><th>拾った場所</th><th></th></tr>\n";
        foreach ($rows as $r)
        {
            $hidden = array('item_id' => $r['id'], 's_category' => $r['category'], 's_lost_date' => $r['found_date']);
            echo '<tr><td>' . h(fmt_date($r['found_date'])) . '</td><td>' . h($r['category']) . '</td><td>' . h($r['color'])
               . '</td><td>' . h($r['building'] . ' / ' . $r['location_name']) . '</td><td>'
               . button_form('t_item_detail', '詳細', $hidden, 'small') . "</td></tr>\n";
        }
        echo "</table>\n";
    }
    echo "</section>\n";
    html_footer();
}

// page_search : 落とし物の検索条件入力画面
function page_search($cond = null, $errors = array())
{
    if ($cond === null)
    {
        $cond = array('category' => '', 'color' => '', 'location_id' => 0,
                      'lost_date' => date('Y-m-d'), 'keywords_raw' => '');
    }
    html_header('落とし物を探す');
    echo '<section class="card narrow">' . "\n";
    echo "<h1>落とし物を探す</h1>\n";
    echo '<p class="lead">覚えている範囲で入力してください。条件の近い拾得物ほど上に表示されます。</p>' . "\n";
    show_errors($errors);
    $token = token_field();
    $cat = select_options(CATEGORIES, $cond['category'], '選んでください');
    $col = select_options(COLORS, $cond['color'], '分からない');
    $loc = select_options(location_options(), $cond['location_id'], '分からない');
    $date = h($cond['lost_date']);
    $today = date('Y-m-d');
    $kw = h($cond['keywords_raw']);
    echo <<<EOT
<form method="post" action="index.php">
    $token
    <label>品目 <em>必須</em><select name="s_category" required>$cat</select></label>
    <label>色<select name="s_color">$col</select></label>
    <label>落としたと思う場所<select name="s_location_id">$loc</select></label>
    <label>落としたと思う日 <em>必須</em><input type="date" name="s_lost_date" value="$date" max="$today" required></label>
    <label>キーワード<input type="text" name="s_keywords" value="$kw" maxlength="50" placeholder="例: キーホルダー 革">
        <small>特徴に含まれる言葉。空白で区切って複数指定できます。</small></label>
    <div class="actions">
        <button class="primary" name="transition" value="t_search_run">検索する</button>
    </div>
</form>
</section>

EOT;
    html_footer();
}

// page_search_result : 検索結果 (一致度の高い順)
function page_search_result($cond)
{
    $results = search_items($cond);
    html_header('検索結果');
    echo "<h1>検索結果</h1>\n";
    echo '<div class="cond">条件: ' . h($cond['category']);
    if ($cond['color'] != '') { echo ' / ' . h($cond['color']); }
    if ($cond['location_id'] > 0) { echo ' / ' . h(label_of(location_options(), $cond['location_id'])); }
    echo ' / ' . h(fmt_date($cond['lost_date'])) . ' ごろ';
    if ($cond['keywords_raw'] != '') { echo ' / 「' . h($cond['keywords_raw']) . '」'; }
    echo '<form method="post" action="index.php" class="inline">' . token_field() . search_hidden($cond)
       . '<button name="transition" value="t_search_edit" class="small">条件を変える</button></form></div>' . "\n";

    if (count($results) == 0)
    {
        echo '<section class="card"><p>条件に近い拾得物は見つかりませんでした。</p>'
           . '<p>拾得物は毎日届きます。日を改めて探すか、条件 (色・場所) を「分からない」にして探してみてください。</p></section>' . "\n";
        html_footer();
        return;
    }
    echo '<p>' . count($results) . " 件の候補が見つかりました。</p>\n";
    echo '<div class="results">' . "\n";
    foreach ($results as $r)
    {
        $score = (int)$r['score'];
        $level = $score >= 80 ? 'high' : ($score >= 55 ? 'mid' : 'low');
        echo '<article class="result">' . "\n";
        echo '  <div class="score score-' . $level . '"><span class="num">' . $score . '</span><span class="unit">%</span>'
           . '<div class="bar"><div style="width:' . $score . '%"></div></div><span class="cap">一致度</span></div>' . "\n";
        echo '  <div class="body">' . "\n";
        echo '    <h2>' . h($r['category']) . '（' . h($r['color']) . '） ' . status_badge($r['status'], ITEM_STATUS) . "</h2>\n";
        echo '    <p class="meta">' . h(fmt_date($r['found_date'])) . ' に ' . h($r['building'] . ' / ' . $r['location_name'])
           . " で拾得</p>\n";
        echo '    <p class="features">' . h(u_cut($r['features'], 60)) . "</p>\n";
        echo '    <p class="reasons">';
        foreach ($r['reasons'] as $reason)
        {
            echo '<span>' . h($reason) . '</span>';
        }
        echo "</p>\n";
        echo '  </div>' . "\n";
        echo '  <div class="go"><form method="post" action="index.php">' . token_field() . search_hidden($cond)
           . hidden_fields(array('item_id' => $r['id']))
           . '<button name="transition" value="t_item_detail" class="primary">詳細を見る</button></form></div>' . "\n";
        echo "</article>\n";
    }
    echo "</div>\n";
    html_footer();
}

// t_search_edit : 検索条件を変える (入力画面に条件を入れて戻る)
function trans_search_edit()
{
    page_search(read_search_cond());
}

// page_item_detail : 拾得物の詳細 (学生向け。本人確認用のメモは表示しない)
function page_item_detail($item, $cond)
{
    html_header('拾得物の詳細');
    $reason = claim_blocked_reason($item);
    echo '<section class="card narrow">' . "\n";
    echo '<h1>' . h($item['category']) . '（' . h($item['color']) . '） ' . status_badge($item['status'], ITEM_STATUS) . "</h1>\n";
    echo "<table class=\"detail\">\n";
    echo '<tr><th>拾得物番号</th><td>No.' . (int)$item['id'] . "</td></tr>\n";
    echo '<tr><th>拾得日</th><td>' . h(fmt_date($item['found_date'])) . "</td></tr>\n";
    echo '<tr><th>拾った場所</th><td>' . h($item['building'] . ' / ' . $item['location_name']) . "</td></tr>\n";
    echo '<tr><th>特徴</th><td>' . nl2br(h($item['features'])) . "</td></tr>\n";
    echo '<tr><th>保管場所</th><td>' . h($item['storage']) . "</td></tr>\n";
    echo '<tr><th>保管期限</th><td>' . h(fmt_date(expire_date($item['found_date']))) . "</td></tr>\n";
    echo "</table>\n";
    if ($item['status'] == 'claimed')
    {
        echo '<p class="note">この拾得物には、ほかの人からも照会が届いています。本人確認の結果、持ち主と認められた人に返却されます。</p>' . "\n";
    }
    echo '<form method="post" action="index.php" class="actions">' . token_field() . search_hidden($cond)
       . hidden_fields(array('item_id' => $item['id']));
    if ($reason == '')
    {
        echo '<button class="primary" name="transition" value="t_claim_input">自分の物かもしれない（照会を申請）</button>';
    }
    else
    {
        echo '<p class="note">' . h($reason) . '</p>';
    }
    if ($cond['category'] != '' && count(validate_search_cond($cond)) == 0)
    {
        echo '<button name="transition" value="t_search_back">検索結果に戻る</button>';
    }
    echo "</form>\n</section>\n";
    html_footer();
}

// page_claim_input : 照会申請の入力画面
function page_claim_input($item, $claim, $cond, $errors = array())
{
    html_header('照会の申請');
    echo '<section class="card narrow">' . "\n";
    echo "<h1>照会の申請</h1>\n";
    echo '<p class="lead">No.' . (int)$item['id'] . ' ' . h($item['category']) . '（' . h($item['color']) . '）、'
       . h(fmt_date($item['found_date'])) . ' ' . h($item['building'] . ' / ' . $item['location_name']) . " で拾得</p>\n";
    show_errors($errors);
    $token = token_field();
    $sh = search_hidden($cond);
    $id = (int)$item['id'];
    $date = h($claim['lost_date']);
    $today = date('Y-m-d');
    $loc = select_options(location_options(), $claim['lost_location_id'], '分からない');
    $desc = h($claim['description']);
    echo <<<EOT
<form method="post" action="index.php">
    $token
    $sh
    <input type="hidden" name="item_id" value="$id">
    <label>落とした日 <em>必須</em><input type="date" name="lost_date" value="$date" max="$today" required></label>
    <label>落とした場所<select name="lost_location_id">$loc</select></label>
    <label>本人確認のための情報 <em>必須</em>
        <textarea name="description" rows="6" maxlength="500" required>$desc</textarea>
        <small>中身・名前の書き込み・傷や汚れ・付いている物など、<b>詳細ページに書かれていない特徴</b>を10〜500文字で書いてください。窓口スタッフが拾得時の記録と照らし合わせます。</small></label>
    <div class="actions">
        <button class="primary" name="transition" value="t_claim_confirm">確認画面へ</button>
        <button name="transition" value="t_item_detail" formnovalidate>やめる</button>
    </div>
</form>
</section>

EOT;
    html_footer();
}

// page_claim_confirm : 照会申請の確認画面
function page_claim_confirm($item, $claim, $cond)
{
    html_header('照会の申請 (確認)');
    echo '<section class="card narrow">' . "\n";
    echo "<h1>照会の申請 (確認)</h1>\n";
    echo "<p>以下の内容で申請します。</p>\n";
    echo "<table class=\"detail\">\n";
    echo '<tr><th>対象の拾得物</th><td>No.' . (int)$item['id'] . ' ' . h($item['category']) . '（' . h($item['color']) . "）</td></tr>\n";
    echo '<tr><th>落とした日</th><td>' . h(fmt_date($claim['lost_date'])) . "</td></tr>\n";
    $loc = $claim['lost_location_id'] > 0 ? label_of(location_options(), $claim['lost_location_id']) : '分からない';
    echo '<tr><th>落とした場所</th><td>' . h($loc) . "</td></tr>\n";
    echo '<tr><th>本人確認のための情報</th><td>' . nl2br(h($claim['description'])) . "</td></tr>\n";
    echo "</table>\n";
    echo '<form method="post" action="index.php" class="actions">' . token_field() . search_hidden($cond)
       . hidden_fields(array('item_id' => $item['id'], 'lost_date' => $claim['lost_date'],
                             'lost_location_id' => $claim['lost_location_id'], 'description' => $claim['description']))
       . '<button class="primary" name="transition" value="t_claim_submit">申請する</button>'
       . '<button name="transition" value="t_claim_fix">修正する</button>'
       . '<button name="transition" value="t_item_detail">やめる</button>'
       . "</form>\n</section>\n";
    html_footer();
}

// page_mypage : マイページ (自分の照会申請と、自分が届けた拾得物)
function page_mypage()
{
    $u = current_user();
    html_header('マイページ');
    echo "<h1>マイページ</h1>\n";

    $claims = db_fetch_all(
        'SELECT c.*, i.category, i.color, i.found_date, i.storage, l.name AS location_name, l.building
           FROM claims c JOIN items i ON c.item_id = i.id JOIN locations l ON i.location_id = l.id
          WHERE c.claimant_id = ? ORDER BY c.created_at DESC, c.id DESC',
        array((int)$u['id']));
    echo '<section class="card"><h2>自分の照会申請</h2>' . "\n";
    if (count($claims) == 0)
    {
        echo "<p>照会申請はまだありません。</p>\n";
    }
    else
    {
        echo "<table><tr><th>申請日時</th><th>拾得物</th><th>状態</th><th>窓口からの連絡</th><th></th></tr>\n";
        foreach ($claims as $c)
        {
            $msg = $c['staff_comment'];
            if ($c['status'] == 'approved')
            {
                $msg = '返却済みです。' . ($msg != '' ? ' ' . $msg : '');
            }
            elseif ($c['status'] == 'pending')
            {
                $msg = '審査中です。結果が出るまでお待ちください。';
            }
            $btn = ($c['status'] == 'pending')
                 ? button_form('t_claim_cancel', '取り消す', array('claim_id' => $c['id']), 'small danger') : '';
            echo '<tr><td>' . h(fmt_datetime($c['created_at'])) . '</td><td>No.' . (int)$c['item_id'] . ' ' . h($c['category'])
               . '（' . h($c['color']) . '）<br><small>' . h(fmt_date($c['found_date']) . ' ' . $c['building'] . ' / ' . $c['location_name'])
               . '</small></td><td>' . status_badge($c['status'], CLAIM_STATUS) . '</td><td>' . nl2br(h($msg)) . '</td><td>'
               . $btn . "</td></tr>\n";
        }
        echo "</table>\n";
    }
    echo "</section>\n";

    $items = db_fetch_all(
        'SELECT i.*, l.name AS location_name, l.building FROM items i JOIN locations l ON i.location_id = l.id
          WHERE i.finder_id = ? ORDER BY i.created_at DESC, i.id DESC',
        array((int)$u['id']));
    echo '<section class="card"><h2>自分が届けた拾得物</h2>' . "\n";
    if (count($items) == 0)
    {
        echo "<p>届けた拾得物はまだありません。</p>\n";
    }
    else
    {
        echo '<p class="note">「保管中」の間だけ、修正・削除ができます (照会が届いた後は変更できません)。</p>' . "\n";
        echo "<table><tr><th>番号</th><th>拾得日</th><th>品目</th><th>拾った場所</th><th>状態</th><th></th></tr>\n";
        foreach ($items as $i)
        {
            $btn = '';
            if ($i['status'] == 'stored')
            {
                $btn = button_form('t_item_edit', '修正', array('item_id' => $i['id']), 'small')
                     . button_form('t_item_delete', '削除', array('item_id' => $i['id']), 'small danger');
            }
            echo '<tr><td>No.' . (int)$i['id'] . '</td><td>' . h(fmt_date($i['found_date'])) . '</td><td>' . h($i['category'])
               . '（' . h($i['color']) . '）</td><td>' . h($i['building'] . ' / ' . $i['location_name']) . '</td><td>'
               . status_badge($i['status'], ITEM_STATUS) . '</td><td class="btns">' . $btn . "</td></tr>\n";
        }
        echo "</table>\n";
    }
    echo "</section>\n";
    html_footer();
}
