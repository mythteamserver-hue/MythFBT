# SDD ledger — plan: docs/superpowers/plans/2026-12-02-cloud-local-handoff.md

## 本次授權與範圍

- 操作者已授權 H1 實作；H2 仍等待下一階段授權。
- 開工人工額度基準：上下文 65%、5 小時 88%（凌晨 2:07 重設）、7 天 98%（12 月 9 日重設）。不是即時額度偵測。
- 另授權前後台三欄串接設計與具名串接手冊；`1u/4` 已確認為未輸入完成，不推定欄寬，不實作頁面。

## Rulings

- 在明確指定的論壇工作資料夾新增獨立工具，不切換分支/搬移既有大量未提交內容，不建立外部 worktree，不碰外部 E:\AI 啟動器。
- H1 只支援 create/update，明確拒絕 delete/rename；其他操作需未來擴充任務契約，不假設一個文字理由就授予刪改權限。
- H1 NewTask/Prepare 的短生命週期互斥只保護 metadata 寫入，不代表 H2 的全工作期修改者鎖已完成。
- Windows PowerShell 對 File.Replace 的一般 $null 會繫結成空字串；使用 NullString.Value 實作真正 null backup path，並以真實檔案測試確認。
- 所有測試使用專案內獨立 fixture Git repo，不提交任何 commit，不 stage 實際專案。fixtures 清除前核對固定根路徑；junction 先以 Directory.Delete 刪除連結本身。
- Git 忽略的檔案不能成為隱形修改目標；Prepare 對既有及新目標皆檢查 check-ignore，拒絕忽略路徑。

## Pre-flight

- Task 1 的 Read-HandoffTask/Resolve-HandoffPath 為 Task 2 的唯一契約/目標路徑入口。
- Task 2 的基準、狀態與備份路徑亦驗證 reparse points；H2 後續不可繞過這些入口。
- 未修改 Laravel src 程式，故本階段不執行 migration、route 修改或網站發行。

## 完成與驗證

- Task 1: complete — 先觀察模組缺失失敗，再補實作；後續新增敏感 JSON、巢狀保護路徑與短檔名繞過測試，均先失敗再修正。
- Task 2: complete — 先觀察 Get-HandoffSnapshot 缺失失敗；實作後修正原子替換；新增忽略新目標與 tracked 分類回歸，均驗證失敗後修正。
- 最終工具測試：41 項通過；3 個 PowerShell 檔案語法通過；正式入口 Status 實測回傳 state=none，不建立任務。文件連結、既有及新增檔案空白檢查通過，測試 fixtures 已清除。
- 本階段沒有修改 Laravel route、migration 或會員/管理員 ownership policy，因此未執行網站 feature tests、migration status 或 route check；任務範圍/路徑拒絕與備份保護由上述工具測試驗證。
- H2 狀態機、受控模型執行、ToLocal/ToCloud/Complete/Recover 未實作。沒有自動交接或自動額度監控。

## H1 操作入口

從論壇工作資料夾執行，下面 Status 現在可用且不呼叫模型：

```powershell
pwsh -NoProfile -File tools/ai/Handoff.ps1 -Action Status
```

建立真實任務前先將模板複製為論壇內的非敏感 JSON，換上新的 UUID、明確 allowed_paths 與驗收條件，再使用：

```powershell
pwsh -NoProfile -File tools/ai/Handoff.ps1 -Action NewTask -TaskPath <專案內任務JSON路徑>
pwsh -NoProfile -File tools/ai/Handoff.ps1 -Action Prepare -TaskId <UUID> -ConfirmWriterStopped
```

H1 不取代既有 active task，也不啟動模型；部分備份或狀態毀損會拒絕覆寫並保留現場，等待人工處理。Prepare 是操作者確認原修改者已停止之後的手動檢查點。

待辦：操作者補完三欄需求；取得新的 `/status` 與 H2-A 授權後，才開始下一階段。

## 實際檔案

- 新增：`tools/ai/Handoff.ps1`、`tools/ai/Handoff.psm1`、`tools/ai/templates/task.example.json`、`tools/ai/tests/Handoff.Tests.ps1`。
- 新增：`docs/forum-integration-manual.md`、本執行紀錄。
- 更新：根 `.gitignore`（忽略 runtime 交接資料）、原 H1/H2 設計與實作計畫的狀態/核取項目。
- 未修改：Laravel 功能、外部啟動器、系統設定、防火牆及正式安裝檔。
