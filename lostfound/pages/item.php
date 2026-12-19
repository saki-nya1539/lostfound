<?php
// ============================================================
// 拾得物の登録・修正・削除 (学生と窓口スタッフで共通の画面)
//   学生      : 自分が届けた「保管中」の拾得物だけ修正・削除できる
//   窓口スタッフ: 返却・処分の前ならどの拾得物も修正できる。保管場所も変更できる
// ============================================================

// ---------- 権限の判定 ----------

function can_edit_item($item)
{
    $u = current_user();
    if ($item === null)
    {
        return false;
    }
    if (is_staff_or_admin())
    {
        return in_array($item['status'], array('stored', 'claimed'), true);
    }
    return (int)$item['finder_id'] == (int)$u['id'] && $item['status'] == 'stored';
}

function can_delete_item($item)
{
    if (!can_edit_item($item) || $item['status'] != 'stored')
    {
        return false;
    }
    // 照会申請の記録が1件でもある拾得物は、履歴を残すため削除できない
    $n = db_fetch_value('SELECT COUNT(*) FROM claims WHERE item_id = ?', array((int)$item['id']));
    return $n == 0;
}

function find_item($id)
{
    return db_fetch_one(
        'SELECT i.*, l.name AS location_name, l.building
           FROM items i JOIN locations l ON i.location_id = l.id WHERE i.id = ?',
        array($id));
}

// 拾得物を一覧した画面に戻る (学生はマイページ、スタッフは拾得物の管理)
function item_back_page()
{
    return is_staff_or_admin() ? 'item_list' : 'mypage';
}

// ---------- 入力値 ----------

function read_item_input()
{
    $item = array(
        'id'          => post_int('item_id'),
        'category'    => post('category'),
        'color'       => post('color'),
        'location_id' => post_int('location_id'),
        'found_date'  => post('found_date'),
        'features'    => post('features'),
        'secret_note' => post('secret_note'),
        'storage'     => post('storage', DEFAULT_STORAGE),
    );
    if (!is_staff_or_admin())
    {
        $item['storage'] = DEFAULT_STORAGE;   // 学生は保管場所を選べない (窓口に届ける)
    }
    return $item;
}

function validate_item($item)
{
    $errors = array();
    check_choice($item['category'], CATEGORIES, '品目', $errors);
    check_choice($item['color'], COLORS, '色', $errors);
    check_location($item['location_id'], '拾った場所', $errors);
    check_past_date($item['found_date'], '拾った日', $errors);
    check_length($item['features'], 5, 300, '見た目の特徴', $errors);
    check_length($item['secret_note'], 0, 300, '本人確認用のメモ', $errors);
    check_length($item['storage'], 1, 50, '保管場所', $errors);
    return $errors;
}

// ---------- 遷移の処理 ----------

// t_item_new : 新規登録の入力画面へ
function trans_item_new()
{
    page_item_input(array(
        'id' => 0, 'category' => '', 'color' => '', 'location_id' => 0,
        'found_date' => date('Y-m-d'), 'features' => '', 'secret_note' => '', 'storage' => DEFAULT_STORAGE));
}

// t_item_edit : 修正の入力画面へ (登録済みの内容を読み込む)
function trans_item_edit()
{
    $item = find_item(post_int('item_id'));
    if (!can_edit_item($item))
    {
        redirect_to(item_back_page(), 'その拾得物は修正できません。');
    }
    page_item_input($item);
}

// t_item_confirm : 確認画面へ (入力チェック → 確認 or 入力画面)
function trans_item_confirm()
{
    $item = read_item_input();
    if ($item['id'] > 0 && !can_edit_item(find_item($item['id'])))
    {
        redirect_to(item_back_page(), 'その拾得物は修正できません。');
    }
    $errors = validate_item($item);
    if (count($errors) > 0)
    {
        page_item_input($item, $errors);
        return;
    }
    page_item_confirm($item);
}

// t_item_fix : 確認画面から修正に戻る
function trans_item_fix()
{
    page_item_input(read_item_input());
}

// t_item_save : 登録 (新規なら INSERT、修正なら UPDATE)
function trans_item_save()
{
    $u = current_user();
    $item = read_item_input();
    $errors = validate_item($item);
    if (count($errors) > 0)
    {
        page_item_input($item, $errors);
        return;
    }
    if ($item['id'] == 0)
    {
        db_execute('INSERT INTO items (category, color, location_id, found_date, features, secret_note, storage,
                                       status, finder_id, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, \'stored\', ?, NOW(), NOW())',
                   array($item['category'], $item['color'], $item['location_id'], $item['found_date'],
                         $item['features'], $item['secret_note'], $item['storage'], (int)$u['id']));
        $no = db_last_id();
        $msg = is_staff_or_admin()
             ? "拾得物 No.{$no} を登録しました。"
             : "拾得物 No.{$no} を登録しました。拾った物を「" . DEFAULT_STORAGE . "」に届けてください。";
        redirect_to(item_back_page(), $msg);
    }

    $old = find_item($item['id']);
    if (!can_edit_item($old))
    {
        redirect_to(item_back_page(), 'その拾得物は修正できません。');
    }
    db_execute('UPDATE items SET category = ?, color = ?, location_id = ?, found_date = ?, features = ?,
                                 secret_note = ?, storage = ?, updated_at = NOW()
                 WHERE id = ?',
               array($item['category'], $item['color'], $item['location_id'], $item['found_date'],
                     $item['features'], $item['secret_note'], $item['storage'], $item['id']));
    redirect_to(item_back_page(), "拾得物 No.{$item['id']} を修正しました。");
}

// t_item_delete : 削除の確認画面へ
function trans_item_delete()
{
    $item = find_item(post_int('item_id'));
    if (!can_delete_item($item))
    {
        redirect_to(item_back_page(), 'その拾得物は削除できません (照会申請の記録がある物、保管中でない物は削除できません)。');
    }
    page_item_delete($item);
}

// t_item_delete_do : 削除する
function trans_item_delete_do()
{
    $item = find_item(post_int('item_id'));
    if (!can_delete_item($item))
    {
        redirect_to(item_back_page(), 'その拾得物は削除できません。');
    }
    db_execute('DELETE FROM items WHERE id = ? AND status = \'stored\'', array((int)$item['id']));
    redirect_to(item_back_page(), "拾得物 No.{$item['id']} を削除しました。");
}

// ---------- 画面 ----------

// page_item_input : 拾得物の登録・修正の入力画面
function page_item_input($item, $errors = array())
{
    $is_new = ($item['id'] == 0);
    $title = $is_new ? (is_staff_or_admin() ? '拾得物の登録' : '拾った物を届ける') : '拾得物の修正 (No.' . (int)$item['id'] . ')';
    html_header($title);
    echo '<section class="card narrow">' . "\n";
    echo '<h1>' . h($title) . "</h1>\n";
    if ($is_new && !is_staff_or_admin())
    {
        echo '<p class="lead">登録が終わったら、拾った物を「' . h(DEFAULT_STORAGE) . '」に届けてください。</p>' . "\n";
    }
    show_errors($errors);

    $token = token_field();
    $id = (int)$item['id'];
    $cat = select_options(CATEGORIES, $item['category'], '選んでください');
    $col = select_options(COLORS, $item['color'], '選んでください');
    $loc = select_options(location_options(), $item['location_id'], '選んでください');
    $date = h($item['found_date']);
    $today = date('Y-m-d');
    $features = h($item['features']);
    $secret = h($item['secret_note']);
    $storage = h($item['storage']);
    $back = $is_new ? 't_home' : (is_staff_or_admin() ? 't_item_list' : 't_mypage');

    echo <<<EOT
<form method="post" action="index.php">
    $token
    <input type="hidden" name="item_id" value="$id">
    <div class="row2">
        <label>品目 <em>必須</em><select name="category" required>$cat</select></label>
        <label>色 <em>必須</em><select name="color" required>$col</select></label>
    </div>
    <div class="row2">
        <label>拾った場所 <em>必須</em><select name="location_id" required>$loc</select></label>
        <label>拾った日 <em>必須</em><input type="date" name="found_date" value="$date" max="$today" required></label>
    </div>
    <label>見た目の特徴 <em>必須</em>
        <textarea name="features" rows="4" maxlength="300" required>$features</textarea>
        <small>持ち主が探すときに見る説明です (5〜300文字)。ブランド・大きさ・形・付いている物など。</small></label>
    <label>本人確認用のメモ (学生には表示されません)
        <textarea name="secret_note" rows="3" maxlength="300">$secret</textarea>
        <small>財布の中身、名前の書き込み、目立つ傷など。窓口スタッフが持ち主の申請と照らし合わせるときだけ使います (300文字以内)。</small></label>

EOT;
    if (is_staff_or_admin())
    {
        echo '    <label>保管場所 <em>必須</em><input type="text" name="storage" value="' . $storage . '" maxlength="50" required></label>' . "\n";
    }
    echo <<<EOT
    <div class="actions">
        <button class="primary" name="transition" value="t_item_confirm">確認画面へ</button>
        <button name="transition" value="$back" formnovalidate>やめる</button>
    </div>
</form>
</section>

EOT;
    html_footer();
}

// page_item_confirm : 拾得物の登録・修正の確認画面
function page_item_confirm($item)
{
    $is_new = ($item['id'] == 0);
    html_header($is_new ? '登録内容の確認' : '修正内容の確認');
    echo '<section class="card narrow">' . "\n";
    echo '<h1>' . ($is_new ? '登録内容の確認' : '修正内容の確認') . "</h1>\n";
    echo "<table class=\"detail\">\n";
    echo '<tr><th>品目</th><td>' . h($item['category']) . "</td></tr>\n";
    echo '<tr><th>色</th><td>' . h($item['color']) . "</td></tr>\n";
    echo '<tr><th>拾った場所</th><td>' . h(label_of(location_options(), $item['location_id'])) . "</td></tr>\n";
    echo '<tr><th>拾った日</th><td>' . h(fmt_date($item['found_date'])) . "</td></tr>\n";
    echo '<tr><th>見た目の特徴</th><td>' . nl2br(h($item['features'])) . "</td></tr>\n";
    echo '<tr><th>本人確認用のメモ</th><td>' . ($item['secret_note'] == '' ? '(なし)' : nl2br(h($item['secret_note']))) . "</td></tr>\n";
    echo '<tr><th>保管場所</th><td>' . h($item['storage']) . "</td></tr>\n";
    echo '<tr><th>保管期限</th><td>' . h(fmt_date(expire_date($item['found_date']))) . "</td></tr>\n";
    echo "</table>\n";
    echo '<form method="post" action="index.php" class="actions">' . token_field()
       . hidden_fields(array(
            'item_id' => $item['id'], 'category' => $item['category'], 'color' => $item['color'],
            'location_id' => $item['location_id'], 'found_date' => $item['found_date'],
            'features' => $item['features'], 'secret_note' => $item['secret_note'], 'storage' => $item['storage']))
       . '<button class="primary" name="transition" value="t_item_save">' . ($is_new ? '登録する' : '修正する') . '</button>'
       . '<button name="transition" value="t_item_fix">入力に戻る</button>'
       . "</form>\n</section>\n";
    html_footer();
}

// page_item_delete : 拾得物の削除確認画面
function page_item_delete($item)
{
    html_header('拾得物の削除');
    echo '<section class="card narrow">' . "\n";
    echo "<h1>拾得物の削除</h1>\n";
    echo '<p>次の拾得物の登録を削除します。<b>削除すると元に戻せません。</b></p>' . "\n";
    echo "<table class=\"detail\">\n";
    echo '<tr><th>拾得物番号</th><td>No.' . (int)$item['id'] . "</td></tr>\n";
    echo '<tr><th>品目・色</th><td>' . h($item['category'] . '（' . $item['color'] . '）') . "</td></tr>\n";
    echo '<tr><th>拾った場所・日</th><td>' . h($item['building'] . ' / ' . $item['location_name'] . '、' . fmt_date($item['found_date'])) . "</td></tr>\n";
    echo '<tr><th>見た目の特徴</th><td>' . nl2br(h($item['features'])) . "</td></tr>\n";
    echo "</table>\n";
    $back = is_staff_or_admin() ? 't_item_list' : 't_mypage';
    echo '<form method="post" action="index.php" class="actions">' . token_field() . hidden_fields(array('item_id' => $item['id']))
       . '<button class="danger" name="transition" value="t_item_delete_do">削除する</button>'
       . '<button name="transition" value="' . $back . '">やめる</button>'
       . "</form>\n</section>\n";
    html_footer();
}
