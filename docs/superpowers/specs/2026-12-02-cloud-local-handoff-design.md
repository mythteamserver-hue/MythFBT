# B2BMarket 雲端與本地 AI 交接設計

日期：2026-12-02（Asia/Taipei）

狀態：H1 已授權並完成實作；H2/H3 尚未實作。下列整體架構包含後續提案，不表示全部能力已可用。操作與驗證見 [H1 執行紀錄](../plans/2026-12-02-cloud-local-handoff-progress.md)。

範圍：H1 手動交接、H2 受控啟動與交還。H3 自動觸發不在本次範圍。

## 1. 目的與現況

雲端負責需求拆解、架構與差異審查；額度不足時，本地模型接續明確交辦的論壇任務。額度恢復後，雲端從檔案與實際差異接手，無須依賴完整聊天歷史。

已確認的現況：

- 論壇工作資料夾為 `E:\Projects\B2BMarket`，Laravel 宿主在 `src`，論壇核心在 `src/packages/forum-core`。
- 模型為 Ollama `b2bmarket-coder:latest`，服務在 `127.0.0.1:11434`，上下文為 32768；已驗證中文回覆及工具讀檔。這些測試不等於完整程式修改流程已驗收。
- 現有外部入口為 `E:\AI\Start-B2BMarket-LocalAI.ps1`；本階段不修改它。H2 的新入口置於論壇工作資料夾內，不能把外部舊入口視為已納入協作鎖。
- 工作樹有大量既有修改與未追蹤檔案，僅保存 Git HEAD 不足以交接；也不能將未提交內容當成可丟棄資料。
- 既有 release 建置只收集 `src` 與 `docker`，本工具置於根目錄 `tools/ai`，不加入網站路由、論壇資料表或正式安裝檔。
- `src/phpunit.xml` 設定 SQLite 記憶體測試資料庫；本地是否具備 PDO SQLite、GD 等必要擴充仍須逐項檢查，不假定本機能執行先前容器內的全部測試。

## 2. 決策與邊界

採用 PowerShell 7、Git、JSON 檔案與既有 Ollama/Codex CLI，不新增 Laravel、Node 或第三方 PowerShell 依賴，不增加服務、埠號或排程。

- 可修改的專案根目錄固定為 `E:\Projects\B2BMarket`；不得改成較大的 `E:\Projects` 或由任務 JSON 覆寫。
- 模型工具使用 workspace-write 沙箱、禁止權限提升、禁止工具網路連線，不開啟 apps、plugins 或外部 MCP 工具。
- 禁止修改其他專案、工作區外檔案、外部啟動器、全域/系統設定、登錄檔、防火牆或服務。
- 禁止安裝依賴、下載模型、部署、對正式資料庫執行 migration、操作 Docker、建立 tag、commit、push、reset 或 stash。額外動作必須另成明確授權的任務，不能在本流程自動執行。
- 預設任務不包含刪檔與改名；需要時須在任務中明列操作及全部來源/目的路徑。
- 一次只啟動一個本地任務，不建立子代理或背景任務。預設最長 900 秒，逾時保留現場並標記 blocked，不自動重跑。
- 外部舊啟動器、任意編輯器與未接入工具的雲端聊天不受協作鎖控制；開始本地工作前必須由操作者確認雲端已停止修改。

## 3. 額度與啟動方式

H1/H2 只接受操作者的切換指令及手動 `/status` 紀錄，不假設能讀取桌面版即時額度，也不修改既有額度政策。最近一次人工基準為上下文 71%、5 小時 99%（凌晨 2:07 重設）、7 天 100%（12 月 9 日重設）；它只是歷史讀數，不是可供自動判斷的即時餘額。

H3 日後才評估明確的額度錯誤。一般 HTTP 429、逾時、模型速度慢、認證失敗及網路中斷不能直接當成額度耗盡，更不能在原程序尚未停止時重送同一任務。

操作流程：

```text
雲端拆解任務 → 操作者停止雲端修改 → 保存工作樹與任務基準
    → 檢查範圍、環境與鎖 → 本地處理一個任務
    → 寫入差異/驗證結果 → 本地退出並交還
    → 雲端審查 → 補足驗證 → 完成
```

不是在此聊天內原地切換模型；本地使用獨立 CLI 與明確交接資料。

## 4. 目錄與資料來源

H1 已建立工具/模板及 NewTask、Prepare、Status；H2 相關執行紀錄/狀態屬未來路徑。本次測試未建立正式 active task：

| 路徑 | 責任 |
| --- | --- |
| `tools/ai/Handoff.ps1` | 操作者入口與固定 Action 分派，不接受任意 shell 字串執行 |
| `tools/ai/Handoff.psm1` | 任務驗證、基準、狀態、互斥鎖、本地子程序與結果檢查 |
| `tools/ai/tests/Handoff.Tests.ps1` | 無第三方依賴的驗收入口，測試資料只放在專案內 |
| `tools/ai/templates/task.example.json` | 可人工編輯的任務描述範例，沒有密碼或實際執行狀態 |
| `.ai/handoff/active.json` | 目前任務 ID 指標，不重複保存任務狀態 |
| `.ai/handoff/tasks/<id>/task.json` | 任務意圖、範圍、驗收條件與設定；Prepare 後固定其雜湊 |
| `.ai/handoff/tasks/<id>/state.json` | 唯一狀態來源：狀態、owner、revision、程序身分與時間 |
| `.ai/handoff/tasks/<id>/baseline.json` | HEAD、Git 狀態及檔案雜湊，不存原始敏感內容 |
| `.ai/handoff/tasks/<id>/preimages/` | 僅備份允許修改檔案的交接前內容，供人工恢復，禁止備份敏感檔案 |
| `.ai/handoff/tasks/<id>/progress.md` | 人類可讀的進度與阻礙，不是狀態機輸入 |
| `.ai/handoff/tasks/<id>/verification.json` | 檢查名稱、起訖時間、exit code 與 pass/fail/blocked/not_run |
| `.ai/handoff/tasks/<id>/result.md` | 本地結果、差異、未驗證項目與下一步 |
| `.ai/handoff/control.lock` | 執行器持有的全工作區互斥檔案控制代碼 |
| `.ai/handoff/runtime/` | 專案專用 CODEX_HOME、受限暫存與去敏紀錄 |

`.ai/handoff/` 在實作時加入根 `.gitignore`；模板、工具及設計文件可納入 Git。網站產品資料與開發交接資料分開，不存入論壇資料庫。敏感檔案、完整聊天歷史、環境變數、認證檔及完整 `.env` 不加入交接。

## 5. 任務契約

`task.json` schema version 固定為 1，必要欄位：

| 欄位 | 規則 |
| --- | --- |
| `schema_version` | 整數 1；其他版本拒絕 |
| `task_id` | UUID；NewTask 建立執行目錄後，須與目錄名稱一致；輸入模板不受目錄名稱限制 |
| `title`, `objective` | 說明本次單一工作，不授予後續任務權限 |
| `allowed_paths` | 非空、相對於固定專案根目錄的明確檔案路徑；第一版不接受 glob |
| `operations` | create/update；delete/rename 須額外明列，不可隱含授權 |
| `acceptance` | 非空的具體驗收條件 |
| `verification` | 固定檢查 ID 與結構化參數，不接受可執行字串 |
| `timeout_seconds` | 預設 900，1 至 900 的整數 |

拒絕絕對路徑、`..`、UNC、裝置路徑、NTFS alternate data stream、大小寫變體繞過、符號連結/junction 的外部指向與不存在檔案之父目錄的 reparse point。拒絕 `.git`、`.codex`、`.agents`、`.ai/handoff`、`tools/ai` 及認證/環境檔案作為模型修改目標。不得追蹤連結讀取工作區外內容以建立備份。

baseline 保存 HEAD、index tree、tracked/untracked/deleted 的檔案狀態與 SHA-256。來源清單用 Git 的 NUL 分隔格式處理空白與中文檔名；排除已忽略檔案、`.ai/handoff/` 與禁止收集的敏感檔案。允許目標中的既有未提交內容須保存 preimage，不能以 HEAD 取代它。

基準核對發生在 Prepare 後、開始本地之前及結束之後。HEAD/index 改變、範圍外來源改變、task.json 被改動，或交接後其他程序改檔，都阻止自動完成。原始檔案範圍清單與任務設定由執行器保存在記憶體，不信任模型改寫的狀態或結果。

## 6. 狀態與單一修改者

| 狀態 | owner | 進入條件/動作 |
| --- | --- | --- |
| `draft` | none | NewTask 驗證並建立描述，尚不可啟動模型 |
| `handoff_ready` | none | Prepare、操作者確認目前修改者已停止、保存基準與 preimage |
| `local_running` | local | ToLocal 取得互斥鎖、核對基準、啟動指定本地子程序 |
| `review_required` | none | 子程序退出、範圍檢查通過、必要檢查均通過；仍待雲端/人工審查 |
| `blocked` | 已確認退出為 none；尚未確認為 local | 驗證失敗、逾時、程序中斷、檔案範圍衝突或必要測試不可執行 |
| `cloud_review` | cloud | ToCloud 確認本地停止並核對差異後交還，人工審查可修正 |
| `completed` | none | Complete 接收明確審查確認，且必要驗證均通過 |

Prepare 只允許從 draft、cloud_review 進入 handoff_ready；ToLocal 只接受 handoff_ready。ToCloud 只接受 review_required，或已確認子程序退出且 owner=none 的 blocked，不能搶走 local_running。Complete 只接受 cloud_review；blocked 不能直接完成。Recover 只能使已失去修改者的任務進入 blocked，不直接恢復執行。

執行器以 `FileShare.None` 持有 control.lock，涵蓋本地子程序及結果收集全程。狀態更新使用同目錄暫存檔與原子替換；每次變更須核對 task ID、revision 與 run ID。鎖檔存在不等於鎖仍有效：需嘗試取得 OS handle，再核對程序 PID、開始時間與 run ID。PID 重用、雲端 owner 未交還及任務狀態不一致時拒絕自動接手；恢復須由操作者明確執行 Recover。

雲端 owner 是協作標記，不是可驗證的遠端 OS 程序。鎖不能阻止同一 Windows 帳號下的未受控編輯器，工作區沙箱也不等同每個 allowed_path 都有 OS 層級保護；allowed_paths 以提示約束、基準及事後檢查共同驗證，越界即 blocked。若要求防禦惡意模型對工作區內控制檔的篡改，需另設 OS 身分或更細的 ACL，不在本版宣稱已具備。

## 7. 驗證與中斷

- 本地子程序與驗證程序都在既定工作區沙箱內執行；主控程序不可將模型輸出當成 PowerShell 指令執行，不用 Invoke-Expression。
- 每個檢查使用程式碼內固定 ID：`git-diff-check`、`php-lint`、`phpunit-files`。參數只允許任務已宣告範圍與明確測試路徑；不允許任務定義任意執行檔、環境變數、腳本或 Composer scripts。
- PHP lint 只檢查本次修改的 PHP。phpunit-files 執行前檢查 PHP/PDO SQLite 與測試所需擴充、vendor 是否已存在，固定 APP_ENV=testing、DB_CONNECTION=sqlite、DB_DATABASE=:memory:、DB_URL 空值，避免沿用正式連線。不自動補裝。
- 測試框架在隔離 SQLite 記憶體內建立測試 schema 與正式 migration 不同；只在交辦任務明列此測試時允許。需要 PostgreSQL、GD、外部服務或容器而未具備條件時標記 blocked，交由雲端後續在既有授權環境驗證。
- exit code 0 不足以表示完成：必要測試跳過、模型自稱成功、空結果或缺少驗證紀錄都不能通過 Complete。
- 逾時/失敗只停止本次記錄的子程序及其子程序；核對 PID、開始時間與 run ID，不以名稱停止所有 codex、Ollama、Docker 或網站程序。確認退出後才釋放 owner；若無法確認則保留 blocked 狀態並拒絕新任務。
- 不自動回滾、刪除工作成果或覆蓋既有內容。保留 partial changes、preimage 與錯誤，交由人工決定修正或恢復。

## 8. 預計操作介面

以下介面中 NewTask、Prepare、Status 已在 H1 實作；ToLocal、ToCloud、Complete、Recover 仍是設計，不可當成可用命令執行：

```powershell
pwsh -File tools/ai/Handoff.ps1 -Action NewTask -TaskPath tools/ai/templates/task.example.json
pwsh -File tools/ai/Handoff.ps1 -Action Prepare -TaskId <UUID> -ConfirmWriterStopped
pwsh -File tools/ai/Handoff.ps1 -Action Status
pwsh -File tools/ai/Handoff.ps1 -Action ToLocal -TaskId <UUID>
pwsh -File tools/ai/Handoff.ps1 -Action ToCloud -TaskId <UUID> -ConfirmWriterStopped
pwsh -File tools/ai/Handoff.ps1 -Action Complete -TaskId <UUID> -ConfirmReviewed
pwsh -File tools/ai/Handoff.ps1 -Action Recover -TaskId <UUID> -ConfirmWriterStopped
```

Status 在額度耗盡時也能由操作者直接執行，不呼叫任何模型。執行任務前讀取必要專案規則與任務文件，不自動載入全部技能；不偽裝擁有這段完整對話。

## 9. 階段驗收與交付

| 階段 | 交付 | 完成條件 |
| --- | --- | --- |
| 本次設計 | 本文件及實作計畫 | 文件連結/路徑檢查、git diff --check；無功能程式變更 |
| H1 | 模板、驗證、基準、手動交接、Status | 髒工作樹不被覆蓋；路徑/敏感檔案/JSON 錯誤遭拒；不用模型也可交接 |
| H2-A | 狀態、鎖、受控啟動、逾時與交還 | 兩個控制程序只能有一個修改者；失敗、殘留狀態與 PID 重用不會自動重跑 |
| H2-B | 受限修改、驗證結果與回收 | 完成一個隔離的小任務；範圍外寫入遭拒；範圍內越界被攔截完成；必要測試失敗/缺失時 blocked |

每階段失敗立即停在該階段修正，不建立新版本 tag、不部署。階段結束報告實際檔案、通過/失敗/未執行項目與待辦，再記錄操作者 `/status` 及下一階段授權。
