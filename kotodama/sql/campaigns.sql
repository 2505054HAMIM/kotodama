-- キャンペーンテーブルに追加するデータ
-- If you want to clear old data first, uncomment the line below:
TRUNCATE TABLE campaigns;

INSERT INTO campaigns 
(campaign_id, campaign_name, description, points_required, start_date, end_date, image_url)
VALUES 
(1, '冬読書大抽選会！', '冬の特大キャンペーン！ 100ポイントで豪華な読書セットが当たるチャンス！こたつで温まりながら、お気に入りの本と過ごす最高の冬を手に入れよう。
<div class="rules-container">
<h2>ルール:</h2>
<ul>
<li>100ポイントで1回応募できます。</li>
<li>何口でも応募可能です。（応募するほど当選確率が上がります）</li>
<li>当選者の発表は2月25日にホームページで行います。</li>
</ul>
</div>', 100, '2026-1-01 00:00:00', '2026-2-25 23:59:59', 'http://localhost/php/kotodama/images/campaign/winter.png'),

(2, 'レビュー100件チャレンジ！', 'みんなで力を合わせよう！年内にサイト全体のレビューが100件に達したら、参加者全員に20%OFFクーポンをプレゼント！あなたのレビューがみんなの力になります。
<div class="rules-container">
<h2>ルール:</h2> 
<ul> 
<li>このキャンペーンにエントリー（応募）は不要です。</li>
<li>期間中（2月28日まで）にレビューを1件以上投稿したユーザー全員が対象です。</li> 
<li>目標達成後、クーポンは翌月1日に対象者全員に配布されます。</li>
</ul>
</div>', 0, '2026-1-01 00:00:00', '2026-2-28 23:59:59', 'http://localhost/php/kotodama/images/campaign/review_challenge.png'),

(3, '10%OFFクーポンと交換', '頑張ったあなたへのご褒美です。 50ポイントを使って、次回のお買い物で使える10%OFFクーポンと交換しましょう。いつでも使える確実なリワードです。
<div class="rules-container">
<h2>ルール:</h2>
<ul>
<li>「交換」ボタンを押すと、即座に50ポイントが消費されます。</li>
<li>クーポンコードが画面に表示されます。必ずメモしてください。（マイページでも確認できます）</li>
<li>クーポンの使用は1回限り、有効期限は発行から30日間です。</li>
</ul>
</div>', 50, '2026-1-01 00:00:00', '2026-2-28 23:59:59', 'http://localhost/php/kotodama/images/campaign/coupon.png'),

(4, '直筆サイン本プレゼント', 'ファン必見！大人気ミステリー作家の直筆サイン入り単行本を3名様にプレゼント。ここでしか手に入らない貴重な一冊です。
<div class="rules-container">
<h2>ルール:</h2>
<ul>
<li>200ポイントで応募可能。</li>
<li>お一人様3口まで応募できます。</li>
<li>当選確率は応募口数に比例します。</li>
</ul>
</div>', 200, '2026-1-01 00:00:00', '2026-2-28 23:59:59', 'http://localhost/php/kotodama/images/campaign/signed_book.png'),

(5, '運命の一冊：ミステリー・ブック', 'タイトルは秘密。ジャンルと「キーワード」だけで選ぶ、新しい本との出会い。どんな本が届くかは、箱を開けてからのお楽しみ！
<div class="rules-container">
<h2>ルール:</h2>
<ul>
<li>150ポイントで応募し、当選者5名に郵送されます。</li>
<li>ジャンルは「ファンタジー」「恋愛」「ホラー」からランダムです。</li>
<li>中身は届くまで分かりません。</li>
</ul>
</div>', 150, '2025-11-01 00:00:00', '2026-2-15 23:59:59', 'http://localhost/php/kotodama/images/campaign/mystery_book.png'),

(6, 'オリジナル・メタルブックマーク', '長く使える、真鍮（しんちゅう）製の特製ブックマーク。シンプルで洗練されたデザインが、あなたの読書時間を少し贅沢にします。
<div class="rules-container">
<h2>ルール:</h2>
<ul>
<li>250ポイントで交換できます。</li>
<li>お一人様2つまで。</li>
<li>交換後、登録住所へ郵送されます（送料はかかりません）。</li>
</ul>
</div>', 250, '2025-11-01 00:00:00', '2030-12-31 23:59:59', 'http://localhost/php/kotodama/images/campaign/bookmark.png'),

(7, '本が当たるカードくじ', '9枚のカードから1枚を選んで、当たりを引けば<strong>お好きな本を1冊無料でプレゼント！</strong>
<div class="rules-container">
<h2>ルール:</h2>
<ul>
<li>1回の挑戦に50ポイント必要です。</li>
<li>参加回数に制限はありません（何度でも挑戦可能）。</li>
<li>9枚のカードから1枚を選んでクリックしてください。</li>
<li>当選時は100%OFFクーポンがマイページに届きます。</li>
<li>このキャンペーンは常時開催しています。</li>
</ul>
</div>', 50, NULL, '2099-12-31 23:59:59', 'http://localhost/php/kotodama/images/campaign/lottery_card.png');

-- =============================================
-- カードくじ用：campaign_entriesテーブルにis_winnerカラムを追加
-- （既存テーブルを利用するため、ALTER文で追加）
-- =============================================

-- campaign_entriesにis_winnerカラムがなければ追加
ALTER TABLE campaign_entries 
ADD COLUMN IF NOT EXISTS is_winner TINYINT(1) DEFAULT 0;

-- インデックスを追加（パフォーマンス向上）
ALTER TABLE campaign_entries 
ADD INDEX IF NOT EXISTS idx_is_winner (is_winner);

-- ※ 当選時の賞品はuser_couponsテーブルに100%OFFクーポンとして保存されます