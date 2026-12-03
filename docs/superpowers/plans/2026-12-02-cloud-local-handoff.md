# B2BMarket Cloud/Local Handoff Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. 執行採單一代理，不啟動平行代理。H1（Task 1/2）已實作；H2（Task 3–5）尚未執行。詳見 [執行紀錄](2026-12-02-cloud-local-handoff-progress.md)。

**Goal:** 讓論壇在雲端額度不足時，透過明確交接資料與單一修改者控制，由既有本地模型接續一個授權任務。

**Architecture:** 專案內 PowerShell 工具管理 JSON 狀態與 Git/檔案基準，透過既有 Codex CLI/Ollama 啟動受限本地子程序。與 Laravel 執行期、資料庫、正式安裝檔及外部舊啟動器分離；不監測或猜測雲端即時額度。

**Tech Stack:** PowerShell 7、.NET 檔案 API、Git、現有 Codex CLI、Ollama；無新依賴。

**Spec:** [Cloud/local handoff design](../specs/2026-12-02-cloud-local-handoff-design.md)

## Global Constraints

- 專案根目錄固定為 `E:\Projects\B2BMarket`；只修改此目錄內交辦檔案。
- 模型固定為 `b2bmarket-coder:latest`、URL `http://127.0.0.1:11434`、上下文 32768。
- 初版一次一個本地任務，逾時預設 900 秒；不允許自動重試或並行代理。
- 不修改 `E:\AI` 內啟動器、不安裝依賴、不部署、不執行正式 migration、不使用 Docker、不修改防火牆/系統/全域設定。
- 工作樹現有內容須保留；禁止 commit/tag/push/reset/stash 及自動回滾。
- 模型工具與驗證皆使用 workspace-write、禁止權限提升、禁止工具網路；失敗立即停止該階段。
- 本計畫是待審設計的一部分；不得因核取項目存在而直接視為已授權實作或已通過測試。

## Review Focus

1. 髒工作樹、未追蹤/刪除檔案或路徑含中文/空白：基準不得丟失或誤認成新變更，歸 Task 1/2。
2. 絕對路徑、大小寫、`..`、UNC、ADS、reparse point：不能逃出範圍或讀取敏感內容，歸 Task 1/2/4。
3. 同時啟動、殘留鎖、PID 重用、主控或子程序崩潰：不得產生第二個修改者或誤殺別的程序，歸 Task 3/4。
4. 模型 exit 0 但驗證失敗、跳過或缺失，以及同一任務被重複提交：不得完成或自動重跑，歸 Task 3/5。
5. 非受控編輯器改檔、模型改寫任務/狀態/超出 allowed_paths：不得相信自報結果，須阻止完成並保存差異，歸 Task 2/4/5。

## 檔案與共同介面

第一版只建立下列可追蹤程式檔案：

- `tools/ai/Handoff.psm1`：實作所有狀態/檔案操作；初版不拆成多個框架或服務。
- `tools/ai/Handoff.ps1`：參數驗證與 Action 分派。
- `tools/ai/templates/task.example.json`：無實際執行任務的範例。
- `tools/ai/tests/Handoff.Tests.ps1`：以原生 PowerShell/.NET assertions 執行真實邊界測試，不依賴未安裝的 Pester。
- 修改根 `.gitignore`，僅加入 `/.ai/handoff/`；其他內容保留。

模組使用以下明確介面，回傳 hashtable/PSCustomObject，錯誤以 throw 終止：

| 函式 | 輸入 → 輸出 |
| --- | --- |
| `Read-HandoffTask` | `[string] Path` → 已驗證 task hashtable |
| `Resolve-HandoffPath` | `[string] RelativePath` → 固定根目錄內、已核對實體父路徑的絕對檔案路徑 |
| `Get-HandoffSnapshot` | 無輸入，固定根 → HEAD/index/source entries 與 SHA-256 |
| `Compare-HandoffSnapshot` | `[hashtable] Before, After` → changed path/operation 清單 |
| `Save-HandoffState` | `[string] TaskId, [int] ExpectedRevision, [hashtable] Next` → 已原子保存的新 state |
| `Invoke-HandoffLocal` | `[string] TaskId` → state/result；完整持有鎖直到確認子程序退出 |
| `Invoke-HandoffVerification` | 已驗證 task、實際 changed paths → 固定檢查結果集合 |

測試僅對同一根目錄內的暫存 fixture 操作。production root 為固定值；測試子目錄由內部測試 context 指定且仍須位於此專案內，不能加上可供任務指定任意主機路徑的開關。

## Task 1 — H1：任務契約與安全路徑

**Files:** Create `tools/ai/Handoff.psm1`, `tools/ai/templates/task.example.json`, `tools/ai/tests/Handoff.Tests.ps1`.

**Interfaces:** 產出 `Read-HandoffTask`、`Resolve-HandoffPath`；後續任務不得略過它們直接採信 JSON。

- [x] 寫失敗案例：schema 不等於 1、儲存後的 UUID/執行目錄不符、空 allowed_paths/acceptance、timeout 非 1..900、未知 verification ID、未授權 delete/rename 一律拒絕；輸入模板路徑不套用執行目錄名稱檢查。
- [x] 寫失敗案例：`../`、絕對/UNC/裝置路徑、ADS、大小寫變體、junction 指向根外及新檔父目錄為 junction；`.env`、認證檔、`.git`、控制目錄與工具本身皆不可作為修改目標。
- [x] 執行 `pwsh -NoProfile -File tools/ai/tests/Handoff.Tests.ps1 -Group Contract`，確認案例先失敗，再以 Path API/父路徑檢查與 schema allowlist 做最小實作。
- [x] 重跑同命令；全部案例通過、fixtures 清除且沒有工作區外寫入，才進 Task 2。

## Task 2 — H1：基準、preimage 與手動入口

**Files:** Modify 模組/測試；Create `tools/ai/Handoff.ps1`；Modify 根 `.gitignore`。

**Interfaces:** 使用 Task 1 驗證結果，產出 `Get-HandoffSnapshot`、`Compare-HandoffSnapshot`、NewTask/Prepare/Status 操作。

- [x] 寫失敗案例：tracked 髒檔、未追蹤檔、刪除檔、中文/空白檔名、已 stage 變更都能區分；只改 HEAD 或 index 也會阻止交接；原有變更不會被覆蓋。
- [x] 寫失敗案例：Prepare 後有人改檔、狀態 JSON 中斷/毀損、敏感檔案及 junction 不被備份、runtime 資料不納入來源基準；preimage 等於交接時內容而非 HEAD。
- [x] 執行 `pwsh -NoProfile -File tools/ai/tests/Handoff.Tests.ps1 -Group Snapshot`，確認失敗後實作 Git NUL 清單、原子 JSON 保存及局部 preimage。
- [x] 實作 `-Action NewTask/Prepare/Status`；Prepare 要求 `-ConfirmWriterStopped`，Status 不呼叫模型且不改狀態。
- [x] 重跑 Contract/Snapshot 並執行 `git diff --check`；列出 H1 實際檔案、失敗/未執行項目，停止等待 `/status` 與 H2 授權。

## Task 3 — H2-A：狀態與互斥

**Files:** Modify 模組、入口與測試。

**Interfaces:** 使用已驗證 task/baseline，產出 `Save-HandoffState` 及設計文件第 6 節完整轉移表。Task 4 必須在相同鎖範圍內啟動/等待子程序。

- [ ] 寫失敗案例：完整合法/非法轉移矩陣、舊 revision、錯 task/run ID、blocked 直接 Complete、local_running 或尚未確認子程序退出的 blocked 被 ToCloud 搶走、缺少 ConfirmReviewed 皆遭拒。
- [ ] 寫真實雙程序案例：第一個持有 FileShare.None，第二個不能啟動修改者；鎖檔存在但無 handle 也不能跳過 Recover。
- [ ] 寫失敗案例：PID 重用、缺少程序開始時間、雲端 owner 未交還、主控崩潰後子程序仍存活時不得自動重跑。
- [ ] 執行 `pwsh -NoProfile -File tools/ai/tests/Handoff.Tests.ps1 -Group State`，先確認失敗，再實作原子狀態及互斥；僅 Recover 能將不完整執行移到 blocked。
- [ ] 重跑 Contract/Snapshot/State，驗證無第二個修改者且未殺掉其他 codex/網站程序，才進 Task 4。

## Task 4 — H2-A：受控本地子程序與中斷

**Files:** Modify 模組、入口與測試。

**Interfaces:** 實作 `Invoke-HandoffLocal(TaskId)`；消費前述基準與狀態，輸出中斷/子程序退出狀態，Task 5 才決定 review_required。

- [ ] 以測試用短生命週期子程序先測：exit 0/非 0、逾時、主控中斷、PID/開始時間不同、任務 JSON 被改寫、範圍外檔案改變；全部保存現場且不誤殺其他程序。
- [ ] 執行 `pwsh -NoProfile -File tools/ai/tests/Handoff.Tests.ps1 -Group Runner`，確認失敗後實作 900 秒上限、記錄 child identity 與確認退出才釋放 owner。
- [ ] 由目前桌面版實際套件位置找到 CLI，不修改 PATH。使用完整模型 tag，確認現有模型存在；不自動 pull 或啟動新服務。
- [ ] 參考已驗證外部入口的必要設定，但不修改它：獨立專案 CODEX_HOME、清除父桌面工具管線身分、32768、workspace-write、unelevated、approval never、工具網路關閉、apps/plugins/自動技能清單關閉。
- [ ] 子程序以 ProcessStartInfo.ArgumentList 傳參，不組合可執行字串；執行器不執行模型回傳指令。模型 prompt 使用任務 allowlist 與原有變更保留規則。
- [ ] 實際沙箱測試：專案 fixture 內可寫、工作區外寫入 handle 被拒；新增檔案指向根外的 reparse point 被拒。測試不得改寫外部檔案內容。
- [ ] 重跑 Runner/State 與 `git diff --check`；報告 H2-A 檔案與限制，停止等待 `/status` 與 H2-B 授權。

## Task 5 — H2-B：驗證、交還與完整示範

**Files:** Modify 模組、入口與測試。

**Interfaces:** 實作 `Invoke-HandoffVerification`、ToLocal/ToCloud/Complete/Recover 的完整結果處理；必要驗證不全通過只能 blocked。

- [ ] 寫失敗案例：模型說成功但改錯檔、exit 0 卻沒有必要測試結果、跳過測試、PHP/PDO SQLite/GD/vendor 缺失、驗證 timeout、重複提交相同任務及修改結果檔偽造狀態。
- [ ] 執行 `pwsh -NoProfile -File tools/ai/tests/Handoff.Tests.ps1 -Group Verification`，確認失敗後實作固定檢查 ID/參數校驗與紀錄；禁止 Invoke-Expression、任務自訂執行檔與環境覆寫。
- [ ] PHP 相關檢查在既定沙箱內使用測試環境與 SQLite 記憶體庫；不透過 Composer scripts 清快取/安裝，也不操作正式資料服務。必要條件缺失須 blocked。
- [ ] 使用 `storage/ai-handoff-fixtures/<UUID>/probe.php` 交辦一個小型 PHP 文字修改任務，先保存 preimage 與已知語法條件；不放在禁止模型修改的 tools/ai 或控制目錄。本地修改後由執行器做 php-lint、差異/範圍核對及 git-diff-check，再轉 review_required。
- [ ] 實際 ToCloud → 人工/雲端審查 → Complete；驗證無審查確認時不能完成。不得使用正式論壇功能或現有髒檔作為首次示範目標。
- [ ] 執行所有工具測試 `pwsh -NoProfile -File tools/ai/tests/Handoff.Tests.ps1 -Group All`、PowerShell ParseFile 及 `git diff --check`。清除本次 fixtures，核對原有工作樹。
- [ ] 報告通過、失敗、blocked/not_run，明確區分沙箱實測與協作限制；要求 `/status`，不自動進入 H3、部署或建立 tag。

## 本次設計檢查

- 設計與計畫連結必須可解析，兩份文件的狀態、Action、檔案名稱及限制須一致。
- 新增的設計文件不得帶入完整環境檔、密鑰或聊天歷史。
- 本階段只驗證文件與 `git diff --check`；沒有功能程式變更，不執行網站測試、migration、route 修改或發行建置。
