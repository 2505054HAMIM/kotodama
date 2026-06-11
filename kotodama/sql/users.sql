INSERT INTO users (user_id, user_name, email, password, role, point_balance, created_at) VALUES
/* 既存ユーザー (1-10) */
(1, '山田 太郎', 'taro.yamada@kotodama.jp', 'taro.yamada', 1, 41, '2023-01-10 09:15:00'),
(2, '鈴木 一郎', 'ichiro.suzuki@kotodama.jp', 'ichiro.suzuki', DEFAULT, 46, '2023-02-15 14:30:00'),
(3, '佐藤 花子', 'h.sato@kotodama.jp', 'h.sato_pass', DEFAULT, 41, '2023-03-20 18:00:00'), -- 8文字以上
(4, '高橋 健太', 'kenta.t@kotodama.jp', 'kenta.t_pass', DEFAULT, 0, '2023-05-01 11:20:00'),
(5, '伊藤 さくら', 'sakura.ito@kotodama.jp', 'sakura.ito', DEFAULT, 52, '2023-07-04 20:05:00'),
(6, '渡辺 裕子', 'yuko.w@kotodama.jp', 'yuko.w_2023', DEFAULT, 41, '2023-09-12 10:00:00'),
(7, '山本 翼', 'yamamoto.tsubasa@kotodama.jp', 'yamamoto.tsubasa', DEFAULT, 50, '2023-11-30 22:10:00'),
(8, '中村 美咲', 'm.nakamura@kotodama.jp', 'm.nakamura', DEFAULT, 49, '2024-01-05 13:45:00'),
(9, '小林 誠', 'makoto.kobayashi@kotodama.jp', 'makoto.kobayashi', DEFAULT, 30, '2024-02-28 16:50:00'),
(10, '加藤 陽菜', 'hina.kato@kotodama.jp', 'hina.kato_03', DEFAULT, 44, '2024-03-10 08:30:00'),

/* 新規ユーザー (11-20) パスワード修正済み */
(11, '佐々木 健', 'ken.sasaki@kotodama.jp', 'ken.sasaki', DEFAULT, 57, '2024-03-15 10:00:00'),
(12, '松本 茜', 'akane.m@kotodama.jp', 'akane.m_pass', DEFAULT, 38, '2024-03-16 11:30:00'),
(13, '井上 浩', 'hiro.inoue@kotodama.jp', 'hiro.inoue', DEFAULT, 63, '2024-03-18 09:00:00'),
(14, '木村 結衣', 'yui.kimura@kotodama.jp', 'yui.kimura', DEFAULT, 36, '2024-03-20 14:20:00'),
(15, '林 翔太', 'shota.h@kotodama.jp', 'shota.h_2024', DEFAULT, 30, '2024-03-22 16:00:00'),
(16, '清水 美月', 'mitsuki.s@kotodama.jp', 'mitsuki.s', DEFAULT, 44, '2024-03-25 12:00:00'),
(17, '山崎 蓮', 'ren.y@kotodama.jp', 'ren.yamazaki', DEFAULT, 65, '2024-03-28 18:30:00'),
(18, '池田 葵', 'aoi.ikeda@kotodama.jp', 'aoi.ikeda', DEFAULT, 39, '2024-04-01 10:00:00'),
(19, '橋本 陸', 'riku.hashi@kotodama.jp', 'riku.hashi', DEFAULT, 36, '2024-04-05 13:45:00'),
(20, '阿部 奈々', 'nana.abe@kotodama.jp', 'nana.abe_04', DEFAULT, 42, '2024-04-10 09:15:00'),

/* 新規ユーザー (21-30) パスワード修正済み */
(21, '森 大輔', 'daisuke.m@kotodama.jp', 'daisuke.m_01', DEFAULT, 35, '2024-04-12 11:00:00'),
(22, '石川 遥', 'haruka.i@kotodama.jp', 'haruka.ishikawa', DEFAULT, 47, '2024-04-15 15:30:00'),
(23, '中島 拓也', 'takuya.n@kotodama.jp', 'takuya.naka', DEFAULT, 59, '2024-04-18 19:00:00'),
(24, '前田 瞳', 'hitomi.m@kotodama.jp', 'hitomi.maeda', DEFAULT, 30, '2024-04-20 08:00:00'),
(25, '藤田 翼', 'tsubasa.f@kotodama.jp', 'tsubasa.fuji', DEFAULT, 75, '2024-04-22 12:00:00'),
(26, '小川 優子', 'yuko.ogawa@kotodama.jp', 'yuko.ogawa', DEFAULT, 36, '2024-04-25 10:00:00'),
(27, '後藤 慎吾', 'shingo.g@kotodama.jp', 'shingo.goto', DEFAULT, 39, '2024-04-28 14:00:00'),
(28, '岡田 瑠璃', 'ruri.o@kotodama.jp', 'ruri.okada', DEFAULT, 47, '2024-05-01 16:30:00'),
(29, '村上 ケン', 'ken.murakami@kotodama.jp', 'ken.murakami', DEFAULT, 30, '2024-05-05 09:00:00'),
(30, '長谷川 舞', 'mai.h@kotodama.jp', 'mai.hasegawa', DEFAULT, 36, '2024-05-10 11:00:00');