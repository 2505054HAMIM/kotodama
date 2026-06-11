<div class="pagination">
    <?php 
    $range = 2;
    
    for ($i = 1; $i <= $total_pages; $i++): 
        if ($i == 1 || $i == $total_pages || ($i >= $page - $range && $i <= $page + $range)): ?>
            <a href="#" 
               data-page="<?php echo $i; ?>"
               class="<?php if ($i == $page) echo 'active'; ?>">
               <?php echo $i; ?>
            </a>
        <?php 
        elseif ($i == 2 || $i == $total_pages - 1): ?>
            <span class="pagination-dots" style="padding: 8px 10px; color: #999;">...</span>
        <?php endif; 
    endfor; ?>
</div>