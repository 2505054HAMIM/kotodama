-- ジャンルが多すぎて全部でホームページに入れていけないので、ジャンルカテゴリーという
-- Link Comic Genres
INSERT IGNORE INTO genre_category_links (genre_id, category_id)
SELECT genre_id, 101 FROM genres WHERE genre_name IN (
    'スパイ', 'アクション', 'バトル', 'スーパーナチュラル・アクション', 'メカ', 
    '戦争（ミリタリー）', 'タイムリープ・スリラー', 'サイコ', 'クライムスリラー', 
    'オカルト・アクション', '復讐スリラー', 'サイコスリラー'
);

INSERT IGNORE INTO genre_category_links (genre_id, category_id)
SELECT genre_id, 102 FROM genres WHERE genre_name IN (
    'ダークファンタジー', 'スーパーナチュラル', 'ファンタジー', 'ほのぼのファンタジー', 'ダーク・スーパーナチュラル', 
    '都市伝説', '異世界', '異世界転生', 'SF', 'スペースオペラ', '逆異世界', 
    'ゴシック・ファンタジー', 'ダーク・マジック', 'ディストピアSF', 'サイバーパンク', 
    'アーバンファンタジー', '都市ファンタジー', 'ゴシック'
);

INSERT IGNORE INTO genre_category_links (genre_id, category_id)
SELECT genre_id, 103 FROM genres WHERE genre_name IN (
    'ラブコメディ', 'アクションコメディ', 'ギャグ', 'コメディ', 'ほのぼのコメディ', 
    '勘違いコメディ', 'ギャップ萌え', 'オフィス・コメディ', 'メタコメディ', 
    '最強コメディ', 'パロディ', 'ペット・コメディ', 'スラップスティック・コメディ', 
    '不条理ギャグ'
);

INSERT IGNORE INTO genre_category_links (genre_id, category_id)
SELECT genre_id, 104 FROM genres WHERE genre_name IN (
    '学園', '日常 (Slice of Life)', '癒し系', '友情', 'ペット', 'ほのぼの', 
    'クラフト', 'オフィス', '恋愛（ロマンス）'
);

INSERT IGNORE INTO genre_category_links (genre_id, category_id)
SELECT genre_id, 105 FROM genres WHERE genre_name IN (
    '成長', '職人', 'スポーツ', 'ドラマ', 'チームドラマ', '頭脳戦', '戦略', 
    '音楽', '医療ドラマ', 'アート', 'グルメ', '料理'
);

INSERT IGNORE INTO genre_category_links (genre_id, category_id)
SELECT genre_id, 106 FROM genres WHERE genre_name IN (
    '少年漫画', '青年漫画', 'ダーク・ヒストリカル', 'ミステリー'
);

-- Link Novel Genres
INSERT IGNORE INTO genre_category_links (genre_id, category_id)
SELECT genre_id, 107 FROM genres WHERE genre_name IN (
    'スリラー', 'ミステリー', 'ほのかな超常', 'コージーミステリー', 'ライトミステリー', 
    '心理ドラマ', '道徳的ジレンマ', '愛憎ミステリー', 'クローズドサークル', 
    'ゴシック・ミステリー', '館ものミステリー', '社会派ミステリー', 
    'ノスタルジック・サスペンス', '犯罪サスペンス', '論理パズル', 
    '伝承・本格ミステリー', '本格ミステリー'
);

INSERT IGNORE INTO genre_category_links (genre_id, category_id)
SELECT genre_id, 108 FROM genres WHERE genre_name IN (
    '文学ドラマ', '人間ドラマ', 'ヒューマン', '文学', 'ノスタルジー', 
    '現代ドラマ', '世代間交流', '家族ドラマ', '都市の孤独', 'メランコリー', 
    '引きこもり', '現代', '青春'
);

INSERT IGNORE INTO genre_category_links (genre_id, category_id)
SELECT genre_id, 109 FROM genres WHERE genre_name IN (
    'ほのぼのファンタジー', '癒し系', '日常 (Slice of Life)', 'グルメ', 
    '都会の自然', 'ほのぼの'
);

INSERT IGNORE INTO genre_category_links (genre_id, category_id)
SELECT genre_id, 110 FROM genres WHERE genre_name IN (
    '時代（歴史）', '恋愛（ロマンス）', 'SSF (ショートショート・フィクション)'
);




-- ID 111: (Study) 大学受験
INSERT IGNORE INTO genre_category_links (genre_id, category_id)
SELECT genre_id, 111 FROM genres WHERE genre_name IN (
    '赤本', '学習'
);

-- ID 112: (Study) IT資格
INSERT IGNORE INTO genre_category_links (genre_id, category_id)
SELECT genre_id, 112 FROM genres WHERE genre_name IN (
    '学習', '教育', 'ソフトウェアガイド', '資格試験', 'Linux', '国家試験', '資格'
);

-- ID 113: (Study) Web・プログラミング
INSERT IGNORE INTO genre_category_links (genre_id, category_id)
SELECT genre_id, 113 FROM genres WHERE genre_name IN (
    'Webデザイン', 'HTML/CSS', 'プログラミング', 'Web開発', 'バックエンド', 'JavaScript', 
    'フロントエンド', 'React', 'JavaScriptフレームワーク', 'TypeScript', 'ビルドツール', 
    'モバイルアプリ開発', 'Flutter', 'クロスプラットフォーム', 'iOS', 'Swift', 'SwiftUI', 
    'Android', 'Kotlin', 'ローコード', 'ノーコード', 'アプリ開発', 'Go言語', 
    'マイクロサービス', 'ECサイト', 'Shopify', 'Vue.js', 'Nuxt.js'
);

-- ID 114: (Study) デザイン・VFX
INSERT IGNORE INTO genre_category_links (genre_id, category_id)
SELECT genre_id, 114 FROM genres WHERE genre_name IN (
    'UI/UXデザイン', 'ユーザーリサーチ', '情報設計', 'グラフィックデザイン', 'Adobe CC', 
    'ソフトウェアガイド', '動画編集', 'コンテンツ制作', 'モーショングラフィックス', 
    'After Effects', '視覚効果', '3Dモデリング', 'Blender', 'CGアート', 
    '3Dグラフィックス', 'VFX', '映像合成', 'Nuke', '3D', 'サウンドデザイン', 'DTM', 
    'ゲームオーディオ', 'デザイン理論', 'Figma', 'デザインシステム'
);

-- ID 115: (Study) ITインフラ・クラウド
INSERT IGNORE INTO genre_category_links (genre_id, category_id)
SELECT genre_id, 115 FROM genres WHERE genre_name IN (
    'クラウドコンピューティング', 'AWS', 'ITインフラ', 'ITセキュリティ', 'サイバーセキュリティ', 
    'DevOps', 'コンテナ', 'Kubernetes', 'クラウド', 'Linux', 'OS', 'ネットワーク', 'サーバー', 
    '倫理的ハッキング', '侵入テスト'
);

-- ID 116: (Study) AI・データサイエンス
INSERT IGNORE INTO genre_category_links (genre_id, category_id)
SELECT genre_id, 116 FROM genres WHERE genre_name IN (
    'AI', '機械学習', 'データサイエンス', 'データ可視化', 'Python', '生成AI', 
    '大規模言語モデル', 'データエンジニアリング', 'ビッグデータ', 'Spark', 'データ分析'
);

-- ID 117: (Study) 開発・マネジメント
INSERT IGNORE INTO genre_category_links (genre_id, category_id)
SELECT genre_id, 117 FROM genres WHERE genre_name IN (
    'アジャイル開発', 'スクラム', 'プロダクトマネジメント', 'IT戦略', 'プロジェクトマネジメント', 
    'PMBOK', 'IT管理', 'ゲーム開発', 'Unity', 'C#', 'Unreal Engine', 'ゲームデザイン', 
    'ゲーム理論', 'レベルデザイン', 'マネジメント', 'リーダーシップ', 'リモートワーク'
);

-- ID 118: (Study) ビジネス・その他
INSERT IGNORE INTO genre_category_links (genre_id, category_id)
SELECT genre_id, 118 FROM genres WHERE genre_name IN (
    '学習', 'デジタルマーケティング', 'Webマーケティング', 'SEO', 'デジタル広告', 'ビジネス', 
    'Power Platform', '業務自動化', 'RPA', 'UiPath', 'ビジネスコミュニケーション', '文章術', 
    'チャット＆メール', 'SNS', 'コンテンツ戦略', '簿記', '税務', 'フリーランス', 
    'プレゼンテーション', '登壇', 'ソフトスキル', '顧客管理', 'Salesforce', '営業', 
    'ファイナンス', '会計', 'Google Analytics'
);