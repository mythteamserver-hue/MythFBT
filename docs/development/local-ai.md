# 本地 AI 開發操作

本地 AI 用於開發本論壇，不是網站對訪客提供的聊天服務，也不要求把 Laravel 改寫成 AI 系統。模型推論不消耗此雲端對話額度；不會自動繼承此聊天歷史。

## 1. 環境與限制

- 已驗證的組合：Windows、PowerShell 7、Ollama、`qwen3-coder:30b` 與桌面版內附 Codex CLI 0.171.0-alpha.13。
- 自訂模型完整名稱為 `b2bmarket-coder:latest`，32768 上下文。量化模型檔約 19 GB；記憶體需求還包含上下文與執行器。
- 可以純 CPU 運行，但長提示的首次處理可能需要數分鐘。GPU 不是必要條件，不能保證其他主機有相同速度。
- 模型下載、依賴安裝與網路文件查詢可能需要網路；「推論在本機」不等於所有工具均離線。
- 本地工具只允許修改目前論壇工作資料夾，不允許系統、其他專案、部署、Docker、正式 migration 或權限提升。

安裝參考：[Ollama Windows](https://docs.ollama.com/windows)、[Ollama 與 Codex](https://docs.ollama.com/integrations/codex)、[Codex CLI](https://github.com/openai/codex)。這些是操作者環境安裝步驟，不會由交接任務自動執行。

## 2. 模型準備（已安裝者跳過下載）

在一般獨立 PowerShell 視窗檢查 `ollama list`。已存在 `qwen3-coder:30b` 時不要重新下載；新機器由操作者決定安裝與模型儲存位置。Ollama 模型服務維持 loopback `127.0.0.1:11434`，不加防火牆開放規則。

以下由儲存庫根目錄執行，會寫入被 Git 忽略的本機設定：

```powershell
$ErrorActionPreference = 'Stop'
$Project = (Get-Location).Path
if (!(Test-Path ./tools/ai/Handoff.ps1)) { throw '請先進入論壇儲存庫根目錄' }
$Config = Join-Path $Project '.ai/handoff/runtime/model'
New-Item -ItemType Directory -Path $Config -Force | Out-Null
@('FROM qwen3-coder:30b', 'PARAMETER num_ctx 32768') |
    Set-Content (Join-Path $Config 'B2BMarket.Modelfile') -Encoding utf8NoBOM
ollama create b2bmarket-coder -f (Join-Path $Config 'B2BMarket.Modelfile')
if ($LASTEXITCODE -ne 0) { throw '模型設定失敗；先確認基礎模型已下載' }
```

新機器尚未下載時才由操作者另外執行 `ollama pull qwen3-coder:30b`；這會下載約 19 GB，不屬於一般程式修改任務。服務的模型目錄設定在服務啟動前生效，不要為了重新開發而搬動既有模型。

## 3. 啟動本地 CLI

先停止其他修改者並備份既有工作。下面是直接啟動方式，不是 H2 自動交接；請從論壇根目錄、一般獨立 PowerShell 執行。設定只作用於目前程序，獨立 CODEX_HOME 將寫入 `.ai/handoff/runtime/codex`，不更改桌面版全域設定。

```powershell
& {
    $ErrorActionPreference = 'Stop'
    $Project = (Get-Location).Path
    if (!(Test-Path ./tools/ai/Handoff.ps1)) { throw '請先進入論壇儲存庫根目錄' }
    $Command = Get-Command codex -CommandType Application -ErrorAction SilentlyContinue
    if ($Command) {
        $Codex = $Command.Source
    } else {
        $Package = Get-AppxPackage -Name '*OpenAI.Codex*' |
            Sort-Object Version -Descending | Select-Object -First 1
        if (!$Package) { throw '請先安裝 Codex CLI 或桌面版' }
        $Codex = Join-Path $Package.InstallLocation 'app/resources/codex.exe'
    }
    if (!(Test-Path -LiteralPath $Codex)) { throw '找不到 Codex 執行檔' }
    $Tags = Invoke-RestMethod 'http://127.0.0.1:11434/api/tags' -TimeoutSec 10
    if ('b2bmarket-coder:latest' -notin @($Tags.models.name)) { throw '請先建立本地模型' }
    $env:CODEX_HOME = Join-Path $Project '.ai/handoff/runtime/codex'
    New-Item -ItemType Directory $env:CODEX_HOME -Force | Out-Null
    $env:OLLAMA_BASE_URL = 'http://127.0.0.1:11434'
    $CliArguments = @(
        '--oss', '--local-provider', 'ollama', '-m', 'b2bmarket-coder:latest',
        '-C', $Project, '-s', 'workspace-write', '-a', 'never', '--no-daemon',
        '-c', 'windows.sandbox="unelevated"',
        '-c', 'model_context_window=32768',
        '-c', 'web_search="disabled"',
        '-c', 'approvals_reviewer="user"',
        '-c', 'sandbox_workspace_write.writable_roots=[]',
        '-c', 'sandbox_workspace_write.exclude_tmpdir_env_var=true',
        '-c', 'sandbox_workspace_write.exclude_slash_tmp=true',
        '-c', 'sandbox_workspace_write.network_access=false',
        '-c', 'skills.include_instructions=false',
        '-c', 'skills.bundled.enabled=false',
        '-c', 'features.apps=false', '-c', 'features.plugins=false',
        '-c', 'developer_instructions="僅修改目前論壇工作資料夾內明確交辦的程式檔案。禁止修改其他專案、系統、全域設定或交接控制檔；禁止安裝、Docker、部署、正式 migration 或權限提升。失敗立即停止，保留既有未提交內容。"'
    )
    & $Codex @CliArguments '請使用繁體中文。先唯讀閱讀 src/AGENTS.md 與 docs/development/handoff.md，整理目前狀態及待確認事項。沒有明確任務前不要修改程式。'
    if ($LASTEXITCODE -ne 0) { throw "CLI 結束代碼：$LASTEXITCODE" }
}
```

命令設定程序環境變數，完成後可關閉這個 PowerShell 視窗。若從 Codex 桌面工具內嵌套啟動，父程序工具管線與沙箱身分可能干擾獨立 CLI；請改用一般 PowerShell。既有實測外部入口會清除特定父程序身分並在結束後恢復，但它是該機本機檔案，不隨 GitHub 提供。

此命令依已驗證的 CLI 旗標整理，新的完整安裝環境尚未做 end-to-end 驗證；升級 CLI 後先以 `--help` 與唯讀任務確認相容性。出現 metadata fallback 警告時不能只看警告判斷失敗，仍須確認實際模型回覆與工具結果。

## 4. 分派任務與驗證

先做小任務，例如「只修改明確檔案、加入一個驗證、列出差異」。不要一次要求重構整個論壇。遵循 src/AGENTS.md，依賴變更需操作者核准；模型不得自行安裝缺失的 PHP 擴充。

雲端與本地不能同時改檔。需要交接時先按 [H1 操作](handoff.md) 保存基準；H2 未完成前不會自動接手。必要測試不能跑就標記未驗證，不宣稱成功。

skills 是工具使用指引，不是新增程式開發能力的模型訓練。已有技能可按任務手動讀取；本機採精簡初始輸入，避免一次載入全部技能。Playwright MCP 是另外的工具，受限入口目前未啟用外部 MCP，不能把它當成已自動可用的 skill。
