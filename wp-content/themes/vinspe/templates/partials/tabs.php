<?php

declare(strict_types=1);

$tabs = $tabs ?? [];
?>
<?php if ($tabs !== []) : ?>
    <div class="tabs" role="tablist">
        <?php foreach ($tabs as $index => $tab) : ?>
            <button class="tabs__tab" type="button" role="tab" aria-selected="<?php echo $index === 0 ? 'true' : 'false'; ?>">
                <?php echo esc_html((string) $tab); ?>
            </button>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
