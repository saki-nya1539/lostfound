<?php
// ============================================================
// 落とし物と拾得物の「一致度」を計算する関数
//
//   一致度 (100点満点) = 品目 30 + 色 20 + 場所 25 + 日付 15 + キーワード 10
//     品目     : 同じ品目なら 30 (検索では品目は必須で、違う品目は候補から外す)
//     色       : 同じ色 20 / 近い色 10 / 指定なし・違う色 0
//     場所     : 同じ場所 25 / 同じ建物 12 / 指定なし・違う建物 0
//     日付     : 拾われた日 - 落とした日 が 0日 15 / 1日 12 / 2〜3日 8 / 4〜7日 4
//                (落とした日より前に拾われた物は、落とし物ではないので候補から外す)
//     キーワード: 拾得物の特徴に含まれるキーワード1つにつき 5 (最大 10)
// ============================================================

// 2つの色が「近い色」の組か
function is_near_color($a, $b)
{
    foreach (NEAR_COLORS as $pair)
    {
        if (($pair[0] == $a && $pair[1] == $b) || ($pair[0] == $b && $pair[1] == $a))
        {
            return true;
        }
    }
    return false;
}

// キーワード文字列を空白で区切って配列にする (全角スペースも区切りとして扱う)
function split_keywords($text)
{
    $text = str_replace('　', ' ', $text);
    $words = array();
    foreach (explode(' ', $text) as $w)
    {
        $w = trim($w);
        if ($w !== '' && !in_array($w, $words, true))
        {
            $words[] = $w;
        }
    }
    return array_slice($words, 0, 5);    // 多すぎるキーワードは使わない
}

// 1件の拾得物について一致度を計算する
//   $cond : 検索条件 (category, color, location_id, lost_date, keywords)
//   $item : 拾得物 (category, color, location_id, building, found_date, features)
// 候補から外す場合は null、そうでなければ array('score' => 点数, 'reasons' => 理由の配列) を返す
function match_score($cond, $item)
{
    if ($item['category'] != $cond['category'])
    {
        return null;
    }
    $score = 30;
    $reasons = array('品目が一致');

    // 日付 (拾われた日が、落とした日より前なら候補外)
    $diff = (int)round((strtotime($item['found_date']) - strtotime($cond['lost_date'])) / 86400);
    if ($diff < 0)
    {
        return null;
    }
    if ($diff == 0)     { $score += 15; $reasons[] = '落とした当日に拾得'; }
    elseif ($diff == 1) { $score += 12; $reasons[] = '翌日に拾得'; }
    elseif ($diff <= 3) { $score += 8;  $reasons[] = "{$diff}日後に拾得"; }
    elseif ($diff <= 7) { $score += 4;  $reasons[] = "{$diff}日後に拾得"; }

    // 色
    if ($cond['color'] != '')
    {
        if ($cond['color'] == $item['color'])
        {
            $score += 20;
            $reasons[] = '色が一致';
        }
        elseif (is_near_color($cond['color'], $item['color']))
        {
            $score += 10;
            $reasons[] = '近い色';
        }
    }

    // 場所
    if ($cond['location_id'] > 0)
    {
        if ($cond['location_id'] == (int)$item['location_id'])
        {
            $score += 25;
            $reasons[] = '同じ場所';
        }
        elseif ($cond['building'] != '' && $cond['building'] == $item['building'])
        {
            $score += 12;
            $reasons[] = '同じ建物';
        }
    }

    // キーワード (英数字の大文字・小文字、全角・半角の違いは無視して比べる)
    $features = u_normalize($item['features']);
    $hit = 0;
    foreach ($cond['keywords'] as $w)
    {
        $w2 = u_normalize($w);
        if ($w2 !== '' && strpos($features, $w2) !== false)
        {
            $hit++;
            $reasons[] = '「' . $w . '」を含む';
        }
    }
    $score += min(10, $hit * 5);

    return array('score' => $score, 'reasons' => $reasons);
}

// 検索条件に合う拾得物を、一致度の高い順に並べて返す
function search_items($cond)
{
    // 照会できる状態 (保管中・照会中) の拾得物だけを対象にする
    $items = db_fetch_all(
        'SELECT i.*, l.name AS location_name, l.building
           FROM items i JOIN locations l ON i.location_id = l.id
          WHERE i.status IN (\'stored\', \'claimed\') AND i.category = ?',
        array($cond['category']));

    $results = array();
    foreach ($items as $item)
    {
        $m = match_score($cond, $item);
        if ($m === null || $m['score'] < MATCH_MIN_SCORE)
        {
            continue;
        }
        $item['score'] = $m['score'];
        $item['reasons'] = $m['reasons'];
        $results[] = $item;
    }

    // 一致度の高い順、同じなら拾得日の新しい順
    usort($results, function ($a, $b) {
        if ($a['score'] != $b['score'])
        {
            return $b['score'] - $a['score'];
        }
        return strcmp($b['found_date'], $a['found_date']);
    });
    return array_slice($results, 0, MATCH_MAX_RESULTS);
}
