<?php
// ============================================================
// データベース操作の関数
//   SQL インジェクションを防ぐため、値はすべてプレースホルダ (?) と
//   mysqli_prepare() / mysqli_stmt_bind_param() で渡す。
// ============================================================

// データベースに接続する (1回の処理につき1回だけ接続し、使い回す)
function db()
{
    static $link = null;
    if ($link !== null)
    {
        return $link;
    }
    mysqli_report(MYSQLI_REPORT_OFF);
    $link = @mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);   // 失敗時の警告は出さず、下で案内する
    if (! $link)
    {
        show_fatal_error('データベースに接続できませんでした。セットアップ (setup.php) が済んでいるか確認してください。');
    }
    mysqli_set_charset($link, 'utf8mb4');
    return $link;
}

// プレースホルダ付きの SQL を実行する
//   $sql    : SQL 文 (値の部分は ? にする)
//   $params : ? に入れる値の配列
// SELECT の場合は mysqli_result、それ以外は true を返す
function db_execute($sql, $params = array())
{
    $link = db();
    $stmt = mysqli_prepare($link, $sql);
    if (! $stmt)
    {
        show_fatal_error('SQL の準備に失敗しました: ' . mysqli_error($link));
    }
    if (count($params) > 0)
    {
        // 値の型に合わせて型指定文字列を作る (整数は i、実数は d、それ以外は s)
        $types = '';
        foreach ($params as $p)
        {
            if (is_int($p))       { $types .= 'i'; }
            elseif (is_float($p)) { $types .= 'd'; }
            else                  { $types .= 's'; }
        }
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    if (! mysqli_stmt_execute($stmt))
    {
        $err = mysqli_stmt_error($stmt);
        mysqli_stmt_close($stmt);
        db_rollback_if_needed();
        show_fatal_error('SQL の実行に失敗しました: ' . $err);
    }
    $result = mysqli_stmt_get_result($stmt);
    if ($result === false)
    {
        // SELECT 以外 (INSERT, UPDATE, DELETE) の場合
        $GLOBALS['db_affected_rows'] = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);
        return true;
    }
    mysqli_stmt_close($stmt);
    return $result;
}

// SELECT の結果をすべて連想配列の配列で返す
function db_fetch_all($sql, $params = array())
{
    $result = db_execute($sql, $params);
    $rows = array();
    while ($row = mysqli_fetch_assoc($result))
    {
        $rows[] = $row;
    }
    mysqli_free_result($result);
    return $rows;
}

// SELECT の結果の最初の1行を返す (無ければ null)
function db_fetch_one($sql, $params = array())
{
    $rows = db_fetch_all($sql, $params);
    if (count($rows) == 0)
    {
        return null;
    }
    return $rows[0];
}

// SELECT の結果の最初の値を返す (件数を数えるときなどに使う)
function db_fetch_value($sql, $params = array())
{
    $row = db_fetch_one($sql, $params);
    if ($row === null)
    {
        return null;
    }
    return array_values($row)[0];
}

// 直前の INSERT で振られた id
function db_last_id()
{
    return mysqli_insert_id(db());
}

// 直前の UPDATE / DELETE で変更された行数
function db_affected()
{
    return $GLOBALS['db_affected_rows'];
}

// ----- トランザクション (複数の更新をまとめて行い、途中で失敗したら元に戻す) -----
function db_begin()
{
    mysqli_begin_transaction(db());
    $GLOBALS['db_in_transaction'] = true;
}

function db_commit()
{
    mysqli_commit(db());
    $GLOBALS['db_in_transaction'] = false;
}

function db_rollback_if_needed()
{
    if (!empty($GLOBALS['db_in_transaction']))
    {
        mysqli_rollback(db());
        $GLOBALS['db_in_transaction'] = false;
    }
}
