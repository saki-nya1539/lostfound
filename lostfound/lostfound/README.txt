学内落とし物マッチングシステム  (Webプログラミング 第12-14回課題)

■ 設置方法 (授業配布の Docker 環境の場合)
1. この lostfound フォルダを、仮想サーバの /home/sspuser/public_html/ にコピーする
     docker cp lostfound sspc:/home/sspuser/public_html/
2. ブラウザで次を開き、「セットアップする」ボタンを押す
   (データベース lostfound とテーブルを作成し、初期ユーザ・場所・サンプルデータを登録する)
     http://127.0.0.1:10800/~sspuser/lostfound/setup.php
3. 次の URL からログインする
     http://127.0.0.1:10800/~sspuser/lostfound/index.php

  ※ データベースの接続情報は config.php にある (127.0.0.1 / root / dbpass)
  ※ setup.php をもう一度開くと、管理者のIDとパスワードを入れて初期状態に戻せる

■ 初期ユーザ
  ユーザID   パスワード    氏名        役割
  admin      Admin2026     山本 管理   管理者
  staff01    Staff2026     中村 窓口   窓口スタッフ
  g2400001   Student001    田中 太郎   学生
  g2400002   Student002    鈴木 花子   学生
  g2400003   Student003    佐藤 次郎   学生

■ ファイル構成
  index.php          入口。遷移名と処理する関数の対応表で画面を振り分ける
  setup.php          データベース・テーブルの作成と初期データの登録
  config.php         接続情報・選択肢・保管期限などの設定
  style.css          スタイルシート
  lib/db.php         データベース操作 (プリペアドステートメント、トランザクション)
  lib/common.php     共通部品 (HTMLのヘッダ、セッション、CSRF対策、入力チェック)
  lib/match.php      一致度の計算と検索
  pages/auth.php     ログイン・ログアウト・パスワード変更・ホーム
  pages/student.php  学生: 検索・詳細・照会の申請・マイページ
  pages/item.php     拾得物の登録・修正・削除 (学生・窓口スタッフ共通)
  pages/staff.php    窓口スタッフ: ホーム・照会の審査・拾得物の管理・処分
  pages/admin.php    管理者: ユーザ管理・場所の管理・統計
