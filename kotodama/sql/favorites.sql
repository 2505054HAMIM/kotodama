INSERT IGNORE INTO favorites (user_id, book_id, added_at) VALUES
-- User 1 (Comics & Study mix)
(1, 4, NOW()), (1, 34, NOW()), (1, 233, NOW()),

-- User 2 (Novel lover)
(2, 132, NOW()), (2, 139, NOW()), (2, 140, NOW()),

-- User 3 (Manga heavy user)
(3, 47, NOW()), (3, 50, NOW()), (3, 107, NOW()),

-- User 4 (Study & Certifications)
(4, 221, NOW()), (4, 234, NOW()), (4, 247, NOW()),

-- User 5 (Mystery Novels)
(5, 206, NOW()), (5, 214, NOW()), (5, 161, NOW()),

-- User 6 (Mix: Romance Manga & Novels)
(6, 1, NOW()),   -- 君との距離 (Comic)
(6, 134, NOW()), -- 絹織り師の誓い (Novel)
(6, 176, NOW()), -- 枇杷の季節 (Novel)

-- User 7 (Mix: IT Study & Sci-Fi)
(7, 244, NOW()), -- クラウドの基本 (Study)
(7, 253, NOW()), -- Docker入門 (Study)
(7, 34, NOW()),  -- CODE:アキレス (Comic)

-- User 8 (Mix: Fantasy & Games)
(8, 264, NOW()), -- Unity教科書 (Study)
(8, 22, NOW()),  -- 異世界パン屋 (Comic)
(8, 266, NOW()), -- 面白いゲームの作り方 (Study)

-- User 9 (Novel: Human Drama)
(9, 138, NOW()), -- 最後の灯火 (Novel)
(9, 150, NOW()), -- 最後ののれん (Novel)
(9, 157, NOW()), -- お結び処 (Novel)

-- User 10 (Comic: Action)
(10, 4, NOW()),  -- 終焉の狩人 (Comic)
(10, 33, NOW()), -- 嘘喰いの王冠 (Comic)
(10, 62, NOW()), -- アンラッキー・ギア (Comic)

-- User 11 (Mix: Design & Art)
(11, 240, NOW()), -- Webデザイン (Study)
(11, 241, NOW()), -- UI/UX思考法 (Study)
(11, 45, NOW()),  -- 青の衝動 (Comic - Art theme)

-- User 12 (Novel: Mystery)
(12, 133, NOW()), -- 静水橋の下 (Novel)
(12, 135, NOW()), -- 蝉の殻 (Novel)
(12, 204, NOW()), -- 終わらない教室の隅で (Novel)

-- User 13 (Mix: Business & Work comics)
(13, 273, NOW()), -- ビジネス文章術 (Study)
(13, 287, NOW()), -- 数字の読み方 (Study)
(13, 50, NOW()),  -- 定時で帰りたい山田 (Comic)

-- User 14 (Comic: Isekai / Fantasy)
(14, 92, NOW()),  -- 勇者、6畳一間 (Comic)
(14, 113, NOW()), -- ポーションカフェ (Comic)
(14, 125, NOW()), -- 鉄板の聖騎士 (Comic)

-- User 15 (Mix: Programming & Sci-Fi Novel)
(15, 258, NOW()), -- JavaScript超入門 (Study)
(15, 259, NOW()), -- React入門 (Study)
(15, 205, NOW()), -- 空白の旅人 (Novel)

-- User 16 (Mix: Healing / Slice of Life)
(16, 5, NOW()),   -- 木漏れ日と魔女の店 (Comic)
(16, 9, NOW()),   -- 木曜日と子猫 (Comic)
(16, 148, NOW()), -- 屋上の蜜蜂 (Novel)

-- User 17 (Novel: Long Series fan)
(17, 206, NOW()), -- 早瀬蒼 1 (Novel)
(17, 207, NOW()), -- 早瀬蒼 2 (Novel)
(17, 208, NOW()), -- 早瀬蒼 3 (Novel)

-- User 18 (Mix: Sports Comic & Training)
(18, 21, NOW()),  -- ゼロ秒のストライカー (Comic)
(18, 38, NOW()),  -- エイト・ビート (Comic)
(18, 275, NOW()), -- チームマネジメント (Study)

-- User 19 (Mix: Cooking / Gourmet)
(19, 7, NOW()),   -- 至高の一皿 (Comic)
(19, 71, NOW()),  -- 完璧トースト (Comic)
(19, 144, NOW()), -- 深夜の卵サンド (Novel)

-- User 20 (Study: AWS & Infra)
(20, 252, NOW()), -- AWS SAA (Study)
(20, 254, NOW()), -- LinuC (Study)
(20, 269, NOW()), -- ビッグデータ基盤 (Study)

-- User 21 (Comic: Comedy)
(21, 56, NOW()),  -- 昨日のエコー (Comic)
(21, 68, NOW()),  -- 神バイトの佐藤 (Comic)
(21, 74, NOW()),  -- 雪女と夏のエアコン (Comic)

-- User 22 (Mix: Marketing)
(22, 246, NOW()), -- SEO/SEM (Study)
(22, 274, NOW()), -- SNSマーケティング (Study)
(22, 290, NOW()), -- GA4分析 (Study)

-- User 23 (Novel: History & Atmosphere)
(23, 134, NOW()), -- 絹織り師の誓い (Novel)
(23, 154, NOW()), -- 白檀の記憶 (Novel)
(23, 179, NOW()), -- 鹿威しの音 (Novel)

-- User 24 (Mix: Video & Sound)
(24, 243, NOW()), -- 動画編集の教科書 (Study)
(24, 255, NOW()), -- After Effects (Study)
(24, 42, NOW()),  -- ソウル・アンプリファイア (Comic - Music theme)

-- User 25 (Mix: Random Bestsellers)
(25, 4, NOW()),   -- 終焉の狩人 (Comic)
(25, 132, NOW()), -- 雨音の向こう側 (Novel)
(25, 221, NOW()), -- ITパスポート (Study)

-- User 26 (Comic: Animals)
(26, 9, NOW()),   -- 木曜日と子猫 (Comic)
(26, 19, NOW()),  -- お庭のふわふわ (Comic)
(26, 80, NOW()),  -- たぬきと郵便配達 (Comic)

-- User 27 (Study: Office Skills)
(27, 225, NOW()), -- MOS Excel (Study)
(27, 226, NOW()), -- MOS PPT (Study)
(27, 281, NOW()), -- プレゼン資料作成術 (Study)

-- User 28 (Novel: Short Stories)
(28, 170, NOW()), -- 公園のベンチ (Novel)
(28, 174, NOW()), -- 百円の温もり (Novel)
(28, 197, NOW()), -- 十円玉の重さ (Novel)

-- User 29 (Comic: Retro / Classic)
(29, 41, NOW()),  -- ゲームチェンジャー (Comic - 90s)
(29, 130, NOW()), -- アフター5の叫び (Comic - 90s)
(29, 59, NOW()),  -- 伝説の店主 (Comic - 90s)

-- User 30 (Mix: Freelance & Money)
(30, 278, NOW()), -- フリーランス簿記 (Study)
(30, 287, NOW()), -- マネージャーの数字 (Study)
(30, 116, NOW()); -- エリートと倹約家 (Comic)