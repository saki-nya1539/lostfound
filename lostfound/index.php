<?php
// ============================================================
// 学内落とし物マッチングシステム  入口 (すべての画面はこのファイルから表示する)
//
//   画面遷移は $_POST['transition'] に入る「遷移名」で区別する (第10回の方法)。
//   遷移名ごとに「使える役割」と「処理する関数」を下の表 $routes にまとめ、
//   ログイン状態・役割・フォームのトークンを確かめてから関数を呼び出す。
// ============================================================

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/common.php';
require_once __DIR__ . '/lib/match.php';
require_once __DIR__ . '/pages/auth.php';
require_once __DIR__ . '/pages/student.php';
require_once __DIR__ . '/pages/item.php';
require_once __DIR__ . '/pages/staff.php';
require_once __DIR__ . '/pages/admin.php';

// 遷移名 => array(使える役割, 呼び出す関数)
//   guest   : ログインしていなくても使える
//   any     : ログインしていれば誰でも使える
//   student : 学生だけ
//   staff   : 窓口スタッフと管理者
//   admin   : 管理者だけ
$routes = array(
    // ログイン・共通
    't_login'           => array('guest',   'trans_login'),
    't_logout'          => array('any',     'trans_logout'),
    't_home'            => array('any',     'page_home'),
    't_password'        => array('any',     'page_password'),
    't_password_save'   => array('any',     'trans_password_save'),
    // 学生: 検索・照会
    't_search'          => array('student', 'page_search'),
    't_search_run'      => array('student', 'trans_search_run'),
    't_search_edit'     => array('student', 'trans_search_edit'),
    't_search_back'     => array('student', 'trans_search_back'),
    't_item_detail'     => array('student', 'trans_item_detail'),
    't_claim_input'     => array('student', 'trans_claim_input'),
    't_claim_fix'       => array('student', 'trans_claim_input'),
    't_claim_confirm'   => array('student', 'trans_claim_confirm'),
    't_claim_submit'    => array('student', 'trans_claim_submit'),
    't_claim_cancel'    => array('student', 'trans_claim_cancel'),
    't_mypage'          => array('student', 'page_mypage'),
    // 拾得物の登録・修正・削除 (学生とスタッフで共通。細かい権限は関数の中で確かめる)
    't_item_new'        => array('any',     'trans_item_new'),
    't_item_confirm'    => array('any',     'trans_item_confirm'),
    't_item_fix'        => array('any',     'trans_item_fix'),
    't_item_save'       => array('any',     'trans_item_save'),
    't_item_edit'       => array('any',     'trans_item_edit'),
    't_item_delete'     => array('any',     'trans_item_delete'),
    't_item_delete_do'  => array('any',     'trans_item_delete_do'),
    // 窓口スタッフ: 審査・拾得物の管理
    't_claim_list'      => array('staff',   'page_claim_list'),
    't_claim_review'    => array('staff',   'trans_claim_review'),
    't_claim_approve'   => array('staff',   'trans_claim_approve'),
    't_claim_reject'    => array('staff',   'trans_claim_reject'),
    't_item_list'       => array('staff',   'trans_item_list'),
    't_item_dispose'    => array('staff',   'trans_item_dispose'),
    't_item_dispose_do' => array('staff',   'trans_item_dispose_do'),
    // 管理者: ユーザ・場所・統計
    't_user_list'       => array('admin',   'trans_user_list'),
    't_user_new'        => array('admin',   'trans_user_new'),
    't_user_edit'       => array('admin',   'trans_user_edit'),
    't_user_save'       => array('admin',   'trans_user_save'),
    't_user_delete'     => array('admin',   'trans_user_delete'),
    't_user_delete_do'  => array('admin',   'trans_user_delete_do'),
    't_location_list'   => array('admin',   'page_location_list'),
    't_location_add'    => array('admin',   'trans_location_add'),
    't_location_edit'   => array('admin',   'trans_location_edit'),
    't_location_save'   => array('admin',   'trans_location_save'),
    't_location_delete' => array('admin',   'trans_location_delete'),
    't_stats'           => array('admin',   'page_stats'),
);

// リダイレクト後 (GET) に表示できるページ => array(使える役割, 関数)
$pages = array(
    'home'          => array('any',     'page_home'),
    'mypage'        => array('student', 'page_mypage'),
    'claim_list'    => array('staff',   'page_claim_list'),
    'item_list'     => array('staff',   'trans_item_list'),
    'user_list'     => array('admin',   'trans_user_list'),
    'location_list' => array('admin',   'page_location_list'),
);

// 役割の条件を満たしているか
function role_allowed($need)
{
    $role = user_role();
    if ($need == 'guest') { return true; }
    if ($role == '')      { return false; }
    if ($need == 'any')   { return true; }
    if ($need == 'staff') { return in_array($role, array('staff', 'admin'), true); }
    return $role == $need;
}

start_session();

// ---------- 遷移による分岐 ----------
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !array_key_exists('transition', $_POST))
{
    // 初めてのアクセス、またはリダイレクトの後
    //   (next_page は消さずに残し、再読み込みしても同じページが表示されるようにする)
    $next = $_SESSION['next_page'] ?? 'home';
    if (current_user() === null)
    {
        page_login();
    }
    elseif (array_key_exists($next, $pages) && role_allowed($pages[$next][0]))
    {
        call_user_func($pages[$next][1]);
    }
    else
    {
        page_home();
    }
    exit;
}

$transition = (string)$_POST['transition'];

if (!check_token())
{
    // 古い画面からの送信や、ほかのサイトからの送信は受け付けない
    if (current_user() === null)
    {
        page_login('画面の有効期限が切れました。もう一度ログインしてください。');
    }
    else
    {
        $_SESSION['flash'] = '画面の有効期限が切れたため、操作を受け付けませんでした。もう一度操作してください。';
        page_home();
    }
}
elseif (!array_key_exists($transition, $routes))
{
    show_fatal_error('不正な操作です。');      // あり得ない遷移名
}
elseif ($routes[$transition][0] != 'guest' && current_user() === null)
{
    page_login('ログインしてください。');
}
elseif (!role_allowed($routes[$transition][0]))
{
    $_SESSION['flash'] = 'その操作を行う権限がありません。';
    page_home();
}
else
{
    call_user_func($routes[$transition][1]);
}
