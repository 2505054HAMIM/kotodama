-- genre_categories テーブルに追加するデータ(このテーブルはホームページ使用、チェックボックスの右側に入れる)　
INSERT INTO genre_categories (category_id, category_name, main_category) VALUES
(101, 'アクション・スリラー', 'comic'), -- 漫画
(102, 'ファンタジー・SF', 'comic'),-- 漫画
(103, 'コメディ', 'comic'), -- 漫画
(104, '癒し・日常・ロマンス', 'comic'), -- 漫画
(105, 'ドラマ・専門・スポーツ', 'comic'), -- 漫画
(106, '形式・その他', 'comic'), -- 漫画
(107, 'ミステリー・サスペンス', 'novel'),  -- 小説
(108, 'ドラマ・文学', 'novel'), -- 小説
(109, '癒し・日常', 'novel'), -- 小説
(110, 'その他', 'novel'); -- 小説

INSERT INTO genre_categories (category_id, category_name, main_category) VALUES
(111, '大学受験', 'study'),
(112, 'IT資格', 'study'),
(113, 'Web・プログラミング', 'study'),
(114, 'デザイン・VFX', 'study'),
(115, 'ITインフラ・クラウド', 'study'),
(116, 'AI・データサイエンス', 'study'),
(117, '開発・マネジメント', 'study'),
(118, 'ビジネス・その他', 'study');