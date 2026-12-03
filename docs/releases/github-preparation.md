# GitHub 公開發布準備與檢查紀錄

更新日期：2026-12-04。公開儲存庫為 `mythteamserver-hue/MythFBT`，本專案採 `GPL-3.0-only`。原始碼已提交並推送至 main，功能提交為 `0cba89ff27ade6567507093e1ede1247a2b12013`；已核對遠端 SHA 一致。未建立 tag/Release，亦未升級專案外的 8015 安裝目錄。

## 1. 目前檢查結果

| 項目 | 實際結果／限制 |
| --- | --- |
| Git 分支 | main；原有功能與本次變更一併提交，沒有 reset、stash 或重寫既有歷史 |
| Git 遠端 | origin 為 https://github.com/mythteamserver-hue/MythFBT.git；已驗證 PUBLIC、isEmpty=false、預設分支 main |
| 既有提交 | 保留原有 13 個提交；另建立功能來源提交 0cba89f 與本頁等文件紀錄 |
| 候選檔案掃描 | 首次功能提交包含 355 個來源路徑；指定金鑰模式未見命中。已追蹤的 src/.npmrc 經核對僅含 ignore-scripts=true、audit=true |
| 歷史檢查 | 13 個提交未見指定的敏感檔名或 private key/GitHub token/AWS key/非空 Laravel APP_KEY 模式 |
| 部署資訊 | 初步候選文字掃描未見指定維護者帳號／現用公開 IP 的硬編碼參照 |
| 授權 | 已加入 GNU 官方 GPLv3 全文，SPDX 為 GPL-3.0-only；第三方 notices 仍需保留與核對 |
| 已有發行產物 | 本機 dist 有 0.9.17 MSI／ZIP；不是本次 GitHub Release，也不表示包含後續 H1 文件/工具 |

上述是有限規則的初步檢查，不是完整秘密偵測、第三方相依套件漏洞稽核或公開授權審查。發布前仍須審查新提交內容與素材來源。發現憑證需先撤銷/輪替；忽略檔案不能清除已提交的歷史。

本次實際驗證：62 個本地文件連結、2 個本地 AI PowerShell 命令區塊語法、環境範例與敏感/產物排除規則、既有與新增文件空白檢查均通過。H1 工具 41 項測試通過，Status 回傳 state=none。未安裝依賴、未更改執行中服務，也未做新機器完整重建、網站 feature tests 或 MSI／ZIP 重建。

首次來源提交追加驗證：146 項 PHPUnit、1545 assertions 通過；版面相關 35 項通過；16 組桌面/平板/手機格數視覺檢查未見水平溢出，10 個圖牌載入。PHP 語法、migration status、風格路由與 staged diff --check 通過；編輯器以既有依賴建置成功。完整新機器重建與 MSI／ZIP 重建仍未執行。

## 2. 應發布與不應發布

| 應納入原始碼 | 不放 Git 原始碼 |
| --- | --- |
| src 程式、migration、測試、lock files | 真實 .env、auth.json、私鑰、Token、安裝代碼 |
| docker、release 建置程式與嚮導原始碼 | 已安裝站點設定、資料卷、SQL dump、會員資料 |
| tools/ai、模板與工具測試 | .ai/handoff runtime、preimages、對話紀錄與本地模型 |
| README、分類手冊、設計／實作狀態 | dist、backups、vendor、node_modules、log、SQLite runtime |
| 不含真實密碼的 .env.example | 編輯器 generated build 與主機 forum-build.json |

發行檔應作為 GitHub Release assets 另外上傳；不把大型 ZIP/MSI 或模型直接 commit。新 ignore 規則不會移除已追蹤檔案；發布前用 git ls-files 再核對。

## 3. 公開前檢查表

- [x] 操作者確認公開，而非私人。
- [x] 建立專案 README、分類索引與本地 AI 操作/實際紀錄。
- [x] 加入敏感/執行期排除與不含真實密碼的 Compose 範例。
- [x] 建立 CONTRIBUTING、SECURITY 與 GitHub 問題/PR 模板。
- [x] 公開目標確定為 mythteamserver-hue/MythFBT；專案授權確定為 GPL-3.0-only。
- [x] 確認目前登入帳號可建立與存取儲存庫。
- [x] 首次推送後確認預設分支為 main，遠端包含本次來源提交。
- [ ] 核對原創圖片、字型、編輯器等素材/相依 notices 與授權相容性。
- [ ] 審查準備提交的完整 diff，包含既有未追蹤功能；不以 git add . 取代審查。
- [ ] 在乾淨新副本重建依賴、編輯器與開發站，執行網站 feature/authorization/ownership tests。
- [ ] 若準備正式 Release，再於明確的開發 DB 查 migration status、route check，驗證 MSI／ZIP、SHA256 與版本資訊。
- [ ] 補足外部環境依賴／未驗證項目，確定後才提交及發布。

本次文件／ignore 變更不會代替全站驗收，也不建立未完成功能的版本標籤。

## 4. 儲存庫建立與推送（本次不執行）

先完成上表及審閱要提交的原始碼。下列是操作示意，並非已執行記錄；先確認 repo view 的結果，若儲存庫已存在，不再執行 create：

```powershell
$Repo = 'mythteamserver-hue/MythFBT'
gh auth status
gh repo view $Repo
# 僅在確認儲存庫不存在且登入帳號有建立權限時執行下一行。
gh repo create $Repo --public
```

本機 origin 已設定，不需重複新增。確認遠端可存取後仍需分別確認來源提交與推送。不要使用 --push 把尚未審查的本地提交直接發布，也不要重寫既有歷史。所需 git add/commit/push 命令應以已核對的檔案與實際遠端為準，由操作者授權執行。

## 5. Release 與管理後台版本串接

release/Build-ForumRelease.ps1 建置 ZIP、MSI 與版本資訊，從已確認的原始碼工作樹產生，並把根 LICENSE 複製進封裝目錄。這次沒有重建舊產物；發版前重新跑建置與驗收，不能只拿舊 dist 檔案搭配新的功能或授權封裝說明。

既有 ForumVersion 從 forum_settings 的 release-source 取得 owner/repository，查詢 GitHub `/releases/latest`。後台由超級管理員設定來源；單純 git push 或建立 tag 不等於有可讀取的穩定 Release。接受語意版本 tag，忽略 draft/prerelease，檢查排程目前為每六小時。

`FORUM_GITHUB_READ_TOKEN` 如有需要，僅由操作者存放在站點環境設定；不要放在公開文件、前端或 Git。公開原始碼不要求額外建立付費服務。

參考：[GitHub CLI repo create](https://cli.github.com/manual/gh_repo_create)、[現有安裝／升級](../../release/安裝說明.md)。
