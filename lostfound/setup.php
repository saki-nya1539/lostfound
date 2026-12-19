<?php
// ============================================================
// セットアップ用のプログラム
//   データベースとテーブルを作り、初期ユーザ・場所・サンプルデータを登録する。
//   最初に1回だけ http://127.0.0.1:10800/~sspuser/lostfound/setup.php を開いて実行する。
//   すでにセットアップ済みの場合は、管理者のIDとパスワードを入れると初期状態に戻せる。
// ============================================================

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/common.php';

// テーブルの定義
$TABLES = array(
'users' => 'CREATE TABLE users (
    id            INT NOT NULL AUTO_INCREMENT,
    login_id      VARCHAR(20)  NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    name          VARCHAR(30)  NOT NULL,
    role          VARCHAR(10)  NOT NULL,
    created_at    DATETIME     NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_login_id (login_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',

'locations' => 'CREATE TABLE locations (
    id       INT NOT NULL AUTO_INCREMENT,
    building VARCHAR(20) NOT NULL,
    name     VARCHAR(30) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_place (building, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',

'items' => 'CREATE TABLE items (
    id          INT NOT NULL AUTO_INCREMENT,
    category    VARCHAR(20) NOT NULL,
    color       VARCHAR(10) NOT NULL,
    location_id INT NOT NULL,
    found_date  DATE NOT NULL,
    features    TEXT NOT NULL,
    secret_note TEXT NOT NULL,
    storage     VARCHAR(50) NOT NULL,
    status      VARCHAR(10) NOT NULL,
    finder_id   INT NOT NULL,
    returned_to INT NULL,
    returned_at DATETIME NULL,
    created_at  DATETIME NOT NULL,
    updated_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_status (status),
    KEY idx_category (category),
    KEY idx_finder (finder_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',

'claims' => 'CREATE TABLE claims (
    id               INT NOT NULL AUTO_INCREMENT,
    item_id          INT NOT NULL,
    claimant_id      INT NOT NULL,
    lost_date        DATE NOT NULL,
    lost_location_id INT NULL,
    description      TEXT NOT NULL,
    status           VARCHAR(10) NOT NULL,
    staff_comment    TEXT NULL,
    reviewed_by      INT NULL,
    created_at       DATETIME NOT NULL,
    reviewed_at      DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_item (item_id),
    KEY idx_claimant (claimant_id),
    KEY idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
);

// ---------- 処理 ----------

mysqli_report(MYSQLI_REPORT_OFF);
$server = @mysqli_connect(DB_HOST, DB_USER, DB_PASS);   // 失敗時の警告は出さず、下で案内する
if (! $server)
{
    setup_page('<p class="error-msg">MySQL に接続できません。config.php の接続情報を確認してください。</p>');
}
mysqli_set_charset($server, 'utf8mb4');
if (!mysqli_query($server, 'CREATE DATABASE IF NOT EXISTS ' . DB_NAME . ' CHARACTER SET utf8mb4'))
{
    setup_page('<p class="error-msg">データベースを作成できません: ' . h(mysqli_error($server)) . '</p>');
}
mysqli_close($server);

$exists = (int)db_fetch_value('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ? AND table_name = ?',
                              array(DB_NAME, 'users')) > 0;
$action = $_POST['action'] ?? '';

if (!$exists && $action == 'install')
{
    create_and_seed($TABLES);
    setup_page(done_message('セットアップが完了しました。'));
}
if ($exists && $action == 'reset')
{
    $u = db_fetch_one('SELECT password_hash, role FROM users WHERE login_id = ?', array(trim($_POST['login_id'] ?? '')));
    if ($u === null || $u['role'] != 'admin' || !password_verify($_POST['password'] ?? '', $u['password_hash']))
    {
        setup_page('<p class="error-msg">管理者のユーザIDまたはパスワードが違います。</p>' . reset_form());
    }
    if (($_POST['confirm'] ?? '') != 'yes')
    {
        setup_page('<p class="error-msg">「すべてのデータを削除してよい」にチェックしてください。</p>' . reset_form());
    }
    create_and_seed($TABLES);
    setup_page(done_message('初期状態に戻しました。'));
}

if ($exists)
{
    $n = db_fetch_value('SELECT COUNT(*) FROM items');
    setup_page('<p>セットアップは完了しています (拾得物 ' . (int)$n . ' 件)。<a href="index.php">トップページへ</a></p>'
             . '<h2>初期状態に戻す</h2><p>すべてのデータを削除して、サンプルデータの状態に戻します。管理者のユーザIDとパスワードを入力してください。</p>'
             . reset_form());
}
setup_page('<p>データベース「' . h(DB_NAME) . '」にテーブルを作成し、初期ユーザ・場所・サンプルデータを登録します。</p>'
         . '<form method="post" action="setup.php"><button class="primary" name="action" value="install">セットアップする</button></form>');

// ---------- 関数 ----------

function reset_form()
{
    return '<form method="post" action="setup.php">'
         . '<label>管理者のユーザID<input type="text" name="login_id" required></label>'
         . '<label>パスワード<input type="password" name="password" required></label>'
         . '<label class="check"><input type="checkbox" name="confirm" value="yes"> すべてのデータを削除してよい</label>'
         . '<button class="danger" name="action" value="reset">初期状態に戻す</button></form>';
}

function done_message($title)
{
    $s = '<p class="flash">' . h($title) . '</p><h2>初期ユーザ</h2><table>'
       . '<tr><th>ユーザID</th><th>パスワード</th><th>氏名</th><th>役割</th></tr>';
    foreach (seed_users() as $u)
    {
        $s .= '<tr><td>' . h($u[0]) . '</td><td>' . h($u[1]) . '</td><td>' . h($u[2]) . '</td><td>' . h(label_of(ROLES, $u[3])) . '</td></tr>';
    }
    return $s . '</table><p><a href="index.php">トップページ (ログイン画面) へ</a></p>';
}

function setup_page($body)
{
    echo '<!DOCTYPE html><html lang="ja"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>セットアップ - ' . h(APP_NAME) . '</title><link rel="stylesheet" href="style.css"></head><body>'
       . '<header class="topbar"><div class="brand"><span class="tag">落</span>' . h(APP_NAME) . '</div></header><main>'
       . '<section class="card narrow"><h1>セットアップ</h1>' . $body . '</section></main></body></html>';
    exit;
}

function seed_users()
{
    // ユーザID, パスワード, 氏名, 役割
    return array(
        array('admin',    'Admin2026',   '山本 管理',  'admin'),
        array('staff01',  'Staff2026',   '中村 窓口',  'staff'),
        array('g2400001', 'Student001',  '田中 太郎',  'student'),
        array('g2400002', 'Student002',  '鈴木 花子',  'student'),
        array('g2400003', 'Student003',  '佐藤 次郎',  'student'),
    );
}

// 今日から $d 日前の日付 / 日時
function ago($d, $time = '')
{
    $date = date('Y-m-d', strtotime("-$d days"));
    return $time == '' ? $date : $date . ' ' . $time;
}

// テーブルを作り直して、初期データを登録する
function create_and_seed($TABLES)
{
    foreach (array_reverse(array_keys($TABLES)) as $t)
    {
        db_execute("DROP TABLE IF EXISTS $t");
    }
    foreach ($TABLES as $sql)
    {
        db_execute($sql);
    }

    db_begin();
    $uid = array();
    foreach (seed_users() as $u)
    {
        db_execute('INSERT INTO users (login_id, password_hash, name, role, created_at) VALUES (?, ?, ?, ?, NOW())',
                   array($u[0], password_hash($u[1], PASSWORD_DEFAULT), $u[2], $u[3]));
        $uid[$u[0]] = db_last_id();
    }

    $places = array(
        array('1号館', '1階ロビー'), array('1号館', '101教室'), array('1号館', '102教室'),
        array('2号館', '201教室'), array('2号館', '2階学習スペース'),
        array('3号館', '情報演習室A'), array('3号館', '情報演習室B'),
        array('図書館', '1階閲覧室'), array('図書館', '2階グループ学習室'),
        array('学生会館', '学生食堂'), array('学生会館', '購買部'),
        array('体育館', 'アリーナ'), array('体育館', '更衣室'),
        array('屋外', '正門バス停'), array('屋外', '中庭ベンチ'),
    );
    $loc = array();
    foreach ($places as $p)
    {
        db_execute('INSERT INTO locations (building, name) VALUES (?, ?)', $p);
        $loc[$p[0] . '/' . $p[1]] = db_last_id();
    }

    // 拾得物: キー, 品目, 色, 場所, 何日前, 特徴, 本人確認用メモ, 状態, 届けた人, 返却先, 返却は何日前
    $items = array(
        array('wallet1', '財布・カード入れ', '黒', '図書館/1階閲覧室', 1, '黒い革の二つ折り財布。小さな赤い鈴のキーホルダーが付いている。', '交通系ICカード1枚とポイントカード3枚。小銭入れのファスナーが壊れている。', 'stored', 'g2400003', null, null),
        array('wallet2', '財布・カード入れ', '黒', '図書館/2階グループ学習室', 0, '黒い長財布。ナイロン製でマジックテープ式。', 'レシートが多数。現金は千円札1枚。', 'stored', 'staff01', null, null),
        array('umb1', '傘', '紺', '1号館/101教室', 3, '紺色のジャンプ傘。持ち手は木製。', '持ち手の裏にイニシャル「K.S.」のシール。', 'stored', 'staff01', null, null),
        array('ear1', 'イヤホン', '白', '学生会館/学生食堂', 0, '白いワイヤレスイヤホンのケース (本体2個入り)。', 'ケースの裏に小さな傷。左耳のイヤーピースだけ黒色。', 'claimed', 'g2400003', null, null),
        array('card1', '学生証・IDカード', '青', '3号館/情報演習室A', 2, '学生証。青いパスケースに入っている。', '氏名「高橋 健」、情報システム学科。パスケースに定期券も入っている。', 'stored', 'staff01', null, null),
        array('bottle1', '水筒・ボトル', '水色', '体育館/アリーナ', 5, '水色のステンレスボトル (500ml程度)。ステッカーが何枚も貼ってある。', '底に油性ペンで「ゆうき」と書いてある。', 'stored', 'g2400001', null, null),
        array('key1', '鍵', 'シルバー', '屋外/正門バス停', 1, '自転車の鍵と家の鍵2本のセット。ペンギンのキーホルダー付き。', '家の鍵の1本に青いキーカバー。', 'stored', 'g2400002', null, null),
        array('phone1', 'スマートフォン', '黒', '2号館/201教室', 0, '黒いスマートフォン。透明なケースに花柄のシールが貼ってある。', 'ロック画面は白い猫の写真。ケースと本体の間に学食の食券1枚。', 'claimed', 'staff01', null, null),
        array('hat1', '衣類・帽子', 'ベージュ', '学生会館/購買部', 8, 'ベージュのニット帽。ポンポン付き。', 'タグに「M」とマジックで書いてある。', 'stored', 'staff01', null, null),
        array('note1', '文房具・ノート', '緑', '図書館/2階グループ学習室', 4, '緑のリングノート。表紙に「統計学」と書いてある。', '表紙の裏に名前「小林」。', 'stored', 'g2400002', null, null),
        array('umb2', '傘', '黒', '1号館/102教室', 2, '黒い長傘。持ち手に白いビニールテープが巻いてある。', '骨が1本曲がっている。', 'stored', 'g2400003', null, null),
        array('umb_old', '傘', '透明', '1号館/1階ロビー', 100, '透明のビニール傘 (65cm)。', '特になし。', 'stored', 'staff01', null, null),
        array('case_old', '財布・カード入れ', '茶', '屋外/中庭ベンチ', 95, '茶色の革のカードケース。', 'カード類は入っていない。角がすり切れている。', 'stored', 'staff01', null, null),
        array('ear_ret', 'イヤホン', '黒', '3号館/情報演習室B', 20, '黒い有線イヤホン。ケーブルが絡まっている。', '右側のゴムが取れかけ。', 'returned', 'staff01', 'g2400001', 18),
        array('bottle_ret', '水筒・ボトル', '黒', '体育館/更衣室', 40, '黒い水筒 (1L)。取っ手付き。', 'ふたに「J.S」のシール。', 'returned', 'g2400002', 'g2400003', 38),
        array('umb_ret', '傘', '赤', '学生会館/学生食堂', 60, '赤い折りたたみ傘。黒い袋入り。', '袋に名前「すずき」。', 'returned', 'staff01', 'g2400002', 55),
        array('phone_ret', 'スマートフォン', '白', '1号館/101教室', 70, '白いスマートフォン。手帳型ケース。', 'ケースの中に図書館の利用カード。', 'returned', 'staff01', 'g2400001', 69),
        array('cloth_disp', '衣類・帽子', '紺', '2号館/2階学習スペース', 130, '紺色のパーカー (Lサイズ)。', 'ポケットにのど飴。', 'disposed', 'staff01', null, null),
        array('key_disp', '鍵', 'シルバー', '学生会館/購買部', 150, '銀色の鍵1本。キーホルダーなし。', '特になし。', 'disposed', 'staff01', null, null),
    );
    $iid = array();
    foreach ($items as $it)
    {
        db_execute('INSERT INTO items (category, color, location_id, found_date, features, secret_note, storage, status,
                                       finder_id, returned_to, returned_at, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                   array($it[1], $it[2], $loc[$it[3]], ago($it[4]), $it[5], $it[6],
                         $it[7] == 'disposed' ? '倉庫 (処分済み)' : DEFAULT_STORAGE, $it[7], $uid[$it[8]],
                         $it[9] === null ? null : $uid[$it[9]], $it[10] === null ? null : ago($it[10], '15:30:00'),
                         ago($it[4], '08:30:00'), ago($it[4], '08:30:00')));
        $iid[$it[0]] = db_last_id();
    }

    // 照会申請: 拾得物, 申請者, 落とした日(何日前), 落とした場所, 本人確認の情報, 状態, 連絡, 申請は何日前, 審査は何日前
    $claims = array(
        array('ear_ret', 'g2400001', 20, '3号館/情報演習室B', '黒い有線イヤホンです。右耳のゴムが取れかけています。演習の後に置き忘れました。', 'approved', '窓口でお渡ししました。', 19, 18),
        array('bottle_ret', 'g2400003', 41, '体育館/更衣室', '黒い1Lの水筒で、ふたに自分のイニシャルJ.Sのシールを貼っています。', 'approved', '', 39, 38),
        array('umb_ret', 'g2400002', 60, '学生会館/学生食堂', '赤い折りたたみ傘で、黒い袋に平仮名で「すずき」と書いてあります。', 'approved', '', 57, 55),
        array('phone_ret', 'g2400001', 70, '1号館/101教室', '白いスマホで手帳型ケースです。ケースに図書館のカードを挟んでいます。', 'approved', '', 70, 69),
        array('umb1', 'g2400003', 3, '1号館/101教室', '紺色の傘で、持ち手にキャラクターのシールが貼ってあります。', 'rejected', 'お書きいただいた特徴が拾得時の記録と一致しませんでした。心当たりがあれば窓口にお越しください。', 2, 1),
        array('ear1', 'g2400002', 0, '学生会館/学生食堂', '白いワイヤレスイヤホンです。ケースの裏に傷があり、左耳のイヤーピースだけ黒です。', 'pending', null, 0, null),
        array('phone1', 'g2400001', 0, '2号館/201教室', '黒いスマホで透明ケースに花のシール。ロック画面は猫の写真です。', 'pending', null, 0, null),
        array('phone1', 'g2400003', 1, null, '黒いスマートフォンです。ケースは透明で、シールを貼っていたと思います。', 'pending', null, 0, null),
    );
    foreach ($claims as $c)
    {
        $reviewed = $c[8] === null ? null : ago($c[8], '16:00:00');
        db_execute('INSERT INTO claims (item_id, claimant_id, lost_date, lost_location_id, description, status, staff_comment,
                                        reviewed_by, created_at, reviewed_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                   array($iid[$c[0]], $uid[$c[1]], ago($c[2]), $c[3] === null ? null : $loc[$c[3]], $c[4], $c[5],
                         $c[6], $c[8] === null ? null : $uid['staff01'], ago($c[7], '10:00:00'), $reviewed));
    }
    db_commit();
}
