<?php
$total = (int)($counts['total'] ?? 0);
?>
<a href="/notifications" target="_parent" class="nav-link nav-link-notification">
    <span class="nav-notification-icon">🔔</span>
    <?php if ($total > 0): ?>
        <span class="nav-notification-count"><?php echo $total; ?></span>
    <?php endif; ?>
</a>
