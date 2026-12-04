# B2BMarket（MythFBT）

Laravel Modular Monolith：Portal、Marketplace、Forum、Publishing 與共用會員／管理中心。論壇核心為自研套件，提供 Discuz 式論壇與插件擴充方向，不表示可直接安裝原生 Discuz! PHP 插件。

本儲存庫是完整開發原始碼；MSI／ZIP 是另外建置的發行產物。公開儲存庫為 [mythteamserver-hue/MythFBT](https://github.com/mythteamserver-hue/MythFBT)，原始碼提交與安裝版 Release 分開管理。

## 從哪裡開始

| 需求 | 指引 |
| --- | --- |
| 所有文件與資料夾分類 | [文件索引](docs/README.md) |
| 安裝開發環境、啟動測試站 | [本地網站開發](docs/development/README.md) |
| 用本地 AI 接手開發 | [本地 AI 操作](docs/development/local-ai.md) |
| 本地 AI 實際設定與除錯紀錄 | [開發紀錄](docs/development/local-ai-history.md) |
| 雲端／本地交接 H1 | [交接操作](docs/development/handoff.md) |
| 論壇／宿主架構與入口 | [架構導覽](docs/architecture/README.md) |
| 插件名稱、權限、路由與三欄提案 | [插件文件入口](docs/plugins/README.md) |
| 準備 GitHub 公開發布 | [發布檢查表](docs/releases/github-preparation.md) |
| 使用 Windows MSI／ZIP | [安裝與升級](release/安裝說明.md) |

## 資料夾

```text
src/                     Laravel 宿主、功能模組、測試及前端建置
  packages/forum-core/   論壇核心與插件合約
  packages/forum-board-rules/ 插件範例
docker/                  開發／發行用容器設定
release/                 ZIP、MSI 與中文安裝嚮導的建置原始碼
tools/ai/                雲端／本地 AI 交接工具（目前 H1）
docs/                    操作、架構、插件、發布及階段設計文件
.ai/handoff/             本機交接狀態／備份／紀錄（忽略，不公開）
dist/、backups/           本機產物與備份（忽略，不公開）
```

目前已包含論壇閱讀／發文／審核、公告更新、插件管理與 Shop、會員名牌／勳章／狀態條等功能。論壇版面卡片預設每列 3 格，後台可選 2／3／4／5 格，10 個預設版面各有與官方公告同風格的獨立長條圖牌；見 [版面排列與圖牌](docs/plugins/board-grid.md)。頁面左／中／右欄配置、拼圖式開發工具及 H2 自動受控交接仍是後續工作；不要把設計文件當成已完成能力。

## 開發原則

沿用共用 users、admins、authentication、authorization、PostgreSQL、Redis，不建立第二套會員。先閱讀 [Laravel 工作規則](src/AGENTS.md)，保留既有未提交內容，每次變更執行對應驗證。測試站只綁定 loopback；禁止把示範身分測試站公開。

本專案採 **GNU General Public License v3.0 only（SPDX: GPL-3.0-only）**，授權全文見 [LICENSE](LICENSE)。第三方元件與素材仍依各自授權，保留原有聲明；本專案授權不改寫它們的授權。公開發布前仍需完成第三方元件及素材來源核對。
