# MCP Servers 日本語版デモ

公式レジストリ `https://registry.modelcontextprotocol.io/v0/servers` を利用した、MCP Server カタログの日本語サンプルサイトです。PHP で実装しており、レジストリにアクセスできない場合は同梱のサンプルデータで表示します。

## 使い方

1. PHP の組み込みサーバーで起動します。
   ```bash
   php -S localhost:8000
   ```
2. ブラウザで `http://localhost:8000` を開くと検索 UI が表示されます。

## 機能
- レジストリ API からサーバー一覧を取得 (失敗時はサンプルデータにフォールバック)
- キーワード・言語・タグによるフィルタリング
- 日本語 UI とシンプルなカードレイアウト
