# 版面卡片排列與圖牌

日期：2026-12-04。依操作者確認，全部預設版面改為官方公告同風格的獨立長條圖牌。這是論壇版面卡片的每列格數，不是尚在規劃的全頁左／中／右欄配置器。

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

| 識別名稱 | 版名／用途 | 圖片資產 ID |
| --- | --- | --- |
| official-announcement | 官方公告，保留原有圖牌 | official-announcement |
| updates | 系統更新 | board-updates |
| marketplace | 商城綜合討論 | board-marketplace |
| second-hand | 二手交易心得 | board-second-hand |
| proxy | 代購交流 | board-proxy |
| services | 服務交易 | board-services |
| issues | 問題回報 | board-issues |
| suggestions | 功能建議 | board-suggestions |
| guides | 使用教學 | board-guides |
| general | 一般交流 | board-general |

九張新圖牌為本次生成的原創透明 PNG，位置為 `src/resources/community/board-<slug>.png`，不複製參考網站的圖片。圖牌內各有版名、角色與「神話技術」副標，金銀邊框、翅膀與藍星沿用官方公告的視覺風格。版名、標籤與主題數仍以 HTML 放在圖片右側，維持可搜尋與可讀性。原圓形圖集 board-icons.png 保留舊 URL 相容性，但不再作為新版首頁圖牌。

## 開發串接與效能

- `App\Services\Community\BoardArtwork::forBoard()`：將版面 icon/slug 解析為獨立圖牌 ID，未知值回退 general；files() 提供固定檔名白名單，不當作請求路徑拼接使用。
- `forum.board_icon_presets`：後台可選識別名稱與中文用途；只提供輸入建議，不更改既有欄位格式。
- `ForumAppearance::boardColumns()`：輸出經限制的格數，供首頁、樣式與子版面使用。
- `GET /extensions/b2bmarket/secondary-banner/board-art/{asset}`：將上表圖片資產 ID 代入，須通過插件啟用檢查；其他檔名回傳 404。
- `ForumImageAssets`：所有新長條圖牌限制在 500×170 內，沿用 GD 衍生快取與圖片 lazy loading，不直接回傳原始大圖。僅舊相容圖集維持 900×900。
- `RevalidatingImageResponse`：沿用 ETag/304、private/no-cache、nosniff；插件停用時即使有 ETag 仍拒絕，不使用永久公開快取。
- 年齡受限、禁止圖片的版面保持文字模式。核心套件不依賴宿主圖牌類別，宿主透過既有插件 View 提供。

## 實際驗證與安裝範圍

- 新功能先以失敗測試確認缺失，再修正；相關回歸 35 項、410 assertions 通過。
- 完整 PHPUnit 套件於現有 PHP 8.4.26/GD 容器、SQLite :memory: 通過 146 項、1545 assertions；未使用正式 PostgreSQL 資料庫跑 RefreshDatabase。
- 後續長條圖牌更新新增十個獨立資產、比例/尺寸、ETag 與停用檢查；完整套件重新通過 147 項、1649 assertions。原官方公告保留，新增九張，不覆蓋原始圖。
- 隔離測試回應產生的 HTML 以瀏覽器驗證 1440／1024／768／390px 各 2／3／4／5 格，共 16 組；10 個圖片載入，未見水平溢出。這是版型視覺驗證，不冒充真實會員登入後的 E2E。
- 暫時公開預覽檔已移回 Git 忽略的 `.ai/handoff/runtime/previews`，不提交截圖、測試 HTML、runtime 或帳號資料。

2026-12-05 經操作者授權，8015 安裝站已由 0.9.17 升級為 0.9.18，來源 Commit 為 `ddd76c44db09dad81f401acfbc61d881692b9d2f`。新版 MSI／ZIP 與 SHA256SUMS 位於 `dist`；升級前已將 PostgreSQL dump、storage、原安裝包及設定備份至 Git 忽略的 `backups/upgrade-0.9.18-*`。正式站設定檔雜湊及帳號／文章／版面／商品數量核對一致，migrations 均為 Ran。內網與既有公網網址在本機瀏覽器驗證 10 張圖牌載入，桌面 3 欄、390px 手機 1 欄，均無水平溢出；這不代表已從獨立外部網路測試。Windows 的 127.0.0.1 WSL 轉送觀察到間歇連線重設，重啟論壇 nginx 後仍於並行圖片請求重現；內網／公網網址未重現，未調整全域 WSL、防火牆或 NAT。

升級後重新執行隔離 SQLite 完整測試：147 tests／1649 assertions 全部通過；正式安裝站 PHP 語法、migration status、appearance routes、未登入後台重新導向、圖片 ETag／304 及 git diff --check 通過。
