# SkillPort の配備と運用

単一ホスト上で Apache/PHP、PostgreSQL 17、Moodle cron を Docker Compose で動かします。初回は Docker Engine、Compose v2.13 以降、Git、OpenSSL、POSIX シェル、および Docker Hub・Composer・Moodle 日本語言語パック配布先への HTTPS 接続が必要です。以下のコマンドはチェックアウトのルートから始めます。

Moodle 本体、専用プラグイン、固定した Composer 依存はアプリイメージに組み込みます。Web と cron が同じイメージを使用し、実行中のコードはホストの共有フォルダーに依存しません。PostgreSQL と Moodle のアップロードデータは別々の名前付きボリュームに保存します。初回起動はイメージのビルドと DB の初期化に数分かかります。

## ローカルで試す

```sh
./skillport-deploy/start.sh
```

[受講ポータルを開く](http://localhost:8087/local/skillport/)。初回に日本語表示、学習ポータルへのナビゲーション、教材、試用受講者を用意します。

| ユーザー名 | 初期パスワードの項目 | 用途 |
| --- | --- | --- |
| `skillport.learner` | `LEARNER_PASSWORD` | 「はじめてのPLC制御」に登録済みの受講者 |
| `admin` | `ADMIN_PASSWORD` | コース、ユーザー、成績の管理 |

パスワードはホストの `skillport-deploy/.runtime/logins` を管理者の端末で確認します。ファイルの権限は `0600` です。パスワード変更後は Moodle に登録した新しい値でログインします。

別のポートで初回起動する場合は `SKILLPORT_PORT=8090 ./skillport-deploy/start.sh` を実行します。以後は `skillport-deploy/.env` の `SKILLPORT_PORT` を編集して再実行します。ローカル環境では外部メール送信を停止します。

## HTTPS で本番公開する

1. 本番専用のチェックアウトと永続ディスクを用意します。下記の設定例では同一ホストの Caddy が TLS を終端し、Moodle は専用ドメインのルートで動作します。DNS をホストに向け、外部から Caddy の TCP 80/443 に接続できるようにします。
2. 次のコマンドで設定ファイルを作ります。初回のみ実行します。

   ```sh
   cd skillport-deploy
   umask 077
   cp -n production.env.example .env
   ```

3. `.env` の `SKILLPORT_PUBLIC_URL` を実際の公開 HTTPS URL に、`SKILLPORT_ADMIN_EMAIL` を受信可能な管理者アドレスに変更します。URL は末尾のスラッシュを省略します。DB パスワードは初回に生成されます。プライベートな設定ファイルとして保管してください。設定はシェルと Compose の両方で読める `KEY=value` 形式にします。
4. ホスト上の Caddyfile に次のサイトブロックを追加し、ドメインを実際の値に変更して Caddy の設定を反映します。

   ```caddyfile
   lms.example.org {
       reverse_proxy 127.0.0.1:8087
   }
   ```

5. `./start.sh` を実行します。公開 URL に `/local/skillport/` を付けて開き、`admin` でログインし、初期パスワードを変更します。本番では試用受講者を作成しません。「サイト管理 → サーバ → メール → 送信メール設定」で SMTP を設定し、テストメールの到着を確認します。

| 設定 | 用途 |
| --- | --- |
| `SKILLPORT_MODE` | `production` で HTTPS 終端、Secure Cookie、本番のメール送信を有効化。`local` は端末内の試用環境。 |
| `SKILLPORT_PUBLIC_URL` | Moodle の `wwwroot`。すべての利用者が使用する単一の HTTPS オリジン。 |
| `SKILLPORT_BIND` / `SKILLPORT_PORT` | ホスト側で Apache に転送するアドレスとポート。既定は `127.0.0.1:8087`。別ホストのプロキシの場合は専用のプライベートアドレスを指定し、転送元のアクセスをプロキシだけに制限。 |
| `COMPOSE_PROJECT_NAME` | 環境ごとに固有の Compose 名を使用。本番例は `skillport-production`。この名前に対応するボリュームに接続します。 |
| `SKILLPORT_PHP_IMAGE` / `SKILLPORT_DB_IMAGE` | 既定は `moodlehq/moodle-php-apache:8.4` と `postgres:17-alpine`。検証済みのイメージを再現するには、タグを含むイメージ名の末尾に `@sha256:…` を付けた参照を指定。 |

Apache は Moodle の `public/` を配信します。DB ポートはホストに公開しません。プロキシからはクライアントの `Host` を保った HTTP 要求を転送してください。Moodle は固定の `wwwroot` と `sslproxy=true` を使用します。PHP イメージの上流用途は Moodle 開発環境です。この構成では Xdebug を無効化し、エラーをログに出力し、アプリイメージ内のソースを稼働中の Web と cron で共有します。[PHP イメージの仕様](https://github.com/moodlehq/moodle-php-apache)・[Moodle の設定例](https://github.com/moodle/moodle/blob/main/config-dist.php)・[Caddy の転送ヘッダー](https://caddyserver.com/docs/caddyfile/directives/reverse_proxy#headers)

## 停止、再開、動作確認

以下はすべて `skillport-deploy/` 内で実行します。

```sh
docker compose ps
docker compose logs --tail 50 web cron
docker compose stop
./start.sh
```

停止・再開後も成績・アカウントは `postgres`、教材ファイル・言語パックは `moodledata` の名前付きボリュームに残ります。`docker compose down -v` は両方を削除します。通常の再起動では教材の再投入、受講者の再登録、サイト設定の上書き、パスワードの再発行は行いません。

cron コンテナは Moodle の定期処理を繰り返し実行します。サイト管理の「タスク → スケジュールタスク」と cron のログで処理の最終実行時刻を確認してください。初回公開時はログイン、コース表示、ファイルのダウンロード、クイズ提出、メール受信を公開 URL から確認します。

### 初期化が途中で止まった場合

強制終了により `.runtime/start.lock` が残った場合は、別の起動・バックアップ・復元処理が動いていないことを確認し、空のロックディレクトリを `rmdir .runtime/start.lock` で取り除きます。

Moodle が DB テーブルを作る前に失敗した場合や、Moodle 本体のインストール後に言語パック・教材・試用受講者の準備が止まった場合は、元の `.env` で `./start.sh` を再実行します。直前のエラーを確認し、接続などの原因を解消してから再実行してください。

DB にテーブルがあり Moodle の初期設定が未完了と表示された場合は、既存の `postgres` と `moodledata` のボリュームを保全します。既存データが必要な場合は、[復元手順](#復元する)に従って、正常時のバックアップを空の復元先へ復元します。バックアップがなければ、ボリュームを保全した状態で、初回インストールのエラーをもとに復旧可否を調べます。

初回配備で引き継ぐデータがなければ、新しいチェックアウトの `skillport-deploy/` に `.env` を作り、未使用の `COMPOSE_PROJECT_NAME` と `SKILLPORT_PORT` を指定します。ほかの設定は配備モードに合わせて設定し、そのディレクトリで `./start.sh` を実行します。公開時はプロキシの転送先ポートも合わせます。

## バックアップ

ホスト上のソースツリーの外に、アクセスを制限したバックアップ親ディレクトリを用意してください。引数はその下に新規作成する絶対パスです。次の例は書き込みを止めて PostgreSQL ダンプと `moodledata` を同時点で取得し、開始時に稼働していた Web と cron を再開します。

```sh
./backup.sh "/srv/skillport-backups/$(date +%Y%m%d-%H%M%S)"
```

バックアップには DB、教材ファイル、運用設定（DB パスワードを含む）、存在すれば初期ログイン情報、Git コミット、コンテナのイメージ情報が入ります。`complete` は両アーカイブの読み取りを確認した印です。同じコミットのコードと固定したイメージを別途保管し、バックアップ一式を暗号化した別ストレージに転送してください。Caddy の設定と証明書はプロキシ側でもバックアップします。

## 更新する

1. 更新対象のコミットとイメージをテスト環境で確認し、運用担当者と停止時間を決めます。コードの変更は事前にコミットします。
2. 本番で `./backup.sh "/srv/skillport-backups/更新前の固有名" --leave-stopped` を実行します。完了すると Web と cron は停止したままです。
3. 親ディレクトリのチェックアウトを検証済みコミットに切り替えます。同じ `.env` とボリュームを保持します。必要に応じて検証済みのイメージ参照を `.env` に反映し、`docker compose pull db` を実行します。
4. `./start.sh --upgrade` で固定バージョンの Composer 依存を含むアプリイメージをビルドし、Moodle の DB 更新、キャッシュ削除、Web と cron の起動を行います。公開 URL のログイン・講座・成績と cron を確認します。

失敗した場合は停止状態で原因を確認します。元に戻す場合は、更新前のコミット・イメージ、DB ダンプ、`moodledata` を組み合わせて下記の手順で復元します。PostgreSQL のメジャーバージョンを変更する場合は新しいボリュームへの論理移行を別途計画してください。

## 復元する

同一の公開 URL を使う別ホストへの復旧を想定しています。本番とは独立した新規ホスト、または固有の Compose 名と空のボリュームを用意してください。

1. バックアップの `source.commit` に記録されたコミットを新規チェックアウトし、記録したイメージを使用します。配備ディレクトリに移動し、バックアップの `deployment.env` を権限 `0600` でコピーします。同一ホストで復元を試験する場合は、復元先の `.env` の `COMPOSE_PROJECT_NAME` と `SKILLPORT_PORT` を未使用の値に変更し、検証用プロキシまたはホスト名解決を使用します。

   ```sh
   cd skillport-deploy
   install -m 0600 /srv/skillport-backups/対象/deployment.env .env
   ./restore.sh /srv/skillport-backups/対象
   ```

2. スクリプトはバックアップの完了印・ソース版と復元先の空き状態を確認し、DB とファイルを復元して起動します。復元が途中で失敗した場合は、別の空の復元先で再実行します。
3. HTTPS の到達性、教材ファイル、成績、ユーザー、cron を確認し、元の稼働先を停止してから公開経路を切り替えます。初期パスワードを変更済みの管理者は、バックアップ取得時のパスワードを使用します。
