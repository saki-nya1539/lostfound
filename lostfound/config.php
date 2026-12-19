<?php
// ============================================================
// 学内落とし物マッチングシステム  設定ファイル
//   データベースの接続情報や、アプリ全体で使う定数をまとめる
// ============================================================

// ----- データベース接続情報 -----
const DB_HOST = '127.0.0.1';
const DB_USER = 'root';
const DB_PASS = 'dbpass';
const DB_NAME = 'lostfound';

// ----- アプリ全体の設定 -----
const APP_NAME = '学内落とし物マッチング';
const KEEP_DAYS = 90;                   // 拾得物の保管期限 (拾得日から何日か)
const DEFAULT_STORAGE = '学生支援センター窓口';   // 拾得物の標準の保管場所
const MATCH_MIN_SCORE = 35;             // 検索結果に表示する一致度の下限 (点)
const MATCH_MAX_RESULTS = 30;           // 検索結果の最大表示件数

// 品目の一覧 (選択肢)
const CATEGORIES = array(
    '財布・カード入れ', '学生証・IDカード', 'スマートフォン', '鍵',
    '傘', 'イヤホン', '水筒・ボトル', '衣類・帽子', '文房具・ノート', 'その他'
);

// 色の一覧 (選択肢)
const COLORS = array(
    '黒', '白', 'グレー', '紺', '青', '水色', '赤', 'ピンク',
    '黄', '緑', '茶', 'ベージュ', 'シルバー', '透明', '柄物', 'その他'
);

// 「近い色」の組 (色の見え方は人によって違うので、部分点を与える)
const NEAR_COLORS = array(
    array('黒', 'グレー'), array('黒', '紺'), array('紺', '青'), array('青', '水色'),
    array('赤', 'ピンク'), array('白', 'ベージュ'), array('白', '透明'),
    array('茶', 'ベージュ'), array('黄', 'ベージュ'), array('グレー', '白'),
    array('シルバー', 'グレー'), array('シルバー', '白')
);

// ユーザの役割
const ROLES = array(
    'student' => '学生',
    'staff'   => '窓口スタッフ',
    'admin'   => '管理者'
);

// 拾得物の状態
const ITEM_STATUS = array(
    'stored'   => '保管中',
    'claimed'  => '照会中',
    'returned' => '返却済',
    'disposed' => '処分済'
);

// 照会申請の状態
const CLAIM_STATUS = array(
    'pending'   => '審査待ち',
    'approved'  => '承認(返却済)',
    'rejected'  => '却下',
    'cancelled' => '取り消し'
);

date_default_timezone_set('Asia/Tokyo');
