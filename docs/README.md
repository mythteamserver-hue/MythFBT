# 文件索引與分類

新開發者從 [本地網站開發](development/README.md) 開始；使用本地模型從 [本地 AI 操作](development/local-ai.md) 開始。

| 分類／資料夾 | 應放內容 | 本次入口 |
| --- | --- | --- |
| `development/` | 安裝、啟動、測試、AI 工具、實際除錯紀錄 | [本地開發](development/README.md)、[AI 操作](development/local-ai.md)、[紀錄](development/local-ai-history.md)、[交接](development/handoff.md) |
| `architecture/` | Domain、資料來源、路由、身分與執行環境 | [架構導覽](architecture/README.md) |
| `plugins/` | 插件 SDK、掛載名稱、用途、權限與範例 | [插件入口](plugins/README.md) |
| `releases/` | GitHub、原始碼／MSI／ZIP 發布與驗證 | [公開發布準備](releases/github-preparation.md) |
| `superpowers/specs/` | 有日期的設計規格；必須標示實作狀態 | [雲端／本地設計](superpowers/specs/2026-12-02-cloud-local-handoff-design.md) |
| `superpowers/plans/` | 階段計畫、核取項目與執行紀錄 | [H1/H2 計畫](superpowers/plans/2026-12-02-cloud-local-handoff.md)、[H1 紀錄](superpowers/plans/2026-12-02-cloud-local-handoff-progress.md) |

既有文件維持位置以保留連結：[串接手冊](forum-integration-manual.md)、[核心 README](../src/packages/forum-core/README.md)、[MSI／ZIP 指引](../release/安裝說明.md)。分類入口連向唯一原文，不複製多份不同版本。

## 文件維護

- 標明日期、適用版本／環境與「已驗證、未驗證、提案」。不把模型自述當成測試結果。
- 說明命令在哪個目錄執行、是否寫檔、是否下載、是否使用資料庫或建立外部資源。
- 公開文件使用範例網址與占位值，不放真實密碼、Token、使用者資料、安裝代碼或聊天匯出。
- 設計與執行紀錄保留差異：H1 已實作不代表 H2／H3 已完成。
