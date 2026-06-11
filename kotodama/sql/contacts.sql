CREATE TABLE contacts (
    contact_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    reply_content TEXT NULL,
    reply_date TIMESTAMP NULL,
    status VARCHAR(20) DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO contacts (name, email, message, status, reply_content, reply_date, created_at) VALUES 
-- 1. Completed Inquiry (User 3: Sato Hanako)
('佐藤 花子', 'h.sato@kotodama.jp', '友人の誕生日に本を贈りたいのですが、ラッピングは可能でしょうか？また、値段を隠すことはできますか？', 'replied', 'お問い合わせありがとうございます。\nコトダマ書店の担当者です。\n\nはい、ラッピングは無料で承っております。\nまた、ギフト配送の場合は納品書に金額を記載しておりませんのでご安心ください。\n\nご注文時の備考欄に「ギフト用」とご記入ください。\nよろしくお願いいたします。', '2023-03-21 10:00:00', '2023-03-20 19:00:00'),

-- 2. Pending Inquiry (User 4: Takahashi Kenta)
('高橋 健太', 'kenta.t@kotodama.jp', '「週刊少年コトダマ」の最新号の入荷日はいつになりますか？予約は可能でしょうか。', 'pending', NULL, NULL, '2023-05-02 09:30:00'),

-- 3. Completed Inquiry / Complaint (User 7: Yamamoto Tsubasa)
('山本 翼', 'yamamoto.tsubasa@kotodama.jp', '昨日届いた本（注文番号 #9921）のカバーが折れていました。交換をお願いしたいのですが、手続き方法を教えてください。', 'replied', 'この度は、商品に不備があり誠に申し訳ございません。\nコトダマ書店の担当者です。\n\n新品と交換させていただきます。\n本日、代替品を発送いたしました。\n\nお手元の破損商品は、同封の着払い伝票にてご返送いただけますでしょうか。\nご迷惑をおかけし、深くお詫び申し上げます。', '2023-12-01 09:15:00', '2023-11-30 23:00:00'),

-- 4. Pending Inquiry (User 10: Kato Hina)
('加藤 陽菜', 'hina.kato@kotodama.jp', '北海道に住んでいるのですが、注文してから何日くらいで届きますか？雪の影響などで遅れることはありますでしょうか。', 'pending', NULL, NULL, '2024-03-11 08:45:00'),

-- 5. Pending Inquiry (Guest User - Not in your user list, simulating a new visitor)
('田中 ゲスト', 'guest_tanaka@example.com', '会員登録をしようとしたのですが、エラーが出て進めません。パスワードに使える文字に制限はありますか？', 'pending', NULL, NULL, '2024-03-15 14:20:00');
