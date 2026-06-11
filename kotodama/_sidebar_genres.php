<div class="sidebar-hierarchy">
    <?php if (empty($sidebar_data)): ?>
        <p class="no-data"></p>
    <?php else: ?>
        <h3>フィルター　(ジャンル)</h3>
        <?php foreach ($sidebar_data as $sub_category): ?>
            
            <?php 
            $is_open = false;
            foreach ($sub_category['genres'] as $g) {
                if (in_array($g['id'], $genres)) {
                    $is_open = true;
                    break;
                }
            }
            $open_class = $is_open ? 'open' : '';
            ?>

            <div class="genre-group">
                <h4 class="sub-category-title <?php echo $open_class; ?>">
                    <?php echo htmlspecialchars($sub_category['name']); ?>
                    <i class="fas fa-chevron-down arrow-icon"></i>
                </h4>

                <ul class="genre-list <?php echo $open_class; ?>">
                    <?php foreach ($sub_category['genres'] as $genre): ?>
                        <li>
                            <label class="genre-label">
                                <input 
                                    type="checkbox" 
                                    class="genre-checkbox" 
                                    value="<?php echo htmlspecialchars($genre['id']); ?>"
                                    <?php if (in_array($genre['id'], $genres)) echo 'checked'; ?>
                                >
                                <span class="genre-name">
                                    <?php echo htmlspecialchars($genre['name']); ?>
                                </span>
                            </label>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            
        <?php endforeach; ?>

    <?php endif; ?>
</div>