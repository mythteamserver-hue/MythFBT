# 版面卡片排列與圖牌

日期：2026-12-04。這是論壇版面卡片的每列格數，不是尚在規劃的全頁左／中／右欄配置器。

## 後台設定

1. 用有風格管理權限的啟用管理員登入 `/admin/forum/appearance`。
2. 在「版面每列格數」選擇 2、3、4 或 5；預設 3。桌面採所選格數，1000px 以下最多 2 格，600px 以下單格。
3. 即時預覽沿用實際論壇模板；儲存草稿不影響公開頁。選「發布到前台」才切換公開設定並失效風格快取。
4. 版面頁若原本選用「格狀」子版面排列，也會採此格數；「列表」子版面保留其原有選擇。主題／回覆列表不改成卡片。

設定名稱 `board_columns` 位於 `forum_settings` 的 appearance JSON，沿用 revision 衝突保護與 moderation log，不新增 migration。前端使用前仍將值限制在 allowlist，未設定或不合法的舊值回到 3。

修改權限由後端驗證；會員、訪客、版主及停權管理員不能藉直接 POST 修改風格。這個選項不改變任何版面讀取權限、年齡限制或資源所有權。

## 圖牌名稱與用途

圖片由既有 `b2bmarket/secondary-banner` 插件的 BoardIcon 掛載點提供。啟用該插件後，預設版面依 slug 自動取得圖牌；不需更新資料庫，也不覆蓋既有 icon 值。

超級管理員可在 `/admin/forum/boards` 的「版面圖牌」輸入框選取內建識別名稱。留空採自動選擇；舊識別名稱可保留，新自訂版面使用 general 作為通用圖牌。

| 識別名稱 | 用途／原創圖示 | 圖集位置 |
| --- | --- | --- |
| official-announcement | 官方公告，保留原有圖牌 | 獨立 PNG |
| updates | 系統更新齒輪 | 第 1 列第 1 格 |
| marketplace | 商城與寶箱 | 第 1 列第 2 格 |
| second-hand | 交易握手 | 第 1 列第 3 格 |
| proxy | 包裹與指南針 | 第 2 列第 1 格 |
| services | 工具與服務鈴 | 第 2 列第 2 格 |
| issues | 盾牌與放大鏡 | 第 2 列第 3 格 |
| suggestions | 靈感水晶燈 | 第 3 列第 1 格 |
| guides | 教學書與羽筆 | 第 3 列第 2 格 |
| general | 交流對話框 | 第 3 列第 3 格 |

九款新圖示為本次生成的原創透明圖集 `src/resources/community/board-icons.png`，不複製參考網站的圖片。名稱、標籤與主題數以 HTML 放在圖片右側，維持可搜尋與可讀性。

## 開發串接與效能

- `App\Services\Community\BoardArtwork::forBoard()`：將版面 icon/slug 解析為固定圖集位置，未知值回退 general，不當作檔案路徑使用。
- `forum.board_icon_presets`：後台可選識別名稱與中文用途；只提供輸入建議，不更改既有欄位格式。
- `ForumAppearance::boardColumns()`：輸出經限制的格數，供首頁、樣式與子版面使用。
- `GET /extensions/b2bmarket/secondary-banner/board-art/board-icons`：圖集入口，須通過插件啟用檢查。所有九種新圖牌使用同一 URL，瀏覽器可合併下載。
- `ForumImageAssets`：沿用 GD 尺寸限制與 PNG 衍生快取；新圖集最大 900×900，不直接回傳原始大圖。
- `RevalidatingImageResponse`：沿用 ETag/304、private/no-cache、nosniff；插件停用時即使有 ETag 仍拒絕，不使用永久公開快取。
- 年齡受限、禁止圖片的版面保持文字模式。核心套件不依賴宿主圖牌類別，宿主透過既有插件 View 提供。

## 實際驗證與安裝範圍

- 新功能先以失敗測試確認缺失，再修正；相關回歸 35 項、410 assertions 通過。
- 完整 PHPUnit 套件於現有 PHP 8.4.26/GD 容器、SQLite :memory: 通過 146 項、1545 assertions；未使用正式 PostgreSQL 資料庫跑 RefreshDatabase。
- 隔離測試回應產生的 HTML 以瀏覽器驗證 1440／1024／768／390px 各 2／3／4／5 格，共 16 組；10 個圖片載入，未見水平溢出。這是版型視覺驗證，不冒充真實會員登入後的 E2E。
- 暫時公開預覽檔已移回 Git 忽略的 `.ai/handoff/runtime/previews`，不提交截圖、測試 HTML、runtime 或帳號資料。

本次更新開發工作資料夾與 GitHub 原始碼。已安裝的 8015 發行版使用專案外安裝路徑，沒有在本階段覆寫；舊 0.9.17 MSI／ZIP 不含此新功能，安裝版需另循核准的建置／升級流程更新。
