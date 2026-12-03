# 雲端與本地 AI 交接操作

## 可用狀態

H1 已實作 NewTask、Prepare、Status。H2 的 ToLocal、ToCloud、Complete、Recover 尚未實作；H1 不會自動呼叫模型，也不會自動偵測桌面版剩餘額度。

| 資料夾／檔案 | 用途 |
| --- | --- |
| `tools/ai/Handoff.ps1` | 操作者命令入口 |
| `tools/ai/Handoff.psm1` | 路徑/任務驗證、Git 基準、備份與狀態 |
| `tools/ai/templates/task.example.json` | 任務模板 |
| `tools/ai/tests/Handoff.Tests.ps1` | 工具測試，fixtures 只在專案內 |
| `.ai/handoff/tasks/<id>/` | 本機 task/state/baseline/preimages；忽略，不發布 |
| `.ai/handoff/runtime/` | 本機執行紀錄與暫存；忽略，不發布 |

## 使用順序

由根目錄執行 Status，不需 Ollama 或雲端額度：

```powershell
pwsh -NoProfile -File tools/ai/Handoff.ps1 -Action Status
```

將模板複製為專案內非敏感 JSON，使用新 UUID、明確檔案路徑、create/update 與驗收條件；不要把真實密碼或 .env 內容放進任務。檢查完成後：

```powershell
pwsh -NoProfile -File tools/ai/Handoff.ps1 -Action NewTask -TaskPath ./my-task.json
pwsh -NoProfile -File tools/ai/Handoff.ps1 -Action Prepare -TaskId <實際UUID> -ConfirmWriterStopped
pwsh -NoProfile -File tools/ai/Handoff.ps1 -Action Status
```

Prepare 前先停止雲端、編輯器或其他正在修改的程序。工具保存 dirty/untracked/deleted 檔案的基準與允許目標的交接前內容，不以 HEAD 覆蓋原檔。Status 顯示 baseline_matches=false 時先檢查差異，不繼續接手。

H1 同時只保留一個 active task，不提供刪除、重設或自動覆蓋既有交接的捷徑。部分備份、task hash 不符、JSON 毀損及環境條件缺失會停止；不要手動清除狀態後直接重跑，先保留現場供審查。

## 測試與限制

本階段工具測試曾通過 41 項。執行命令見 [本地開發](README.md)，實際機器結果應另行記錄。

工作區外寫入依沙箱限制；allowed_paths 是任務契約，並不等於每個允許檔案都有獨立 OS ACL。H2 完成前沒有全程修改者鎖；即使日後有協作鎖，也無法鎖住所有未接入的編輯器。不要讓雲端與本地同時改檔。

完整依據：[設計](../superpowers/specs/2026-12-02-cloud-local-handoff-design.md)、[計畫](../superpowers/plans/2026-12-02-cloud-local-handoff.md)、[H1 執行紀錄](../superpowers/plans/2026-12-02-cloud-local-handoff-progress.md)。
