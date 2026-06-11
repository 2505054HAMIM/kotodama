document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.rec-arrow').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var trackId = this.dataset.target;
            var track = document.getElementById(trackId);
            if (!track) return;

            var carousel = track.parentElement;
            var firstCard = track.querySelector('.rec-card');
            if (!firstCard) return;

            var cardAndGap = 219;
            var scrollAmount = cardAndGap * 2; 
            
            var currentScroll = parseInt(track.dataset.scroll || '0', 10);
            var visibleWidth = carousel.offsetWidth;
            var maxScroll = track.scrollWidth - visibleWidth;

            console.log('Current scroll:', currentScroll, 'Max scroll:', maxScroll, 'Visible:', visibleWidth, 'Track scroll width:', track.scrollWidth);

            if (this.classList.contains('rec-next')) {
                currentScroll = Math.min(currentScroll + scrollAmount, maxScroll);
            } else {
                currentScroll = Math.max(currentScroll - scrollAmount, 0);
            }

            console.log('New scroll:', currentScroll);
            track.dataset.scroll = currentScroll;
            track.style.transform = 'translateX(-' + currentScroll + 'px)';
        });
    });
});