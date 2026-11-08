<?php
/** @var int $page @var int $pages */
use function BlackBox\Server\e;

if ($pages > 1):
    $query = $_GET;
    $link = function (int $p) use ($query): string {
        $query['page'] = (string)$p; // a string, or the is_string filter below drops it
        return '?' . http_build_query(array_filter($query, 'is_string'));
    };
?>
<nav class="pager">
    <?php if ($page > 1): ?><a href="<?= e($link($page - 1)) ?>">‹ Previous</a><?php endif; ?>
    <span class="muted">Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): ?><a href="<?= e($link($page + 1)) ?>">Next ›</a><?php endif; ?>
</nav>
<?php endif; ?>
