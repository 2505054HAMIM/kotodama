<footer class="footer">
    <button id="backToTop" title="トップヘ">
        <i class="fas fa-chevron-up"></i>
    </button>
    <div class="footer-container">
        <div class="footer-col">
            <h3>コトダマ書店</h3>
            <p>あなたの心に響く一冊を。<br>最高の読書体験をお届けします。</p>

            <!-- <div style="margin-top: 15px; font-size: 0.85rem; line-height: 1.6; opacity: 0.9;">
            <strong>運営会社 (Operating Company):</strong><br>
            株式会社コトダマ (Kotodama Inc.)<br> -->
            <!-- 〒530-0001 <br>
            大阪府大阪市北区梅田 2-5-10<br>
            コトダマビル 8F<br> <em>※オンライン販売のみ</em> -->
            <!-- </div>

            <div class="social-links" style="margin-top: 15px;">
                <a href="#" class="social-icon" style="color: white; margin-right: 15px; font-size: 20px;">
                    <i class="fa-brands fa-twitter"></i>
                </a>
                
                <a href="#" class="social-icon" style="color: white; margin-right: 15px; font-size: 20px;">
                    <i class="fa-brands fa-instagram"></i>
                </a>
                
                <a href="#" class="social-icon" style="color: white; font-size: 20px;">
                    <i class="fa-brands fa-line"></i>
                </a>
            </div> -->
        </div>

        <div class="footer-col">
            <h3>カテゴリー</h3>
            <ul>
                <li><a href="_index.php?category=comic">漫画</a></li>
                <li><a href="_index.php?category=novel">小説</a></li>
                <li><a href="_index.php?category=study">学習</a></li>
            </ul>
        </div>

        <div class="footer-col">
            <h3>ヘルプ・その他</h3>
            <ul>
                <li><a href="faq.php">よくある質問</a></li> 
                <li><a href="contact.php">お問い合わせ</a></li>
                <!-- <li><a href="">利用規約</a></li>
                <li><a href="">サイトマップ</a></li> -->
            </ul>
        </div>
    </div>
    <div class="footer-bottom">
        <p>&copy; 2025 コトダマ書店 | All Right Reserved</p>
    </div>
    <script>
    window.onscroll = function() { scrollFunction() };
    function scrollFunction() {
        const btn = document.getElementById("backToTop");
        if (document.body.scrollTop > 300 || document.documentElement.scrollTop > 300) {
            btn.style.display = "block";
        } else {
            btn.style.display = "none";
        }
    }
    document.getElementById("backToTop").onclick = function() {
        window.scrollTo({
            top: 0,
            behavior: 'smooth' 
        });
    };
    </script>
</footer>